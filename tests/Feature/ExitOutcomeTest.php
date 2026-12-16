<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\ExitOutcome;
use App\Transition\Process\NotEnteringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Resultat nach dem Abschluss (#324, U65–U67, Auflagen 1230–1233), Sportschule im Formular und Aktennotiz zum
 * Zweitgespräch (#325, Auflage 1234). Nur erfundene Daten.
 */
final class ExitOutcomeTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    private function url(TransitionStudent $student): string
    {
        return '/verwaltung/kinder/'.$student->id.'/resultat';
    }

    public function test_nur_mit_recht_einschulungen_bearbeiten(): void
    {
        foreach (['reader', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->put($this->url($this->kids['Anna']), ['exit_outcome' => 'gymnasium_passed'])->assertForbidden();
        }
        $this->assertNull($this->kids['Anna']->refresh()->exit_outcome);

        // Sek-Verwaltung (secretariat enthält editor)
        $this->signIn('secretariat');
        $this->put($this->url($this->kids['Anna']), ['exit_outcome' => 'unbekannt'])->assertSessionHasErrors('exit_outcome');
        $this->put($this->url($this->kids['Anna']), ['exit_outcome' => 'gymnasium_passed'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'nicht eingeteilt'));
        $anna = $this->kids['Anna']->refresh();
        $this->assertSame(ExitOutcome::GymnasiumPassed, $anna->exitOutcome());
        $this->assertNotNull($anna->exit_outcome_at);
        $this->assertTrue($anna->isNotPlaced());
        // Formular und Zuteilungsentscheid bleiben unverändert
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $anna->id)->value('submitted_at'));
        $this->assertSame('submitted', PlacementDecision::query()->where('transition_student_id', $anna->id)->value('status'));

        // Sicherheitsprotokoll nur mit IDs
        $event = DB::table('security_events')->where('action', 'student.exit_outcome')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Erfundenkind', (string) $event->details);
        $this->assertStringNotContainsString('gymnasium', (string) $event->details);

        // entfernen
        $this->put($this->url($anna), ['exit_outcome' => null])->assertSessionHasNoErrors()->assertSessionHas('status', 'Resultat entfernt.');
        $this->assertNull($anna->refresh()->exit_outcome);
        $this->assertNull($anna->exit_outcome_at);
    }

    public function test_nicht_einzuteilen_entfernt_einteilung_und_erscheint_separat(): void
    {
        $this->signIn('admin');
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$this->kids['Ben']]), 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SecondaryClassAssignment::query()->count());

        $this->put($this->url($this->kids['Ben']), ['exit_outcome' => 'sport_school'])->assertSessionHasNoErrors();
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
        // nicht bestanden: bleibt einteilbar
        $this->put($this->url($this->kids['Cleo']), ['exit_outcome' => 'gymnasium_failed'])->assertSessionHasNoErrors();
        $this->assertFalse($this->kids['Cleo']->refresh()->isNotPlaced());

        $this->get($this->assignmentUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('students', 5)
            ->has('not_placed', 1)
            ->where('not_placed.0.given_name', 'Ben'));

        // nicht mehr einteilbar
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$this->kids['Ben']]), 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])
            ->assertSessionHasErrors();
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
    }

    public function test_sichtbarkeit_des_werts(): void
    {
        $this->signIn('editor');
        $this->put($this->url($this->kids['Anna']), ['exit_outcome' => 'private_school'])->assertSessionHasNoErrors();
        $this->get('/verwaltung/kinder/'.$this->kids['Anna']->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exit_outcome.value', 'private_school')
            ->where('exit_outcome.label', ExitOutcome::PrivateSchool->label())
            ->where('exit_outcome.editable', true));

        // Lesende Rolle ohne Recht sieht nur «nicht einzuteilen», nicht welche Schule
        $this->signIn('reader');
        $this->get('/verwaltung/kinder/'.$this->kids['Anna']->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exit_outcome.value', null)
            ->where('exit_outcome.label', ExitOutcome::NOT_PLACED_LABEL)
            ->where('exit_outcome.editable', false));
    }

    public function test_nicht_eintretend_setzt_resultat_und_sportschule_zurueck_und_sperrt(): void
    {
        $this->signIn('admin');
        $this->put($this->url($this->kids['Dario']), ['exit_outcome' => 'gymnasium_passed'])->assertSessionHasNoErrors();
        TransitionForm::query()->where('transition_student_id', $this->kids['Dario']->id)->update(['is_registered_sport_school' => true]);

        app(NotEnteringService::class)->mark($this->kids['Dario']);
        $dario = $this->kids['Dario']->refresh();
        $this->assertNull($dario->exit_outcome);
        $this->assertNull($dario->exit_outcome_at);
        $this->assertNull($dario->exit_outcome_by_id);
        $this->assertFalse((bool) TransitionForm::query()->where('transition_student_id', $dario->id)->value('is_registered_sport_school'));

        $this->put($this->url($dario), ['exit_outcome' => 'sport_school'])->assertSessionHasErrors('exit_outcome');
    }

    public function test_aktennotiz_verschluesselt_und_bei_nicht_eintretend_geloescht(): void
    {
        $decision = PlacementDecision::factory()->create([
            'transition_student_id' => $this->kids['Elin']->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'A',
            'parent_consent' => 'agreed', 'file_note' => 'MERKWERT-AKTENNOTIZ',
        ]);
        $this->assertSame('MERKWERT-AKTENNOTIZ', $decision->refresh()->file_note);
        $this->assertStringNotContainsString('MERKWERT-AKTENNOTIZ', (string) DB::table('placement_decisions')->where('id', $decision->id)->value('file_note'));

        app(NotEnteringService::class)->mark($this->kids['Elin']);
        $this->assertNull(DB::table('placement_decisions')->where('id', $decision->id)->value('file_note'));
    }
}
