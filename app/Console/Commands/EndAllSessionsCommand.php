<?php

namespace App\Console\Commands;

use App\Access\PasswordLinks;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Models\RoleRequest;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Notfall (#408): alle Sitzungen dieser Instanz beenden (Verwaltung, Klassenlehrpersonen, Eltern), damit sich alle neu
 * anmelden, z. B. nach einer befristeten Umleitung über einen externen Schutzdienst (MarKusSX-Operation, N4). Ohne
 * `--ausfuehren` nur Vorschau. Offene Passwort-Links, Einmalcodes und Kalenderabos (#667) gelten danach nicht mehr. Ausgabe und Protokoll
 * nennen nur Anzahlen, keine Konten. Ablauf: DEPLOY.md «Alle Sitzungen beenden».
 */
class EndAllSessionsCommand extends Command
{
    protected $signature = 'registry:sitzungen-beenden
        {--ausfuehren : Sitzungen beenden (ohne: nur Vorschau)}
        {--grund= : Vorfall- oder Geschäftsnummer für das Protokoll, z. B. «Vorfall 2026-01» (keine Namen)}';

    protected $description = 'Notfall: alle Sitzungen beenden, alle melden sich neu an (Vorschau, dann ausführen)';

    public function handle(): int
    {
        if (config('session.driver') !== 'database') {
            $this->error('Geht nur mit Sitzungen in der Datenbank (SESSION_DRIVER=database). Es wurde nichts beendet.');

            return self::FAILURE;
        }

        if (! $this->option('ausfuehren')) {
            $total = $this->sessions()->count();
            $signedIn = $this->sessions()->whereNotNull('user_id')->count();
            $links = count(PasswordLinks::open());
            $this->line("{$total} Sitzungen, davon {$signedIn} mit Konto angemeldet (Klassenlehrpersonen und Eltern haben kein Konto).");
            $this->line("{$links} Konten mit offenem Link zum Setzen des Passworts.");
            $this->line((DB::table('calendar_subscriptions')->count() + DB::table('teacher_calendar_subscriptions')->count()).' Kalenderabos des Terminplans.');
            $this->line('Vorschau ohne Änderung. Ausführen mit --ausfuehren --grund="…".');

            return self::SUCCESS;
        }
        $reason = trim((string) $this->option('grund'));
        if (preg_match(RoleRequest::REFERENCE_PATTERN, $reason) !== 1 || preg_match(SubjectAccessController::REFERENCE_DIGIT, $reason) !== 1) {
            $this->error('Bitte --grund mit einer Vorfall- oder Geschäftsnummer angeben (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; mindestens eine Ziffer, höchstens 50 Zeichen, keine Namen). Es wurde nichts beendet.');

            return self::FAILURE;
        }

        // Alle Zeilen, auch ohne Konto: Klassenlehrpersonen, Eltern und Anmeldungen vor dem zweiten Faktor. Zuerst
        // beenden, dann protokollieren: Scheitert ein späterer Schritt, sind die Sitzungen trotzdem weg.
        $ended = $this->sessions()->delete();
        $links = 0;
        $failed = [];
        try {
            // Sitzungen und offene Einmalcodes ohne Konto (#440); der Code vom Brief bleibt, er öffnet allein nichts
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
            DB::table('guest_access_sessions')->whereNull('ended_at')->update(['ended_at' => $now, 'updated_at' => $now]);
            DB::table('guest_access_codes')->where('reusable', false)->whereNull('consumed_at')->update(['consumed_at' => $now, 'updated_at' => $now]);
            DB::table('guest_access_steps')->whereNull('consumed_at')->where('expires_at', '>', $now)->update(['expires_at' => $now, 'updated_at' => $now]);
        } catch (Throwable) {
            $failed[] = 'guest_access';
        }
        try {
            $links = PasswordLinks::revokeOpen();
        } catch (Throwable) {
            $failed[] = 'password_links';
        }
        $calendars = 0;
        try {
            // auch eine Wiederherstellung bringt so keine beendete Adresse zurück
            $calendars = DB::table('calendar_subscriptions')->delete();
            $calendars += DB::table('teacher_calendar_subscriptions')->delete();
        } catch (Throwable) {
            $failed[] = 'calendar_subscriptions';
        }
        // nochmals: Wer inzwischen mit einem offenen Code oder Link hereinkam, hat eine neue Sitzung
        $ended += $this->sessions()->delete();
        // Brach der Widerruf ab, ist die Zahl der Links unbekannt und fehlt im Nachweis
        SecurityLog::record('system.sessions_ended', null, ['count' => $ended]
            + (in_array('password_links', $failed, true) ? [] : ['password_links' => $links])
            + ($calendars > 0 ? ['calendar_subscriptions' => $calendars] : [])
            + ($failed === [] ? [] : ['failed' => $failed]), $reason);
        if ($failed !== []) {
            $this->error("{$ended} Sitzungen beendet, aber nicht alle Codes, Passwort-Links und Kalenderabos sind ungültig (".implode(', ', $failed).'). Befehl wiederholen.');

            return self::FAILURE;
        }
        $this->info("{$ended} Sitzungen beendet, {$links} offene Passwort-Links ungültig (Einladung neu senden), {$calendars} Kalenderabos beendet. Alle müssen sich neu anmelden.");

        return self::SUCCESS;
    }

    private function sessions(): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }
}
