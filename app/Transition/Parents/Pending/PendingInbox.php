<?php

namespace App\Transition\Parents\Pending;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\ParentPendingSubmission as Pending;
use App\Models\ParentPreliminaryResponse;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishReason;
use Illuminate\Database\Eloquent\Builder;

/**
 * Unbestätigte Eingaben ohne Brief für jene, die sie bestätigen (#1046): Gesuche sieht nur, wer Gesuche mit Grund lesen und bearbeiten
 * darf und für das Kind zuständig ist; sonst steht nur «Einteilungsgesuch» ohne Art, denn eine fehlende Art verriete «nicht mit Kind».
 *
 * @phpstan-type Entry array{id: string, label: string, student_id: string, student: string, class_name: string, person: string, received_on: string, deleted_on: string, lines: list<string>, blocked: string|null}
 */
final class PendingInbox
{
    public const NO_RIGHT = 'Dieses Gesuch bestätigt, wer Einteilungsgesuche mit Grund lesen und bearbeiten darf.';

    public const NO_ACCESS_RIGHT = 'Diese Eingabe bestätigt, wer Elternzugänge verwalten darf.';

    private const WISH_RIGHTS = ['placement_wishes.write', 'placement_decisions.read_sensitive'];

    /** @return list<Entry> für das Sekretariat, älteste zuerst */
    public static function office(TransitionRound $round, User $user): array
    {
        return self::entries(Pending::query()->where('transition_round_id', $round->id)->whereNotIn('kind', PendingSubmissions::TEACHER), $user);
    }

    /**
     * Für die Klassenlehrperson.
     *
     * @param  list<string>  $studentIds  Kinder der eigenen Klasse
     * @return list<Entry>
     */
    public static function teacher(array $studentIds): array
    {
        return self::entries(Pending::query()->whereIn('transition_student_id', $studentIds)->whereIn('kind', PendingSubmissions::TEACHER), null);
    }

    /** Darf diese Person der Verwaltung die Eingabe bestätigen oder verwerfen? */
    public static function allowed(Pending $pending, User $user): bool
    {
        return match (true) {
            in_array($pending->kind, PendingSubmissions::TEACHER, true) => false,
            in_array($pending->kind, PendingSubmissions::WISHES, true) => HouseScope::granted($user, $pending->student, ...self::WISH_RIGHTS),
            default => AccountRights::has($user, 'parent_access.write'),
        };
    }

    /**
     * @param  Builder<Pending>  $query
     * @return list<Entry>
     */
    private static function entries(Builder $query, ?User $user): array
    {
        $all = $query->with(['student.transitionClass.school', 'student.round', 'student.guardians', 'student.parentAccesses', 'access.guardian'])->orderBy('received_at')->orderBy('id')->get();

        return array_values($all->map(function (Pending $p) use ($user): array {
            $wish = in_array($p->kind, PendingSubmissions::WISHES, true);
            $allowed = $user === null || self::allowed($p, $user);
            $guardian = $p->access->guardian->setRelation('student', $p->student);
            $class = $p->student->transitionClass;

            return [
                'id' => $p->id,
                'label' => $wish && ! $allowed ? PendingSubmissions::LABELS[Pending::WISH] : PendingSubmissions::LABELS[$p->kind],
                'student_id' => $p->transition_student_id,
                'student' => trim($p->student->given_name.' '.$p->student->family_name),
                'class_name' => $class === null ? '–' : $class->name.', '.$class->school->name,
                'person' => trim(($guardian->first_name ?? '').' '.$guardian->last_name),
                'received_on' => PendingSubmissions::day($p),
                'deleted_on' => PendingSubmissions::deletedOn($p),
                'lines' => $allowed ? self::lines($p) : [],
                'blocked' => match (true) {
                    ! $allowed => $wish ? self::NO_RIGHT : self::NO_ACCESS_RIGHT,
                    ! PendingSubmissions::confirmable($p->access->setRelation('student', $p->student), $guardian) => PendingSubmissions::NOT_HELD,
                    default => null,
                },
            ];
        })->all());
    }

    /** @return list<string> was die Person gesendet hat */
    public static function lines(Pending $p): array
    {
        $payload = $p->payload;
        $kinds = array_column(ParentWishes::kinds(), 'label', 'value');

        return match ($p->kind) {
            Pending::WISH => array_values(array_filter([
                ($kinds[$p->subject] ?? $p->subject).': '.PlacementWishes::detail(ParentWishes::filled($payload)),
                ($reason = WishReason::tryFrom((string) ($payload['reason_code'] ?? ''))) !== null ? 'Grund: '.$reason->label() : null,
                ($payload['reason_note'] ?? null) !== null ? 'Hinweis: '.$payload['reason_note'] : null,
            ])),
            Pending::WISH_WITHDRAWAL => [$kinds[$p->subject] ?? $p->subject],
            Pending::RESPONSE => [$payload['response'] === ParentPreliminaryResponse::AGREED ? 'Mit der voraussichtlichen Zuteilung einverstanden' : 'Möchte die Zuteilung im Gespräch besprechen'],
            Pending::DETAILS_CONFIRMED => $payload['all'] ? ['Alle Angaben'] : array_values(array_map(fn (string $area): string => DetailFields::AREAS[$area], $payload['areas'])),
            Pending::IMAGES_YES => array_values(array_filter([
                $payload['recording'] ? 'Ja zu Aufnahmen im Schulalltag' : null,
                $payload['sharing'] ? 'Ja zur Weitergabe in der Klasse' : null,
            ])),
            Pending::SHARE => ['Die andere erziehungsberechtigte Person darf Name und E-Mail-Adresse sehen'],
            default => [],
        };
    }
}
