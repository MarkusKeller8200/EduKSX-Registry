<?php

namespace App\Transition\Parents\Reports;

use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rückmeldungen der Eltern als Posteingang (#658): je Feld eine Meldung, die Angaben zu einer neuen zweiten Person sind
 * zusammen eine Meldung. Offene mit bisherigem und gemeldetem Wert, entschiedene ohne Wert (geleert, Auflage 741) und
 * ohne Namen der entscheidenden Person.
 *
 * @phpstan-type Message array{id: string, items: list<string>, kind: string, url: string, student_id: string, student: string, class_name: string, label: string, person: string|null, relation: string|null, reported_on: string|null, blocked: string|null, related: list<string>, changes: list<array{field: string, label: string, current: string|null, reported: string|null}>}
 * @phpstan-type Decided array{id: string, student: string, class_name: string, label: string, person: string|null, decision: string, decided_at: string|null, waiting: bool}
 */
final class ParentReportInbox
{
    private const ADDRESS = ['street_address', 'postal_code', 'locality'];

    /** @var array<string, string> Art der Änderung, wo die Bezeichnung des Feldes allein nicht genügt */
    private const LABELS = [
        'phone' => 'Telefonnummer',
        'mobile_phone' => 'Telefonnummer',
        'email' => 'E-Mail-Adresse',
        'last_name' => 'Name der erziehungsberechtigten Person',
        'first_name' => 'Vorname der erziehungsberechtigten Person',
    ];

    /** @return list<Message> älteste zuerst, Meldungen zum gleichen Kind nacheinander */
    public static function open(TransitionRound $round): array
    {
        $items = self::items($round)->where('status', ParentReportItem::OPEN)->with('student.guardians')->orderBy('created_at')->orderBy('id')->get()->toBase();
        $addresses = $items->filter(fn (ParentReportItem $i): bool => self::isAddress($i))->groupBy('transition_student_id');

        return array_values(self::grouped($items->groupBy('transition_student_id')->flatten(1))->map(function (Collection $group) use ($addresses): array {
            /** @var ParentReportItem $first */
            $first = $group->first();
            $second = $first->target === ParentReports::SECOND_GUARDIAN;
            $student = $first->student;
            $related = self::isAddress($first)
                ? $addresses->get($student->id, collect())->reject(fn (ParentReportItem $i): bool => $i->id === $first->id)->map(fn (ParentReportItem $i): string => self::label($i))->values()->all()
                : [];

            return [
                'id' => $second ? 'zweite-person-'.$student->id : $first->id,
                'items' => array_values($group->map(fn (ParentReportItem $i): string => $i->id)->all()),
                'kind' => match (true) {
                    $second => 'second_guardian',
                    self::isAddress($first) => 'address',
                    in_array($first->field, ['email', 'phone', 'mobile_phone'], true) => $first->field === 'email' ? 'email' : 'phone',
                    default => 'person',
                },
                'url' => $second ? "/verwaltung/kinder/{$student->id}/elternmeldungen/zweite-person" : "/verwaltung/elternmeldungen/{$first->id}",
                'student_id' => $student->id,
                'reported_on' => $first->created_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                // Zweite Person nicht mehr erfassbar: Übernehmen ginge nicht (ParentReports::apply)
                'blocked' => $second && $first->transition_guardian_id === null && $student->guardians->count() >= TransitionGuardian::MAX
                    ? 'Für dieses Kind sind inzwischen zwei erziehungsberechtigte Personen erfasst. Übernehmen ist nicht mehr möglich.' : null,
                'related' => array_values($related),
                'changes' => array_values($group->sortBy(fn (ParentReportItem $i): int => (int) array_search($i->field, array_keys(ParentReports::fields($i->target)), true))
                    ->map(fn (ParentReportItem $i): array => [
                        'field' => $i->field,
                        'label' => ParentReports::fields($i->target)[$i->field] ?? $i->field,
                        'current' => ParentReports::currentValue($i),
                        'reported' => ParentReports::display($i->field, $i->new_value),
                    ])->all()),
                'relation' => $first->target === ParentReports::GUARDIAN ? $first->guardian?->relationship_type->label() : null,
            ] + self::subject($first);
        })->all());
    }

    /** @return list<Decided> neueste zuerst */
    public static function decided(TransitionRound $round): array
    {
        $items = self::items($round)->where('status', '<>', ParentReportItem::OPEN)
            // auch ohne Lösch-Lauf nicht länger sichtbar (Auflage 1781)
            ->where('decided_at', '>=', now()->subDays(ParentReports::RETENTION_DAYS))->orderByDesc('decided_at')->orderBy('id')->get()->toBase();
        $emails = $items->filter(fn (ParentReportItem $i): bool => self::isAcceptedEmail($i))->pluck('transition_guardian_id')->unique()->values()->all();
        $accesses = ParentAccess::query()->whereIn('transition_guardian_id', $emails)->get()->keyBy('transition_guardian_id');

        return array_values(self::grouped($items)->map(function (Collection $group) use ($accesses): array {
            /** @var ParentReportItem $first */
            $first = $group->first();
            $access = self::isAcceptedEmail($first) ? $accesses->get($first->transition_guardian_id) : null;

            return [
                'id' => $first->id,
                'decision' => $first->status,
                'decided_at' => $first->decided_at?->toIso8601String(),
                // übernommene neue Adresse: gilt erst nach der Bestätigung durch die Person (E1a)
                'waiting' => $access !== null && $first->guardian !== null && $access->revoked_at === null && $access->no_access_at === null
                    && ! ParentAccessService::confirmed($access, $first->guardian),
            ] + self::subject($first);
        })->all());
    }

    /** @return Builder<ParentReportItem> */
    private static function items(TransitionRound $round): Builder
    {
        return ParentReportItem::query()->where('transition_round_id', $round->id)->with(['student.transitionClass.school', 'guardian']);
    }

    /**
     * Angaben zu einer zweiten Person zusammenfassen: offene je Kind, entschiedene je Kind und Entscheid.
     *
     * @param  Collection<int, ParentReportItem>  $items
     * @return Collection<string, Collection<int, ParentReportItem>>
     */
    private static function grouped(Collection $items): Collection
    {
        return $items->groupBy(fn (ParentReportItem $i): string => $i->target === ParentReports::SECOND_GUARDIAN
            ? implode('|', [$i->transition_student_id, $i->status, $i->decided_at instanceof Carbon ? $i->decided_at->getTimestamp() : ''])
            : $i->id);
    }

    /** @return array{student: string, class_name: string, label: string, person: string|null} */
    private static function subject(ParentReportItem $item): array
    {
        $guardian = $item->target === ParentReports::GUARDIAN ? $item->guardian : null;
        $class = $item->student->transitionClass;

        return [
            'student' => trim($item->student->given_name.' '.$item->student->family_name),
            // gleiche Klassennamen gibt es in mehreren Schulhäusern
            'class_name' => $class === null ? '–' : $class->name.', '.$class->school->name,
            'label' => self::label($item),
            'person' => $guardian !== null ? trim(($guardian->first_name ?? '').' '.$guardian->last_name) : null,
        ];
    }

    private static function label(ParentReportItem $item): string
    {
        return $item->target === ParentReports::SECOND_GUARDIAN
            ? 'Zweite erziehungsberechtigte Person'
            : self::LABELS[$item->field] ?? ParentReports::fields($item->target)[$item->field] ?? $item->field;
    }

    private static function isAddress(ParentReportItem $item): bool
    {
        return $item->target === ParentReports::STUDENT && in_array($item->field, self::ADDRESS, true);
    }

    private static function isAcceptedEmail(ParentReportItem $item): bool
    {
        return $item->target === ParentReports::GUARDIAN && $item->field === 'email' && $item->status === ParentReportItem::ACCEPTED;
    }
}
