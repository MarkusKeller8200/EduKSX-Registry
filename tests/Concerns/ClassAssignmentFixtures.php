<?php

namespace Tests\Concerns;

use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;

/**
 * Erfundene Einschulung für die Klasseneinteilung (#31): Primarklasse mit Kindern (feste, erfundene Namen, Auflage 540),
 * zwei Sek-Schulhäuser mit Klassen. Kinder mit massgebender Zuteilung über ZE1 «einverstanden».
 */
trait ClassAssignmentFixtures
{
    protected TransitionRound $round;

    protected TransitionClass $primaryClass;

    protected SecondarySchoolHouse $houseA;

    protected SecondarySchoolHouse $houseB;

    protected SecondaryClass $class1a;

    protected SecondaryClass $class1b;

    protected SecondaryClass $class2a;

    /** @var array<string, TransitionStudent> Vorname → Kind */
    protected array $kids = [];

    /** Kind ohne massgebende Zuteilung (Formular nicht abgeschlossen) */
    protected TransitionStudent $openPlacement;

    protected function createClassAssignmentRound(string $divisions = 'A,B,C'): void
    {
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027, 'divisions' => $divisions]);
        $this->primaryClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6c']);
        $this->houseA = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn', 'sort_order' => 1]);
        $this->houseB = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke', 'sort_order' => 2]);
        $this->class1a = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $this->houseA->id, 'name' => '1a']);
        $this->class1b = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $this->houseA->id, 'name' => '1b', 'division' => 'A']);
        $this->class2a = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $this->houseB->id, 'name' => '2a']);

        foreach (['Anna' => 'A', 'Ben' => 'B', 'Cleo' => 'A', 'Dario' => 'B', 'Elin' => 'A', 'Fynn' => 'B'] as $given => $division) {
            $this->kids[$given] = $this->placedStudent('Erfundenkind', $given, $division);
        }
        $this->openPlacement = TransitionStudent::factory()->create([
            'transition_class_id' => $this->primaryClass->id, 'family_name' => 'Offenzuteilung', 'given_name' => 'Ole',
        ]);
    }

    protected function placedStudent(string $family, string $given, string $division): TransitionStudent
    {
        $student = TransitionStudent::factory()->create([
            'transition_class_id' => $this->primaryClass->id, 'family_name' => $family, 'given_name' => $given, 'born_on' => '2015-04-01',
        ]);
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'special_needs_completed_at' => now()->subDays(11)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $division, 'parent_consent' => 'agreed',
        ]);

        return $student;
    }

    protected function assignmentUrl(string $suffix = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung'.$suffix;
    }

    /**
     * @param  list<TransitionStudent>  $students
     * @return array<string, int|null>
     */
    protected function versionsOf(array $students): array
    {
        $versions = [];
        foreach ($students as $student) {
            $versions[$student->id] = $student->classAssignment()->first()?->lock_version;
        }

        return $versions;
    }
}
