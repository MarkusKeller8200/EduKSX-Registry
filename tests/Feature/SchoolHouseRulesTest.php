<?php

namespace Tests\Feature;

use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SendingSchool;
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

    public function test_regeln_speichern_und_entfernen(): void
    {
        $school = $this->primaryClass->sending_school_id;
        $this->signIn('school_head');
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

        // Regel auf archiviertes Schulhaus schlägt nichts vor
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', fn ($rows): bool => collect($rows)->keyBy('id')[$this->kids['Ben']->id]['suggested_house_id'] === null));
    }
}
