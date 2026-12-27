<?php

namespace App\Transition\Manual;

use App\Access\AccountAdministration;
use App\Models\AccessLink;
use App\Models\SendingMunicipality;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\ClassStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Klassenlehrpersonen und Schulleitungen einer Primarschulgemeinde je Einschulung durch die Sekundarschule (#596, AD48).
 * Lesen und Schreiben nur mit `organizations.write` und `invitations.write` (Auflagen 1595, 1596). Adressen nur aus den
 * Domains der Schulgemeinde, nie Freemail; Meldungen und Sicherheitsereignisse ohne Namen und Adressen.
 */
final class MunicipalityPeople
{
    public const TEACHER_ASSIGNED = 'Die Lehrperson hat noch Klassen.';

    public const TEACHER_INVITED = 'Die Lehrperson hat schon eine Einladung erhalten.';

    public const TEACHER_FOREIGN = 'Die Angaben pflegt eine andere Schulgemeinde. Hier lassen sich nur die Klassen ändern.';

    public const EMAIL_FIXED = 'Die Lehrperson ist schon eingeladen. Ihre Adresse ändert die Administration auf der Seite der Klasse.';

    private const EMAIL_TAKEN = 'Diese Adresse gehört in dieser Einschulung schon zu einer anderen Lehrperson.';

    private const HEAD_TAKEN = 'Diese Adresse ist beim Schulhaus in dieser Einschulung schon erfasst.';

    public function __construct(private readonly MunicipalityClasses $classes) {}

    /**
     * Personen je Einschulung für die Seite der Schulgemeinde.
     *
     * @param  list<string>  $roundIds
     * @return array<string, array{teachers: list<array{id: string, given_name: string, family_name: string, email: string, phone: string|null, note: string|null, lock_version: int, class_ids: list<string>, fixed_class_ids: list<string>, own: bool, email_fixed: bool, delete_blocked: string|null}>, heads: list<array{id: string, given_name: string, family_name: string, email: string, school_id: string, lock_version: int}>}>
     */
    public function overview(SendingMunicipality $municipality, array $roundIds): array
    {
        $result = [];
        foreach ($roundIds as $roundId) {
            $heads = $this->heads($municipality)->where('transition_round_id', $roundId)->orderBy('family_name')->orderBy('given_name')->get();
            $result[$roundId] = [
                'teachers' => $this->teacherRows($municipality, $roundId),
                'heads' => array_values($heads->map(fn (SendingSchoolHead $h): array => [
                    'id' => $h->id, 'given_name' => $h->given_name, 'family_name' => $h->family_name, 'email' => $h->email,
                    'school_id' => $h->sending_school_id, 'lock_version' => $h->lock_version,
                ])->all()),
            ];
        }

        return $result;
    }

    /**
     * Schon erfasste Lehrpersonen der Schulgemeinde, die der Klasse noch nicht zugeordnet sind (#633). Nur was die Auswahl
     * braucht: Zuordnen läuft über createTeacher, das eine bekannte Adresse nur zuordnet (Auflage 1721).
     *
     * @return list<array{id: string, given_name: string, family_name: string, email: string}>
     */
    public function choices(TransitionClass $class): array
    {
        return array_values($this->teachers($class->school->municipality)->where('transition_round_id', $class->transition_round_id)
            ->whereNotIn('id', TransitionClassTeacher::query()->where('transition_class_id', $class->id)->select('transition_teacher_id'))
            ->orderBy('family_name')->orderBy('given_name')->get(['id', 'given_name', 'family_name', 'email'])
            ->map(fn (TransitionTeacher $t): array => ['id' => $t->id, 'given_name' => $t->given_name, 'family_name' => $t->family_name, 'email' => $t->email])->all());
    }

    /**
     * Gibt es die Adresse in der Einschulung schon, wird nur zugeordnet; die Angaben bleiben unverändert (Auflage 502).
     *
     * @param  array{given_name: string, family_name: string, email: string, phone: string|null, note: string|null}  $data
     * @param  list<string>  $classIds
     * @return bool ob es die Lehrperson schon gab
     */
    public function createTeacher(User $user, SendingMunicipality $municipality, TransitionRound $round, array $data, array $classIds): bool
    {
        [$teacher, $existing] = $this->classes->write($municipality, $round->id, function () use ($municipality, $round, $data, $classIds): array {
            $teacher = TransitionTeacher::query()->where('transition_round_id', $round->id)
                ->where('email_normalized', TransitionTeacher::normalizeEmail($data['email']))->lockForUpdate()->first();
            $existing = $teacher instanceof TransitionTeacher;
            if (! $existing) {
                $this->assertEmailAllowed($municipality, $data['email']);
                $teacher = ManualEntry::unique('email', self::EMAIL_TAKEN, fn (): TransitionTeacher => TransitionTeacher::query()->create([
                    'transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id,
                ] + $data));
            } elseif ($classIds === []) {
                throw ValidationException::withMessages(['email' => self::EMAIL_TAKEN]);
            }
            $this->syncClasses($municipality, $teacher, $classIds, $existing);

            return [$teacher, $existing];
        });
        $this->classes->log($existing ? 'teacher_assigned' : 'teacher_created', $user, $municipality, ['round_id' => $round->id, 'teacher_id' => $teacher->id, 'class_ids' => $classIds]);

        return $existing;
    }

    /**
     * Lehrperson einer anderen Schulgemeinde: nur die Klassen dieser Schulgemeinde, nie ihre Angaben (Auflagen 502, 515).
     *
     * @param  array{given_name: string, family_name: string, email: string|null, phone: string|null, note: string|null}|null  $data  null = nur die Klassen
     * @param  list<string>  $classIds
     */
    public function updateTeacher(User $user, SendingMunicipality $municipality, string $id, ?array $data, array $classIds, mixed $lockVersion): void
    {
        $fields = $this->classes->write($municipality, $this->findTeacher($municipality, $id)->transition_round_id, function () use ($municipality, $id, $data, $classIds, $lockVersion): array {
            $teacher = $this->teacher($municipality, $id);
            $teacher->assertLockVersion($lockVersion);
            $fields = [];
            if ($data !== null && $this->isOwn($municipality, $teacher)) {
                $email = $data['email'] ?? $teacher->email;
                if (TransitionTeacher::normalizeEmail($email) !== $teacher->email_normalized) {
                    if (ManualEntry::invited($teacher)) {
                        throw ValidationException::withMessages(['email' => self::EMAIL_FIXED]);
                    }
                    $this->assertEmailAllowed($municipality, $email);
                    $teacher->email = $email;
                }
                $teacher->fill(['given_name' => $data['given_name'], 'family_name' => $data['family_name'], 'phone' => $data['phone'], 'note' => $data['note']]);
                $teacher->sending_municipality_id = $municipality->id;
                $fields = array_values(array_intersect(array_keys($teacher->getDirty()), ['given_name', 'family_name', 'phone', 'note', 'email']));
                ManualEntry::unique('email', self::EMAIL_TAKEN, fn () => $teacher->save());
            }
            $this->syncClasses($municipality, $teacher, $classIds);

            return $fields;
        });
        $this->classes->log('teacher_updated', $user, $municipality, ['teacher_id' => $id, 'fields' => $fields, 'class_ids' => $classIds]);
    }

    /** Nur ohne Klasse und ohne je erteilten Zugang, sonst gingen Links und Versandprotokoll mit (Auflage 1596). */
    public function deleteTeacher(User $user, SendingMunicipality $municipality, string $id): void
    {
        $this->classes->write($municipality, $this->findTeacher($municipality, $id)->transition_round_id, function () use ($municipality, $id): void {
            $teacher = $this->teacher($municipality, $id);
            $blocked = $this->teacherDeleteBlocked(
                $this->isOwn($municipality, $teacher),
                TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->exists(),
                ManualEntry::invited($teacher),
            );
            if ($blocked !== null) {
                throw ValidationException::withMessages(['person' => $blocked]);
            }
            $teacher->delete();
        });
        $this->classes->log('teacher_deleted', $user, $municipality, ['teacher_id' => $id]);
    }

    /** @param  array{given_name: string, family_name: string, email: string}  $data */
    public function createHead(User $user, SendingMunicipality $municipality, TransitionRound $round, string $schoolId, array $data): void
    {
        $head = $this->classes->write($municipality, $round->id, function () use ($municipality, $round, $schoolId, $data): SendingSchoolHead {
            $school = $this->classes->chosenSchool($municipality, $schoolId);
            $this->assertEmailAllowed($municipality, $data['email']);

            return ManualEntry::unique('email', self::HEAD_TAKEN, fn (): SendingSchoolHead => SendingSchoolHead::query()->create([
                'transition_round_id' => $round->id, 'sending_school_id' => $school->id,
            ] + $data));
        });
        $this->classes->log('school_head_created', $user, $municipality, ['round_id' => $round->id, 'school_head_id' => $head->id]);
    }

    /** @param  array{given_name: string, family_name: string, email: string}  $data */
    public function updateHead(User $user, SendingMunicipality $municipality, string $id, string $schoolId, array $data, mixed $lockVersion): void
    {
        $fields = $this->classes->write($municipality, $this->heads($municipality)->whereKey($id)->firstOrFail()->transition_round_id, function () use ($municipality, $id, $schoolId, $data, $lockVersion): array {
            $head = $this->head($municipality, $id);
            $head->assertLockVersion($lockVersion);
            $school = $this->classes->chosenSchool($municipality, $schoolId);
            if (TransitionTeacher::normalizeEmail($data['email']) !== $head->email_normalized) {
                $this->assertEmailAllowed($municipality, $data['email']);
            }
            $head->fill(['sending_school_id' => $school->id] + $data);
            $fields = array_values(array_intersect(array_keys($head->getDirty()), ['sending_school_id', 'given_name', 'family_name', 'email']));
            ManualEntry::unique('email', self::HEAD_TAKEN, fn () => $head->save());

            return $fields;
        });
        $this->classes->log('school_head_updated', $user, $municipality, ['school_head_id' => $id, 'fields' => $fields]);
    }

    /** Schulleitung dieser Schulgemeinde in dieser Einschulung, sonst 404. */
    public function assertHeadOfRound(SendingMunicipality $municipality, string $id, string $roundId): void
    {
        $this->heads($municipality)->where('transition_round_id', $roundId)->whereKey($id)->firstOrFail();
    }

    /** @return list<array{id: string, school_id: string, given_name: string, family_name: string, email: string, lock_version: int}> */
    public function headRows(SendingMunicipality $municipality, string $roundId): array
    {
        return array_values($this->heads($municipality)->where('transition_round_id', $roundId)->orderBy('family_name')->orderBy('given_name')->get()
            ->map(fn (SendingSchoolHead $h): array => [
                'id' => $h->id, 'school_id' => $h->sending_school_id, 'given_name' => $h->given_name, 'family_name' => $h->family_name,
                'email' => $h->email, 'lock_version' => $h->lock_version,
            ])->all());
    }

    public function deleteHead(User $user, SendingMunicipality $municipality, string $id): void
    {
        $this->classes->write($municipality, $this->heads($municipality)->whereKey($id)->firstOrFail()->transition_round_id, function () use ($municipality, $id): void {
            $head = $this->head($municipality, $id);
            $head->delete();
        });
        $this->classes->log('school_head_deleted', $user, $municipality, ['school_head_id' => $id]);
    }

    /**
     * @return list<array{id: string, given_name: string, family_name: string, email: string, phone: string|null, note: string|null, lock_version: int, class_ids: list<string>, fixed_class_ids: list<string>, own: bool, email_fixed: bool, delete_blocked: string|null}>
     */
    private function teacherRows(SendingMunicipality $municipality, string $roundId): array
    {
        $teachers = $this->teachers($municipality)->where('transition_round_id', $roundId)->orderBy('family_name')->orderBy('given_name')->get();
        $assigned = TransitionClassTeacher::query()->whereIn('transition_teacher_id', $teachers->pluck('id'))->get()->groupBy('transition_teacher_id');
        $links = AccessLink::query()->whereIn('transition_teacher_id', $teachers->pluck('id'))
            ->get(['id', 'transition_teacher_id', 'transition_class_id', 'revoked_at'])->groupBy('transition_teacher_id');
        $classes = $this->municipalityClasses($municipality, $roundId)->get(['id', 'status']);
        $classIds = $classes->pluck('id')->all();
        $submitted = $classes->where('status', ClassStatus::Submitted)->pluck('id')->all();

        return array_values($teachers->map(function (TransitionTeacher $teacher) use ($municipality, $assigned, $links, $classIds, $submitted): array {
            /** @var Collection<int, TransitionClassTeacher> $rows */
            $rows = $assigned->get($teacher->id, collect());
            /** @var Collection<int, AccessLink> $own */
            $own = $links->get($teacher->id, collect());
            $elsewhere = $rows->contains(fn (TransitionClassTeacher $r): bool => ! in_array($r->transition_class_id, $classIds, true));
            $mine = $teacher->sending_municipality_id === $municipality->id || ($teacher->sending_municipality_id === null && ! $elsewhere);
            $current = $rows->filter(fn (TransitionClassTeacher $r): bool => in_array($r->transition_class_id, $classIds, true));

            return [
                'id' => $teacher->id,
                'given_name' => $teacher->given_name,
                'family_name' => $teacher->family_name,
                'email' => $teacher->email,
                'phone' => $teacher->phone,
                'note' => $teacher->note,
                'lock_version' => $teacher->lock_version,
                'class_ids' => array_values($current->map(fn (TransitionClassTeacher $r): string => $r->transition_class_id)->all()),
                // abgeschlossene Klassen und Klassen mit einem Zugang, der nicht widerrufen ist: nicht lösbar
                'fixed_class_ids' => array_values($current->map(fn (TransitionClassTeacher $r): string => $r->transition_class_id)
                    ->filter(fn (string $id): bool => in_array($id, $submitted, true) || $own->contains(fn (AccessLink $l): bool => $l->transition_class_id === $id && $l->revoked_at === null))->all()),
                'own' => $mine,
                'email_fixed' => $own->isNotEmpty(),
                'delete_blocked' => $this->teacherDeleteBlocked($mine, $rows->isNotEmpty(), $own->isNotEmpty()),
            ];
        })->all());
    }

    private function teacherDeleteBlocked(bool $own, bool $assigned, bool $invited): ?string
    {
        return match (true) {
            ! $own => self::TEACHER_FOREIGN,
            $invited => self::TEACHER_INVITED,
            $assigned => self::TEACHER_ASSIGNED,
            default => null,
        };
    }

    /**
     * Klassen dieser Schulgemeinde zuordnen und lösen; Klassen anderer Schulgemeinden bleiben. Mit einem Zugang, der nicht
     * widerrufen ist, lässt sich nicht lösen (wie Auflage 509).
     *
     * @param  list<string>  $classIds
     */
    private function syncClasses(SendingMunicipality $municipality, TransitionTeacher $teacher, array $classIds, bool $addOnly = false): void
    {
        $classes = $this->municipalityClasses($municipality, $teacher->transition_round_id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($classes->only($classIds)->count() !== count($classIds)) {
            throw ValidationException::withMessages(['class_ids' => 'Bitte nur Klassen dieser Schulgemeinde wählen.']);
        }
        $rows = TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->whereIn('transition_class_id', $classes->keys())->get()->keyBy('transition_class_id');
        $added = array_values(array_diff($classIds, $rows->keys()->all()));
        $removed = $addOnly ? [] : array_values(array_diff($rows->keys()->all(), $classIds));
        if ($added === [] && $removed === []) {
            return;
        }
        if ($classes->only([...$added, ...$removed])->contains(fn (TransitionClass $c): bool => $c->status === ClassStatus::Submitted)) {
            throw ValidationException::withMessages(['class_ids' => 'Eine der Klassen ist abgeschlossen. Ihre Lehrpersonen lassen sich nicht mehr ändern.']);
        }
        if (AccessLink::query()->whereIn('transition_class_id', $removed)->where('transition_teacher_id', $teacher->id)->whereNull('revoked_at')->exists()) {
            throw ValidationException::withMessages(['class_ids' => 'Die Lehrperson ist für eine der Klassen schon eingeladen. Bitte zuerst den Zugang auf der Seite der Klasse widerrufen.']);
        }
        foreach ($removed as $classId) {
            $rows->get($classId)?->delete();
        }
        foreach ($added as $classId) {
            TransitionClassTeacher::query()->create(['transition_class_id' => $classId, 'transition_teacher_id' => $teacher->id]);
        }
        // Zuordnung zählt zum Stand der Lehrperson: eine zweite offene Maske überschreibt sie nicht unbemerkt
        TransitionTeacher::query()->whereKey($teacher->id)->increment('lock_version');
    }

    /** @return Builder<TransitionClass> */
    private function municipalityClasses(SendingMunicipality $municipality, string $roundId): Builder
    {
        return TransitionClass::query()->where('transition_round_id', $roundId)->where('sending_municipality_id', $municipality->id);
    }

    /** @return Builder<TransitionTeacher> an die Schulgemeinde gebunden oder einer ihrer Klassen zugeordnet */
    private function teachers(SendingMunicipality $municipality): Builder
    {
        return TransitionTeacher::query()->where(fn (Builder $q) => $q->where('sending_municipality_id', $municipality->id)
            ->orWhereIn('id', TransitionClassTeacher::query()->select('transition_teacher_id')->whereIn('transition_class_id',
                TransitionClass::query()->where('sending_municipality_id', $municipality->id)->select('id'))));
    }

    /** Wie teacher(), ohne Sperre: zum Prüfen der Eingabe und um die Einschulung zuerst zu sperren. */
    public function findTeacher(SendingMunicipality $municipality, string $id): TransitionTeacher
    {
        return $this->teachers($municipality)->whereKey($id)->firstOrFail();
    }

    /** Lehrperson dieser Schulgemeinde, sonst 404. */
    private function teacher(SendingMunicipality $municipality, string $id): TransitionTeacher
    {
        return $this->teachers($municipality)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** Ältere Lehrpersonen ohne Schulgemeinde gehören dazu, wenn sie nur hier Klassen haben (Auflage 515). */
    public function isOwn(SendingMunicipality $municipality, TransitionTeacher $teacher): bool
    {
        return $teacher->sending_municipality_id === $municipality->id
            || ($teacher->sending_municipality_id === null && ! TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)
                ->whereNotIn('transition_class_id', $this->municipalityClasses($municipality, $teacher->transition_round_id)->select('id'))->exists());
    }

    private function head(SendingMunicipality $municipality, string $id): SendingSchoolHead
    {
        return $this->heads($municipality)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<SendingSchoolHead> */
    private function heads(SendingMunicipality $municipality): Builder
    {
        return SendingSchoolHead::query()->whereIn('sending_school_id', $municipality->schools()->select('id'));
    }

    /** Dienstliche Adresse: nie Freemail; hat die Schulgemeinde Domains, nur aus diesen. Die Meldung nennt die Adresse nicht. */
    private function assertEmailAllowed(SendingMunicipality $municipality, string $email): void
    {
        $domain = TeacherEmailDomains::domain($email);
        $allowed = TeacherEmailDomains::ofMunicipality($municipality);
        if (in_array($domain, AccountAdministration::FREEMAIL_DOMAINS, true)
            || ($allowed !== [] && ! array_any($allowed, fn (string $a): bool => $domain === $a || str_ends_with($domain, '.'.$a)))) {
            throw ValidationException::withMessages(['email' => 'Bitte die dienstliche Adresse verwenden.'.($allowed === [] ? '' : ' Erlaubt: '.implode(', ', $allowed).'.')]);
        }
    }
}
