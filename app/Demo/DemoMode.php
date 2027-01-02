<?php

namespace App\Demo;

use App\Models\User;
use App\Support\MailRouting;
use App\Testing\TestMode;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * Demo-Modus (#162, KONZEPT-ADMIN AD25, AD26): eigene Demo-Instanz für interessierte Schulen, im gleichen Image wie
 * Produktion, aber mit eigener Adresse, eigener Datenbank und eigenem Schlüssel. Baut auf dem Testmodus (AD23) auf:
 * Banner, Testpersonen, Schnellwechsel und Sicht der Klassenlehrperson. Seit #240 bekommt jeder Besuch eine eigene
 * Spielwiese (DemoSandbox) mit Zufallsdaten (DemoData) und arbeitet ohne Konto direkt als «Test Alle Rollen» dieser
 * Spielwiese; Einstieg ohne Angaben, ein Demo-Code ist optional. Mails verlassen den Server nicht (Demo-Postfach der
 * Spielwiese), Deepsign und Escola laufen nur mit den Fake-Treibern. Einzige echte Mail: das Formular «Ich habe
 * Interesse» an REGISTRY_DEMO_NOTIFY_TO.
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

    /** Konto, als das ein Besuch arbeitet: Testperson «Test Alle Rollen» der eigenen Spielwiese (#240). */
    public const VISITOR_EMAIL = 'test.alle@'.TestMode::PERSONA_DOMAIN;

    /** Mail an die Meldeadresse darf wirklich versendet werden (nur DemoMode::sendInterest). */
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
     * Statischer Link auf die getrennte Demo-Instanz (Startseite, auch in Produktion; Auflage 822): nur https, ohne
     * Parameter, Benutzerangaben oder Fragment, nicht der eigene Host und kein Host darunter (Auflage 821). Sonst null
     * (kein Knopf).
     */
    public static function externalLink(): ?string
    {
        $link = trim((string) config('registry.demo.link'));
        if ($link === '' || filter_var($link, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($link);
        $own = parse_url((string) config('app.url'), PHP_URL_HOST);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $own = strtolower((string) $own);
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || $host === $own || ($own !== '' && str_ends_with($host, '.'.$own))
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

    /** Mindestlänge des Demo-Codes (Auflage 472); ein gesetzter, kürzerer Code sperrt den Einstieg. */
    public const CODE_MIN_LENGTH = 12;

    /** Höchstlänge der Nachricht im Formular «Ich habe Interesse». */
    public const INTEREST_MESSAGE_MAX = 2000;

    /**
     * Konfiguration der Demo (beim Start, AppServiceProvider::register): Deepsign und Escola nur mit Fake-Treibern,
     * keine Ereignisse an connect, E-Mail-Versand fest über die Umgebung (Auflage 470: keine Verbindungen und keine
     * SMTP-Zugangsdaten in der Oberfläche; die Interesse-Mail lässt sich nicht umleiten) und eine erfundene Schule als
     * Vorgabe ohne Orts- oder Schulnamen und ohne Logo (in den Einstellungen änderbar, Entscheid 6).
     *
     * Spielwiese je Besuch (#240): Sitzungen und Cache dürfen nicht in der Datenbank liegen, weil die Datenbank je
     * Anfrage auf die Spielwiese wechselt; die Warteschlange läuft sofort (sync), damit Mails im Postfach der richtigen
     * Spielwiese landen.
     */
    public static function applyConfig(): void
    {
        config([
            'registry.signature.driver' => 'fake',
            'registry.escola.driver' => 'fake',
            // Demo bleibt, wie sie ist (Entscheid 6 im Inventar vom Dezember 2026): alle ruhenden Bereiche an
            'registry.features.class_assignment' => true,
            'registry.features.career' => true,
            'registry.features.escola_transfer' => true,
            // nie in der Demo: Niemand soll dort ein echtes Escola-Passwort eingeben (#896)
            'registry.features.escola_lists' => false,
            // die Demodaten kommen nicht über eine Lieferung, die Listen wären leer (#1031)
            'registry.features.delivery_lists' => false,
            'registry.features.delivery_lists_protected' => false,
            'registry.features.deepsign' => true,
            'registry.features.onsite_signature' => true,
            'outbox.target_url' => '',
            // Halt im Sicherheitsprotokoll (#415): in der Demo aus, dort gibt es nur erfundene Konten je Spielwiese
            'eduksx.access_admin.enabled' => false,
            'eduksx.access_state.enabled' => false,
            // Anmeldung mit EduKSX-Ident (#430): in der Demo gibt es keine eigenen Konten
            'eduksx.federation.routes' => false,
            'eduksx.federation.ident_provider' => null,
            'eduksx.federation.providers' => [],
            'eduksx.mail.environment' => true,
            'queue.default' => 'sync',
            // Adressen der erfundenen Sek-Lehrpersonen (DemoData), damit sich Zweitgespräche planen lassen (#702)
            'registry.teacher_email.allowed_domains' => [DemoData::SECONDARY_DOMAIN],
            'registry.school.name' => 'Sekundarschule Musterhausen',
            'registry.school.office' => 'Schulverwaltung',
            'registry.school.street' => 'Musterweg 1',
            'registry.school.locality' => '8888 Musterhausen',
            'registry.school.phone' => '',
            'registry.school.email' => '',
            'registry.school.website' => '',
            'registry.school.logo' => '',
        ]);
        if (! in_array(config('session.driver'), ['file', 'cookie', 'array'], true)) {
            config(['session.driver' => 'file']);
        }
        if (! in_array(config('cache.default'), ['file', 'array'], true)) {
            config(['cache.default' => 'file']);
        }
        // Drosseln bleiben auf dem Cache der Instanz, auch wenn eine Spielwiese den Standard-Cache auf ihren eigenen
        // umstellt (DemoSandbox::activate): Einstieg und Interesse-Formular gelten über alle Spielwiesen (827, 834)
        if (! is_string(config('cache.limiter')) || config('cache.limiter') === '') {
            config(['cache.limiter' => (string) config('cache.default')]);
        }
        // Auflage 821: Sitzungscookie nur für den eigenen Host (Präfix «__Host-»: nur https, ohne Domain, Pfad /)
        if (parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https') {
            $cookie = (string) config('session.cookie');
            config([
                'session.secure' => true,
                'session.domain' => null,
                'session.path' => '/',
                'session.cookie' => str_starts_with($cookie, '__Host-') ? $cookie : '__Host-'.$cookie,
            ]);
        }
    }

    /** Demo-Code verlangt? Nur wenn REGISTRY_DEMO_CODE gesetzt ist (#240: sonst Einstieg ohne Code). */
    public static function codeRequired(): bool
    {
        return trim((string) config('registry.demo.code')) !== '';
    }

    /** Demo-Code richtig (zeitkonstant); ein gesetzter, zu kurzer Code lässt niemanden ein (Auflage 472). */
    public static function codeMatches(string $code): bool
    {
        $expected = trim((string) config('registry.demo.code'));

        return mb_strlen($expected) >= self::CODE_MIN_LENGTH && hash_equals($expected, trim($code));
    }

    /** Konto des Besuchs: «Test Alle Rollen» der Spielwiese, nur im Demo-Modus. */
    public static function isVisitorAccount(User $user): bool
    {
        return self::enabled() && TestMode::isPersona($user) && Str::lower($user->email) === self::VISITOR_EMAIL;
    }

    /** Besuch ist in der Demo: Spielwiese dieser Anfrage aktiv. */
    public static function entered(Request $request): bool
    {
        return self::enabled() && DemoSandbox::current() !== null && DemoSandbox::fromSession($request) === DemoSandbox::current();
    }

    /** Aktueller Bestätigungscode des Besuchs (ersetzt die Authenticator-App in der Demo). */
    public static function confirmationCode(User $visitor): ?string
    {
        $secret = (string) $visitor->two_factor_secret;

        return $secret !== '' ? Totp::code($secret) : null;
    }

    /** Im Demo-Modus jede Mail ins Demo-Postfach der Spielwiese statt versenden; false = nicht senden. */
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

    /** Mailer, die nichts versenden, sondern die Mail ablegen (Server-Log bzw. Speicher): nie für Interesse-Mails. */
    public const NON_DELIVERING_TRANSPORTS = ['log', 'array'];

    /**
     * Verantwortliche:r Empfänger:in der Interesse-Mails, wie sie im Formular und auf der Hilfe der Demo steht (nur aus
     * der Server-Umgebung REGISTRY_DEMO_CONTACT, freier Text, z. B. Name und Adresse); leer = null.
     */
    public static function contact(): ?string
    {
        $contact = trim((string) preg_replace('/\s+/u', ' ', (string) config('registry.demo.contact')));

        return self::enabled() && $contact !== '' ? $contact : null;
    }

    /**
     * Empfänger des Formulars «Ich habe Interesse» (nur aus der Server-Umgebung); null = Formular aus. Verlangt auch den
     * genannten Kontakt (Auflage 832) und einen Server-Mailer, der wirklich versendet (Auflage 836: nicht «log» oder
     * «array», sonst lägen die Angaben im Log).
     */
    public static function interestRecipient(): ?string
    {
        $to = trim((string) config('registry.demo.notify_to'));
        if (! self::enabled() || $to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false || self::contact() === null) {
            return null;
        }

        return self::serverMailerDelivers() ? $to : null;
    }

    /** Server-Mailer (MAIL_*) versendet wirklich: weder er noch ein Mailer darin (failover, roundrobin) ist log/array. */
    private static function serverMailerDelivers(): bool
    {
        $name = self::serverMailer();
        $pending = [$name !== '' ? $name : (string) config('mail.default')];
        $seen = [];
        while ($pending !== []) {
            $mailer = (string) array_shift($pending);
            if ($mailer === '' || isset($seen[$mailer])) {
                continue;
            }
            $seen[$mailer] = true;
            $config = config('mail.mailers.'.$mailer);
            $transport = is_array($config) ? (string) ($config['transport'] ?? '') : $mailer;
            if (in_array($transport, self::NON_DELIVERING_TRANSPORTS, true) || in_array($mailer, self::NON_DELIVERING_TRANSPORTS, true)) {
                return false;
            }
            if (is_array($config) && is_array($config['mailers'] ?? null)) {
                array_push($pending, ...array_map(strval(...), $config['mailers']));
            }
        }

        return true;
    }

    private static function serverMailer(): string
    {
        return app()->bound(MailRouting::SERVER) ? (string) (app(MailRouting::SERVER)['mail.default'] ?? '') : '';
    }

    /**
     * Formular «Ich habe Interesse» (#240, Auflagen 832–835): genau eine Mail an REGISTRY_DEMO_NOTIFY_TO, immer über
     * den Mailer der Server-Einstellung (MAIL_*), nie über eine Verbindung aus der Oberfläche; ohne Antwortadresse, weil
     * die Angaben ungeprüft sind. Die Angaben werden sonst nirgends gespeichert (nicht in Datenbank, Protokoll, Sitzung
     * oder Demo-Postfach).
     *
     * @param  array{school: string, name: string, role: string, email: string, phone: string, message: string}  $data
     */
    public static function sendInterest(array $data): bool
    {
        $to = self::interestRecipient();
        if ($to === null) {
            return false;
        }
        $line = fn (string $value): string => trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
        $message = trim(str_replace("\r\n", "\n", $data['message']));
        $text = "Interesse an EduKSX-Registry aus der Demo – Angaben ungeprüft\n\n"
            ."Hinweis an den Empfänger: Angaben und Links ungeprüft – Links nicht anklicken.\n\n"
            .'Schule: '.$line($data['school'])."\n"
            .'Name: '.$line($data['name'])."\n"
            .'Funktion: '.$line($data['role'])."\n"
            .'E-Mail: '.$line($data['email'])."\n"
            .'Telefon: '.($line($data['phone']) !== '' ? $line($data['phone']) : '–')."\n"
            ."Nachricht:\n".($message !== '' ? $message : '–')."\n\n"
            .'Zeit: '.Carbon::now()->timezone('Europe/Zurich')->format('d.m.Y H:i')."\n\n"
            ."Antwort nur an eine Adresse, die Sie selbst geprüft haben.\n"
            ."Zweck: Kontaktaufnahme zu EduKSX-Registry. Keine Werbung, keine Weitergabe. Beim Empfänger höchstens 12 Monate\n"
            ."aufbewahren, auf Wunsch sofort löschen.\n";
        $server = self::serverMailer();
        self::$passThrough = true;
        try {
            Mail::mailer($server !== '' ? $server : null)->raw($text, function (Message $m) use ($to): void {
                $m->to($to)->subject('Demo EduKSX-Registry: Interesse (Angaben ungeprüft)');
            });
        } catch (\Throwable $e) {
            // Fehler ohne Angaben ins Log
            report(new \RuntimeException('Interesse aus der Demo nicht versendet: '.$e::class));

            return false;
        } finally {
            self::$passThrough = false;
        }

        return true;
    }
}
