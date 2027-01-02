<?php

namespace App\Transition\Parents\Reports;

use App\Access\AccountRights;
use App\Models\ParentAccess;
use App\Models\ParentPersonInvitation;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Details\DetailRights;
use App\Transition\ReadLog;
use App\Transition\SocialSecurityNumbers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rückmeldungen der Eltern als Posteingang (#658): je Feld eine Meldung, die Angaben zu einer neuen zweiten Person sind
 * zusammen eine Meldung. Offene mit bisherigem und gemeldetem Wert, entschiedene ohne Wert (geleert, Auflage 741) und
 * ohne Namen der entscheidenden Person.
 *
 * @phpstan-type Message array{id: string, items: list<string>, kind: string, url: string, student_id: string, student: string, class_name: string, label: string, person: string|null, relation: string|null, reported_on: string|null, blocked: string|null, related: list<string>, reveals: bool, invited: bool, without_letter: bool, changes: list<array{field: string, label: string, current: string|null, reported: string|null}>}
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
    public static function open(TransitionRound $round, User $user): array
    {
        $items = self::items($round)->where('status', ParentReportItem::OPEN)->with(['student.guardians', 'student.details'])->orderBy('created_at')->orderBy('id')->get()->toBase();
        $addresses = $items->filter(fn (ParentReportItem $i): bool => self::isAddress($i))->groupBy(self::addressKey(...));
        $locked = self::locked($items, $user);
        // ohne Zugang heisst auch: Zugang inzwischen gelöscht. Dann gibt es die Einladung nicht mehr
        $invited = ParentPersonInvitation::query()->where('transition_round_id', $round->id)->where('status', ParentPersonInvitation::SUBMITTED)->pluck('id', 'transition_student_id')->all();

        return array_values(self::grouped($items->groupBy('transition_student_id')->flatten(1))->map(function (Collection $group) use ($addresses, $locked, $invited): array {
            /** @var ParentReportItem $first */
            $first = $group->first();
            $second = $first->target === ParentReports::SECOND_GUARDIAN;
            $student = $first->student;
            $related = self::isAddress($first)
                ? $addresses->get(self::addressKey($first), collect())->reject(fn (ParentReportItem $i): bool => $i->id === $first->id)->map(fn (ParentReportItem $i): string => self::label($i))->values()->all()
                : [];

            return [
                'id' => $second ? 'zweite-person-'.$student->id : $first->id,
                'items' => array_values($group->map(fn (ParentReportItem $i): string => $i->id)->all()),
                'kind' => match (true) {
                    $second => 'second_guardian',
                    DetailFields::isNote($first->target, $first->field) => 'note',
                    $first->target === ParentReports::STUDENT && $first->field === 'email', $first->field === 'work_email' => 'person',
                    self::isAddress($first) => 'address',
                    in_array($first->field, ['email', 'phone', 'mobile_phone', 'work_phone'], true) => $first->field === 'email' ? 'email' : 'phone',
                    default => 'person',
                },
                'url' => $second ? "/verwaltung/kinder/{$student->id}/elternmeldungen/zweite-person" : "/verwaltung/elternmeldungen/{$first->id}",
                'student_id' => $student->id,
                'reported_on' => $first->created_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                // Zweite Person nicht mehr erfassbar: Übernehmen ginge nicht (ParentReports::apply)
                'blocked' => $second && $first->transition_guardian_id === null && $student->guardians->count() >= TransitionGuardian::MAX
                    ? 'Für dieses Kind sind inzwischen zwei erziehungsberechtigte Personen erfasst. Übernehmen ist nicht mehr möglich.' : (isset($locked[$first->id]) ? ParentReports::NO_RIGHT : null),
                'related' => array_values($related),
                // nach dem Übernehmen gilt eine Adresse neu als gleich: vorher nachfragen (#841, Auflage 2216)
                'reveals' => self::isAddress($first) && self::newSameHome($first, $student),
                // mit Link und Code selbst eingetragen (#846, Auflage 2219)
                'invited' => $second && $first->parent_access_id === null && isset($invited[$student->id]),
                // ohne Brief gesendet: vor dem Übernehmen bei der Person nachfragen (#1046)
                'without_letter' => $first->without_letter,
                'changes' => array_values($group->sortBy(fn (ParentReportItem $i): int => (int) array_search($i->field, array_keys(ParentReports::fields($i->target)), true))
                    ->map(fn (ParentReportItem $i): array => [
                        'field' => $i->field,
                        'label' => ParentReports::fields($i->target)[$i->field] ?? $i->field,
                        'current' => isset($locked[$i->id]) ? null : ParentReports::currentValue($i),
                        'reported' => isset($locked[$i->id]) ? 'gemeldet' : ParentReports::display($i, $i->new_value),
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
        // E-Mail-Adresse und Telefon des Kindes nicht mit jenen einer Person verwechseln
        $child = $item->target === ParentReports::STUDENT && in_array($item->field, ['email', 'mobile_phone'], true) ? ' des Kindes' : '';
        if ($item->target === ParentReports::GUARDIAN && ! array_key_exists($item->field, ParentReports::SECOND_FIELDS)) {
            return ParentReports::fields($item->target)[$item->field] ?? $item->field;
        }

        return $item->target === ParentReports::SECOND_GUARDIAN
            ? 'Zweite erziehungsberechtigte Person'
            : (self::LABELS[$item->field] ?? ParentReports::fields($item->target)[$item->field] ?? $item->field).$child;
    }

    private static function isAddress(ParentReportItem $item): bool
    {
        return $item->target !== ParentReports::SECOND_GUARDIAN && in_array($item->field, self::ADDRESS, true);
    }

    /**
     * Wird die Adresse dieser Person oder des Kindes mit den offenen Meldungen neu gleich wie eine andere beim selben Kind?
     * Dann zeigt der Elternzugang mehr ({@see DetailRights}). Gerechnet mit allen offenen Meldungen zur Adresse, damit
     * auch die erste von mehreren nachfragt.
     */
    private static function newSameHome(ParentReportItem $item, TransitionStudent $student): bool
    {
        $before = ['' => ['street_address' => $student->street_address, 'postal_code' => $student->postal_code]];
        foreach ($student->guardians as $guardian) {
            $details = (array) $guardian->details;
            $before[$guardian->id] = ['street_address' => $details['street_address'] ?? null, 'postal_code' => $details['postal_code'] ?? null];
        }
        $after = $before;
        foreach (ParentReportItem::query()->where('transition_student_id', $student->id)->where('status', ParentReportItem::OPEN)
            ->where('target', '<>', ParentReports::SECOND_GUARDIAN)->whereIn('field', ['street_address', 'postal_code'])->orderBy('created_at')->get() as $open) {
            if (isset($after[(string) $open->transition_guardian_id])) {
                $after[(string) $open->transition_guardian_id][$open->field] = $open->new_value;
            }
        }
        $key = fn (array $address): string => ChildAddress::key($address['street_address'], $address['postal_code']);
        $own = (string) $item->transition_guardian_id;
        foreach (array_keys($before) as $id) {
            if ((string) $id !== $own && $key($after[$own]) !== '' && $key($after[$own]) === $key($after[$id])
                && ($key($before[$own]) === '' || $key($before[$own]) !== $key($before[$id]))) {
                return true;
            }
        }

        return false;
    }

    /** Zusammengehörende Adresse: jene des Kindes oder jene einer Person. */
    private static function addressKey(ParentReportItem $item): string
    {
        return $item->transition_student_id.'|'.$item->transition_guardian_id;
    }

    /**
     * Meldungen, deren Wert diese Person nicht sieht und nicht übernimmt (Auflage 2215). Gezeigte AHV-Nummern kommen ins
     * Leseprotokoll.
     *
     * @param  Collection<int, ParentReportItem>  $items
     * @return array<string, true>
     */
    private static function locked(Collection $items, User $user): array
    {
        $locked = [];
        $numbers = [];
        foreach ($items as $item) {
            $rights = DetailFields::rights($item->target, $item->field);
            if ($rights === null) {
                continue;
            }
            if (($item->field === DetailFields::SOCIAL_SECURITY_NUMBER && ! SocialSecurityNumbers::enabled()) || ! AccountRights::has($user, $rights[1]) || ! AccountRights::grantedFor($user, $rights[0], [$item->transition_student_id])) {
                $locked[$item->id] = true;
            } elseif ($item->field === DetailFields::SOCIAL_SECURITY_NUMBER) {
                $numbers[] = $item->transition_student_id;
            }
        }
        if ($numbers !== []) {
            ReadLog::socialSecurityNumbers('list', array_values(array_unique($numbers)), $items->first()?->transition_round_id);
        }

        return $locked;
    }

    private static function isAcceptedEmail(ParentReportItem $item): bool
    {
        return $item->target === ParentReports::GUARDIAN && $item->field === 'email' && $item->status === ParentReportItem::ACCEPTED;
    }
}
