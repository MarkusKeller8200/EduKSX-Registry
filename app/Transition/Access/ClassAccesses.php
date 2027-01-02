<?php

namespace App\Transition\Access;

use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use Illuminate\Support\Collection;

/**
 * Zugänge der Klassenlehrpersonen für die Anzeige (#633, #634): Stand des Links, Folgen einer neuen Adresse und Verlauf des
 * Versands. Nie Token, Einmalcodes, Nutzung im Verlauf oder Fehlertexte (Auflage 1720).
 */
final class ClassAccesses
{
    private const TYPES = ['access_link', 'reminder'];

    /**
     * Lehrpersonen je Klasse mit ihrem Zugang. Ohne `$withAccess` nur Name und Stand des Links (Auflage 1721).
     *
     * @param  Collection<int, TransitionClass>  $classes  mit geladenen `teachers`
     * @return array<string, list<array<string, mixed>>> Klasse => Lehrpersonen
     */
    public static function rows(TransitionRound $round, Collection $classes, bool $withAccess): array
    {
        $teacherIds = $classes->flatMap(fn (TransitionClass $c) => $c->teachers->pluck('id'))->unique()->values();
        $links = AccessLink::query()->whereIn('transition_teacher_id', $teacherIds)->orderByDesc('created_at')->orderByDesc('id')->get();
        $byAccess = $links->groupBy(fn (AccessLink $l): string => $l->transition_class_id.'|'.$l->transition_teacher_id);
        $dispatches = EmailDispatch::query()->where('transition_round_id', $round->id)->whereIn('message_type', self::TYPES)
            ->whereIn('access_link_id', $links->pluck('id'))->orderByDesc('created_at')->get(['access_link_id', 'message_type', 'status', 'created_at'])
            ->groupBy(fn (EmailDispatch $d): string => $d->message_type.'|'.$d->access_link_id);
        $names = $withAccess ? self::newLinkClasses($round, $teacherIds, $links) : [];

        return $classes->mapWithKeys(fn (TransitionClass $class): array => [
            $class->id => array_values($class->teachers->map(function (TransitionTeacher $teacher) use ($class, $byAccess, $dispatches, $names, $withAccess): array {
                $own = $byAccess->get($class->id.'|'.$teacher->id, collect());
                /** @var AccessLink|null $link */
                $link = $own->first();

                return [
                    'id' => $teacher->id,
                    'name' => self::name($teacher),
                    'email' => $withAccess ? $teacher->email : null,
                    'note' => $withAccess ? $teacher->note : null,
                    // Klassen, für die eine neue Adresse sofort einen neuen Link erhält (InvitationService::changeEmail)
                    'new_link_classes' => $names[$teacher->id] ?? [],
                    'link' => $link === null ? null : [
                        'id' => $withAccess ? $link->id : null,
                        'sent_at' => $link->sent_at?->toIso8601String(),
                        'expires_at' => $link->expires_at->toIso8601String(),
                        'revoked' => $link->revoked_at !== null,
                        'locked' => $link->locked_at !== null,
                        'state' => self::state($link, $dispatches->get('access_link|'.$link->id)?->first()?->status),
                        'last_reminder_at' => $own->map(fn (AccessLink $l) => $dispatches->get('reminder|'.$l->id)?->first()?->created_at)
                            ->filter()->sortDesc()->first()?->toIso8601String(),
                    ],
                ];
            })->all()),
        ])->all();
    }

    /**
     * Verlauf des Versands für eine Lehrperson einer Klasse, neueste zuerst.
     *
     * @return list<array{id: string, type: string, at: string|null, email: string, status: string, ended_at: string|null}>
     */
    public static function history(TransitionClass $class, TransitionTeacher $teacher): array
    {
        $links = AccessLink::query()->where('transition_class_id', $class->id)->where('transition_teacher_id', $teacher->id)
            ->get(['id', 'revoked_at'])->keyBy('id');

        return array_values(EmailDispatch::query()->where('transition_round_id', $class->transition_round_id)->whereIn('access_link_id', $links->keys())
            ->whereIn('message_type', self::TYPES)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (EmailDispatch $d): array => [
                'id' => $d->id,
                'type' => $d->message_type,
                'at' => ($d->sent_at ?? $d->created_at)?->toIso8601String(),
                'email' => $d->recipient_email,
                'status' => in_array($d->status, ['sent', 'failed'], true) ? $d->status : 'queued',
                'ended_at' => $d->message_type === 'access_link' ? $links->get($d->access_link_id)?->revoked_at?->toIso8601String() : null,
            ])->all());
    }

    public static function name(TransitionTeacher $teacher): string
    {
        return trim($teacher->given_name.' '.$teacher->family_name);
    }

    private static function state(AccessLink $link, ?string $dispatch): string
    {
        return match (true) {
            $link->revoked_at !== null => 'revoked',
            $link->locked_at !== null => 'locked',
            ! $link->expires_at->isFuture() => 'expired',
            $dispatch === 'failed' => 'failed',
            $dispatch === 'queued' => 'queued',
            default => 'sent',
        };
    }

    /**
     * Wie InvitationService::changeEmail: nur bei offener Einschulung und nur für heutige Klassen mit bisherigem Link, nach
     * dem Wiederöffnen mit gerade gültigem Link.
     *
     * @param  Collection<int, string>  $teacherIds
     * @param  Collection<int, AccessLink>  $links
     * @return array<string, list<string>>
     */
    private static function newLinkClasses(TransitionRound $round, Collection $teacherIds, Collection $links): array
    {
        if (! $round->isAccessible() || app(InvitationService::class)->roundExpiry($round)->isPast()) {
            return [];
        }
        $counting = $links->filter(fn (AccessLink $l): bool => ! $round->isReopened() || ($l->revoked_at === null && $l->expires_at->isFuture()))
            ->keyBy(fn (AccessLink $l): string => $l->transition_class_id.'|'.$l->transition_teacher_id);
        $assigned = TransitionClassTeacher::query()->whereIn('transition_teacher_id', $teacherIds)->get(['transition_class_id', 'transition_teacher_id'])
            ->filter(fn (TransitionClassTeacher $r): bool => $counting->has($r->transition_class_id.'|'.$r->transition_teacher_id));
        $names = TransitionClass::query()->whereIn('id', $assigned->pluck('transition_class_id'))->pluck('name', 'id');
        $result = [];
        foreach ($assigned as $row) {
            $result[$row->transition_teacher_id][] = (string) $names->get($row->transition_class_id, '');
        }

        return array_map(function (array $list): array {
            sort($list, SORT_NATURAL);

            return $list;
        }, $result);
    }
}
