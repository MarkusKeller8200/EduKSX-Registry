<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\TransitionGuardian;
use App\Models\User;
use App\Testing\TestMode;
use EduKSX\Core\Testing\RouteMatrix;
use Tests\Concerns\TransitionFixtures;

/** Testmatrix: Testmodus (/testmodus), eingeschaltet wie auf einer Testinstanz. Wechseln darf nur, wer als Tester:in eingetragen ist. */
final class TestModeRoutesTest extends RouteMatrixCase
{
    use OfficeAccounts, TransitionFixtures;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();
        $tooLow = ['Administration', 'Lesen', 'Schulverwaltung Primar'];
        $this->guard($matrix, ['POST /testmodus/zurueck', 'POST /testmodus/zuruecksetzen'], as: 'Bearbeiten', tooLow: $tooLow);
        $this->guard($matrix, [
            'POST /testmodus/eltern/{guardian}', 'GET /testmodus/klassen/{class}/eltern', 'POST /testmodus/klp/{class}', 'POST /testmodus/person/{user}',
        ], as: 'Bearbeiten', tooLow: $tooLow, foreign: 'Bearbeiten, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createAccounts();
        $testers = [];
        foreach ([self::OTHER_SCHOOL, self::OWN_SCHOOL] as $number => $school) {
            $testers[] = $email = 'tester'.$number.'@schule.example';
            User::query()->withoutGlobalScopes()->whereKey($this->accounts[$school.'Bearbeiten'])->update(['email' => $email]);
        }
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => $testers, 'app.url' => 'http://localhost', 'registry.parents.enabled' => true]);
        TestMode::markInstance(true);
        TestMode::personas();
        $this->createClassWithStudents();
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil',
            'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        $this->values = ['guardian' => $guardian->id, 'class' => $this->class->id, 'user' => User::query()->where('email', 'test.admin@'.TestMode::PERSONA_DOMAIN)->sole()->id];
    }
}
