<?php

namespace App\Transition\Lists;

use App\Access\AccountRights;
use App\Http\Controllers\Primar\MunicipalityController;
use App\Models\AccessLink;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Manual\MunicipalityPeople;
use Illuminate\Support\Str;

/**
 * Personal einer Schulgemeinde in einer Einschulung als Tabelle (#1029, U187, Auflage 2639): Klassenlehrpersonen, Schulleitungen und
 * Schulverwaltung. Dienstliche Angaben; die Notiz einer Lehrperson nie in der Datei (505) und nur, wenn sie zu dieser Schulgemeinde gehört
 * (502). Kein Datum der letzten Anmeldung und weder «Ansprechperson für» noch Notiz der Schulverwaltung (430).
 *
 * @phpstan-import-type Column from StudentTable
 * @phpstan-import-type Row from StudentTable
 */
final class StaffTable
{
    private const COLUMNS = [
        'family_name' => ['Name', 'text', true],
        'given_name' => ['Vorname', 'text', true],
        'role' => ['Funktion', 'text', true],
        'function_title' => ['Bezeichnung der Funktion', 'text', false],
        'school' => ['Schulhaus', 'text', true],
        'classes' => ['Klassen', 'text', true],
        'students' => ['Lernende', 'number', false],
        'email' => ['E-Mail', 'text', true],
        'phone' => ['Telefon', 'text', true],
        'access' => ['Zugang', 'text', true],
        'note' => ['Notiz', 'text', false],
    ];

    public function __construct(private readonly MunicipalityPeople $people) {}

    /** @return array{columns: list<Column>, rows: list<Row>} */
    public function read(SendingMunicipality $municipality, TransitionRound $round, bool $export): array
    {
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)->where('sending_municipality_id', $municipality->id)->with('school')->get()->keyBy('id');
        $counts = TransitionStudent::query()->entering()->where('transition_round_id', $round->id)->whereIn('transition_class_id', $classes->keys())->toBase()
            ->selectRaw('transition_class_id, count(*) as total')->groupBy('transition_class_id')->pluck('total', 'transition_class_id');
        $schools = $municipality->schools()->pluck('name', 'id');
        $people = $this->people->overview($municipality, [$round->id])[$round->id];
        $access = self::access(array_column($people['teachers'], 'id'), array_values($classes->keys()->all()));

        $rows = [];
        foreach ($people['teachers'] as $teacher) {
            $own = $classes->only($teacher['class_ids']);
            $rows[] = self::row($teacher['id'], [
                'family_name' => $teacher['family_name'], 'given_name' => $teacher['given_name'], 'role' => 'Klassenlehrperson',
                'school' => $own->map(fn (TransitionClass $c): string => $c->school->name)->unique()->sort()->implode(', '),
                'classes' => $own->pluck('name')->sort(SORT_NATURAL)->implode(', '),
                'students' => (int) $own->pluck('id')->sum(fn (string $id): int => (int) ($counts[$id] ?? 0)),
                'email' => $teacher['email'], 'phone' => $teacher['phone'],
                'access' => $access[$teacher['id']] ?? 'kein Zugang',
                'note' => $teacher['own'] ? $teacher['note'] : null,
            ]);
        }
        foreach ($people['heads'] as $head) {
            $rows[] = self::row($head['id'], [
                'family_name' => $head['family_name'], 'given_name' => $head['given_name'], 'role' => 'Schulleitung',
                'school' => $schools[$head['school_id']] ?? null, 'email' => $head['email'], 'access' => 'kein Zugang',
            ]);
        }
        foreach (AccountRights::primaryOffices()->where('sending_municipality_id', $municipality->id)->with('primaryProfile')->get() as $user) {
            $profile = $user->primaryProfile;
            $rows[] = self::row($user->id, [
                // ältere Konten ohne Profil: Name als Ganzes
                'family_name' => $profile->family_name ?? $user->name, 'given_name' => $profile?->given_name, 'role' => 'Schulverwaltung',
                'function_title' => $profile?->function_title, 'email' => $user->email, 'phone' => $profile?->phone_direct,
                'access' => self::status($user),
            ]);
        }
        usort($rows, fn (array $a, array $b): int => self::key($a) <=> self::key($b));
        $columns = $export ? array_diff_key(self::COLUMNS, ['note' => true]) : self::COLUMNS;

        return [
            'columns' => array_map(fn (string $key, array $c): array => ['key' => $key, 'label' => $c[0], 'type' => $c[1], 'main' => $c[2]], array_keys($columns), array_values($columns)),
            'rows' => $export ? array_map(fn (array $row): array => array_diff_key($row, ['note' => true]), $rows) : $rows,
        ];
    }

    /**
     * Zugang zu den Klassen dieser Schulgemeinde: Link oder EduKSX-Ident.
     *
     * @param  list<string>  $teachers
     * @param  list<string>  $classes
     * @return array<string, string>
     */
    private static function access(array $teachers, array $classes): array
    {
        $result = [];
        foreach (AccessLink::query()->whereIn('transition_teacher_id', $teachers)->whereIn('transition_class_id', $classes)->get()->groupBy('transition_teacher_id') as $id => $links) {
            $open = $links->filter(fn (AccessLink $l): bool => $l->revoked_at === null && $l->locked_at === null && $l->expires_at->isFuture());
            $result[(string) $id] = match (true) {
                $open->contains(fn (AccessLink $l): bool => $l->last_used_at !== null) => 'aktiv',
                $open->isNotEmpty() => 'eingeladen',
                $links->contains(fn (AccessLink $l): bool => $l->revoked_at === null && $l->locked_at !== null) => 'gesperrt',
                default => 'kein Zugang',
            };
        }
        foreach (TransitionAccesses::usable(TransitionAssignmentBinding::query())->whereIn('transition_teacher_id', $teachers)->whereIn('transition_class_id', $classes)->get() as $binding) {
            $result[$binding->transition_teacher_id] = $binding->user_id !== null ? 'aktiv' : 'eingeladen';
        }

        return $result;
    }

    private static function status(User $user): string
    {
        return match (MunicipalityController::status($user)) {
            'active' => 'aktiv',
            'disabled' => 'gesperrt',
            'paused' => 'kein Zugang',
            'pending' => 'wartet auf Bestätigung',
            default => 'eingeladen',
        };
    }

    /**
     * @param  Row  $values
     * @return Row
     */
    private static function row(string $id, array $values): array
    {
        return ['id' => $id] + array_replace(array_fill_keys(array_keys(self::COLUMNS), null), $values);
    }

    /** @param  Row  $row */
    private static function key(array $row): string
    {
        return Str::lower(Str::ascii($row['family_name'].' '.$row['given_name'])).$row['id'];
    }
}
