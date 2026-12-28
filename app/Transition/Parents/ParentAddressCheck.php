<?php

namespace App\Transition\Parents;

use App\Access\HouseSight;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;

/**
 * Prüfliste der Elternadressen (#327, U70, Auflagen 1223, 1238): Kinder einer Einschulung, deren erziehungsberechtigte
 * Personen keine, eine ungültige oder dieselbe E-Mail-Adresse haben, damit Mitteilungen an beide Elternteile gehen
 * können. Personen mit Vermerk «keine Zustellung» zählen nicht als Problem. Ausgegeben werden nur Name und Klasse des
 * Kindes und die Art des Problems, nie Adressen.
 */
final class ParentAddressCheck
{
    public const NO_GUARDIAN = 'Keine erziehungsberechtigte Person erfasst';

    public const ONLY_ONE = 'Nur eine erziehungsberechtigte Person erfasst';

    public const MISSING = 'E-Mail-Adresse fehlt';

    public const INVALID = 'E-Mail-Adresse ungültig';

    public const SAME = 'Beide Personen mit derselben E-Mail-Adresse';

    /** alle Personen mit «keine Zustellung»: niemand erhält Mitteilungen (Review) */
    public const NOBODY = 'Keine Person erhält Mitteilungen («keine Zustellung»)';

    /**
     * Probleme je Gemeinde: Gemeinde → Kinder mit Problemen.
     *
     * @return array<string, list<array{id: string, name: string, class: string, issues: list<string>}>>
     */
    public static function byMunicipality(TransitionRound $round, HouseSight $sight): array
    {
        $result = [];
        $students = $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->placeable()
            ->with(['guardians', 'transitionClass'])->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();
        foreach ($students as $student) {
            $issues = self::issues($student);
            if ($issues !== []) {
                $result[$student->sending_municipality_id][] = [
                    'id' => $student->id,
                    'name' => trim($student->family_name.' '.$student->given_name),
                    'class' => $student->className(),
                    'issues' => $issues,
                ];
            }
        }

        return $result;
    }

    /**
     * Probleme eines Kindes (Relation guardians geladen).
     *
     * @return list<string>
     */
    public static function issues(TransitionStudent $student): array
    {
        $guardians = $student->guardians->sortBy('position')->values();
        if ($guardians->isEmpty()) {
            return [self::NO_GUARDIAN];
        }
        if ($guardians->every(fn (TransitionGuardian $g): bool => $g->no_delivery_at !== null)) {
            return [self::NOBODY];
        }
        $issues = [];
        if ($guardians->count() === 1 && $guardians->first()->no_delivery_at === null) {
            $issues[] = self::ONLY_ONE;
        }
        $addresses = [];
        foreach ($guardians as $guardian) {
            /** @var TransitionGuardian $guardian */
            if ($guardian->no_delivery_at !== null) {
                continue;
            }
            $email = trim((string) $guardian->email);
            if ($email === '') {
                $issues[] = self::MISSING.' (Person '.$guardian->position.')';
            } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $issues[] = self::INVALID.' (Person '.$guardian->position.')';
            } else {
                $addresses[] = mb_strtolower($email);
            }
        }
        if (count($addresses) > 1 && count(array_unique($addresses)) < count($addresses)) {
            $issues[] = self::SAME;
        }

        return $issues;
    }
}
