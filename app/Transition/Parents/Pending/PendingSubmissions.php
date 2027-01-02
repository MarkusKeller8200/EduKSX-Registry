<?php

namespace App\Transition\Parents\Pending;

use App\Models\ConversationAppointment;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission as Pending;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\RoundLock;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eingaben ohne Brief, die erst nach der Bestätigung durch die Schule gelten (#1046, RO21 c): Gesuch, Rückzug, Rückmeldung, Verzicht,
 * «Angaben stimmen», Ja zu Bildern und das Freigeben der eigenen Kontaktangaben.
 *
 * - Bis dahin getrennt geführt: nie in Listen, Auswertung, Export oder Übergabe; nur wer bestätigt, sieht sie, nie die andere Person.
 * - Bestätigt wird, was die Person persönlich oder über eine bekannte Telefonnummer bestätigt hat; dann läuft derselbe Weg wie mit Brief,
 *   mit dem Tag des Eingangs. Das geht nur, solange die Anmeldung ohne Brief noch gilt ({@see LoginWithoutLetter::holds()}).
 * - Gelöscht: beim Bestätigen und Verwerfen, beim Umstellen auf Brief, mit dem Zugang, spätestens nach {@see KEEP_DAYS} Tagen.
 * - Sofort gelten ein Nein zu Bildern und das Beenden der Freigabe ({@see ImageConsent}, {@see ParentReports::share()}), dazu Buchen,
 *   Umbuchen und Absagen des Gesprächs; eine Buchung hebt einen Verzicht des Kindes auf.
 * - Protokoll nur mit IDs und Art.
 */
final class PendingSubmissions
{
    public const KEEP_DAYS = 30;

    /** Versuche je Transaktion, falls sich zwei Vorgänge gegenseitig sperren */
    public const ATTEMPTS = 3;

    /** Was die bestätigende Person anhakt */
    public const STATEMENT = 'Die Person hat mir diese Eingabe persönlich oder über eine bereits bekannte Telefonnummer bestätigt, nicht per E-Mail oder im Elternzugang.';

    /** Antwort an die Person ohne Brief */
    public const RECEIVED = 'Ihre Eingabe ist eingegangen. Sie gilt erst, wenn die Schule sie mit Ihnen persönlich oder am Telefon bestätigt hat.';

    public const GONE = 'Diese Eingabe gibt es nicht mehr. Bitte die Seite neu laden.';

    public const NOT_HELD = 'Die Anmeldung ohne Brief gilt für diese Person nicht mehr. Die Eingabe lässt sich nicht bestätigen.';

    /** Arten, die die Klassenlehrperson bestätigt; alle anderen das Sekretariat */
    public const TEACHER = [Pending::RESPONSE, Pending::WAIVER, Pending::WAIVER_WITHDRAWAL];

    public const WISHES = [Pending::WISH, Pending::WISH_WITHDRAWAL];

    /** @var array<string, string> */
    public const LABELS = [
        Pending::WISH => 'Einteilungsgesuch',
        Pending::WISH_WITHDRAWAL => 'Rückzug eines Einteilungsgesuchs',
        Pending::RESPONSE => 'Rückmeldung vor dem Gespräch',
        Pending::WAIVER => 'Verzicht auf den Gesprächstermin',
        Pending::WAIVER_WITHDRAWAL => 'Rücknahme des Verzichts auf den Gesprächstermin',
        Pending::DETAILS_CONFIRMED => 'Bestätigung, dass die Angaben stimmen',
        Pending::IMAGES_YES => 'Ja zu Foto-, Film- und Tonaufnahmen',
        Pending::SHARE => 'Freigabe der eigenen Kontaktangaben',
    ];

    /** Was die neue Eingabe aufhebt, weil beides zusammen keinen Sinn ergibt */
    private const REPLACES = [
        Pending::WISH => Pending::WISH_WITHDRAWAL,
        Pending::WAIVER => Pending::WAIVER_WITHDRAWAL,
        Pending::WAIVER_WITHDRAWAL => Pending::WAIVER,
    ];

    public function __construct(
        private readonly ParentWishes $wishes,
        private readonly ParentPreinformation $preinfo,
        private readonly ConversationWaivers $waivers,
        private readonly ParentReports $reports,
    ) {}

    /** Gilt die Eingabe dieser Person erst nach Bestätigung? */
    public static function needed(ParentAccess $access): bool
    {
        return LoginWithoutLetter::applies($access);
    }

    /**
     * Eingabe ablegen; eine frühere derselben Art und desselben Gegenstands gilt nicht mehr.
     *
     * @param  array<string, mixed>  $payload  geprüfte Werte
     *
     * @throws ValidationException
     */
    public static function submit(ParentAccess $access, string $kind, array $payload = [], string $subject = ''): void
    {
        DB::transaction(function () use ($access, $kind, $payload, $subject): void {
            RoundLock::assertAccessible($access->student->transition_round_id, 'submission');
            LoginWithoutLetter::lock($access);
            abort_unless(self::needed($access), 409);
            self::lockGuardian($access);
            self::of($access, $kind, $subject)->delete();
            if (isset(self::REPLACES[$kind])) {
                self::of($access, self::REPLACES[$kind], $subject)->delete();
            }
            (new Pending)->forceFill([
                'transition_round_id' => $access->student->transition_round_id,
                'transition_student_id' => $access->transition_student_id,
                'parent_access_id' => $access->id,
                'kind' => $kind,
                'subject' => $subject,
                'payload' => $payload,
                'received_at' => now(),
            ])->save();
        }, self::ATTEMPTS);
        self::log('received', $access, $kind, ParentAccessService::actor($access));
    }

    /** @return Builder<Pending> */
    public static function of(ParentAccess $access, string $kind, ?string $subject = null): Builder
    {
        return Pending::query()->where('parent_access_id', $access->id)->where('kind', $kind)
            ->when($subject !== null, fn (Builder $q) => $q->where('subject', $subject));
    }

    /**
     * Für die Person selbst: was noch auf die Bestätigung wartet, ohne Inhalt.
     *
     * @return list<array{label: string, received_on: string}>
     */
    public static function forParent(ParentAccess $access): array
    {
        return array_values(Pending::query()->where('parent_access_id', $access->id)->orderBy('received_at')->orderBy('id')->get()
            // mehrere Bereiche der Angaben sind für die Person eine Zeile
            ->unique(fn (Pending $p): string => $p->kind.(in_array($p->kind, self::WISHES, true) ? $p->subject : ''))
            ->map(fn (Pending $p): array => ['label' => self::LABELS[$p->kind], 'received_on' => self::day($p)])->all());
    }

    /**
     * Die Person hat die Eingabe bestätigt: Sie gilt ab jetzt wie mit Brief.
     *
     * @throws ValidationException
     */
    public function confirm(Pending $pending, ?Actor $actor = null): void
    {
        $access = DB::transaction(function () use ($pending): ParentAccess {
            RoundLock::assertAccessible($pending->transition_round_id, 'submission');
            $access = $pending->access;
            LoginWithoutLetter::lock($access);
            // Reihenfolge der Sperren wie beim Nein zu Bildern: Einschulung, Zugang, Person, Eingabe
            $guardian = self::lockGuardian($access);
            // gesperrt neu gelesen: Die Person kann sie eben ersetzt oder zurückgezogen haben
            $current = Pending::query()->whereKey($pending->id)->lockForUpdate()->first();
            if ($current === null) {
                throw ValidationException::withMessages(['submission' => self::GONE]);
            }
            if (! self::confirmable($access, $guardian)) {
                throw ValidationException::withMessages(['submission' => self::NOT_HELD]);
            }
            $current->delete();
            $this->apply($current, $access);

            return $access;
        }, self::ATTEMPTS);
        self::log('confirmed', $access, $pending->kind, $actor);
    }

    /**
     * Darf die Schule Eingaben dieser Person noch bestätigen? Gleich beim Bestätigen, Aufräumen und in der Liste. Ein abgelaufener Link
     * zählt nicht: Die Eingabe kam vorher, und bestätigt wird persönlich oder am Telefon.
     */
    public static function confirmable(ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return LoginWithoutLetter::holds($access, $guardian)
            && $guardian->parental()
            && $access->revoked_at === null && $access->locked_at === null && $access->no_access_at === null
            && ParentAccessService::confirmed($access, $guardian)
            && ParentAccessService::studentOpen($access->student);
    }

    private static function lockGuardian(ParentAccess $access): TransitionGuardian
    {
        $guardian = TransitionGuardian::query()->whereKey($access->transition_guardian_id)->lockForUpdate()->firstOrFail();
        $access->setRelation('guardian', $guardian);

        return $guardian;
    }

    /**
     * Nicht bestätigt: Die Eingabe gilt nicht und wird gelöscht.
     *
     * @throws ValidationException eben von jemand anderem bestätigt oder verworfen
     */
    public function discard(Pending $pending, ?Actor $actor = null): void
    {
        if (Pending::query()->whereKey($pending->id)->delete() === 0) {
            throw ValidationException::withMessages(['submission' => self::GONE]);
        }
        self::log('discarded', $pending->access, $pending->kind, $actor);
    }

    /** @throws ValidationException */
    private function apply(Pending $pending, ParentAccess $access): void
    {
        $payload = $pending->payload;
        match ($pending->kind) {
            Pending::WISH => $this->wish($access, $payload, self::day($pending)),
            Pending::WISH_WITHDRAWAL => $this->wishes->remove($access, (string) $payload['wish_id']),
            Pending::RESPONSE => $this->response($access, (string) $payload['response']),
            Pending::WAIVER => $this->waiver($access),
            Pending::WAIVER_WITHDRAWAL => ConversationWaivers::withdraw($access->student, $access, 'confirmation'),
            Pending::DETAILS_CONFIRMED => $this->reports->confirmAt($access, array_values(array_map(strval(...), (array) $payload['areas'])), (bool) $payload['all'], $pending->received_at),
            Pending::IMAGES_YES => ImageConsent::confirmYes($access, (bool) $payload['recording'], (bool) $payload['sharing']),
            Pending::SHARE => $this->reports->shareConfirmed($access),
            default => throw new \LogicException('Unbekannte Art: '.$pending->kind),
        };
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function wish(ParentAccess $access, array $values, string $receivedOn): void
    {
        $house = $values['secondary_school_house_id'] ?? null;
        if ($house !== null && ! SecondarySchoolHouse::query()->whereKey($house)->exists()) {
            throw ValidationException::withMessages(['submission' => 'Das gewünschte Schulhaus gibt es nicht mehr. Das Gesuch lässt sich nicht bestätigen. Bitte besprechen Sie es mit der Person und verwerfen Sie es hier.']);
        }
        $this->wishes->store($access, $values, $receivedOn);
    }

    /** @throws ValidationException */
    private function waiver(ParentAccess $access): void
    {
        $appointment = ConversationAppointment::query()->where('transition_student_id', $access->transition_student_id)->lockForUpdate()->first();
        // von einem Termin, der nicht für sie bestimmt ist, weiss die Person nichts: Ihr Verzicht gilt, die Klassenlehrperson klärt ihn (RO21 d)
        if ($appointment !== null && AppointmentSight::sees($appointment, $access->guardian, $access->student)) {
            throw ValidationException::withMessages(['submission' => 'Es ist bereits ein Termin geplant. Der Verzicht lässt sich nicht bestätigen. Bitte verwerfen Sie ihn, oder sagen Sie zuerst den Termin ab.']);
        }
        $this->waivers->waive($access->student, $access, confirmed: true);
    }

    /** @throws ValidationException */
    private function response(ParentAccess $access, string $response): void
    {
        if (! ParentPreinformation::editable($access)) {
            throw ValidationException::withMessages(['submission' => 'Das Gespräch ist vorbei, oder der Entscheid ist erfasst. Die Rückmeldung lässt sich nicht mehr bestätigen. Bitte verwerfen Sie sie.']);
        }
        $this->preinfo->save($access, $response);
    }

    /** Offene Eingaben einer Einschulung für das Sekretariat (Zähler im Menü und beim Abschluss); im Menü nur, was die Person bestätigen darf. */
    public static function openCount(TransitionRound $round, ?User $user = null): int
    {
        if ($user !== null) {
            return Pending::query()->where('transition_round_id', $round->id)->whereNotIn('kind', self::TEACHER)->with('student')->get()
                ->filter(fn (Pending $p): bool => PendingInbox::allowed($p, $user))->count();
        }

        return Pending::query()->where('transition_round_id', $round->id)->whereNotIn('kind', self::TEACHER)->count();
    }

    /**
     * Zu alte Eingaben löschen und jene, deren Anmeldung ohne Brief nicht mehr gilt: Sie leben nicht wieder auf, wenn sie später
     * wieder möglich ist. Anzahl.
     */
    public static function prune(): int
    {
        $limit = now()->subDays(self::KEEP_DAYS);
        $old = Pending::query()->where('received_at', '<', $limit);
        // bei eingeschränkter Bearbeitung des Kindes wartet das Löschen nach der Frist (EB6), wie bei den Meldungen
        $waiting = (clone $old)->whereIn('transition_student_id', RestrictionHold::tracked(RestrictionHold::STUDENTS))->get()
            ->filter(fn (Pending $p): bool => RestrictionHold::pending(RestrictionHold::STUDENTS, $p->transition_student_id, now(), $p->received_at->copy()->addDays(self::KEEP_DAYS)));
        $count = $old->whereNotIn('id', $waiting->modelKeys())->delete();
        foreach (ParentAccess::query()->whereIn('id', Pending::query()->select('parent_access_id'))->with(['guardian', 'student.round'])->get() as $access) {
            if (! self::confirmable($access, $access->guardian)) {
                $count += Pending::query()->where('parent_access_id', $access->id)->delete();
            }
        }

        return $count;
    }

    /** Alle unbestätigten Eingaben dieses Zugangs löschen (auf Brief umgestellt, neue Adresse, Widerruf). */
    public static function forget(ParentAccess $access): void
    {
        Pending::query()->where('parent_access_id', $access->id)->delete();
    }

    /** Name oder Berechtigung geändert: Was die bisherige Person gesendet hat, gilt nicht für die neue. */
    public static function forgetGuardian(string $guardianId): void
    {
        Pending::query()->whereIn('parent_access_id', ParentAccess::query()->where('transition_guardian_id', $guardianId)->select('id'))->delete();
    }

    /** Ein Nein zu Bildern hebt ein unbestätigtes Ja immer auf. */
    public static function forgetImages(string $guardianId): void
    {
        Pending::query()->where('kind', Pending::IMAGES_YES)
            ->whereIn('parent_access_id', ParentAccess::query()->where('transition_guardian_id', $guardianId)->select('id'))->delete();
    }

    /** Eine Buchung hebt den Verzicht des Kindes auf, darum auch unbestätigte Verzichte und Rücknahmen, von wem auch immer; mit `$only` nur die eigenen. */
    public static function forgetWaivers(TransitionStudent $student, ?ParentAccess $only = null): void
    {
        Pending::query()->where('transition_student_id', $student->id)->when($only !== null, fn ($q) => $q->where('parent_access_id', $only?->id))->whereIn('kind', [Pending::WAIVER, Pending::WAIVER_WITHDRAWAL])->delete();
    }

    /** Eigener unbestätigter Verzicht oder eigene Rücknahme: «waiver», «waiver_withdrawal» oder null. */
    public static function pendingWaiver(ParentAccess $access): ?string
    {
        $kind = Pending::query()->where('parent_access_id', $access->id)->whereIn('kind', [Pending::WAIVER, Pending::WAIVER_WITHDRAWAL])->value('kind');

        return is_string($kind) ? $kind : null;
    }

    public static function day(Pending $pending): string
    {
        return $pending->received_at->copy()->setTimezone('Europe/Zurich')->toDateString();
    }

    public static function deletedOn(Pending $pending): string
    {
        return $pending->received_at->copy()->addDays(self::KEEP_DAYS)->setTimezone('Europe/Zurich')->toDateString();
    }

    private static function log(string $event, ParentAccess $access, string $kind, ?Actor $actor): void
    {
        SecurityLog::record('parent_submission.'.$event, Organization::id(), [
            'parent_access_id' => $access->id, 'student_id' => $access->transition_student_id, 'kind' => $kind,
        ], null, $actor);
    }
}
