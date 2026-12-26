<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ClassStatus;
use App\Transition\Manual\MunicipalityClasses;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Schulhäuser und 6. Klassen der Schulgemeinde durch die Sekundarschule (#596, Auflagen 1592–1594). Nur erfundene Daten. */
final class MunicipalityClassesTest extends TestCase
{
    use RefreshDatabase;

    private SendingMunicipality $municipality;

    private TransitionRound $round;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->municipality = SendingMunicipality::factory()->create();
        $this->round = TransitionRound::factory()->create(['status' => RoundStatus::Draft]);
        $this->base = '/verwaltung/schulen/'.$this->municipality->id;
    }

    public function test_nur_mit_recht_fuer_schulgemeinden(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $class = $this->klass($school, '6a');
        foreach (['reader', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->post($this->base.'/schulhaeuser', ['name' => 'Schulhaus Neu'])->assertForbidden();
            $this->put($this->base.'/schulhaeuser/'.$school->id, ['name' => 'Schulhaus Neu', 'lock_version' => 0])->assertForbidden();
            $this->delete($this->base.'/schulhaeuser/'.$school->id)->assertForbidden();
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6b', 'school_id' => $school->id])->assertForbidden();
            $this->put($this->base.'/klassen/'.$class->id, ['name' => '6b', 'school_id' => $school->id, 'lock_version' => 0])->assertForbidden();
            $this->delete($this->base.'/klassen/'.$class->id)->assertForbidden();
        }
        $this->assertSame(1, SendingSchool::query()->count());
        $this->assertSame('6a', $class->fresh()?->name);
    }

    public function test_erfassen_ohne_einladung_der_primarschule(): void
    {
        foreach (['editor', 'secretariat', 'admin'] as $i => $role) {
            $this->signIn($role);
            $this->post($this->base.'/schulhaeuser', ['name' => ' Schulhaus '.$i.' ', 'postal_street' => 'Testweg 1', 'postal_locality' => '8000 Testingen'])->assertSessionHasNoErrors();
            $school = SendingSchool::query()->where('name', 'Schulhaus '.$i)->firstOrFail();
            $this->assertSame(['Testweg 1', '8000 Testingen'], [$school->postal_street, $school->postal_locality]);
            $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6a', 'school_id' => $school->id])->assertSessionHasNoErrors();
        }
        $this->assertSame(3, TransitionClass::query()->where('sending_municipality_id', $this->municipality->id)->where('transition_round_id', $this->round->id)->count());
        // nur IDs und Feldnamen, keine Namen (Auflage 1594)
        $log = DB::table('security_events')->whereIn('action', ['municipality.school_created', 'municipality.class_created'])->pluck('details');
        $this->assertCount(6, $log);
        $this->assertStringNotContainsString('Schulhaus', $log->implode(' '));
    }

    public function test_gleiche_namen_gelten_wie_beim_import_als_gleich(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $this->klass($school, '6a');
        $this->signIn('editor');

        $this->post($this->base.'/schulhaeuser', ['name' => 'schulhaus  ahorn'])->assertSessionHasErrors('name');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6A', 'school_id' => $school->id])->assertSessionHasErrors('name');
        $this->post($this->base.'/schulhaeuser', ['name' => ''])->assertSessionHasErrors('name');

        // dieselbe Bezeichnung in einem anderen Schulhaus ist erlaubt
        $other = $this->school('Schulhaus Bachwiese');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6a', 'school_id' => $other->id])->assertSessionHasNoErrors();
    }

    public function test_umbenennen_prueft_den_stand_und_schulhaus_auch_mit_abgeschlossener_einschulung(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $this->klass($school, '6z', TransitionRound::factory()->create(['status' => RoundStatus::Closed]));
        $class = $this->klass($school, '6a');
        $this->signIn('editor');

        $this->put($this->base.'/schulhaeuser/'.$school->id, ['name' => 'Schulhaus Eiche', 'lock_version' => $school->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('Schulhaus Eiche', $school->fresh()?->name);
        $this->put($this->base.'/schulhaeuser/'.$school->id, ['name' => 'Schulhaus Birke', 'lock_version' => $school->lock_version])->assertSessionHasErrors('school');
        $this->assertSame('Schulhaus Eiche', $school->fresh()?->name);

        $this->put($this->base.'/klassen/'.$class->id, ['name' => '6c', 'school_id' => $school->id, 'lock_version' => $class->lock_version])->assertSessionHasNoErrors();
        $this->put($this->base.'/klassen/'.$class->id, ['name' => '6d', 'school_id' => $school->id, 'lock_version' => $class->lock_version])->assertSessionHasErrors('school');
        $this->assertSame('6c', $class->fresh()?->name);
    }

    public function test_nach_der_einladung_nur_noch_die_bezeichnung_und_nach_abschluss_nichts(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $other = $this->school('Schulhaus Bachwiese');
        $class = $this->klass($school, '6a');
        $class->forceFill(['status' => ClassStatus::LinkSent])->save();
        $this->signIn('editor');
        $url = $this->base.'/klassen/'.$class->id;

        $this->put($url, ['name' => '6a', 'school_id' => $other->id, 'lock_version' => $class->lock_version])->assertSessionHasErrors('school_id');
        $this->put($url, ['name' => '6b', 'school_id' => $school->id, 'lock_version' => $class->lock_version])->assertSessionHasNoErrors();
        $this->delete($url)->assertSessionHasErrors('class');

        $class->refresh()->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->put($url, ['name' => '6c', 'school_id' => $school->id, 'lock_version' => $class->lock_version])->assertSessionHasErrors('class');
        $this->assertSame('6b', $class->fresh()?->name);
    }

    public function test_loeschen_nur_wenn_nichts_daran_haengt(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $class = $this->klass($school, '6a');
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $this->signIn('editor');

        $this->delete($this->base.'/schulhaeuser/'.$school->id)->assertSessionHasErrors('school');
        $this->delete($this->base.'/klassen/'.$class->id)->assertSessionHasErrors('class');
        $this->assertSame($class->id, $student->fresh()?->transition_class_id);

        $student->forceFill(['transition_class_id' => null])->save();
        $this->delete($this->base.'/klassen/'.$class->id)->assertSessionHasNoErrors();
        $this->delete($this->base.'/schulhaeuser/'.$school->id)->assertSessionHasNoErrors();
        $this->assertSame(0, SendingSchool::query()->count());
    }

    public function test_abgeschlossene_einschulung_und_archivierte_schulgemeinde_nur_lesbar(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $closed = TransitionRound::factory()->create(['status' => RoundStatus::Closed]);
        $class = $this->klass($school, '6z', $closed);
        $this->signIn('editor');

        $this->post($this->base.'/einschulungen/'.$closed->id.'/klassen', ['name' => '6a', 'school_id' => $school->id])->assertSessionHasErrors('class');
        $this->put($this->base.'/klassen/'.$class->id, ['name' => '6a', 'school_id' => $school->id, 'lock_version' => $class->lock_version])->assertSessionHasErrors('class');
        $this->delete($this->base.'/klassen/'.$class->id)->assertSessionHasErrors('class');

        $this->municipality->forceFill(['archived_at' => now()])->save();
        $this->post($this->base.'/schulhaeuser', ['name' => 'Schulhaus Neu'])->assertSessionHasErrors('school');
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6a', 'school_id' => $school->id])->assertSessionHasErrors('school');
    }

    public function test_schulhaus_und_klasse_einer_anderen_schulgemeinde_bleiben_unberuehrt(): void
    {
        $foreignSchool = SendingSchool::factory()->create();
        $foreignClass = $this->klass($foreignSchool, '6a');
        $own = $this->school('Schulhaus Ahorn');
        $this->signIn('admin');

        $this->put($this->base.'/schulhaeuser/'.$foreignSchool->id, ['name' => 'Neu', 'lock_version' => 0])->assertNotFound();
        $this->delete($this->base.'/schulhaeuser/'.$foreignSchool->id)->assertNotFound();
        $this->put($this->base.'/klassen/'.$foreignClass->id, ['name' => 'Neu', 'school_id' => $own->id, 'lock_version' => 0])->assertNotFound();
        $this->delete($this->base.'/klassen/'.$foreignClass->id)->assertNotFound();
        $this->post($this->base.'/einschulungen/'.$this->round->id.'/klassen', ['name' => '6b', 'school_id' => $foreignSchool->id])->assertSessionHasErrors('school_id');
    }

    /** Auflage 1592: Die Seite nennt nur Schulhäuser, Klassen und Gründe, keine Kinder, Lehrpersonen oder Zahlen dazu. */
    public function test_seite_zeigt_klassen_offener_einschulungen_ohne_personen(): void
    {
        $school = $this->school('Schulhaus Ahorn');
        $class = $this->klass($school, '6a');
        $this->klass($school, '6z', TransitionRound::factory()->create(['status' => RoundStatus::Closed]));
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id, 'family_name' => 'Testkindname']);
        $this->signIn('secretariat');

        $response = $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('school_classes', [
                'schools' => [['id' => $school->id, 'name' => 'Schulhaus Ahorn', 'postal_street' => '', 'postal_locality' => '', 'lock_version' => $school->lock_version, 'delete_blocked' => MunicipalityClasses::SCHOOL_IN_USE]],
                'rounds' => [['id' => $this->round->id, 'name' => $this->round->name, 'classes' => [[
                    'id' => $class->id, 'name' => '6a', 'school_id' => $school->id, 'school' => 'Schulhaus Ahorn', 'lock_version' => $class->lock_version,
                    'edit_blocked' => null, 'school_blocked' => null, 'delete_blocked' => MunicipalityClasses::CLASS_IN_USE,
                ]]]],
            ]));
        $response->assertDontSee($student->family_name);
    }

    private function school(string $name): SendingSchool
    {
        return SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id, 'name' => $name]);
    }

    private function klass(SendingSchool $school, string $name, ?TransitionRound $round = null): TransitionClass
    {
        return TransitionClass::factory()->create(['sending_school_id' => $school->id, 'transition_round_id' => ($round ?? $this->round)->id, 'name' => $name]);
    }
}
