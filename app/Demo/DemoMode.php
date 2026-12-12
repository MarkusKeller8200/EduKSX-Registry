<?php

namespace App\Demo;

use App\Models\User;
use App\Support\MailRouting;
use App\Support\Organization;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * Demo-Modus (#162, KONZEPT-ADMIN AD25): eigene Demo-Instanz für interessierte Schulen. Baut auf dem Testmodus (AD23)
 * auf: Banner, Testpersonen, «Test Alle Rollen», Schnellwechsel und Sicht der Klassenlehrperson. Anders als im
 * Testmodus meldet sich niemand mit eigenem Konto an: Wer den gemeinsamen Demo-Code kennt und Schule, Name und E-Mail
 * angibt (Entscheid 1), erhält ein Demo-Zugangskonto ohne Personendaten, das wie eine Tester:in die Testpersonen
 * nutzt. Mails verlassen den Server nicht (Demo-Postfach), Deepsign und Escola laufen nur mit den Fake-Treibern.
 *
 * Aktiv nur, wenn REGISTRY_DEMO=true UND die Umgebung «demo» (bzw. local/testing für Entwicklung und Tests) UND der
 * Host der Demo-Host bzw. localhost ist. In Produktion startet die Anwendung mit gesetztem Schalter nicht.
 */
final class DemoMode
{
    /** Erlaubte Umgebungen; «demo» ist die Demo-Instanz. Nie production oder staging (dev). */
    public const ENVIRONMENTS = ['demo', 'local', 'testing'];

    /** Lokale Hosts für Entwicklung und Tests, zusätzlich zu registry.demo.host. */
    public const LOCAL_HOSTS = ['localhost', '127.0.0.1'];

    /** Reservierte Domain der Demo-Zugangskonten (.example, RFC 2606); keine Personendaten im Konto. */
    public const ACCESS_DOMAIN = 'demo-zugang.registry.example';

    /** Sitzung: Einstieg in die Demo erfolgt (für Postfach und Banner, auch in der Sicht der KLP). */
    public const SESSION_ENTERED = 'demo.entered_at';

    /** Mail an die Meldeadresse darf wirklich versendet werden (nur DemoMode::sendNotice). */
    private static bool $passThrough = false;

    public static function enabled(): bool
    {
        if (config('registry.demo.enabled') !== true || ! app()->environment(self::ENVIRONMENTS)) {
            return false;
        }
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $hosts = [...self::LOCAL_HOSTS, (string) config('registry.demo.host')];

        return is_string($host) && in_array($host, $hosts, true);
    }

    /**
     * Statischer Link auf die getrennte Demo-Instanz (Startseite, auch in Produktion; Auflage 802): nur https, ohne
     * Parameter, Benutzerangaben oder Fragment, nicht der eigene Host. Sonst null (kein Knopf).
     */
    public static function externalLink(): ?string
    {
        $link = trim((string) config('registry.demo.link'));
        if ($link === '' || filter_var($link, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($link);
        $own = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || $parts['host'] === $own
            || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $link;
    }

    /** Beim Start: gesetzter Schalter ausserhalb der Demo-Umgebungen ist ein Konfigurationsfehler. */
    public static function assertNotInProduction(): void
    {
        if (config('registry.demo.enabled') === true && ! app()->environment(self::ENVIRONMENTS)) {
            throw new \RuntimeException('REGISTRY_DEMO ist ausserhalb der Demo-Instanz gesetzt. Den Demo-Modus gibt es nur in der Umgebung «demo».');
        }
    }

    /** Mindestlänge des Demo-Codes (Auflage 472); kürzer = kein Einstieg möglich. */
    public const CODE_MIN_LENGTH = 12;

    /**
     * Konfiguration der Demo (beim Start, AppServiceProvider::register): Deepsign und Escola nur mit Fake-Treibern,
     * keine Ereignisse an connect, E-Mail-Versand fest über die Umgebung (Auflage 470: keine Verbindungen und keine
     * SMTP-Zugangsdaten in der gemeinsamen Demo; die Meldung lässt sich nicht umleiten) und eine erfundene Schule als
     * Vorgabe ohne Orts- oder Schulnamen und ohne Logo (in den Einstellungen änderbar, Entscheid 6).
     */
    public static function applyConfig(): void
    {
        config([
            'registry.signature.driver' => 'fake',
            'registry.escola.driver' => 'fake',
            'outbox.target_url' => '',
            'eduksx.mail.environment' => true,
            'registry.school.name' => 'Sekundarschule Beispiel',
            'registry.school.office' => 'Schulverwaltung',
            'registry.school.street' => 'Beispielweg 1',
            'registry.school.locality' => '9990 Beispielhausen',
            'registry.school.phone' => '',
            'registry.school.email' => '',
            'registry.school.website' => '',
            'registry.school.logo' => '',
            'registry.contact.office' => 'Schulverwaltung Sekundarschule Beispiel, Beispielweg 1, 9990 Beispielhausen',
        ]);
    }

    /** Demo-Code richtig (zeitkonstant); ohne gesetzten bzw. zu kurzen Code ist kein Einstieg möglich (Auflage 472). */
    public static function codeMatches(string $code): bool
    {
        $expected = trim((string) config('registry.demo.code'));

        return mb_strlen($expected) >= self::CODE_MIN_LENGTH && hash_equals($expected, trim($code));
    }

    /** Demo-Zugangskonto: Merkmal nicht Testperson, reservierte Domain, nur im Demo-Modus. */
    public static function isAccessUser(User $user): bool
    {
        return self::enabled() && $user->is_test_persona !== true
            && Str::endsWith(Str::lower($user->email), '@'.self::ACCESS_DOMAIN);
    }

    /**
     * Neues Demo-Zugangskonto je Einstieg: ohne Namen oder Adresse der besuchenden Person, unbekanntes Passwort, eigenes
     * TOTP-Geheimnis (Code für Bestätigungen steht im Banner), Rolle «Lesen». Nachts mit der Demo gelöscht.
     */
    public static function createAccessUser(): User
    {
        $user = new User(['email' => 'besuch.'.Str::lower(Str::random(12)).'@'.self::ACCESS_DOMAIN]);
        $user->forceFill([
            'organization_id' => Organization::id(),
            'name' => 'Demo-Besuch',
            'role' => 'reader',
            'is_test_persona' => false,
            'password' => Str::random(64),
            'two_factor_secret' => Totp::secret(),
            'two_factor_confirmed_at' => Carbon::now(),
        ])->save();

        return $user;
    }

    public static function entered(Request $request): bool
    {
        return self::enabled() && $request->hasSession() && $request->session()->has(self::SESSION_ENTERED);
    }

    /** Aktueller Bestätigungscode des Demo-Zugangskontos (ersetzt die Authenticator-App in der Demo). */
    public static function confirmationCode(User $access): ?string
    {
        $secret = (string) $access->two_factor_secret;

        return $secret !== '' ? Totp::code($secret) : null;
    }

    /** Im Demo-Modus jede Mail ins Demo-Postfach statt versenden; false = nicht senden. */
    public static function intercept(Email $message): bool
    {
        if (self::$passThrough) {
            return true;
        }
        try {
            DemoMailbox::store($message);
        } catch (\Throwable $e) {
            report($e);
        }

        return false;
    }

    /**
     * Meldung «neuer Demo-Besuch» an REGISTRY_DEMO_NOTIFY_TO (Entscheid 1): einzige Mail, die die Demo wirklich versendet.
     * Ohne Meldeadresse wird nichts versendet.
     */
    public static function sendNotice(string $school, string $name, string $email): bool
    {
        $to = trim((string) config('registry.demo.notify_to'));
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $text = "Neuer Besuch in der Demo von EduKSX-Registry (Angaben ungeprüft)\n\n"
            ."Schule: {$school}\nName: {$name}\nE-Mail: {$email}\nZeit: ".Carbon::now()->timezone('Europe/Zurich')->format('d.m.Y H:i')."\n\n"
            ."Zweck: Rückfragen zur Demo. Keine Werbung, keine Weitergabe; löschen, sobald nicht mehr nötig.\n";
        // Immer über den Mailer der Server-Einstellung (MAIL_*), nie über eine Verbindung aus der Oberfläche (Auflage 470);
        // ohne Antwortadresse, weil die angegebene Adresse ungeprüft ist (Auflage 472)
        $server = app()->bound(MailRouting::SERVER) ? (string) (app(MailRouting::SERVER)['mail.default'] ?? '') : '';
        self::$passThrough = true;
        try {
            Mail::mailer($server !== '' ? $server : null)->raw($text, function (Message $m) use ($to): void {
                $m->to($to)->subject('Demo EduKSX-Registry: neuer Besuch');
            });
        } catch (\Throwable $e) {
            // Ein Mailfehler sperrt den Einstieg nicht; der Fehler steht ohne Angaben im Log
            report(new \RuntimeException('Meldung des Demo-Besuchs nicht versendet: '.$e::class));

            return false;
        } finally {
            self::$passThrough = false;
        }

        return true;
    }
}
