<?php

namespace App\Transition\Parents\Second;

use App\Jobs\SendPersonInvitationMail;
use App\Models\ParentAccess;
use App\Models\ParentPersonInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentAccessToken;
use App\Transition\Parents\Access\ParentOneTimeCode;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Zweite erziehungsberechtigte Person einladen (#846, U122, Auflagen 2217–2221): Die erste Person gibt Vorname, Name und E-Mail-Adresse
 * ein. Die eingeladene Person erhält eine E-Mail mit Link, ohne Code und Namen; den Code gibt ihr die erste Person selbst weiter. So
 * erfährt niemand etwas, wenn die Adresse einen Tippfehler hat. Mit Link und Code trägt sie nur ihre eigenen Angaben ein. Sie gehen als
 * Meldung an das Sekretariat (ParentReports), erst dessen Entscheid erfasst die Person.
 *
 * Link und Code beweisen nicht, wer jemand ist. Darum entsteht hier nie ein Zugang, und die eingeladene Person sieht nichts zum Kind.
 */
final class PersonInvitations
{
    public const PREFIX = 'registry_pin_';

    public const DAYS = 7;

    public const MAX_ATTEMPTS = 5;

    public const MAX_PER_STUDENT = 5;

    /** höchstens so oft geht der Code je Einladung per E-Mail an die einladende Person */
    public const MAX_CODE_MAILS = 3;

    /** so lange nach Link und Code darf die eingeladene Person ihre Angaben senden */
    public const SESSION_MINUTES = 30;

    /** Stand für die einladende Person: Das Sekretariat hat die Angaben geprüft und nicht übernommen */
    public const CHECKED = 'checked';

    private const SESSION = 'parents.person_invitation';

    private const CLOSED = ['person' => null, 'token_hash' => null, 'code' => null];

    /** Eine Meldung für jeden Grund */
    public const NOT_POSSIBLE = 'Eine Einladung ist hier nicht möglich. Bitte wenden Sie sich an das Sekretariat.';

    public static function enabled(): bool
    {
        return ParentAccessService::enabled() && RegistrySettings::parentPersonInvitations();
    }

    public static function possible(ParentAccess $access): bool
    {
        $student = $access->student;
        $open = self::current($student);

        return self::allowed($access) && ParentReports::canReportSecond($student)
            && ParentPersonInvitation::query()->where('transition_student_id', $student->id)->count() < self::MAX_PER_STUDENT
            // abgelaufen, aber noch nicht aufgeräumt: kein Hindernis, invite() schliesst sie
            && ($open === null || ! self::usable($open));
    }

    /**
     * Stand für die einladende Person: nur, was sie selbst eingegeben hat, der Code und ob abgeschlossen; nie Angaben der eingeladenen.
     *
     * @return array{possible: bool, status: string|null, name: string|null, email: string|null, code: string|null, expires_on: string|null, code_mails_left: int}
     */
    public static function stateFor(ParentAccess $access): array
    {
        $last = ParentPersonInvitation::query()->where('parent_access_id', $access->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $open = $last !== null && self::usable($last);

        return [
            'possible' => self::possible($access),
            'status' => match (true) {
                $last === null => null,
                $last->status === ParentPersonInvitation::OPEN && ! $open => ParentPersonInvitation::EXPIRED,
                // entschieden, und die Person ist nicht erfasst: nur dass die Prüfung abgeschlossen ist
                $last->status === ParentPersonInvitation::SUBMITTED && ParentReports::canReportSecond($access->student) => self::CHECKED,
                default => $last->status,
            },
            'name' => $open ? trim(($last->person['first_name'] ?? '').' '.($last->person['last_name'] ?? '')) : null,
            'email' => $open ? $last->person['email'] ?? null : null,
            'code' => $open ? ParentOneTimeCode::format((string) $last->code) : null,
            'expires_on' => $open ? $last->expires_at->copy()->setTimezone('Europe/Zurich')->toDateString() : null,
            'code_mails_left' => $open ? max(0, self::MAX_CODE_MAILS - $last->code_mails) : 0,
        ];
    }

    /**
     * @param  array{first_name: string, last_name: string, email: string}  $person
     *
     * @throws ValidationException
     */
    public function invite(ParentAccess $access, array $person): ParentPersonInvitation
    {
        if (mb_strtolower($person['email']) === mb_strtolower(trim((string) $access->guardian->email))) {
            throw ValidationException::withMessages(['email' => 'Das ist Ihre eigene Adresse. Bitte die Adresse der anderen Person eintragen.']);
        }
        $token = ParentAccessToken::generate(self::PREFIX);
        $refused = fn (): ValidationException => ValidationException::withMessages(['invitation' => self::NOT_POSSIBLE]);
        try {
            $invitation = DB::transaction(function () use ($access, $person, $token, $refused): ParentPersonInvitation {
                $student = TransitionStudent::query()->whereKey($access->transition_student_id)->lockForUpdate()->firstOrFail();
                RoundLock::assertAccessible($student->transition_round_id, 'invitation');
                $open = self::current($student, lock: true);
                if ($open !== null && ! self::usable($open)) {
                    self::close($open, ParentPersonInvitation::EXPIRED);
                }
                if (! self::possible($access)) {
                    throw $refused();
                }
                $invitation = new ParentPersonInvitation;
                $invitation->forceFill([
                    'transition_round_id' => $student->transition_round_id,
                    'transition_student_id' => $student->id,
                    'parent_access_id' => $access->id,
                    'person' => $person,
                    'token_hash' => $token['hash'],
                    'code' => ParentOneTimeCode::generate(),
                    'expires_at' => now()->addDays(self::DAYS),
                ])->save();
                // dispatchRecord kürzt die Adresse: Bei einem Tippfehler gehört sie einer fremden Person
                $dispatch = ParentAccessService::dispatchRecord($student, $person['email'], SendPersonInvitationMail::INVITE);
                SendPersonInvitationMail::dispatch($dispatch->id, Organization::id(), $invitation->id, SendPersonInvitationMail::INVITE, $token['token'])->afterCommit();

                return $invitation;
            });
        } catch (UniqueConstraintViolationException) {
            throw $refused();
        }
        self::log('parent_person.invited', $invitation, $access);

        return $invitation;
    }

    /** Code per E-Mail, nur an die bestätigte Adresse der einladenden Person. @throws ValidationException */
    public function mailCode(ParentAccess $access): void
    {
        $invitation = $this->own($access);
        $counted = ParentPersonInvitation::query()->whereKey($invitation->id)->where('status', ParentPersonInvitation::OPEN)
            ->where('code_mails', '<', self::MAX_CODE_MAILS)->increment('code_mails');
        if ($counted === 0) {
            throw ValidationException::withMessages(['invitation' => 'Der Code ging schon mehrmals per E-Mail an Sie. Sie sehen ihn auch hier.']);
        }
        $dispatch = ParentAccessService::dispatchRecord($access->student, (string) $access->guardian->email, SendPersonInvitationMail::CODE);
        SendPersonInvitationMail::dispatch($dispatch->id, Organization::id(), $invitation->id, SendPersonInvitationMail::CODE, '')->afterCommit();
        self::log('parent_person.code_mailed', $invitation, $access);
    }

    /** @throws ValidationException */
    public function withdraw(ParentAccess $access): void
    {
        $invitation = $this->own($access);
        DB::transaction(fn () => self::close(ParentPersonInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail(), ParentPersonInvitation::WITHDRAWN));
        self::log('parent_person.withdrawn', $invitation, $access);
    }

    /**
     * Link und Code prüfen. Null für jeden Fehler, damit die Antwort nichts verrät; nach fünf falschen Codes ist die Einladung beendet.
     */
    public function verify(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $code): ?ParentPersonInvitation
    {
        if (! self::enabled() || ! ParentAccessToken::looksValid($token, self::PREFIX)) {
            return null;
        }
        $ok = false;
        $invitation = DB::transaction(function () use ($token, $code, &$ok): ?ParentPersonInvitation {
            $invitation = ParentPersonInvitation::query()->where('token_hash', ParentAccessToken::hash($token))->lockForUpdate()->first();
            if ($invitation === null || ! self::usable($invitation)) {
                return null;
            }
            if ($ok = hash_equals((string) $invitation->code, $code)) {
                return $invitation;
            }
            $invitation->failed_attempts++;
            $invitation->failed_attempts >= self::MAX_ATTEMPTS ? self::close($invitation, ParentPersonInvitation::EXPIRED) : $invitation->save();

            return $invitation;
        });
        if ($invitation !== null) {
            self::log($ok ? 'parent_person.opened' : 'parent_person.code_failed', $invitation);
        }

        return $ok ? $invitation : null;
    }

    public static function begin(Request $request, ParentPersonInvitation $invitation): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, ['id' => $invitation->id, 'until' => now()->addMinutes(self::SESSION_MINUTES)->getTimestamp()]);
    }

    /** Einladung dieser Browsersitzung, solange sie gilt. */
    public static function ofSession(Request $request): ?ParentPersonInvitation
    {
        $data = $request->session()->get(self::SESSION);
        if (! is_array($data) || (int) ($data['until'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION);

            return null;
        }
        $invitation = ParentPersonInvitation::query()->find((string) ($data['id'] ?? ''));

        return $invitation !== null && self::usable($invitation) ? $invitation : null;
    }

    public static function end(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }

    /**
     * Eigene Angaben der eingeladenen Person als Meldung an das Sekretariat; die E-Mail-Adresse ist jene der Einladung. Danach ist die
     * Einladung beendet und leer.
     *
     * @param  array<string, string>  $values
     *
     * @throws ValidationException
     */
    public function submit(ParentPersonInvitation $invitation, array $values, ParentReports $reports): void
    {
        DB::transaction(function () use ($invitation, $values, $reports): void {
            // Reihenfolge der Sperren wie in invite(): zuerst das Kind
            TransitionStudent::query()->whereKey($invitation->transition_student_id)->lockForUpdate()->firstOrFail();
            $current = ParentPersonInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! self::usable($current)) {
                throw ValidationException::withMessages(['invitation' => 'Diese Einladung gilt nicht mehr. Bitte fragen Sie die Person, die Sie eingeladen hat.']);
            }
            $reports->reportInvited($current->student, ['email' => $current->person['email'] ?? ''] + $values);
            self::close($current, ParentPersonInvitation::SUBMITTED);
        });
        self::log('parent_person.submitted', $invitation);
    }

    /** Gilt die Einladung noch? Auch der Zugang der einladenden Person und der Schutz der Kontaktangaben zählen. */
    public static function usable(ParentPersonInvitation $invitation): bool
    {
        return $invitation->status === ParentPersonInvitation::OPEN && $invitation->expires_at->isFuture()
            && self::allowed($invitation->access) && ParentReports::canReportSecond($invitation->student);
    }

    /** Abgelaufene Einladungen leeren (täglich); Anzahl. */
    public static function prune(): int
    {
        $count = 0;
        foreach (ParentPersonInvitation::query()->where('status', ParentPersonInvitation::OPEN)->with(['access.guardian', 'access.student.round', 'student'])->get() as $invitation) {
            if (self::usable($invitation)) {
                continue;
            }
            $count += DB::transaction(function () use ($invitation): int {
                // gleichzeitig abgesendet oder zurückgezogen: gilt
                $current = ParentPersonInvitation::query()->whereKey($invitation->id)->where('status', ParentPersonInvitation::OPEN)->lockForUpdate()->first();
                if ($current === null) {
                    return 0;
                }
                self::close($current, ParentPersonInvitation::EXPIRED);

                return 1;
            });
        }

        return $count;
    }

    public static function forgetStudent(TransitionStudent $student): void
    {
        ParentPersonInvitation::query()->where('transition_student_id', $student->id)->get()->each->delete();
    }

    public static function forgetRound(TransitionRound $round): void
    {
        ParentPersonInvitation::query()->where('transition_round_id', $round->id)->get()->each->delete();
    }

    private static function allowed(ParentAccess $access): bool
    {
        return self::enabled() && $access->guardian->parental() && ! LoginWithoutLetter::applies($access) && $access->revoked_at === null && $access->no_access_at === null
            // gesperrt oder Adresse nicht mehr bestätigt, zum Beispiel nach einem Wechsel der Person
            && $access->locked_at === null && ParentAccessService::confirmed($access, $access->guardian)
            && ParentAccessService::studentOpen($access->student) && ! ContactProtection::applies($access->student);
    }

    private static function current(TransitionStudent $student, bool $lock = false): ?ParentPersonInvitation
    {
        return ParentPersonInvitation::query()->where('transition_student_id', $student->id)->where('status', ParentPersonInvitation::OPEN)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    /** @throws ValidationException */
    private function own(ParentAccess $access): ParentPersonInvitation
    {
        $invitation = ParentPersonInvitation::query()->where('parent_access_id', $access->id)->where('status', ParentPersonInvitation::OPEN)->first();
        if ($invitation === null || ! self::usable($invitation)) {
            throw ValidationException::withMessages(['invitation' => 'Diese Einladung gilt nicht mehr.']);
        }

        return $invitation;
    }

    private static function close(ParentPersonInvitation $invitation, string $status): void
    {
        if ($invitation->status === ParentPersonInvitation::OPEN) {
            $invitation->forceFill(self::CLOSED + ['status' => $status, 'closed_at' => now()])->save();
        }
    }

    /** Nur IDs, nie Namen, Adresse oder Code. */
    private static function log(string $event, ParentPersonInvitation $invitation, ?ParentAccess $access = null): void
    {
        SecurityLog::record($event, Organization::id(), ['parent_person_invitation_id' => $invitation->id, 'student_id' => $invitation->transition_student_id],
            null, $access === null ? null : ParentAccessService::actor($access));
    }
}
