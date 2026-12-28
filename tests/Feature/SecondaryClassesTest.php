<?php

namespace Tests\Feature;

use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Schulhäuser und Sek-Klassen je Einschulung (#31, K1, Entscheid F1, Auflagen 521, 526, 532). Nur erfundene Daten.
 */
final class SecondaryClassesTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    public function test_nur_mit_einteilen_und_zuteilung_lesen(): void
    {
        $this->get($this->pageUrl())->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertForbidden();
            $this->post('/verwaltung/sek-schulhaeuser', ['name' => 'Schulhaus Eiche'])->assertForbidden();
            $this->put('/verwaltung/sek-klassen/'.$this->class1a->id, ['name' => '1x', 'lock_version' => 0])->assertForbidden();
        }
        // admin ohne placement_decisions.read_sensitive (Auflage 521)
        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, ['placement_decisions.read_sensitive']))]);
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertForbidden();
        config(['eduksx.access.roles.admin' => $roles]);

        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('verwaltung/runden/sek-klassen')
                ->has('houses', 2)
                ->where('houses.0.name', 'Schulhaus Ahorn')
                ->has('houses.0.classes', 2)
                ->where('houses.0.classes.1.division', 'A')
                ->where('divisions', ['A', 'B', 'C'])
                ->where('class_name_hint', fn (string $hint): bool => str_contains($hint, 'Ohne Abteilung')));
        }
    }

    public function test_schulhaeuser_anlegen_umbenennen_eindeutig(): void
    {
        $this->signIn('admin');
        $this->post('/verwaltung/sek-schulhaeuser', ['name' => 'Schulhaus Eiche'])->assertSessionHasNoErrors();
        $this->post('/verwaltung/sek-schulhaeuser', ['name' => ' schulhaus eiche '])->assertSessionHasErrors(['name' => 'Dieses Schulhaus gibt es schon.']);
        $this->assertSame(1, SecondarySchoolHouse::query()->where('name_key', 'schulhauseiche')->count());

        $house = SecondarySchoolHouse::query()->where('name', 'Schulhaus Eiche')->firstOrFail();
        $this->put('/verwaltung/sek-schulhaeuser/'.$house->id, ['name' => 'Schulhaus Linde', 'lock_version' => $house->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('Schulhaus Linde', $house->fresh()?->name);
        // veralteter Stand
        $this->put('/verwaltung/sek-schulhaeuser/'.$house->id, ['name' => 'Schulhaus Ulme', 'lock_version' => 0])->assertSessionHasErrors('lock_version');

        // Sicherheitsprotokoll nur mit IDs (Auflage 532)
        $event = DB::table('security_events')->where('action', 'class_assignment.house_created')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Eiche', (string) json_encode($event));
    }

    public function test_klassen_anlegen_aendern_und_eindeutig_je_schulhaus(): void
    {
        $this->signIn('admin');
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen';
        $this->post($url, ['house_id' => $this->houseB->id, 'name' => '2b', 'division' => 'B'])->assertSessionHasNoErrors();
        $this->post($url, ['house_id' => $this->houseB->id, 'name' => '2 B'])->assertSessionHasErrors(['name' => 'Diese Klasse gibt es in diesem Schulhaus schon.']);
        // gleicher Name in einem anderen Schulhaus erlaubt
        $this->post($url, ['house_id' => $this->houseA->id, 'name' => '2b'])->assertSessionHasNoErrors();
        // Abteilung nur aus dem Sek-Modell der Einschulung
        $this->post($url, ['house_id' => $this->houseA->id, 'name' => '3a', 'division' => 'D'])->assertSessionHasErrors('division');

        $class = SecondaryClass::query()->where('secondary_school_house_id', $this->houseB->id)->where('name', '2b')->firstOrFail();
        $this->assertSame('B', $class->division);
        $this->put('/verwaltung/sek-klassen/'.$class->id, ['name' => '2c', 'division' => null, 'lock_version' => $class->lock_version])->assertSessionHasNoErrors();
        $class->refresh();
        $this->assertSame(['2c', null], [$class->name, $class->division]);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.1.classes', fn ($classes): bool => collect($classes)->pluck('name')->contains('2c')));
    }

    public function test_klasse_mit_kindern_nicht_loeschbar_schulhaus_mit_klassen_wird_archiviert(): void
    {
        $this->signIn('admin');
        $kid = $this->kids['Anna'];
        $this->post($this->assignmentUrl(), ['versions' => [$kid->id => null], 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();

        $this->delete('/verwaltung/sek-klassen/'.$this->class1a->id.'?lock_version='.$this->class1a->lock_version)
            ->assertSessionHasErrors(['class' => 'Der Klasse ist 1 Kind zugeteilt. Bitte das Kind zuerst umteilen.']);
        $this->assertNotNull($this->class1a->fresh());

        $this->delete('/verwaltung/sek-klassen/'.$this->class2a->id.'?lock_version='.$this->class2a->lock_version)->assertSessionHasNoErrors();
        $this->assertNull($this->class2a->fresh());

        // Schulhaus mit Klassen: archivieren statt löschen
        $this->delete('/verwaltung/sek-schulhaeuser/'.$this->houseA->id.'?lock_version='.$this->houseA->lock_version)->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Schulhaus archiviert statt gelöscht: Es hat 2 Klassen, 1 eingeteiltes Kind und 0 Schulhausregeln (alle Einschulungen). Es nimmt keine neuen Kinder auf; bestehende Einteilungen bleiben.');
        $this->assertNotNull($this->houseA->fresh()?->archived_at);
        $this->assertSame(1, SecondaryClassAssignment::query()->count());
        // archiviert: keine neuen Kinder
        $this->post($this->assignmentUrl(), ['versions' => [$this->kids['Ben']->id => null], 'house_id' => $this->houseA->id, 'class_id' => null])
            ->assertSessionHasErrors('house_id');
        // Schulhaus ohne Klassen: löschen
        $this->delete('/verwaltung/sek-schulhaeuser/'.$this->houseB->id.'?lock_version='.$this->houseB->lock_version)->assertSessionHasNoErrors();
        $this->assertNull($this->houseB->fresh());
        // wieder aktivieren
        $house = $this->houseA->fresh();
        $this->assertNotNull($house);
        $this->post('/verwaltung/sek-schulhaeuser/'.$house->id.'/reaktivieren', ['lock_version' => $house->lock_version])->assertSessionHasNoErrors();
        $this->assertNull($house->fresh()?->archived_at);
    }

    public function test_aus_letzter_einschulung_uebernehmen_ohne_kinder(): void
    {
        $this->signIn('admin');
        $this->post($this->assignmentUrl(), ['versions' => [$this->kids['Anna']->id => null], 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();
        $next = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        SecondaryClass::factory()->create(['transition_round_id' => $next->id, 'secondary_school_house_id' => $this->houseA->id, 'name' => '1 A']);

        $this->get('/verwaltung/einschulungen/'.$next->id.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('previous_round.id', $this->round->id));
        $this->post('/verwaltung/einschulungen/'.$next->id.'/sek-klassen/uebernehmen')->assertSessionHasNoErrors()
            ->assertSessionHas('status', '2 Klassen übernommen.');

        $copied = SecondaryClass::query()->where('transition_round_id', $next->id)->orderBy('name')->get();
        $this->assertSame(['1 A', '1b', '2a'], $copied->pluck('name')->all());
        $this->assertSame('A', $copied->firstWhere('name', '1b')?->division);
        $this->assertSame(0, SecondaryClassAssignment::query()->where('transition_round_id', $next->id)->count());

        // ohne frühere Einschulung mit Klassen
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen/uebernehmen')->assertSessionHasErrors('copy');
    }

    public function test_uebernehmen_nennt_uebersprungene_archivierte_schulhaeuser(): void
    {
        $this->signIn('admin');
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $next = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);

        $this->post('/verwaltung/einschulungen/'.$next->id.'/sek-klassen/uebernehmen')->assertSessionHasNoErrors()
            ->assertSessionHas('status', '2 Klassen übernommen. Nicht übernommen (archiviert): Schulhaus Birke.');
        $this->assertSame(['1a', '1b'], SecondaryClass::query()->where('transition_round_id', $next->id)->orderBy('name')->pluck('name')->all());
        // zweiter Aufruf: alles schon da, nichts doppelt
        $this->post('/verwaltung/einschulungen/'.$next->id.'/sek-klassen/uebernehmen')->assertSessionHasNoErrors()
            ->assertSessionHas('status', '0 Klassen übernommen. Nicht übernommen (archiviert): Schulhaus Birke.');
    }

    public function test_kapazitaet_je_klasse_sonst_klassengroesse_der_abteilung(): void
    {
        $this->signIn('admin');
        $this->round->forceFill(['planned_class_sizes' => ['A' => 22]])->save();
        $url = '/verwaltung/sek-klassen/'.$this->class1a->id;
        foreach ([0, 41, 'viele', 2.5] as $invalid) {
            $this->put($url, ['name' => '1a', 'capacity' => $invalid, 'lock_version' => 0])->assertSessionHasErrors('capacity');
        }
        $this->put($url, ['name' => '1a', 'capacity' => 24, 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->post($this->pageUrl(), ['house_id' => $this->houseB->id, 'name' => '2b', 'division' => 'A', 'capacity' => 18])->assertSessionHasNoErrors();

        // 1a eigener Wert, 1b Klassengrösse der Abteilung A, 2a gemischt ohne Angabe, 2b eigener Wert vor der Klassengrösse
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.classes', fn ($classes): bool => collect($classes)->pluck('seats', 'name')->all() === ['1a' => 24, '1b' => 22])
            ->where('houses.1.classes', fn ($classes): bool => collect($classes)->pluck('seats', 'name')->all() === ['2a' => null, '2b' => 18])
            ->where('houses.0.classes.1.capacity', null));
        // dieselben Plätze in der Prognose der Schulhausregeln
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulhaus-regeln')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.classes', ['count' => 2, 'own_seats' => 24, 'by_size' => ['A' => 1]])
            ->where('houses.1.classes', ['count' => 2, 'own_seats' => 18, 'by_size' => ['mixed' => 1]]));

        // leeren: wieder ohne eigenen Wert
        $this->put($url, ['name' => '1a', 'capacity' => null, 'lock_version' => 1])->assertSessionHasNoErrors();
        $this->assertNull($this->class1a->fresh()?->capacity);
    }

    public function test_klassengroesse_auch_fuer_abteilung_einer_uebernommenen_klasse(): void
    {
        $this->signIn('admin');
        $this->round->forceFill(['divisions' => 'A,B'])->save();
        $this->class1a->forceFill(['division' => 'C'])->save();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('divisions', ['A', 'B'])->where('size_divisions', ['A', 'B', 'C']));
        // mit eigener Kapazität braucht die Klasse keine geplante Grösse
        $this->class1a->forceFill(['capacity' => 12])->save();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('size_divisions', ['A', 'B']));
    }

    public function test_ueberbelegung_sperrt_nichts(): void
    {
        $this->signIn('admin');
        $this->class1a->forceFill(['capacity' => 1])->save();
        $kids = [$this->kids['Anna'], $this->kids['Ben']];
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf($kids), 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.classes.0.assigned', 2)->where('houses.0.classes.0.seats', 1));
    }

    public function test_kapazitaet_wird_uebernommen(): void
    {
        $this->signIn('admin');
        $this->class1a->forceFill(['capacity' => 20])->save();
        $next = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        $this->post('/verwaltung/einschulungen/'.$next->id.'/sek-klassen/uebernehmen')->assertSessionHasNoErrors();
        $this->assertSame(20, SecondaryClass::query()->where('transition_round_id', $next->id)->where('name', '1a')->value('capacity'));
    }

    public function test_schulhaus_nur_mit_kindern_gilt_als_benutzt(): void
    {
        $this->signIn('admin');
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Zeder', 'sort_order' => 99]);
        $inUse = fn (bool $expected): TestResponse => $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses', fn ($houses): bool => collect($houses)->firstWhere('id', $house->id)['in_use'] === $expected));
        $inUse(false);

        $this->post($this->assignmentUrl(), ['versions' => [$this->kids['Anna']->id => null], 'house_id' => $house->id, 'class_id' => null])->assertSessionHasNoErrors();
        $inUse(true);
    }

    public function test_datenherkunft_folgt_dem_verweis_auf_die_plattform(): void
    {
        $this->signIn('admin');
        $this->houseB->forceFill(['platform_id' => '0193b2c4-7a10-7d3e-9f21-2b8c4a6d1e10'])->save();
        $response = $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.source', 'manual')->where('houses.1.source', 'connect')->where('houses.1.classes.0.source', 'manual'));
        $response->assertDontSee('0193b2c4-7a10-7d3e-9f21-2b8c4a6d1e10');
    }

    public function test_migration_kapazitaet_hin_und_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_27_015000_add_capacity_to_secondary_classes.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('secondary_classes', 'capacity'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('secondary_classes', 'capacity'));
    }
}
