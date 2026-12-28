<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\OverviewController;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\Form\TransitionFormService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Geplantes Datum des Standortgesprächs (#744, U103): nur die Klassenlehrperson der eigenen Klasse erfasst es, die Eltern
 * sehen es nur mit Freigabe, die Verwaltung nie. Nur erfundene Daten.
 */
final class PlannedPreliminaryTalkTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
    }

    /** @param array<string, mixed> $talk */
    private function save(array $talk, ?TransitionStudent $student = null): TestResponse
    {
        $student ??= $this->student;

        return $this->put('/uebertritt/kinder/'.$student->id, [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($student->id)),
            'personal' => ['family_name' => $student->family_name, 'given_name' => $student->given_name, 'born_on' => '2015-03-12'],
            'guardians' => ['1' => ['relationship_type' => 'mother', 'last_name' => 'Muster', 'first_name' => 'Erika', 'email' => 'erika@eltern.example', 'mobile_phone' => '']],
            'ze1' => [], 'ze2' => [], 'remarks' => ['remarks' => ''],
        ] + $talk);
    }

    private function form(): TransitionForm
    {
        return TransitionForm::query()->where('transition_student_id', $this->student->id)->sole();
    }

    private function planned(string $date, bool $shared): void
    {
        TransitionForm::query()->where('transition_student_id', $this->student->id)->delete();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['preliminary_talk_planned_on' => $date, 'preliminary_talk_shared_at' => $shared ? now() : null])->save();
    }

    public function test_planen_freigeben_und_nach_dem_gespraech_leeren(): void
    {
        $this->signInTeacher();
        $date = now()->addDays(10)->toDateString();
        $this->save(['preliminary_talk_planned_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('preliminary_talk_planned_on');
        $this->save(['preliminary_talk_planned_on' => now()->addYears(2)->toDateString()])->assertSessionHasErrors('preliminary_talk_planned_on');

        $this->save(['preliminary_talk_planned_on' => $date, 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($this->form()->preliminary_talk_shared_at);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preliminary_talk_planned_on', $date)->where('preliminary_talk_shared', true));

        // vergangener Termin blockiert das Formular nicht, ein anderes vergangenes Datum schon
        $this->form()->forceFill(['preliminary_talk_planned_on' => now()->subDays(2)->toDateString()])->save();
        $this->save(['preliminary_talk_planned_on' => now()->subDays(2)->toDateString(), 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->save(['preliminary_talk_planned_on' => now()->subDays(3)->toDateString()])->assertSessionHasErrors('preliminary_talk_planned_on');

        // fand das Gespräch statt, bleibt nur dieses Datum
        $this->save(['preliminary_talk_on' => now()->toDateString(), 'preliminary_talk_planned_on' => $date, 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->form()->preliminary_talk_planned_on);
        $this->assertNull($this->form()->preliminary_talk_shared_at);
        // eine Seite, die noch das alte Datum sendet, kann weiter speichern
        $this->save(['preliminary_talk_on' => now()->toDateString(), 'preliminary_talk_planned_on' => now()->subDays(2)->toDateString(), 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->form()->preliminary_talk_planned_on);
    }

    public function test_falsche_werte_und_seite_ohne_die_neuen_felder(): void
    {
        $this->signInTeacher();
        foreach ([['2027-01-01'], 'morgen'] as $value) {
            $this->save(['preliminary_talk_planned_on' => $value])->assertSessionHasErrors('preliminary_talk_planned_on');
        }
        $date = now()->addDays(4)->toDateString();
        $this->save(['preliminary_talk_planned_on' => $date, 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->save([])->assertSessionHasNoErrors();
        $this->assertSame($date, $this->form()->preliminary_talk_planned_on?->toDateString());
        $this->assertNotNull($this->form()->preliminary_talk_shared_at);
    }

    public function test_freigabe_ohne_datum_und_nach_dem_loeschen_des_datums(): void
    {
        $this->signInTeacher();
        $this->save(['preliminary_talk_planned_on' => null, 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->form()->preliminary_talk_shared_at);
        $this->save(['preliminary_talk_planned_on' => now()->addDays(3)->toDateString(), 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->save(['preliminary_talk_planned_on' => null, 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->form()->preliminary_talk_shared_at);
        // auch die Datenbank lässt keine Freigabe ohne Datum zu
        $this->expectException(QueryException::class);
        DB::table('transition_forms')->where('id', $this->form()->id)->update(['preliminary_talk_shared_at' => now()]);
    }

    public function test_fremde_klasse_404_und_kein_versand(): void
    {
        $this->signInTeacher();
        $sent = Mail::sent(Mailable::class)->count();
        $this->save(['preliminary_talk_planned_on' => now()->addDays(3)->toDateString()], $this->foreignStudent)->assertNotFound();
        $this->save(['preliminary_talk_planned_on' => now()->addDays(3)->toDateString(), 'preliminary_talk_shared' => true])->assertSessionHasNoErrors();
        $this->assertSame($sent, Mail::sent(Mailable::class)->count());
    }

    public function test_eltern_sehen_nur_ein_freigegebenes_datum_bis_zum_gespraech(): void
    {
        $this->signInParent();
        foreach ([[5, true, true], [0, true, true], [5, false, false], [-1, true, false]] as [$days, $shared, $visible]) {
            $date = now()->addDays($days)->toDateString();
            $this->planned($date, $shared);
            $props = $this->assertParentProps($this->get('/eltern/uebersicht')->assertOk(), OverviewController::PROPS);
            $this->assertSame($visible ? $date : null, $props['preliminary_talk'], $days.' Tage');
        }
    }

    public function test_verwaltung_sieht_das_geplante_datum_nicht(): void
    {
        $date = now()->addDays(9)->toDateString();
        $this->planned($date, true);
        // auch mit abgeschlossenem Formular, wenn die Verwaltung die Entscheide sieht
        $this->form()->forceFill(['submitted_at' => now()])->save();
        $this->signIn('admin');
        foreach (['/verwaltung/kinder/'.$this->student->id, '/verwaltung/klassen/'.$this->class->id] as $url) {
            $props = $this->get($url)->assertOk()->viewData('page')['props'];
            $this->assertStringNotContainsString($date, (string) json_encode($props), $url);
        }
    }
}
