<?php

namespace Tests\Feature;

use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingSchool;
use App\Models\TransitionRound;
use App\Transition\ExitOutcome;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5, Auflagen 708–711). Nur erfundene
 * Daten.
 */
final class SchoolHouseRulesTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    private function url(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/schulhaus-regeln';
    }

    public function test_nur_mit_einteilen(): void
    {
        $school = $this->primaryClass->sending_school_id;
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertForbidden();
            $this->put($this->url(), ['rules' => [$school => $this->houseA->id]])->assertForbidden();
        }
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('verwaltung/runden/schulhaus-regeln')
                ->has('schools', 1)
                ->where('schools.0.id', $school)
                ->where('schools.0.house_id', null)
                ->has('houses', 2));
        }
        // feste Menüadresse der laufenden Einschulung
        $this->get('/verwaltung/einschulung/schulhaus-regeln')->assertRedirect($this->url());
    }

    public function test_zu_wenig_plaetze_je_abteilung(): void
    {
        $school = $this->primaryClass->sending_school_id;
        SecondaryClass::query()->where('transition_round_id', $this->round->id)->delete();
        foreach (['A' => 40, 'B' => 1] as $division => $capacity) {
            SecondaryClass::query()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $this->houseA->id,
                'name' => '1'.strtolower($division), 'division' => $division, 'capacity' => $capacity]);
        }
        $this->signIn('admin');
        // ohne Regel keine Aussage, mit Regel zählt jede Abteilung einzeln, obwohl der Standort insgesamt genügend Plätze hat
        $this->assertSame([], $this->shortages());
        $this->put($this->url(), ['rules' => [$school => $this->houseA->id]])->assertSessionHasNoErrors();
        $missing = $this->shortages();
        $this->assertArrayHasKey('B', $missing);
        $this->assertArrayNotHasKey('A', $missing);
        // eine gemischte Klasse nimmt alle auf: keine Aussage
        SecondaryClass::query()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $this->houseA->id, 'name' => '1x', 'capacity' => 2]);
        $this->assertSame([], $this->shortages());
    }

    /** @return array<string, int> */
    private function shortages(): array
    {
        $houses = $this->get($this->url())->assertOk()->inertiaProps('houses');

        return (array) collect($houses)->firstWhere('id', $this->houseA->id)['shortages'];
    }

    public function test_regeln_speichern_und_entfernen(): void
    {
        $school = $this->primaryClass->sending_school_id;
        $this->signIn('admin');
        $this->put($this->url(), ['rules' => [$school => $this->houseB->id]])->assertSessionHasNoErrors()->assertSessionHas('status', '1 Regel geändert.');
        $this->assertSame($this->houseB->id, SecondaryHouseRule::query()->sole()->secondary_school_house_id);
        $this->put($this->url(), ['rules' => [$school => $this->houseB->id]])->assertSessionHas('status', 'Keine Änderung.');

        // fremdes Primarschulhaus (nicht in der Einschulung)
        $foreign = SendingSchool::factory()->create();
        $this->put($this->url(), ['rules' => [$foreign->id => $this->houseA->id]])->assertSessionHasErrors('rules');
        // archiviertes Sek-Schulhaus nicht wählbar (Auflage 710)
        $this->houseA->forceFill(['archived_at' => now()])->save();
        $this->put($this->url(), ['rules' => [$school => $this->houseA->id]])->assertSessionHasErrors('rules');

        $this->put($this->url(), ['rules' => [$school => null]])->assertSessionHasNoErrors();
        $this->assertSame(0, SecondaryHouseRule::query()->count());

        // Protokoll nur mit IDs und Anzahl (Auflage 711)
        $events = DB::table('security_events')->where('action', 'class_assignment.house_rules_changed')->pluck('details')->implode(' ');
        $this->assertStringContainsString($this->round->id, $events);
        $this->assertStringNotContainsString('Schulhaus', $events);

        // abgeschlossene Einschulung: nur lesen
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->put($this->url(), ['rules' => [$school => $this->houseB->id]])->assertSessionHasErrors('rules');
    }

    public function test_vorschlag_nur_ohne_einteilung_nichts_gespeichert(): void
    {
        $school = $this->primaryClass->sending_school_id;
        $this->signIn('admin');
        $this->put($this->url(), ['rules' => [$school => $this->houseB->id]])->assertSessionHasNoErrors();
        $anna = $this->kids['Anna'];
        $this->post($this->assignmentUrl(), ['versions' => [$anna->id => null], 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();

        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', function ($rows) use ($anna): bool {
                $rows = collect($rows)->keyBy('id');

                // eingeteilt: kein Vorschlag; sonst Sek-Schulhaus aus der Regel
                return $rows[$anna->id]['suggested_house_id'] === null
                    && $rows[$this->kids['Ben']->id]['suggested_house_id'] === $this->houseB->id;
            }));
        // nichts automatisch gespeichert (Auflage 709)
        $this->assertSame(1, SecondaryClassAssignment::query()->count());

        // Regel auf archiviertes Schulhaus schlägt nichts vor, solange zwei andere aktiv sind (#709)
        SecondarySchoolHouse::factory()->create();
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', fn ($rows): bool => collect($rows)->keyBy('id')[$this->kids['Ben']->id]['suggested_house_id'] === null));
    }

    public function test_prognose_zaehlt_ohne_namen(): void
    {
        $school = $this->primaryClass->sending_school_id;
        $anna = $this->kids['Anna'];
        // fester Name: Er steht auf jeder Seite und darf nicht zufällig «Dario» heissen (#64)
        $this->signIn('admin')->forceFill(['name' => 'Testperson Verwaltung'])->save();
        $this->post($this->assignmentUrl(), ['versions' => [$anna->id => null], 'house_id' => $this->houseA->id, 'class_id' => null])->assertSessionHasNoErrors();
        // nicht eintretend und Eintritt an eine andere Schule zählen nicht
        $this->kids['Ben']->forceFill(['not_entering_at' => now()])->save();
        $this->kids['Cleo']->forceFill(['exit_outcome' => ExitOutcome::leavingValues()[0], 'exit_outcome_at' => now()])->save();
        // Wunsch nur offen und nur ohne Einteilung; doppelt erfasst zählt einmal
        foreach ([['Dario', 'open'], ['Dario', 'open'], ['Elin', 'considered'], ['Anna', 'open']] as [$name, $outcome]) {
            PlacementWish::factory()->create([
                'transition_student_id' => $this->kids[$name]->id, 'content' => null, 'secondary_school_house_id' => $this->houseA->id, 'outcome' => $outcome,
            ]);
        }

        $response = $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('schools.0.id', $school)
            // Dario, Elin, Fynn und Ole (ohne massgebende Zuteilung)
            ->where('schools.0.open', 4)
            ->where('schools.0.assigned', [$this->houseA->id => 1])
            ->where('schools.0.wishes', [$this->houseA->id => 1])
            ->where('without_school.open', 0)
            ->where('houses.0.classes', ['count' => 2, 'own_seats' => 0, 'by_size' => ['A' => 1, 'mixed' => 1]])
            ->where('houses.1.classes', ['count' => 1, 'own_seats' => 0, 'by_size' => ['mixed' => 1]]));
        foreach (['Erfundenkind', 'Offenzuteilung', 'Dario', $anna->id] as $personal) {
            $response->assertDontSee($personal);
        }
    }

    public function test_einziger_standort_wird_immer_vorgeschlagen(): void
    {
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->signIn('admin');
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', fn ($rows): bool => collect($rows)->every(fn (array $row): bool => $row['suggested_house_id'] === $this->houseA->id)));
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
    }

    public function test_regel_aendern_ueberschreibt_keine_einteilung(): void
    {
        $anna = $this->kids['Anna'];
        $this->signIn('admin');
        $this->post($this->assignmentUrl(), ['versions' => [$anna->id => null], 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();
        $this->put($this->url(), ['rules' => [$this->primaryClass->sending_school_id => $this->houseB->id]])->assertSessionHasNoErrors();
        $assignment = SecondaryClassAssignment::query()->sole();
        $this->assertSame([$this->houseA->id, $this->class1a->id], [$assignment->secondary_school_house_id, $assignment->secondary_class_id]);
    }

    public function test_regeln_der_letzten_einschulung_nur_als_angebot(): void
    {
        $school = $this->primaryClass->sending_school_id;
        $this->signIn('admin');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('previous', null));
        $previous = TransitionRound::factory()->create(['school_year_start' => 2026, 'name' => 'Einschulung 2026/27']);
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $previous->id, 'sending_school_id' => $school, 'secondary_school_house_id' => $this->houseB->id])->save();
        // spätere Einschulung zählt nicht als frühere
        $later = TransitionRound::factory()->create(['school_year_start' => 2028]);
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $later->id, 'sending_school_id' => $school, 'secondary_school_house_id' => $this->houseA->id])->save();

        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('previous.name', 'Einschulung 2026/27')
            ->where('previous.rules', [$school => $this->houseB->id])
            ->where('schools.0.house_id', null));
        $this->assertSame(0, SecondaryHouseRule::query()->where('transition_round_id', $this->round->id)->count());
    }

    public function test_klassengroessen(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/klassengroessen';
        $this->signIn('secretariat');
        $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => ['A' => 20]])->assertForbidden();

        $this->signIn('admin');
        $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => ['A' => 20, 'B' => null, 'mixed' => 18]])->assertSessionHasNoErrors();
        $this->assertEquals(['A' => 20, 'mixed' => 18], $this->round->fresh()?->planned_class_sizes);
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('class_sizes.A', 20)->where('class_sizes.mixed', 18));
        // inzwischen geändert: nichts still überschreiben
        $this->put($url, ['lock_version' => 0, 'sizes' => ['A' => 25]])->assertSessionHasErrors('lock_version');
        // eine übernommene Klasse mit einer Abteilung, die diese Einschulung nicht führt, braucht trotzdem eine Grösse
        $this->class1a->forceFill(['division' => 'C'])->save();
        $this->round->refresh()->forceFill(['divisions' => 'A,B'])->save();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('divisions', ['A', 'B', 'C']));
        foreach ([0, 41, 'viele'] as $wrong) {
            $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => ['A' => $wrong]])->assertSessionHasErrors('sizes.A');
        }
        $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => ['X' => 20]])->assertSessionHasErrors('sizes');
        $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => []])->assertSessionHasNoErrors();
        $this->assertNull($this->round->fresh()?->planned_class_sizes);

        $this->round->refresh()->forceFill(['status' => RoundStatus::Closed])->save();
        $this->put($url, ['lock_version' => $this->round->fresh()?->lock_version, 'sizes' => ['A' => 20]])->assertSessionHasErrors('sizes');
    }

    public function test_farbe_je_schulhaus(): void
    {
        // neue Schulhäuser erhalten der Reihe nach verschiedene Farben
        $this->assertSame(['teal', 'violet'], [$this->houseA->fresh()?->color, $this->houseB->fresh()?->color]);
        $url = '/verwaltung/sek-schulhaeuser/'.$this->houseA->id.'/farbe';
        $version = (int) $this->houseA->fresh()?->lock_version;
        $this->signIn('secretariat');
        $this->put($url, ['color' => 'blue', 'lock_version' => $version])->assertForbidden();

        $this->signIn('admin');
        $this->put($url, ['color' => 'pink', 'lock_version' => $version])->assertSessionHasErrors('color');
        $this->put($url, ['color' => 'blue', 'lock_version' => $version])->assertSessionHasNoErrors();
        $this->put($url, ['color' => 'rose', 'lock_version' => $version])->assertSessionHasErrors('lock_version');
        $this->assertSame('blue', $this->houseA->fresh()?->color);
        // Farbe und Stand «aktiv» stehen allen Seiten der Verwaltung zur Verfügung (Menüpunkt ab zwei aktiven)
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('secondaryHouses', [
                ['id' => $this->houseA->id, 'name' => 'Schulhaus Ahorn', 'color' => 'blue', 'active' => true],
                ['id' => $this->houseB->id, 'name' => 'Schulhaus Birke', 'color' => 'violet', 'active' => false],
            ]));
    }
}
