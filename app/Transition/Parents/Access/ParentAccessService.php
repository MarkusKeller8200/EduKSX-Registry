<?php

namespace App\Transition\Parents\Access;

use App\Jobs\SendParentMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\HashKey;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Access\GuestAccesses;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\RoundLock;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestSession;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Elternzugang ohne Konto (#224, Paket E1, Entscheid U55, Auflagen 730–750): ein Zugang je Kind und
 * erziehungsberechtigte Person. Anmeldung in zwei Schritten: Link aus der Mail (nur an eine bestätigte Adresse, E1a)
 * mit Zugangscode (Brief, E1b), danach je Sitzung ein Einmalcode per Mail (#322, EduKSX-Architektur RO21 b, Core E103).
 * Link, Codes, Fehlversuche, Sperre und Sitzung führt eduksx/core ({@see GuestAccesses}, #440); hier stehen nur Zustände und Zeitpunkte.
 *
 * - Ausstellen: «Zugang senden» erzeugt einen neuen Link (der bisherige gilt nicht mehr, E1c); gültig bis
 *   Gesprächstermin + 7 Tage, höchstens 90 Tage (F1). Der Code entsteht nur beim Druck des Briefs (`issueCode`);
 *   «Neuer Code» macht den alten Brief ungültig (Entscheid F5: nur Hash, kein Nachdruck desselben Codes).
 * - Anmelden (`verify`): gleiche Antwort und gleicher Aufwand für alle Fehlerfälle (Auflage 735, beim unbekannten Link
 *   derselbe Weg im Core, Auflage 754); nach 10 Fehlversuchen gesperrt, Entsperren nur durch die Verwaltung (O7).
 * - Der Brief gilt höchstens so lange wie der Zugang im Core (90 Tage, E44); danach braucht es einen neuen.
 * - Widerruf und sein Aufheben (KLP eigene Klasse, Verwaltung), Vermerk «kein Elternzugang» (Auflage 739), neuer Code und Sperre erhöhen
 *   `session_version` atomar in der Datenbank (`session_version + 1`, mit Eintrag in der Historie): laufende Sitzungen
 *   enden sofort.
 * - Löschen: mit dem Kind, bei «nicht eintretend» und beim Abschluss der Einschulung (Auflage 744).
 * - Protokoll (SecurityLog) nur mit IDs, nie Adresse, Link oder Code (Auflage 745).
 */
final class ParentAccessService
{
    public const SENT = 'sent';

    /** Nach einem Widerruf geht nichts mehr an die Person, bis er bewusst aufgehoben ist (#694) */
    public const REVOKED = 'Der Zugang dieser Person ist widerrufen. Bitte zuerst den Widerruf aufheben.';

    /** Platzhalter (nie vergeben) für den Weg durch den Core ohne gültigen Zugang */
    private const NO_TOKEN = GuestAccess::TOKEN_PREFIX.'-';

    /** Felder ohne Code vom Brief */
    private const NO_LETTER = ['code_issued_at' => null, 'code_issued_by_office_at' => null, 'code_expires_at' => null];

    /** So lange gilt ein neuer Brief mindestens, wenn der Link so lange gebraucht wird */
    private const LETTER_MIN_DAYS = 30;

    public static function enabled(): bool
    {
        return config('registry.parents.enabled') === true;
    }

    /** HMAC der Adresse (kleingeschrieben, ohne Leerzeichen am Rand) mit dem App-Schlüssel. */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', 'parent-email|'.mb_strtolower(trim($email)), HashKey::get());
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

    /** Kind und Einschulung erlauben einen Elternzugang (eintretend, Übertritt offen)? Nach dem Wiederöffnen keiner mehr (UT8, #510). */
    public static function studentOpen(TransitionStudent $student): bool
    {
        return $student->not_entering_at === null && $student->round->isAccessible() && ! $student->round->isReopened();
    }

    /** Darf sich jemand mit diesem Zugang anmelden bzw. angemeldet bleiben? */
    public static function usable(ParentAccess $access): bool
    {
        return self::enabled()
            && $access->revoked_at === null
            && $access->locked_at === null
            && $access->no_access_at === null
            // weder erziehungs- noch informationsberechtigt (#877): gilt auch in laufenden Sitzungen
            && $access->guardian->authority !== GuardianAuthority::None
            && $access->link_token_hash !== null
            && $access->link_expires_at !== null && $access->link_expires_at->isFuture()
            && ($access->hasCode() || LoginWithoutLetter::holds($access, $access->guardian))
            && self::confirmed($access, $access->guardian)
            && self::studentOpen($access->student);
    }

    /**
     * Sicht der Eltern im Testmodus (#804, Auflage 2174): wie {@see usable()}, aber ohne Link, Code und Bestätigung der Adresse. Alles, was
     * den Zugang ausschliesst, gilt weiter. Nur über {@see TestMode::parentView()}.
     */
    public static function viewable(?ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return self::enabled()
            && $access?->revoked_at === null
            && $access?->locked_at === null
            && $access?->no_access_at === null
            && ! $guardian->blocked()
            && self::validEmail($guardian->email)
            && self::studentOpen($guardian->student);
    }

    /**
     * Stand eines Zugangs für die Seiten der KLP und der Verwaltung: nur Zustände und Daten, nie Hashes. Die Adresse
     * nur gekürzt.
     *
     * @return array{state: string, label: string, has_email: bool, masked_email: string|null, confirmed: bool, confirmation_pending: bool, link_active: bool, link_valid_until: string|null, has_code: bool, without_letter: bool, code_issued_on: string|null, code_by_office: bool, locked: bool, no_access: bool, no_delivery: bool, last_used_on: string|null}
     */
    public static function status(?ParentAccess $access, TransitionGuardian $guardian): array
    {
        // Vermerk «keine Zustellung» (#327, Auflage 1236) wie ohne Adresse: kein Versand angeboten
        $hasEmail = self::validEmail($guardian->email) && ! $guardian->blocked();
        $confirmed = $access !== null && self::confirmed($access, $guardian);
        $pending = $access !== null && ! $confirmed && $access->confirm_token_hash !== null
            && $access->confirm_expires_at !== null && $access->confirm_expires_at->isFuture();
        $linkActive = $access !== null && $access->link_token_hash !== null && $access->link_expires_at !== null && $access->link_expires_at->isFuture();
        $hasCode = $access?->hasCode() === true;
        $withoutLetter = $access !== null && LoginWithoutLetter::applies($access);
        $date = fn (?Carbon $at): ?string => $at?->copy()->setTimezone('Europe/Zurich')->toDateString();

        [$state, $label] = match (true) {
            $access?->no_access_at !== null => ['no_access', 'kein Elternzugang'],
            $guardian->authority === GuardianAuthority::None => ['no_access', 'nicht berechtigt'],
            $access?->locked_at !== null => ['locked', 'gesperrt'],
            $access?->revoked_at !== null && ! $linkActive => ['revoked', 'widerrufen'],
            ! $hasEmail => ['no_email', 'keine E-Mail-Adresse'],
            ! $confirmed && $pending => ['pending', 'Bestätigung angefragt'],
            ! $confirmed => ['unconfirmed', 'nicht bestätigt'],
            // Schalter aus oder inzwischen dieselbe Adresse wie die andere Person (#745)
            $withoutLetter && LoginWithoutLetter::blocked($access, $guardian) => ['blocked', 'Anmeldung ohne Brief nicht möglich'],
            $withoutLetter => $linkActive ? ['ready', 'Zugang bereit, ohne Brief'] : ['link_missing', 'ohne Brief, Link fehlt'],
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
            'link_valid_until' => $linkActive ? $date($access->link_expires_at) : null,
            'has_code' => $hasCode,
            'without_letter' => $withoutLetter,
            'code_issued_on' => $hasCode ? $date($access->code_issued_at) : null,
            // Verwaltung hat den geltenden Brief gedruckt (#916): ein früherer der Klassenlehrperson gilt nicht mehr
            'code_by_office' => $hasCode && $access->code_issued_by_office_at !== null,
            'locked' => $access?->locked_at !== null,
            'no_access' => $access?->no_access_at !== null,
            'no_delivery' => $guardian->no_delivery_at !== null,
            'last_used_on' => $date($access?->last_used_at),
        ];
    }

    /**
     * Zugang der Person (angelegt beim ersten Bedarf). Legen zwei Anfragen gleichzeitig an, gewinnt die erste (UNIQUE je
     * Person); die zweite liest den Zugang neu, statt mit einem Fehler abzubrechen. Das Anlegen läuft in einer eigenen
     * (verschachtelt: Savepoint) Transaktion, damit die Verletzung in PostgreSQL eine äussere Transaktion nicht abbricht.
     */
    public function accessFor(TransitionGuardian $guardian, ?ParentAccess $known = null): ParentAccess
    {
        $access = $known ?? self::find($guardian);
        if ($access !== null) {
            return $access;
        }
        try {
            return DB::transaction(function () use ($guardian): ParentAccess {
                $access = new ParentAccess;
                $access->forceFill([
                    'transition_student_id' => $guardian->transition_student_id,
                    'transition_guardian_id' => $guardian->id,
                ])->save();

                return $access;
            });
        } catch (UniqueConstraintViolationException) {
            /** @var ParentAccess $access */
            $access = ParentAccess::query()->where('transition_guardian_id', $guardian->id)->firstOrFail();

            return $access;
        }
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
     * bleibt. Nach einem Widerruf erst wieder möglich, wenn er aufgehoben ist ({@see restore()}, #694).
     *
     * @throws ValidationException
     */
    public function sendLink(TransitionGuardian $guardian, ?Actor $actor = null): ParentAccess
    {
        return $this->mailLink($guardian, SendParentMail::ACCESS_LINK, [], '', 'parent_access.link_sent', $actor);
    }

    /**
     * Neuen Link erzeugen und mit einer Mail der Art $type senden (Zugangslink E1b, Einladung E3). Der bisherige Link gilt
     * nicht mehr; $fill ergänzt den Zugang (z. B. invited_at), $variant geht an die Mail (z. B. «Termin geändert»); $expires
     * ersetzt die übliche Gültigkeit (#739).
     *
     * @param  array<string, mixed>  $fill
     *
     * @throws ValidationException
     */
    public function mailLink(TransitionGuardian $guardian, string $type, array $fill, string $variant, string $event, ?Actor $actor = null, ?ParentAccess $known = null, ?Carbon $expires = null): ParentAccess
    {
        $student = $guardian->student;
        $this->assertWritable($student);
        // Vermerk «keine Zustellung» (#327, Auflagen 1236, 1244): weder Link noch Brief mit Code
        if ($guardian->blocked()) {
            throw ValidationException::withMessages(['parent_access' => $guardian->blockedReason()]);
        }
        $access = $this->accessFor($guardian, $known);
        self::assertMailable($access, $guardian);
        self::throttleMail($access);

        $expires ??= self::linkExpiry($student, $guardian);
        DB::transaction(function () use ($access, $student, $guardian, $expires, $type, $fill, $variant, $actor): void {
            RoundLock::assertAccessible($student->transition_round_id, 'parent_access');
            // nach der Sperre neu gelesen: zwei gleichzeitige Aufträge beginnen nicht zwei Zugänge
            LoginWithoutLetter::lock($access);
            $guardian->refresh();
            self::assertMailable($access, $guardian);
            $token = self::renewLink($access, $expires, $actor);
            $access->forceFill($fill)->save();
            $dispatch = self::dispatchRecord($student, (string) $guardian->email, $type);
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, $type, $token, $variant)->afterCommit();
        });
        $this->log($event, $access, $actor);

        return $access;
    }

    /**
     * Neuen Papiercode erzeugen (Brief, E1b): nur der Hash wird gespeichert, der Code geht nur in das PDF zurück. Ein
     * bestehender Code gilt danach nicht mehr (Entscheid F5); laufende Sitzungen enden. Der Aufrufer schliesst Code und
     * PDF in eine Transaktion ein: scheitert das PDF, bleibt der bisherige Code gültig. $byOffice: gedruckt durch die Verwaltung (#916).
     *
     * @throws ValidationException
     */
    public function issueCode(TransitionGuardian $guardian, bool $replace, ?Actor $actor = null, ?ParentAccess $known = null, bool $byOffice = false): string
    {
        $student = $guardian->student;
        $this->assertWritable($student);
        // Vermerk «keine Zustellung» (#327, Auflagen 1236, 1244): weder Link noch Brief mit Code
        if ($guardian->blocked()) {
            throw ValidationException::withMessages(['parent_access' => $guardian->blockedReason()]);
        }
        $access = $this->accessFor($guardian, $known);
        self::assertCodeAllowed($access, $guardian);
        LoginWithoutLetter::assertLetter($access->login_mode);
        $existing = $access->hasCode();
        if ($existing && ! $replace) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist bereits ein Brief mit Code gedruckt. Mit «Neuer Code» entsteht ein neuer Brief; der bisherige gilt dann nicht mehr.']);
        }
        $need = self::linkExpiry($student, $guardian)->min(now()->addDays(self::LETTER_MIN_DAYS));
        $code = DB::transaction(function () use ($access, $guardian, $need, $existing, $byOffice, $actor): string {
            RoundLock::assertAccessible($guardian->student->transition_round_id, 'parent_access');
            // eben erst auf «ohne Brief» gestellt (#745)?
            LoginWithoutLetter::lock($access);
            $guardian->refresh();
            self::assertCodeAllowed($access, $guardian);
            LoginWithoutLetter::assertLetter($access->login_mode);
            // endet der Zugang im Core bald, nützte der neue Brief kaum: neuer Zugang, der Link geht dann ebenfalls neu hinaus
            $until = GuestAccesses::expires($access->guest_access_id);
            if ($until === null || $until->lessThan($need)) {
                self::newGuest($access, $actor);
                $until = GuestAccesses::expires($access->guest_access_id);
            }
            $code = GuestAccess::accessCode(Organization::id(), (string) $access->guest_access_id, GuestAccess::LETTER, $actor)
                ?? throw new LogicException('Der Zugang im Core ist nicht nutzbar.');
            $access->forceFill([
                'code_issued_at' => now(),
                'code_issued_by_office_at' => $byOffice ? now() : null,
                'code_expires_at' => $until,
                'failed_attempts' => 0,
            ])->save();
            if ($existing) {
                self::endSessions($access);
            }

            return ParentCode::format($code);
        });
        $this->log($existing ? 'parent_access.code_replaced' : 'parent_access.code_issued', $access, $actor);

        return $code;
    }

    /** Link senden erlaubt? Vor der Sperre für eine rasche Antwort und danach nochmals: Ein gleichzeitiger Widerruf gewinnt. */
    private static function assertMailable(ParentAccess $access, TransitionGuardian $guardian): void
    {
        self::assertIssuable($access, $guardian, 'Die E-Mail-Adresse ist noch nicht bestätigt. Bitte zuerst die Bestätigung anfordern.');
        // auch eine Sperre, die erst der Core kennt: sonst begänne ohne Brief ein neuer, ungesperrter Zugang
        if ($access->locked_at !== null || GuestAccesses::locked($access->guest_access_id)) {
            throw ValidationException::withMessages(['parent_access' => 'Der Zugang ist gesperrt. Entsperren kann nur die Verwaltung der Sekundarschule.']);
        }
        if (LoginWithoutLetter::blocked($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => LoginWithoutLetter::BLOCKED]);
        }
    }

    /** Brief mit Code erlaubt? Zweimal geprüft wie beim Link. */
    private static function assertCodeAllowed(ParentAccess $access, TransitionGuardian $guardian): void
    {
        self::assertIssuable($access, $guardian, 'Ohne bestätigte E-Mail-Adresse gibt es keinen Online-Zugang und keinen Code.');
    }

    private static function assertIssuable(ParentAccess $access, TransitionGuardian $guardian, string $unconfirmed): void
    {
        if ($guardian->blocked()) {
            throw ValidationException::withMessages(['parent_access' => $guardian->blockedReason()]);
        }
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        if ($access->revoked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => self::REVOKED]);
        }
        if (! self::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => $unconfirmed]);
        }
    }

    /**
     * Schritt 1 der Anmeldung (#322, RO21 b): Link und Zugangscode vom Brief prüfen; stimmt beides, geht ein Einmalcode an die bestätigte
     * Adresse. Was nur die Registry weiss (Adresse, Vermerke, Widerruf), ist vorher geprüft ({@see usable()}). null bei jedem Fehler, ohne
     * Unterschied (Auflage 735). Ein Erfolg beginnt KEINE Sitzung.
     *
     * @return array{access: ParentAccess, challenge: string|null}|null `challenge` gehört nur in die Serversitzung; null = eben erst
     *                                                                  gesendet, der Code aus der letzten E-Mail gilt noch ($current)
     *
     * @throws ValidationException bei zu vielen Einmalcodes (je Zugang 1 je Minute, 10 je Tag)
     */
    public function verify(#[\SensitiveParameter] ?string $token, #[\SensitiveParameter] string $code, #[\SensitiveParameter] ?string $current = null): ?array
    {
        $access = self::byToken($token);
        $open = self::loginOpen($access) && ! LoginWithoutLetter::applies($access);
        $before = $open ? GuestAccesses::failures($access->guest_access_id) : 0;
        // auch ohne Zugang derselbe Weg im Core (gleicher Aufwand, Auflage 754)
        $step = GuestAccess::verifyAccessCode($open ? (string) $token : self::NO_TOKEN, $code, GuestAccess::MAIL);
        if ($open && $step !== null) {
            $this->queueOneTimeCode($access, $step['code_id']);

            return ['access' => $access, 'challenge' => $step['challenge']];
        }
        // kein Fehlversuch gezählt: Der Zugangscode stimmt, die Drossel des Core lässt nur keinen neuen Einmalcode zu
        if ($open && GuestAccess::typo($code) === false && ! GuestAccesses::locked($access->guest_access_id) && GuestAccesses::failures($access->guest_access_id) === $before && GuestAccesses::expires($access->guest_access_id) !== null) {
            if ($current !== null && GuestAccesses::awaits($access->guest_access_id, $current)) {
                return ['access' => $access, 'challenge' => null];
            }
            throw ValidationException::withMessages(['wait' => GuestAccesses::dailyLimitReached($access->guest_access_id)
                ? 'Heute wurden schon zu viele Codes gesendet. Bitte versuchen Sie es morgen wieder oder wenden Sie sich an die Klassenlehrperson.'
                : 'Wir haben Ihnen eben einen Code per E-Mail gesendet. Bitte sehen Sie in Ihrem Postfach nach oder versuchen Sie es in einer Minute nochmals.']);
        }
        $this->recordFailure($access, 1);

        return null;
    }

    /**
     * Ohne Brief (#745): Einmalcode auf Anforderung. Gibt die Bestätigung für die Serversitzung zurück oder null, wenn kein neuer Code
     * hinausgeht (kein solcher Zugang, nicht ohne Brief, Drossel); die Seite antwortet in jedem Fall gleich.
     */
    public function requestOneTimeCode(#[\SensitiveParameter] ?string $token): ?string
    {
        $access = self::byToken($token);
        $open = self::loginOpen($access) && LoginWithoutLetter::applies($access);
        $issued = GuestAccess::requestCode($open ? (string) $token : self::NO_TOKEN, GuestAccess::MAIL);
        if (! $open) {
            return null;
        }
        if ($issued === null) {
            SecurityLog::record('parent_access.one_time_code_throttled', Organization::id(), ['parent_access_id' => $access->id], null, self::actor($access));

            return null;
        }
        $this->queueOneTimeCode($access, $issued['code_id']);

        return $issued['challenge'];
    }

    /**
     * Schritt 2 (#322, E103 a/c): Einmalcode mit der Bestätigung aus der Serversitzung einlösen. Der Core verbraucht ihn einmal und zählt
     * Fehlversuche beider Schritte auf dieselbe Sperre; die Registry prüft ihren Teil vorher und nachher. Eine Antwort für alle Fehlerfälle.
     *
     * @return array{access: ParentAccess, session: GuestSession}|null
     */
    public function redeemOneTimeCode(#[\SensitiveParameter] ?string $token, #[\SensitiveParameter] ?string $challenge, #[\SensitiveParameter] string $code): ?array
    {
        $access = self::byToken($token);
        $open = self::loginOpen($access);
        $session = GuestAccess::redeem($open ? (string) $token : self::NO_TOKEN, $code, $challenge);
        if ($open && $session !== null) {
            GuestAccesses::mirror($access);
            if ($session->accessId === $access->guest_access_id && self::loginOpen($access->load(['guardian', 'student.round']))) {
                SecurityLog::record('login.succeeded', Organization::id(), ['parent_access_id' => $access->id, 'area' => 'parents']
                    + (LoginWithoutLetter::applies($access) ? ['method' => 'mail_only'] : ['second_factor' => 'mail']), null, self::actor($access));

                return ['access' => $access, 'session' => $session];
            }
            GuestAccess::end($session->id);
        }
        $this->recordFailure($access, 2);

        return null;
    }

    /** Eintrag zum Link; immer eine Abfrage, auch ohne Link (Auflage 754). */
    private static function byToken(#[\SensitiveParameter] ?string $token): ?ParentAccess
    {
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('link_token_hash', GuestAccesses::hash($token ?? self::NO_TOKEN))->whereNotNull('guest_access_id')
            ->with(['guardian', 'student.round'])->first();

        return $access;
    }

    /**
     * Darf sich jemand mit diesem Zugang jetzt anmelden? «keine Zustellung» (#327) wirkt wie eine unbestätigte Adresse (Auflage 1283).
     *
     * @phpstan-assert-if-true ParentAccess $access
     */
    private static function loginOpen(?ParentAccess $access): bool
    {
        return $access !== null && ! $access->guardian->blocked() && self::usable($access);
    }

    private function queueOneTimeCode(ParentAccess $access, string $codeId): void
    {
        $dispatch = self::dispatchRecord($access->student, (string) $access->guardian->email, SendParentMail::ONE_TIME_CODE);
        // nur die Referenz geht in den Auftrag; der Code entsteht beim Senden (Auflage 4)
        SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::ONE_TIME_CODE, $codeId)->afterCommit();
        SecurityLog::record('parent_access.one_time_code_issued', Organization::id(), ['parent_access_id' => $access->id, 'channel' => 'mail'], null, self::actor($access));
    }

    /** Fehlversuch festhalten; gezählt und gesperrt hat der Core, die Registry übernimmt den Stand. */
    private function recordFailure(?ParentAccess $access, int $step): void
    {
        if ($access !== null && GuestAccesses::mirror($access)) {
            self::endSessions($access);
            SecurityLog::record('parent_access.locked', Organization::id(), ['parent_access_id' => $access->id, 'student_id' => $access->transition_student_id], null, self::actor($access));
        }
        SecurityLog::record('login.failed', Organization::id(), ['parent_access_id' => $access?->id, 'area' => 'parents', 'step' => $step], null, $access === null ? null : self::actor($access));
    }

    /**
     * Neuer Link für diesen Zugang, in der Transaktion des Aufrufers. Gilt ein Brief, tauscht der Core nur den Link; sonst beginnt ein neuer
     * Zugang mit voller Laufzeit und der bisherige endet. Der Link gilt nie länger als der Zugang im Core.
     *
     * @return string der einzige Klartext des Links
     */
    private static function renewLink(ParentAccess $access, Carbon $expires, ?Actor $actor): string
    {
        $until = GuestAccesses::expires($access->guest_access_id);
        $token = $access->hasCode() && $until !== null ? GuestAccess::replaceLink(Organization::id(), (string) $access->guest_access_id, GuestAccess::MAIL, $actor) : null;
        if ($token === null) {
            $token = self::newGuest($access, $actor);
            $until = null;
        }
        $access->forceFill([
            'link_token_hash' => GuestAccesses::hash($token),
            'link_expires_at' => $until !== null ? $expires->min($until) : $expires,
            'link_sent_at' => now(),
            'failed_attempts' => 0,
        ]);

        return $token;
    }

    /** Neuer Zugang im Core, der bisherige endet; ein früherer Brief und Link gelten damit nicht mehr. */
    private static function newGuest(ParentAccess $access, ?Actor $actor): string
    {
        GuestAccesses::revoke($access->guest_access_id, $actor);
        ['id' => $id, 'token' => $token] = GuestAccesses::issueParent($access, $actor);
        $access->forceFill(['guest_access_id' => $id, 'link_token_hash' => null, 'link_expires_at' => null] + self::NO_LETTER);

        return $token;
    }

    /**
     * Zugang im Core beenden (Widerruf, «kein Elternzugang», Wechsel mit/ohne Brief): Link, Brief, offene Codes und Sitzungen gelten nicht
     * mehr. Gibt die Felder dazu zurück.
     *
     * @return array<string, mixed>
     */
    public static function closed(ParentAccess $access, ?Actor $actor = null): array
    {
        GuestAccesses::revoke($access->guest_access_id, $actor);

        return ['guest_access_id' => null, 'link_token_hash' => null, 'link_expires_at' => null] + self::NO_LETTER;
    }

    /**
     * Nur den Link beenden, z. B. bei neuer Adresse; ein Brief gilt weiter.
     *
     * @return array<string, mixed>
     */
    public static function withoutLink(ParentAccess $access, ?Actor $actor = null): array
    {
        if (! $access->hasCode() || GuestAccess::replaceLink(Organization::id(), (string) $access->guest_access_id, GuestAccess::MAIL, $actor) === null) {
            return self::closed($access, $actor);
        }

        return ['link_token_hash' => null, 'link_expires_at' => null];
    }

    /** Widerruf (KLP eigene Klasse, Verwaltung): Link, Bestätigungslink und Code gelten nicht mehr, Sitzungen enden. */
    public function revoke(ParentAccess $access, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($access, $actor): void {
            LoginWithoutLetter::lock($access);
            $access->forceFill([
                'revoked_at' => now(),
                'confirm_token_hash' => null,
                'confirm_expires_at' => null,
            ] + self::closed($access, $actor) + LoginWithoutLetter::reset($access))->save();
            self::endSessions($access);
        });
        $this->log('parent_access.revoked', $access, $actor);
    }

    /**
     * Widerruf aufheben (#694; KLP eigene Klasse, Verwaltung). Gibt noch keinen Zugang: Link und Code entstehen neu, eine
     * geänderte Adresse ist zuerst zu bestätigen. Der Vermerk «kein Elternzugang» bleibt davon unberührt.
     *
     * @throws ValidationException
     */
    public function restore(ParentAccess $access, ?Actor $actor = null): void
    {
        $this->assertWritable($access->student);
        if ($access->revoked_at === null) {
            return;
        }
        DB::transaction(function () use ($access): void {
            RoundLock::assertAccessible($access->student->transition_round_id, 'parent_access');
            $access->forceFill(['revoked_at' => null])->save();
        });
        $this->log('parent_access.restored', $access, $actor);
    }

    /** Entsperren (nur Verwaltung, O7): Fehlversuche zurück auf 0. */
    public function unlock(ParentAccess $access, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($access, $actor): void {
            LoginWithoutLetter::lock($access);   // zuerst die Zeile der Registry, wie überall: sonst droht in PostgreSQL eine Verklemmung
            GuestAccesses::unlock($access->guest_access_id, $actor);
            $access->forceFill(['locked_at' => null, 'failed_attempts' => 0])->save();
        });
        $this->log('parent_access.unlocked', $access, $actor);
    }

    /**
     * Vermerk «kein Elternzugang» je Person setzen bzw. entfernen, ohne Grund (Auflage 739). Setzen widerruft alles.
     *
     * @throws ValidationException
     */
    public function setNoAccess(TransitionGuardian $guardian, bool $on, ?Actor $actor = null): void
    {
        // Setzen geht auch während der Sperre nach dem Zurückspielen einer Sicherung: den seither gesetzten Vermerk nachtragen (Auflage 1536)
        $student = $guardian->student;
        if (! ($on && self::enabled() && $student->round->isHeld() && $student->not_entering_at === null)) {
            $this->assertWritable($student);
        }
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
        DB::transaction(function () use ($access, $actor): void {
            LoginWithoutLetter::lock($access);
            AppointmentSight::lockForProtection($access->transition_student_id);
            $access->forceFill([
                'no_access_at' => now(),
                'email_hash' => null,
                'email_confirmed_at' => null,
                'confirm_token_hash' => null,
                'confirm_expires_at' => null,
            ] + self::closed($access, $actor) + LoginWithoutLetter::reset($access))->save();
            self::endSessions($access);
        });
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
     * Gültigkeit des Links: bis Gesprächstermin + 7 Tage, mindestens bis zur Frist der Unterschriften laut Terminplan
     * (Schlusstest: sonst endet der Zugang vor Gespräch und Unterschrift), höchstens 90 Tage, mindestens 1 Tag. Ohne Termin
     * und ohne Frist 30 Tage (F1). Nur ein Termin, den die Person sieht: Sonst verriete ihn das Datum (#1074).
     */
    public static function linkExpiry(TransitionStudent $student, TransitionGuardian $guardian): Carbon
    {
        $dates = array_filter([
            AppointmentSight::of($student, $guardian)?->scheduled_at->copy()->addDays((int) config('registry.parents.link_days_after_appointment', 7)),
            $student->round->signatures_due_on?->copy()->endOfDay(),
            // Vergangenes zählt nicht: sonst gälte ein später gesendeter Link nur einen Tag
        ], fn (?Carbon $date): bool => $date !== null && $date->isFuture());
        $until = $dates === [] ? now()->addDays((int) config('registry.parents.link_days_without_date', 30)) : max($dates);

        return Carbon::instance($until)->min(now()->addDays((int) config('registry.parents.link_max_days', 90)))->max(now()->addDay());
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

    /**
     * Abgelaufene Links und Bestätigungslinks entfernen (Hash und Ablauf leeren, R3): Ein abgelaufener Hash nützt
     * niemandem mehr. Täglich über `registry:elternzugaenge-aufraeumen`; Anzahl geleerter Links.
     */
    public static function pruneExpiredTokens(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;
        $expired = ParentAccess::query()->where(fn ($q) => $q->where('link_expires_at', '<', $now)->orWhere('confirm_expires_at', '<', $now)->orWhere('code_expires_at', '<', $now));
        foreach ($expired->get() as $access) {
            $fill = [];
            if ($access->link_expires_at !== null && $access->link_expires_at->lessThan($now)) {
                $fill += ['link_token_hash' => null, 'link_expires_at' => null];
                $count++;
            }
            if ($access->confirm_expires_at !== null && $access->confirm_expires_at->lessThan($now)) {
                $fill += ['confirm_token_hash' => null, 'confirm_expires_at' => null];
                $count++;
            }
            if ($access->code_expires_at !== null && $access->code_expires_at->lessThan($now)) {
                $fill += self::NO_LETTER;
                $count++;
            }
            $access->forceFill($fill)->save();
        }

        return $count;
    }

    /**
     * Laufende Sitzungen beenden: `session_version` atomar in der Datenbank erhöhen (gleichzeitige Änderungen gehen nicht
     * verloren) und am Modell nachführen; Eintrag in der Historie von Hand, weil am Modell vorbei.
     */
    public static function endSessions(ParentAccess $access): void
    {
        ParentAccess::query()->whereKey($access->id)->toBase()->update(['session_version' => DB::raw('session_version + 1')]);
        $version = (int) ParentAccess::query()->whereKey($access->id)->value('session_version');
        self::history($access, ['session_version' => ['old' => $version - 1, 'new' => $version]]);
        $access->forceFill(['session_version' => $version])->syncOriginalAttribute('session_version');
    }

    /**
     * Eintrag in der Historie für Änderungen am Modell vorbei (Muster DataChanges::write, gefiltert nach Datenklasse).
     *
     * @param  array<string, mixed>  $changes
     */
    private static function history(ParentAccess $access, array $changes): void
    {
        DataChanges::write('parent_accesses', $access->id, 'updated', DataClasses::filterChanges('parent_accesses', $changes), $access->organization_id);
    }

    /** Handelnde Person «Elternzugang» in Historie und Protokoll. */
    public static function actor(ParentAccess $access): Actor
    {
        return new Actor('parent_access', $access->id);
    }

    /** @throws ValidationException */
    public function assertWritable(TransitionStudent $student): void
    {
        if (! self::enabled()) {
            abort(404);
        }
        if (! self::studentOpen($student)) {
            throw ValidationException::withMessages(['parent_access' => $student->round->isHeld()
                ? 'Nach dem Zurückspielen einer Sicherung ist die Einschulung gesperrt. Bitte zuerst den Stand bestätigen.'
                : 'Für dieses Kind ist kein Elternzugang mehr möglich.']);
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
