<?php

namespace App\Access;

use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\NameSearch;
use App\Transition\Access\ClassAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionAccesses;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\RoundStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Benutzerverwaltung: Personen, die sich ohne Konto der Registry anmelden (#1051). Klassenlehrpersonen mit Link oder über EduKSX-Ident, Eltern mit
 * Link und Code. Nur zum Verwalten der Zugänge, kein Verzeichnis und keine Auskunft. Was hier nicht erscheinen darf, fehlt schon vor
 * Suche und Zählung.
 *
 * @phpstan-type Teacher array{id: string, name: string, email: string, class_name: string, school: string, round: string, via: string, state: string, href: string, can_unlock: bool, can_revoke: bool}
 * @phpstan-type Guardian array{id: string, name: string, round: string, state: string, href: string}
 */
final class AccessRegister
{
    public const PER_PAGE = 50;

    /** Ohne Angabe zur Nutzung: Ob sich jemand schon angemeldet hat, steht nur auf der Seite des Zugangs */
    public const STATES = ['usable', 'locked', 'revoked', 'unusable'];

    /** Zugänge über EduKSX-Ident zeigt nur, wer sie verwaltet («Zugänge im Übertritt») */
    public const IDENT_RIGHT = 'transition_assignments.grant';

    /**
     * Je Klasse und Lehrperson der neueste Link, dazu Bindungen über EduKSX-Ident. Ohne Notiz, Versand und Stand eines Codes.
     *
     * @return LengthAwarePaginator<int, Teacher>
     */
    public static function teachers(User $user, string $search, ?string $state, ?string $round, int $page): LengthAwarePaginator
    {
        $classes = TransitionClass::query()->whereIn('transition_round_id', TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)
            ->when($round !== null, fn (Builder $q) => $q->whereKey($round))->select('id'))->select('id');
        $ident = AccountRights::has($user, self::IDENT_RIGHT);
        // Wechsel vom Link zu EduKSX-Ident: Der widerrufene Link fehlt, sonst stünde die Person zweimal da. Ohne das Recht bleibt er stehen.
        $bound = ! $ident ? [] : TransitionAssignmentBinding::query()->whereIn('transition_class_id', $classes)->get(['transition_class_id', 'transition_teacher_id'])
            ->map(fn (TransitionAssignmentBinding $b): string => $b->transition_class_id.'|'.$b->transition_teacher_id)->flip()->all();
        $rows = [];
        $links = AccessLink::query()->whereIn('transition_class_id', $classes)->with(['teacher', 'transitionClass.round', 'transitionClass.school'])
            ->orderByDesc('created_at')->orderByDesc('id')->get()->unique(fn (AccessLink $l): string => $l->transition_class_id.'|'.$l->transition_teacher_id);
        foreach ($links as $link) {
            $open = $link->revoked_at === null;
            if (! $open && isset($bound[$link->transition_class_id.'|'.$link->transition_teacher_id])) {
                continue;
            }
            $rows[] = self::teacher($link->id, $link->teacher, $link->transitionClass, 'link', match (true) {
                ! $open => 'revoked',
                $link->locked_at !== null => 'locked',
                ! InvitationService::usable($link) => 'unusable',
                default => 'usable',
            }, "/verwaltung/klassen/{$link->transition_class_id}", $link->locked_at !== null && InvitationService::usable($link), $open);
        }
        if ($ident) {
            $usable = TransitionAccesses::usable(TransitionAssignmentBinding::query())->pluck('id')->flip();
            foreach (TransitionAssignmentBinding::query()->whereIn('transition_class_id', $classes)->with(['teacher', 'transitionClass.round', 'transitionClass.school'])->get() as $binding) {
                $rows[] = self::teacher($binding->id, $binding->teacher, $binding->transitionClass, 'ident', match (true) {
                    ! TeacherAccounts::active() || ! $usable->has($binding->id) || ! $binding->transitionClass->round->isAccessible() => 'unusable',
                    default => 'usable',
                }, '/verwaltung/uebertritt-zugaenge', false, false);
            }
        }

        return self::page($rows, $search, $state, $page);
    }

    /**
     * Erziehungsberechtigte mit Elternzugang, ohne Kind, Klasse, Schulhaus und Adresse. Es fehlen: Vermerk «kein Elternzugang», ohne elterliche
     * Sorge, nicht eintretende Kinder, geschlossene oder wieder geöffnete Einschulungen und, was das Konto beim Kind nicht sieht.
     * Gleiche Namen bleiben einzeln: Ein Zusammenzug zeigte Geschwister.
     *
     * @return LengthAwarePaginator<int, Guardian>
     */
    public static function parents(User $user, string $search, ?string $state, ?string $round, int $page): LengthAwarePaginator
    {
        $students = HouseScope::sight($user, 'parent_access.write')->students(TransitionStudent::query())->whereNull('not_entering_at')
            ->when($round !== null, fn (Builder $q) => $q->where('transition_round_id', $round));
        if (! AccountRights::has($user, 'transition_rounds.write')) {
            $students->whereNull('contact_protected_at');
        }
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students->select('transition_students.id'))->whereNull('no_access_at')
            ->with(['guardian', 'student.round', 'student.guardians'])->get();
        $rows = [];
        foreach ($accesses as $access) {
            $guardian = $access->guardian->setRelation('student', $access->student);
            if ($guardian->authority === GuardianAuthority::None || ! ParentAccessService::studentOpen($access->student)) {
                continue;
            }
            $name = trim(($guardian->first_name ?? '').' '.$guardian->last_name);
            $rows[] = [
                'sort' => NameSearch::sortKey((string) $guardian->last_name, $name),
                'row' => [
                    'id' => $access->id,
                    'name' => $name,
                    'round' => $access->student->round->name,
                    // grober Zustand: Was genau fehlt, steht erst auf der Seite des Zugangs
                    'state' => match (true) {
                        $access->locked_at !== null => 'locked',
                        $access->revoked_at !== null => 'revoked',
                        ! ParentAccessService::usable($access) => 'unusable',
                        default => 'usable',
                    },
                    // Kennung im Fragment: steht in keinem Zugriffsprotokoll
                    'href' => "/verwaltung/einschulungen/{$access->student->transition_round_id}/elternzugaenge#zugang-{$access->id}",
                ],
            ];
        }

        return self::page($rows, $search, $state, $page);
    }

    /** @return list<array{value: string, label: string}> Einschulungen zum Filtern */
    public static function rounds(): array
    {
        return array_values(TransitionRound::query()->where('status', '!=', RoundStatus::Closed->value)->orderByDesc('school_year_start')->orderBy('name')->get()
            ->map(fn (TransitionRound $round): array => ['value' => $round->id, 'label' => $round->name])->all());
    }

    /** @return array{sort: string, row: Teacher} */
    private static function teacher(string $id, TransitionTeacher $teacher, TransitionClass $class, string $via, string $state, string $href, bool $unlock, bool $revoke): array
    {
        $name = ClassAccesses::name($teacher);

        return [
            'sort' => NameSearch::sortKey($teacher->family_name, $name).' '.$class->name,
            'row' => [
                'id' => $id, 'name' => $name, 'email' => $teacher->email, 'class_name' => $class->name, 'school' => $class->school->name, 'round' => $class->round->name,
                'via' => $via, 'state' => $state, 'href' => $href, 'can_unlock' => $unlock, 'can_revoke' => $revoke,
            ],
        ];
    }

    /**
     * @template T of array{id: string, name: string, state: string, email?: string, ...}
     *
     * @param  list<array{sort: string, row: T}>  $rows
     * @return LengthAwarePaginator<int, T>
     */
    private static function page(array $rows, string $search, ?string $state, int $page): LengthAwarePaginator
    {
        $words = NameSearch::words($search);
        $rows = array_values(array_filter($rows, fn (array $entry): bool => ($state === null || $entry['row']['state'] === $state)
            && NameSearch::matches($words, $entry['row']['name'], (string) ($entry['row']['email'] ?? ''))));
        usort($rows, fn (array $a, array $b): int => [$a['sort'], $a['row']['id']] <=> [$b['sort'], $b['row']['id']]);
        $total = count($rows);
        $page = max(1, min($page, (int) ceil($total / self::PER_PAGE)));

        return new LengthAwarePaginator(array_column(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), 'row'), $total, self::PER_PAGE, $page);
    }
}
