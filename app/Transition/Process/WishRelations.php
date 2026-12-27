<?php

namespace App\Transition\Process;

use App\Models\PlacementWish;
use App\Transition\ClassAssignment\ClassTeachers;

/**
 * Gegenseitige, widersprüchliche und doppelte Zuteilungswünsche einer Einschulung (#704), nur aus den übergebenen Wünschen: Wer
 * «nicht mit Kind» nicht sehen darf, übergibt sie nicht und erfährt auch keinen Widerspruch dazu (Auflage 642). «Nicht
 * berücksichtigte» Wünsche zählen nicht mehr. Hinweise ohne Wirkung, es wird nichts gespeichert.
 *
 * Die Beziehungen `student` und `target` müssen geladen sein.
 */
final class WishRelations
{
    public const MUTUAL = 'mutual';

    public const CONFLICT = 'conflict';

    public const DUPLICATE = 'duplicate';

    /**
     * @param  iterable<PlacementWish>  $wishes
     * @return array<string, list<array{type: string, text: string}>> Wunsch-ID → Hinweise
     */
    public static function of(iterable $wishes): array
    {
        $byStudent = [];
        foreach ($wishes as $wish) {
            if ($wish->outcome !== WishOutcome::NotConsidered->value) {
                $byStudent[$wish->transition_student_id][] = $wish;
            }
        }
        $relations = [];
        foreach ($byStudent as $own) {
            foreach ($own as $wish) {
                $notes = [];
                foreach ($own as $other) {
                    if ($other->id !== $wish->id) {
                        $notes[] = self::withOwn($wish, $other);
                    }
                }
                foreach ($wish->target_student_id !== null ? ($byStudent[$wish->target_student_id] ?? []) : [] as $other) {
                    $notes[] = self::withTarget($wish, $other, $own);
                }
                foreach (self::naming($wish, $byStudent) as $note) {
                    $notes[] = $note;
                }
                $notes = array_values(array_unique(array_filter($notes), SORT_REGULAR));
                if ($notes !== []) {
                    $relations[$wish->id] = $notes;
                }
            }
        }

        return $relations;
    }

    /**
     * Zwei Wünsche desselben Kindes.
     *
     * @return array{type: string, text: string}|null
     */
    private static function withOwn(PlacementWish $wish, PlacementWish $other): ?array
    {
        $kind = WishKind::tryFrom($wish->kind);
        $otherKind = WishKind::tryFrom($other->kind);
        if ($wish->target_student_id !== null && $wish->target_student_id === $other->target_student_id) {
            return $kind === $otherKind
                ? self::duplicate()
                : self::conflict('Für dasselbe Kind ist auch «'.$otherKind?->label().'» erfasst.');
        }
        if ($kind === WishKind::SchoolHouse && $otherKind === WishKind::SchoolHouse
            && $wish->secondary_school_house_id !== null && $other->secondary_school_house_id !== null) {
            return $wish->secondary_school_house_id === $other->secondary_school_house_id
                ? self::duplicate()
                : self::conflict('Es ist noch ein anderes Schulhaus gewünscht.');
        }
        if ($kind === WishKind::WithTeacher && $otherKind === WishKind::WithTeacher) {
            return ClassTeachers::same((string) $wish->teacher_name, (string) $other->teacher_name)
                ? self::duplicate()
                : self::conflict('Es ist noch eine andere Lehrperson gewünscht.');
        }

        return null;
    }

    /**
     * Wunsch «mit / nicht mit B» und ein Wunsch von B.
     *
     * @param  list<PlacementWish>  $own  alle Wünsche des Kindes mit dem Wunsch
     * @return array{type: string, text: string}|null
     */
    private static function withTarget(PlacementWish $wish, PlacementWish $other, array $own): ?array
    {
        $name = $other->student->given_name.' '.$other->student->family_name;
        if ($other->target_student_id === $wish->transition_student_id) {
            return $wish->kind === $other->kind
                ? ['type' => self::MUTUAL, 'text' => $name.' wünscht dasselbe.']
                : self::conflict($name.' wünscht «'.WishKind::tryFrom($other->kind)?->label().'».');
        }
        if ($wish->kind === WishKind::WithStudent->value && $other->secondary_school_house_id !== null) {
            foreach ($own as $mine) {
                if ($mine->secondary_school_house_id !== null && $mine->secondary_school_house_id !== $other->secondary_school_house_id) {
                    return self::conflict($name.' wünscht ein anderes Schulhaus.');
                }
            }
        }

        return null;
    }

    /**
     * Schulhauswunsch eines Kindes, das mit einem anderen zusammen sein will (eigener Wunsch oder Wunsch des anderen), wenn die zwei
     * verschiedene Schulhäuser wünschen: Der Hinweis steht bei beiden Schulhauswünschen.
     *
     * @param  array<string, list<PlacementWish>>  $byStudent
     * @return list<array{type: string, text: string}>
     */
    private static function naming(PlacementWish $wish, array $byStudent): array
    {
        if ($wish->secondary_school_house_id === null) {
            return [];
        }
        $partners = [];
        foreach ($byStudent as $studentId => $wishes) {
            foreach ($wishes as $other) {
                if ($other->kind !== WishKind::WithStudent->value) {
                    continue;
                }
                if ($studentId === $wish->transition_student_id) {
                    $partners[] = $other->target_student_id;
                } elseif ($other->target_student_id === $wish->transition_student_id) {
                    $partners[] = $studentId;
                }
            }
        }
        $notes = [];
        foreach (array_unique($partners) as $partner) {
            foreach ($byStudent[$partner] ?? [] as $other) {
                if ($other->secondary_school_house_id !== null && $other->secondary_school_house_id !== $wish->secondary_school_house_id) {
                    $notes[] = self::conflict($other->student->given_name.' '.$other->student->family_name.' wünscht ein anderes Schulhaus, die beiden möchten zusammen sein.');
                }
            }
        }

        return $notes;
    }

    /** @return array{type: string, text: string} */
    private static function conflict(string $text): array
    {
        return ['type' => self::CONFLICT, 'text' => $text];
    }

    /** @return array{type: string, text: string} */
    private static function duplicate(): array
    {
        return ['type' => self::DUPLICATE, 'text' => 'Derselbe Wunsch ist mehrmals erfasst.'];
    }
}
