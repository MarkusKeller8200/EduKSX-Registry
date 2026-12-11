<?php

namespace App\Transition\Parents\Access;

use App\Jobs\SendParentMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\RoundStatus;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Elternzugang ohne Konto (#224, Paket E1, Entscheid U55, Auflagen 730–750): ein Zugang je Kind und
 * erziehungsberechtigte Person. Zugang nur mit BEIDEM: Link aus der Mail (nur an eine bestätigte Adresse, E1a) und
 * Papiercode (Brief, E1b). Gespeichert werden nur Hashes und Zeitpunkte.
 *
 * - Ausstellen: «Zugang senden» erzeugt einen neuen Link (der bisherige gilt nicht mehr, E1c); gültig bis
 *   Gesprächstermin + 7 Tage, höchstens 30 Tage (F1). Der Code entsteht nur beim Druck des Briefs (`issueCode`);
 *   «Neuer Code» macht den alten Brief ungültig (Entscheid F5: nur Hash, kein Nachdruck desselben Codes).
 * - Anmelden (`verify`): gleiche Antwort und gleicher Aufwand für alle Fehlerfälle (Auflage 735); nach 10
 *   Fehlversuchen gesperrt, Entsperren nur durch die Verwaltung (O7).
 * - Widerruf (KLP eigene Klasse, Verwaltung), Vermerk «kein Elternzugang» (Auflage 739) und Sperre erhöhen
 *   `session_version`: laufende Sitzungen enden sofort.
 * - Löschen: mit dem Kind, bei «nicht eintretend» und beim Abschluss der Einschulung (Auflage 744).
 * - Protokoll (SecurityLog) nur mit IDs, nie Adresse, Link oder Code (Auflage 745).
 */
final class ParentAccessService
{
    public const SENT = 'sent';

    public static function enabled(): bool
    {
        return config('registry.parents.enabled') === true;
    }

    /** HMAC der Adresse (kleingeschrieben, ohne Leerzeichen am Rand) mit dem App-Schlüssel. */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', 'parent-email|'.mb_strtolower(trim($email)), (string) config('app.key'));
    }

    public static function validEmail(?string $email): bool
    {
        return $email !== null && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Adresse bestätigt und seither unverändert (E1a)? */
    public static function confirmed(ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return $access->email_confirmed_at !== null
            && $access->email_hash !== null
            && self::validEmail($guardian->email)
            && hash_equals($access->email_hash, self::emailHash((string) $guardian->email));
    }

    /** Kind und Einschulung erlauben einen Elternzugang (eintretend, Einschulung nicht abgeschlossen)? */
    public static function studentOpen(TransitionStudent $student): bool
    {
        return $student->not_entering_at === null && $student->round->status !== RoundStatus::Closed;
    }

    /** Darf sich jemand mit diesem Zugang anmelden bzw. angemeldet bleiben? */
    public static function usable(ParentAccess $access): bool
    {
        return self::enabled()
            && $access->revoked_at === null
            && $access->locked_at === null
            && $access->no_access_at === null
            && $access->link_token_hash !== null
            && $access->link_expires_at !== null && $access->link_expires_at->isFuture()
            && $access->code_hash !== null
            && self::confirmed($access, $access->guardian)
            && self::studentOpen($access->student);
    }

    /**
     * Stand eines Zugangs für die Seiten der KLP und der Verwaltung: nur Zustände und Daten, nie Hashes. Die Adresse
     * nur gekürzt.
     *
     * @return array{state: string, label: string, has_email: bool, masked_email: string|null, confirmed: bool, confirmation_pending: bool, link_active: bool, link_valid_until: string|null, has_code: bool, code_issued_on: string|null, locked: bool, no_access: bool, last_used_on: string|null}
     */
    public static function status(?ParentAccess $access, TransitionGuardian $guardian): array
    {
        $hasEmail = self::validEmail($guardian->email);
        $confirmed = $access !== null && self::confirmed($access, $guardian);
        $pending = $access !== null && ! $confirmed && $access->confirm_token_hash !== null
            && $access->confirm_expires_at !== null && $access->confirm_expires_at->isFuture();
        $linkActive = $access !== null && $access->link_token_hash !== null && $access->link_expires_at !== null && $access->link_expires_at->isFuture();
        $hasCode = $access?->code_hash !== null;
        $date = fn (?Carbon $at): ?string => $at?->copy()->setTimezone('Europe/Zurich')->toDateString();

        [$state, $label] = match (true) {
            $access?->no_access_at !== null => ['no_access', 'kein Elternzugang'],
            $access?->locked_at !== null => ['locked', 'gesperrt'],
            $access?->revoked_at !== null && ! $linkActive => ['revoked', 'widerrufen'],
            ! $hasEmail => ['no_email', 'keine E-Mail-Adresse'],
            ! $confirmed && $pending => ['pending', 'Bestätigung angefragt'],
            ! $confirmed => ['unconfirmed', 'nicht bestätigt'],
            $linkActive && $hasCode => ['ready', 'Zugang bereit'],
            $linkActive => ['link_sent', 'Link gesendet, Brief fehlt'],
            $hasCode => ['code_issued', 'Brief gedruckt, Link fehlt'],
            default => ['confirmed', 'bestätigt'],
        };

        return [
            'state' => $state,
            'label' => $label,
            'has_email' => $hasEmail,
            'masked_email' => $hasEmail ? self::maskedAddress(trim((string) $guardian->email)) : null,
            'confirmed' => $confirmed,
            'confirmation_pending' => $pending,
            'link_active' => $linkActive,
            'link_valid_until' => $linkActive ? $date($access?->link_expires_at) : null,
            'has_code' => $hasCode,
            'code_issued_on' => $date($access?->code_issued_at),
            'locked' => $access?->locked_at !== null,
            'no_access' => $access?->no_access_at !== null,
            'last_used_on' => $date($access?->last_used_at),
        ];
    }

    /** Zugang der Person (angelegt beim ersten Bedarf). */
    public function accessFor(TransitionGuardian $guardian): ParentAccess
    {
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('transition_guardian_id', $guardian->id)->first();
        if ($access !== null) {
            return $access;
        }
        $access = new ParentAccess;
        $access->forceFill([
            'transition_student_id' => $guardian->transition_student_id,
            'transition_guardian_id' => $guardian->id,
        ])->save();

        return $access;
    }

    /** Bestehender Zugang der Person, ohne anzulegen. */
    public static function find(TransitionGuardian $guardian): ?ParentAccess
    {
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('transition_guardian_id', $guardian->id)->first();

        return $access;
    }

    /**
     * Zugangslink an die bestätigte Adresse senden (E1b). Neuer Link, der bisherige gilt nicht mehr (E1c); der Code
     * bleibt. Ein Widerruf wird damit aufgehoben (der Code muss danach neu gedruckt werden).
     *
     * @throws ValidationException
     */
    public function sendLink(TransitionGuardian $guardian, ?Actor $actor = null): ParentAccess
    {
        return $this->mailLink($guardian, SendParentMail::ACCESS_LINK, [], '', 'parent_access.link_sent', $actor);
    }

    /**
     * Neuen Link erzeugen und mit einer Mail der Art $type senden (Zugangslink E1b, Einladung E3). Der bisherige Link gilt
     * nicht mehr; $fill ergänzt den Zugang (z. B. invited_at), $variant geht an die Mail (z. B. «Termin geändert»).
     *
     * @param  array<string, mixed>  $fill
     *
     * @throws ValidationException
     */
    public function mailLink(TransitionGuardian $guardian, string $type, array $fill, string $variant, string $event, ?Actor $actor = null): ParentAccess
    {
        $student = $guardian->student;
        $this->assertWritable($student);
        $access = $this->accessFor($guardian);
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        if (! self::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => 'Die E-Mail-Adresse ist noch nicht bestätigt. Bitte zuerst die Bestätigung anfordern.']);
        }
        if ($access->locked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Der Zugang ist gesperrt. Entsperren kann nur die Verwaltung der Sekundarschule.']);
        }
        self::throttleMail($access);

        ['token' => $token, 'hash' => $hash] = ParentAccessToken::generate(ParentAccessToken::LINK);
        $expires = self::linkExpiry($student);
        DB::transaction(function () use ($access, $student, $guardian, $token, $hash, $expires, $type, $fill, $variant): void {
            $access->forceFill([
                'link_token_hash' => $hash,
                'link_expires_at' => $expires,
                'link_sent_at' => now(),
                'revoked_at' => null,
            ] + $fill)->save();
            $dispatch = self::dispatchRecord($student, (string) $guardian->email, $type);
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, $type, $token, $variant)->afterCommit();
        });
        $this->log($event, $access, $actor);

        return $access;
    }

    /**
     * Neuen Papiercode erzeugen (Brief, E1b): nur der Hash wird gespeichert, der Code geht nur in das PDF zurück. Ein
     * bestehender Code gilt danach nicht mehr (Entscheid F5); laufende Sitzungen enden.
     *
     * @throws ValidationException
     */
    public function issueCode(TransitionGuardian $guardian, bool $replace, ?Actor $actor = null): string
    {
        $student = $guardian->student;
        $this->assertWritable($student);
        $access = $this->accessFor($guardian);
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        if (! self::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => 'Ohne bestätigte E-Mail-Adresse gibt es keinen Online-Zugang und keinen Code.']);
        }
        $existing = $access->code_hash !== null;
        if ($existing && ! $replace) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist bereits ein Brief mit Code gedruckt. Mit «Neuer Code» entsteht ein neuer Brief; der bisherige gilt dann nicht mehr.']);
        }
        $code = ParentCode::generate();
        $normalized = (string) ParentCode::normalize($code);
        $access->forceFill([
            'code_hash' => ParentCode::hash($access->id, $normalized),
            'code_issued_at' => now(),
            'session_version' => $access->session_version + ($existing ? 1 : 0),
        ])->save();
        $this->log($existing ? 'parent_access.code_replaced' : 'parent_access.code_issued', $access, $actor);

        return $code;
    }

    /**
     * Anmelden mit Link (Hash aus der Sitzung) und Code. Gleiche Antwort und gleicher Aufwand für unbekannten Link,
     * falschen Code, abgelaufenen, gesperrten oder widerrufenen Zugang (Auflage 735). Zählt Fehlversuche; nach der
     * Grenze gesperrt.
     */
    public function verify(?string $linkHash, string $normalizedCode): ?ParentAccess
    {
        /** @var ParentAccess|null $access */
        $access = $linkHash !== null
            ? ParentAccess::query()->where('link_token_hash', $linkHash)->with(['guardian', 'student.round'])->first()
            : null;
        $given = ParentCode::hash($access?->id ?? 'unbekannt', $normalizedCode);
        $expected = $access?->code_hash ?? str_repeat('0', 64);
        $matches = hash_equals($expected, $given);

        if ($access !== null && $matches && self::usable($access)) {
            $access->forceFill(['failed_attempts' => 0, 'last_used_at' => now()])->save();
            SecurityLog::record('login.succeeded', Organization::id(), ['parent_access_id' => $access->id, 'area' => 'parents'], null, self::actor($access));

            return $access;
        }

        if ($access === null) {
            SecurityLog::record('login.failed', Organization::id(), ['parent_access_id' => null, 'area' => 'parents']);

            return null;
        }
        if ($access->locked_at === null) {
            // atomar zählen: gleichzeitige Versuche überschreiten die Grenze nicht
            ParentAccess::query()->whereKey($access->id)->toBase()->increment('failed_attempts');
            $failures = (int) ParentAccess::query()->whereKey($access->id)->value('failed_attempts');
            if ($failures >= (int) config('registry.parents.lock_after_failures', 10)) {
                ParentAccess::query()->whereKey($access->id)->whereNull('locked_at')->toBase()->update([
                    'locked_at' => now(),
                    'session_version' => $access->session_version + 1,
                    'updated_at' => now(),
                ]);
                SecurityLog::record('parent_access.locked', Organization::id(), ['parent_access_id' => $access->id, 'student_id' => $access->transition_student_id], null, self::actor($access));
            }
        }
        SecurityLog::record('login.failed', Organization::id(), ['parent_access_id' => $access->id, 'area' => 'parents'], null, self::actor($access));

        return null;
    }

    /** Widerruf (KLP eigene Klasse, Verwaltung): Link, Bestätigungslink und Code gelten nicht mehr, Sitzungen enden. */
    public function revoke(ParentAccess $access, ?Actor $actor = null): void
    {
        $access->forceFill([
            'revoked_at' => now(),
            'link_token_hash' => null,
            'link_expires_at' => null,
            'confirm_token_hash' => null,
            'confirm_expires_at' => null,
            'code_hash' => null,
            'code_issued_at' => null,
            'session_version' => $access->session_version + 1,
        ])->save();
        $this->log('parent_access.revoked', $access, $actor);
    }

    /** Entsperren (nur Verwaltung, O7): Fehlversuche zurück auf 0. */
    public function unlock(ParentAccess $access, ?Actor $actor = null): void
    {
        $access->forceFill(['locked_at' => null, 'failed_attempts' => 0])->save();
        $this->log('parent_access.unlocked', $access, $actor);
    }

    /**
     * Vermerk «kein Elternzugang» je Person setzen bzw. entfernen, ohne Grund (Auflage 739). Setzen widerruft alles.
     *
     * @throws ValidationException
     */
    public function setNoAccess(TransitionGuardian $guardian, bool $on, ?Actor $actor = null): void
    {
        $this->assertWritable($guardian->student);
        if (! $on) {
            $access = self::find($guardian);
            if ($access === null || $access->no_access_at === null) {
                return;
            }
            $access->forceFill(['no_access_at' => null])->save();
            $this->log('parent_access.no_access_removed', $access, $actor);

            return;
        }
        $access = $this->accessFor($guardian);
        if ($access->no_access_at !== null) {
            return;
        }
        $access->forceFill([
            'no_access_at' => now(),
            'email_hash' => null,
            'email_confirmed_at' => null,
            'confirm_token_hash' => null,
            'confirm_expires_at' => null,
            'link_token_hash' => null,
            'link_expires_at' => null,
            'code_hash' => null,
            'code_issued_at' => null,
            'session_version' => $access->session_version + 1,
        ])->save();
        $this->log('parent_access.no_access_set', $access, $actor);
    }

    /** Zugang ganz löschen (z. B. Person entfernt); Sitzungen enden, weil der Zugang fehlt. */
    public function delete(ParentAccess $access, ?Actor $actor = null): void
    {
        $this->log('parent_access.deleted', $access, $actor);
        $access->delete();
    }

    /** Zugänge eines Kindes löschen («nicht eintretend», Auflage 744); Anzahl. */
    public static function forgetStudent(TransitionStudent $student): int
    {
        $count = 0;
        foreach (ParentAccess::query()->where('transition_student_id', $student->id)->get() as $access) {
            $access->delete();
            $count++;
        }

        return $count;
    }

    /** Zugänge einer Einschulung löschen (Abschluss, Auflage 744); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $count = 0;
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->select('id');
        foreach (ParentAccess::query()->whereIn('transition_student_id', $students)->get() as $access) {
            $access->delete();
            $count++;
        }

        return $count;
    }

    /**
     * Gültigkeit des Links: bis Gesprächstermin + 7 Tage, höchstens 30 Tage, mindestens 1 Tag (F1).
     */
    public static function linkExpiry(TransitionStudent $student): Carbon
    {
        $max = now()->addDays((int) config('registry.parents.link_max_days', 30));
        $appointment = $student->conversationAppointment?->scheduled_at;
        if ($appointment === null) {
            return $max;
        }
        $until = $appointment->copy()->addDays((int) config('registry.parents.link_days_after_appointment', 7));

        return Carbon::instance($until->min($max)->max(now()->addDay()));
    }

    /**
     * Mails je Zugang: höchstens 1 je Minute und 5 je Tag (Bestätigung und Zugang zusammen).
     *
     * @throws ValidationException
     */
    public static function throttleMail(ParentAccess $access): void
    {
        $minute = 'parent-mail:'.$access->id;
        $day = 'parent-mail-day:'.$access->id;
        if (RateLimiter::tooManyAttempts($minute, 1)) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person wurde eben eine Mail ausgelöst. Bitte warten Sie eine Minute.']);
        }
        if (RateLimiter::tooManyAttempts($day, (int) config('registry.parents.mails_per_day', 5))) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person wurden heute schon zu viele Mails ausgelöst. Bitte versuchen Sie es morgen wieder.']);
        }
        RateLimiter::hit($minute, 60);
        RateLimiter::hit($day, 86400);
    }

    /** Eintrag im Versandprotokoll: gekürzte Adresse, keine Verbindung zum Kind ausser der Einschulung (Auflage 740). */
    public static function dispatchRecord(TransitionStudent $student, string $email, string $type): EmailDispatch
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'transition_round_id' => $student->transition_round_id,
            'access_link_id' => null,
            'message_type' => $type,
            'recipient_email' => self::maskedAddress($email),
            'status' => 'queued',
        ])->save();

        return $dispatch;
    }

    /** «e…@eltern.example» (wie ParentDecisionMail::maskedAddress) */
    public static function maskedAddress(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '…';
        }

        return mb_substr($email, 0, 1).'…'.substr($email, $at);
    }

    /** Handelnde Person «Elternzugang» in Historie und Protokoll. */
    public static function actor(ParentAccess $access): Actor
    {
        return new Actor('parent_access', $access->id);
    }

    /** @throws ValidationException */
    private function assertWritable(TransitionStudent $student): void
    {
        if (! self::enabled()) {
            abort(404);
        }
        if (! self::studentOpen($student)) {
            throw ValidationException::withMessages(['parent_access' => 'Für dieses Kind ist kein Elternzugang mehr möglich.']);
        }
    }

    private function log(string $event, ParentAccess $access, ?Actor $actor): void
    {
        SecurityLog::record($event, Organization::id(), [
            'parent_access_id' => $access->id,
            'student_id' => $access->transition_student_id,
        ], null, $actor);
    }
}
