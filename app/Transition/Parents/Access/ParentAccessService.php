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
use App\Transition\GuardianAuthority;
use App\Transition\RoundLock;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Elternzugang ohne Konto (#224, Paket E1, Entscheid U55, Auflagen 730–750): ein Zugang je Kind und
 * erziehungsberechtigte Person. Anmeldung in zwei Schritten: Link aus der Mail (nur an eine bestätigte Adresse, E1a)
 * mit Papiercode (Brief, E1b), danach je Sitzung ein Einmalcode per Mail (#322, EduKSX-Architektur RO21 b, Core E103).
 * Gespeichert werden nur Hashes und Zeitpunkte.
 *
 * - Ausstellen: «Zugang senden» erzeugt einen neuen Link (der bisherige gilt nicht mehr, E1c); gültig bis
 *   Gesprächstermin + 7 Tage, höchstens 30 Tage (F1). Der Code entsteht nur beim Druck des Briefs (`issueCode`);
 *   «Neuer Code» macht den alten Brief ungültig (Entscheid F5: nur Hash, kein Nachdruck desselben Codes).
 * - Anmelden (`verify`): gleiche Antwort und gleicher Aufwand für alle Fehlerfälle (Auflage 735, beim unbekannten Link
 *   eine Ersatzabfrage, Auflage 754); nach 10 Fehlversuchen gesperrt, Entsperren nur durch die Verwaltung (O7). Ein
 *   richtiger Code mit abgelaufenem Link zählt als Fehlversuch (der Zugang ist nicht nutzbar).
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

    /** Platzhalter-Hash (nie vergeben): Ersatzabfrage und Vergleich beim unbekannten Link */
    private const NO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Ersatz-ID (nie vergeben) für die Ersatzabfrage in Schritt 2 */
    private const NO_ID = '00000000-0000-0000-0000-000000000000';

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
            && ($access->code_hash !== null || LoginWithoutLetter::holds($access, $access->guardian))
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
        $hasCode = $access?->code_hash !== null;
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
            'code_issued_on' => $date($access?->code_issued_at),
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
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        if ($access->revoked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => self::REVOKED]);
        }
        if (! self::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => 'Die E-Mail-Adresse ist noch nicht bestätigt. Bitte zuerst die Bestätigung anfordern.']);
        }
        if ($access->locked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Der Zugang ist gesperrt. Entsperren kann nur die Verwaltung der Sekundarschule.']);
        }
        if (LoginWithoutLetter::blocked($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => LoginWithoutLetter::BLOCKED]);
        }
        self::throttleMail($access);

        ['token' => $token, 'hash' => $hash] = ParentAccessToken::generate(ParentAccessToken::LINK);
        $expires ??= self::linkExpiry($student);
        DB::transaction(function () use ($access, $student, $guardian, $token, $hash, $expires, $type, $fill, $variant): void {
            RoundLock::assertAccessible($student->transition_round_id, 'parent_access');
            $access->forceFill([
                'link_token_hash' => $hash,
                'link_expires_at' => $expires,
                'link_sent_at' => now(),
            ] + ParentOneTimeCode::CLEARED + $fill)->save();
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
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        if ($access->revoked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => self::REVOKED]);
        }
        if (! self::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => 'Ohne bestätigte E-Mail-Adresse gibt es keinen Online-Zugang und keinen Code.']);
        }
        LoginWithoutLetter::assertLetter($access->login_mode);
        $existing = $access->code_hash !== null;
        if ($existing && ! $replace) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist bereits ein Brief mit Code gedruckt. Mit «Neuer Code» entsteht ein neuer Brief; der bisherige gilt dann nicht mehr.']);
        }
        $code = ParentCode::generate();
        $normalized = (string) ParentCode::normalize($code);
        DB::transaction(function () use ($access, $guardian, $normalized, $existing, $byOffice): void {
            RoundLock::assertAccessible($guardian->student->transition_round_id, 'parent_access');
            // eben erst auf «ohne Brief» gestellt (#745)?
            LoginWithoutLetter::assertLetter((string) ParentAccess::query()->whereKey($access->id)->lockForUpdate()->value('login_mode'));
            $access->forceFill([
                'code_hash' => ParentCode::hash($access->id, $normalized),
                'code_issued_at' => now(),
                'code_issued_by_office_at' => $byOffice ? now() : null,
            ] + ParentOneTimeCode::CLEARED)->save();
            if ($existing) {
                self::endSessions($access);
            }
        });
        $this->log($existing ? 'parent_access.code_replaced' : 'parent_access.code_issued', $access, $actor);

        return $code;
    }

    /**
     * Schritt 1 der Anmeldung (#322, RO21 b): Link (Hash aus der Sitzung) und Papiercode prüfen. Gleiche Antwort und
     * gleicher Aufwand für unbekannten Link, unbestätigte Adresse oder «keine Zustellung», falschen Code, abgelaufenen, gesperrten oder
     * widerrufenen Zugang (Auflage 735; Adresse vor dem Code geprüft, E103 d). Ein Erfolg beginnt KEINE Sitzung und setzt
     * die Fehlversuche nicht zurück; erst der Einmalcode aus Schritt 2 tut das ({@see redeemOneTimeCode()}, E103 c).
     */
    public function verify(?string $linkHash, string $normalizedCode): ?ParentAccess
    {
        // immer eine Abfrage, auch ohne Link (gleicher Aufwand)
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('link_token_hash', $linkHash ?? self::NO_HASH)->with(['guardian', 'student.round'])->first();
        // «keine Zustellung» (#327) wie eine unbestätigte Adresse: kein Einmalcode, also kein Online-Zugang (Auflage 1283)
        $confirmed = $access !== null && self::confirmed($access, $access->guardian) && ! $access->guardian->blocked();
        $given = ParentCode::hash($access->id ?? 'unbekannt', $normalizedCode);
        $expected = $confirmed ? ($access->code_hash ?? self::NO_HASH) : self::NO_HASH;
        $matches = hash_equals($expected, $given);

        if ($access !== null && $confirmed && $matches && self::usable($access)) {
            return $access;
        }
        $this->recordFailure($access, 1);

        return null;
    }

    /**
     * Lässt sich der letzte Einmalcode mit dieser Bestätigung noch einlösen? Nicht nach zu vielen Fehlversuchen, nach Ablauf
     * oder wenn ein anderes Gerät inzwischen einen neuen angefordert hat.
     */
    public static function awaitsOneTimeCode(ParentAccess $access, #[\SensitiveParameter] string $challenge): bool
    {
        return ParentAccess::query()->whereKey($access->id)
            ->where('otp_challenge_hash', ParentOneTimeCode::challengeHash($challenge))
            ->where('otp_expires_at', '>', now())->exists();
    }

    /**
     * Einmalcode für Schritt 2 ausstellen (#322, RO21 a/b): nur nach {@see verify()}. Speichert Hash der Bestätigung und
     * Ablauf; den Code selbst erzeugt der Mailauftrag beim Senden (Auflage 4). Ein neuer Einmalcode ersetzt den alten.
     * Gibt die Bestätigung zurück, die nur in die Serversitzung gehört.
     *
     * @throws ValidationException bei zu vielen Einmalcodes (je Zugang 1 je Minute, 10 je Tag)
     */
    public function issueOneTimeCode(ParentAccess $access): string
    {
        ['challenge' => $challenge, 'hash' => $hash] = ParentOneTimeCode::challenge();
        $this->sendOneTimeCode($access, $hash);

        return $challenge;
    }

    /**
     * Einmalcode zu einer schon erzeugten Bestätigung ausstellen: nach Schritt 1 oder auf Anforderung (#745, SendParentLoginCode).
     *
     * @throws ValidationException bei zu vielen Einmalcodes
     */
    public function sendOneTimeCode(ParentAccess $access, #[\SensitiveParameter] string $hash): void
    {
        $minute = 'parent-otp:'.$access->id;
        $day = 'parent-otp-day:'.$access->id;
        // zuerst zählen, dann prüfen: zwei gleichzeitige Anfragen kommen nicht beide durch
        if (RateLimiter::hit($minute, 60) > 1) {
            throw ValidationException::withMessages(['wait' => 'Wir haben Ihnen eben einen Code per E-Mail gesendet. Bitte sehen Sie in Ihrem Postfach nach oder versuchen Sie es in einer Minute nochmals.']);
        }
        if (RateLimiter::hit($day, 86400) > max(1, (int) config('registry.parents.one_time_codes_per_day', 10))) {
            throw ValidationException::withMessages(['wait' => 'Heute wurden schon zu viele Codes gesendet. Bitte versuchen Sie es morgen wieder oder wenden Sie sich an die Klassenlehrperson.']);
        }

        DB::transaction(function () use ($access, $hash): void {
            $access->forceFill([
                'otp_hash' => null,
                'otp_challenge_hash' => $hash,
                'otp_expires_at' => now()->addMinutes(ParentOneTimeCode::minutes()),
                'otp_attempts' => 0,
            ])->save();
            $dispatch = self::dispatchRecord($access->student, (string) $access->guardian->email, SendParentMail::ONE_TIME_CODE);
            // nur der Hash der Bestätigung geht in den (verschlüsselten) Auftrag, nie ein Code
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::ONE_TIME_CODE, $hash)->afterCommit();
        });
        SecurityLog::record('parent_access.one_time_code_issued', Organization::id(), ['parent_access_id' => $access->id, 'channel' => 'mail'], null, self::actor($access));
    }

    /**
     * Schritt 2 (#322, E103 a/c): Einmalcode mit der Bestätigung aus der Serversitzung einlösen. Atomar verbraucht;
     * danach Zugang erneut prüfen (nutzbar, Adresse bestätigt). Falscher, abgelaufener oder schon verwendeter Code und
     * fehlende oder fremde Bestätigung zählen auf dieselben Fehlversuche wie Schritt 1; nach `one_time_code_attempts`
     * falschen Eingaben gilt der Einmalcode nicht mehr. Eine Antwort für alle Fehlerfälle.
     *
     * @param  list<string>  $challenges  Bestätigungen dieser Sitzung; mehrere, wenn eine Anforderung (#745) keinen neuen Code auslöste
     */
    public function redeemOneTimeCode(?string $linkHash, #[\SensitiveParameter] array $challenges, #[\SensitiveParameter] string $normalizedCode): ?ParentAccess
    {
        // immer eine Abfrage, auch ohne Link oder Bestätigung (gleicher Aufwand, Auflage 754)
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('link_token_hash', $linkHash ?? self::NO_HASH)->with(['guardian', 'student.round'])->first();
        $given = ParentOneTimeCode::hash($access->id ?? 'unbekannt', $normalizedCode);
        $challengeHashes = $challenges === [] ? [self::NO_HASH] : array_map(ParentOneTimeCode::challengeHash(...), $challenges);
        $consumed = ParentAccess::query()->whereKey($access->id ?? self::NO_ID)
            ->where('otp_hash', $given)
            ->whereIn('otp_challenge_hash', $challengeHashes)
            ->where('otp_expires_at', '>', now())
            ->toBase()->update(ParentOneTimeCode::CLEARED + ['updated_at' => now()]) === 1;

        if ($access !== null && $consumed) {
            $access->refresh();
            if (self::usable($access) && self::confirmed($access, $access->guardian)) {
                $access->forceFill(['failed_attempts' => 0, 'last_used_at' => now()])->save();
                SecurityLog::record('login.succeeded', Organization::id(), ['parent_access_id' => $access->id, 'area' => 'parents']
                    + (LoginWithoutLetter::applies($access) ? ['method' => 'mail_only'] : ['second_factor' => 'mail']), null, self::actor($access));

                return $access;
            }
        }
        if ($access !== null && ! $consumed) {
            // je Einmalcode nur wenige Versuche, dann zurück zu Schritt 1; nur mit der passenden Bestätigung gezählt, damit
            // wer allein den Link kennt den laufenden Code der Eltern nicht entwerten kann
            $mine = ParentAccess::query()->whereKey($access->id)->whereIn('otp_challenge_hash', $challengeHashes);
            if ((clone $mine)->toBase()->increment('otp_attempts') > 0
                && (int) (clone $mine)->value('otp_attempts') >= max(1, (int) config('registry.parents.one_time_code_attempts', 3))) {
                (clone $mine)->toBase()->update(ParentOneTimeCode::CLEARED);
            }
        }
        $this->recordFailure($access, 2);

        return null;
    }

    /**
     * Fehlversuch zählen (beide Schritte auf denselben Zähler, E103 c); nach der Grenze gesperrt. Beim unbekannten Link
     * eine Ersatzabfrage wie beim Zählen (ändert nichts), damit die Antwortzeit nichts verrät (Auflage 754).
     */
    private function recordFailure(?ParentAccess $access, int $step): void
    {
        if ($access === null) {
            ParentAccess::query()->where('link_token_hash', self::NO_HASH)->toBase()->increment('failed_attempts');
            ParentAccess::query()->where('link_token_hash', self::NO_HASH)->value('failed_attempts');
            SecurityLog::record('login.failed', Organization::id(), ['parent_access_id' => null, 'area' => 'parents', 'step' => $step]);

            return;
        }
        if ($access->locked_at === null) {
            // atomar zählen: gleichzeitige Versuche überschreiten die Grenze nicht; am Modell vorbei, darum Eintrag in
            // der Historie von Hand (DataChanges::write)
            $locked = DB::transaction(function () use ($access): bool {
                ParentAccess::query()->whereKey($access->id)->toBase()->increment('failed_attempts', 1, ['updated_at' => now()]);
                $failures = (int) ParentAccess::query()->whereKey($access->id)->value('failed_attempts');
                $changes = ['failed_attempts' => ['old' => $failures - 1, 'new' => $failures]];
                $locked = false;
                if ($failures >= (int) config('registry.parents.lock_after_failures', 10)) {
                    $locked = ParentAccess::query()->whereKey($access->id)->whereNull('locked_at')->toBase()->update([
                        'locked_at' => now(),
                        'session_version' => DB::raw('session_version + 1'),
                        'updated_at' => now(),
                    ] + ParentOneTimeCode::CLEARED) > 0;
                    if ($locked) {
                        $version = (int) ParentAccess::query()->whereKey($access->id)->value('session_version');
                        $changes += ['locked_at' => ['old' => null, 'new' => now()->toDateTimeString()], 'session_version' => ['old' => $version - 1, 'new' => $version]];
                    }
                }
                self::history($access, $changes);

                return $locked;
            });
            if ($locked) {
                SecurityLog::record('parent_access.locked', Organization::id(), ['parent_access_id' => $access->id, 'student_id' => $access->transition_student_id], null, self::actor($access));
            }
        }
        SecurityLog::record('login.failed', Organization::id(), ['parent_access_id' => $access->id, 'area' => 'parents', 'step' => $step], null, self::actor($access));
    }

    /** Widerruf (KLP eigene Klasse, Verwaltung): Link, Bestätigungslink und Code gelten nicht mehr, Sitzungen enden. */
    public function revoke(ParentAccess $access, ?Actor $actor = null): void
    {
        DB::transaction(function () use ($access): void {
            LoginWithoutLetter::lock($access);
            $access->forceFill([
                'revoked_at' => now(),
                'link_token_hash' => null,
                'link_expires_at' => null,
                'confirm_token_hash' => null,
                'confirm_expires_at' => null,
                'code_hash' => null,
                'code_issued_at' => null, 'code_issued_by_office_at' => null,
            ] + ParentOneTimeCode::CLEARED + LoginWithoutLetter::reset($access))->save();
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
        DB::transaction(function () use ($access): void {
            LoginWithoutLetter::lock($access);
            $access->forceFill([
                'no_access_at' => now(),
                'email_hash' => null,
                'email_confirmed_at' => null,
                'confirm_token_hash' => null,
                'confirm_expires_at' => null,
                'link_token_hash' => null,
                'link_expires_at' => null,
                'code_hash' => null,
                'code_issued_at' => null, 'code_issued_by_office_at' => null,
            ] + ParentOneTimeCode::CLEARED + LoginWithoutLetter::reset($access))->save();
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
     * und ohne Frist 30 Tage (F1).
     */
    public static function linkExpiry(TransitionStudent $student): Carbon
    {
        $dates = array_filter([
            $student->conversationAppointment?->scheduled_at->copy()->addDays((int) config('registry.parents.link_days_after_appointment', 7)),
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
        $expired = ParentAccess::query()->where(fn ($q) => $q->where('link_expires_at', '<', $now)->orWhere('confirm_expires_at', '<', $now));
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
            $access->forceFill($fill)->save();
        }
        // abgelaufene Einmalcodes (#322): höchstens 10 Minuten gültig, danach nur noch Ballast
        $count += ParentAccess::query()->where('otp_expires_at', '<', $now)->toBase()->update(ParentOneTimeCode::CLEARED);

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
