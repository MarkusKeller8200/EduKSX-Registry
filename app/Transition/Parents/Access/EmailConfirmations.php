<?php

namespace App\Transition\Parents\Access;

use App\Jobs\SendParentMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bestätigung der Mailadresse einer erziehungsberechtigten Person (Double-Opt-in, #224 E1a). Die KLP löst sie je Person
 * aus; die Mail enthält einen Link (72 Stunden, Token im URL-Fragment). Bestätigt wird erst per Knopf (POST), nicht
 * beim Öffnen: Linkprüfer der Mailprogramme bestätigen nichts. Gespeichert werden Zeitpunkt und HMAC der Adresse;
 * ändert sich die Adresse, gilt sie als unbestätigt. Ohne Bestätigung gehen weder Zugangslinks noch Einladungen an die
 * Adresse (F2: ohne bestätigte Mail kein Online-Zugang).
 */
final class EmailConfirmations
{
    public function __construct(private readonly ParentAccessService $accesses) {}

    /** Fehlt bei dieser Person noch die Anfrage (gültige Adresse, nicht bestätigt, kein offener Bestätigungslink, kein Vermerk, Zugang weder gesperrt noch widerrufen)? */
    public static function requestable(?ParentAccess $access, TransitionGuardian $guardian): bool
    {
        if (! ParentAccessService::validEmail($guardian->email) || $guardian->no_delivery_at !== null) {
            return false;
        }

        return $access === null || ($access->no_access_at === null && $access->locked_at === null && $access->revoked_at === null && ! ParentAccessService::confirmed($access, $guardian)
            && ! ($access->confirm_token_hash !== null && $access->confirm_expires_at !== null && $access->confirm_expires_at->isFuture()));
    }

    /**
     * Bestätigung bei allen Personen dieser Kinder anfordern, bei denen die Anfrage noch fehlt (#682). Offene Anfragen
     * bleiben gültig und werden nicht ersetzt; Personen an der Mailgrenze werden übersprungen.
     *
     * @param  iterable<TransitionStudent>  $students  mit `guardians` und `round`
     * @param  Collection<string, ParentAccess>  $accesses  Zugänge nach Person
     * @return array{mails: int, skipped: int}
     */
    public function requestMany(iterable $students, Collection $accesses, ?Actor $actor = null): array
    {
        $mails = 0;
        $skipped = 0;
        foreach ($students as $student) {
            foreach ($student->guardians as $guardian) {
                $access = $accesses->get($guardian->id);
                if (! self::requestable($access, $guardian)) {
                    continue;
                }
                $guardian->setRelation('student', $student);
                try {
                    $this->request($guardian, $actor, $access);
                    $mails++;
                } catch (ValidationException) {
                    $skipped++;
                }
            }
        }

        return ['mails' => $mails, 'skipped' => $skipped];
    }

    /**
     * Bestätigungsmail an die heutige Adresse der Person senden. Eine frühere Bestätigung einer anderen Adresse
     * verfällt; ein offener Bestätigungslink wird ersetzt.
     *
     * @throws ValidationException
     */
    public function request(TransitionGuardian $guardian, ?Actor $actor = null, ?ParentAccess $known = null): ParentAccess
    {
        $student = $guardian->student;
        if (! ParentAccessService::enabled()) {
            abort(404);
        }
        if (! ParentAccessService::studentOpen($student)) {
            throw ValidationException::withMessages(['parent_access' => 'Für dieses Kind ist kein Elternzugang mehr möglich.']);
        }
        if (! ParentAccessService::validEmail($guardian->email)) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist keine gültige E-Mail-Adresse erfasst.']);
        }
        // Vermerk «keine Zustellung» (#327, Auflage 1236)
        if ($guardian->no_delivery_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «keine Zustellung» vermerkt.']);
        }
        $access = $this->accesses->accessFor($guardian, $known);
        if ($access->no_access_at !== null) {
            throw ValidationException::withMessages(['parent_access' => 'Für diese Person ist «kein Elternzugang» vermerkt.']);
        }
        // Widerrufen: `SendParentMail` sendet nichts, die Anfrage gälte sonst fälschlich als unterwegs
        if ($access->revoked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => ParentAccessService::REVOKED]);
        }
        if (ParentAccessService::confirmed($access, $guardian)) {
            throw ValidationException::withMessages(['parent_access' => 'Die E-Mail-Adresse ist bereits bestätigt.']);
        }
        ParentAccessService::throttleMail($access);

        $email = trim((string) $guardian->email);
        ['token' => $token, 'hash' => $hash] = ParentAccessToken::generate(ParentAccessToken::CONFIRM);
        DB::transaction(function () use ($access, $student, $email, $token, $hash): void {
            LoginWithoutLetter::lock($access);
            $changed = $access->email_hash === null || ! hash_equals($access->email_hash, ParentAccessService::emailHash($email));
            $access->forceFill([
                'email_hash' => ParentAccessService::emailHash($email),
                // andere Adresse als bestätigt: Bestätigung und Zugangslink verfallen (E1a)
                'email_confirmed_at' => $changed ? null : $access->email_confirmed_at,
                'link_token_hash' => $changed ? null : $access->link_token_hash,
                'link_expires_at' => $changed ? null : $access->link_expires_at,
                'session_version' => $access->session_version + ($changed ? 1 : 0),
                'confirm_token_hash' => $hash,
                'confirm_expires_at' => now()->addHours((int) config('registry.parents.confirm_hours', 72)),
                'confirm_sent_at' => now(),
                // die Terminbestätigung ging an die frühere Adresse (#696)
            ] + ($changed ? ParentOneTimeCode::CLEARED + LoginWithoutLetter::reset($access) + ['appointment_mail_at' => null, 'appointment_mail_for' => null, 'appointment_mail_key' => null] : []))->save();
            $dispatch = ParentAccessService::dispatchRecord($student, $email, SendParentMail::EMAIL_CONFIRM);
            SendParentMail::dispatch($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::EMAIL_CONFIRM, $token)->afterCommit();
        });
        SecurityLog::record('parent_access.confirmation_requested', Organization::id(), [
            'parent_access_id' => $access->id,
            'student_id' => $access->transition_student_id,
        ], null, $actor);

        return $access;
    }

    /**
     * Adresse per Knopf bestätigen. Nur mit gültigem, nicht abgelaufenem Token und unveränderter Adresse; sonst false
     * (gleiche Meldung für alle Fälle).
     */
    public function confirm(string $token): bool
    {
        if (! ParentAccessToken::looksValid($token, ParentAccessToken::CONFIRM)) {
            return false;
        }
        /** @var ParentAccess|null $access */
        $access = ParentAccess::query()->where('confirm_token_hash', ParentAccessToken::hash($token))->with(['guardian', 'student.round'])->first();
        if ($access === null
            || $access->confirm_expires_at === null || ! $access->confirm_expires_at->isFuture()
            || $access->no_access_at !== null
            || $access->email_hash === null
            || ! ParentAccessService::validEmail($access->guardian->email)
            || ! hash_equals($access->email_hash, ParentAccessService::emailHash((string) $access->guardian->email))
            || ! ParentAccessService::studentOpen($access->student)) {
            SecurityLog::record('parent_access.confirmation_failed', Organization::id(), ['parent_access_id' => $access?->id]);

            return false;
        }
        $access->forceFill([
            'email_confirmed_at' => now(),
            'confirm_token_hash' => null,
            'confirm_expires_at' => null,
        ])->save();
        SecurityLog::record('parent_access.email_confirmed', Organization::id(), [
            'parent_access_id' => $access->id,
            'student_id' => $access->transition_student_id,
        ], null, ParentAccessService::actor($access));

        return true;
    }
}
