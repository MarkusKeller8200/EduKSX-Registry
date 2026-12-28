<?php

namespace Tests\Feature;

use App\Models\SecondaryClass;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\User;
use App\Transition\ClassAssignment\SecondarySchoolHouseHeads;
use App\Transition\ExitOutcome;
use App\Transition\Process\ExitOutcomes;
use App\Transition\Process\NotEnteringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/** Schulhäuser, Schulleitungen und Regeln pflegt nur die Verwaltung (#439 Paket 5a, H3, Auflagen 1552, 1556). Nur erfundene Daten. */
final class HouseManagementTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
        config(['registry.features.class_assignment' => true]);
    }

    private function headOf(SecondarySchoolHouse $house): User
    {
        $user = $this->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function events(string $action): array
    {
        return DB::table('security_events')->where('action', $action)->orderBy('occurred_at')->pluck('details')->map(fn (string $d): array => (array) json_decode($d, true))->values()->all();
    }

    public function test_schulleitung_aendert_weder_schulhaeuser_noch_schulleitungen_oder_regeln(): void
    {
        $head = $this->headOf($this->houseA);
        $house = '/verwaltung/sek-schulhaeuser/'.$this->houseA->id;
        $round = '/verwaltung/einschulungen/'.$this->round->id;
        $this->post('/verwaltung/sek-schulhaeuser', ['name' => 'Schulhaus Muster'])->assertForbidden();
        $this->put($house, ['name' => 'Neu', 'lock_version' => $this->houseA->lock_version])->assertForbidden();
        $this->delete($house, ['lock_version' => $this->houseA->lock_version])->assertForbidden();
        $this->post($house.'/reaktivieren', ['lock_version' => $this->houseA->lock_version])->assertForbidden();
        $this->put('/verwaltung/sek-schulhaeuser/'.$this->houseB->id.'/schulleitung', ['user_ids' => [$head->id]])->assertForbidden();
        $this->put($house.'/farbe', ['color' => SecondarySchoolHouse::COLORS[1], 'lock_version' => $this->houseA->lock_version])->assertForbidden();
        $this->post($house.'/bild')->assertForbidden();
        $this->delete($house.'/bild')->assertForbidden();
        $this->put($round.'/schulhaus-regeln', ['rules' => []])->assertForbidden();
        $this->put($round.'/klassengroessen', ['sizes' => [], 'lock_version' => 0])->assertForbidden();
        $this->post($round.'/sek-klassen/uebernehmen')->assertForbidden();
        $this->post($round.'/klasseneinteilung/abschliessen', ['lock_version' => 0])->assertForbidden();

        $this->withoutVite()->get($round.'/sek-klassen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_manage', false)->where('gaps', null)->where('head_candidates', [])
            ->where('houses.0.can_edit_classes', true)->where('houses.1.can_edit_classes', false));
        $this->withoutVite()->get($round.'/schulhaus-regeln')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_manage', false));
    }

    public function test_schulleitung_bearbeitet_nur_klassen_ihres_schulhauses(): void
    {
        $this->headOf($this->houseA);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen';
        $this->post($url, ['house_id' => $this->houseA->id, 'name' => '1z'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($url, ['house_id' => $this->houseB->id, 'name' => '2z'])->assertForbidden();
        $this->put('/verwaltung/sek-klassen/'.$this->class1a->id, ['name' => '1x', 'lock_version' => $this->class1a->lock_version])->assertSessionHasNoErrors();
        $this->put('/verwaltung/sek-klassen/'.$this->class2a->id, ['name' => '2x', 'lock_version' => $this->class2a->lock_version])->assertForbidden();
        $this->delete('/verwaltung/sek-klassen/'.$this->class2a->id, ['lock_version' => $this->class2a->lock_version])->assertForbidden();
        $this->assertSame(['1b', '1x', '1z', '2a'], SecondaryClass::query()->orderBy('name')->pluck('name')->all());

        // Archivieren hebt die Beschränkung nicht auf (Auflage 1554)
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->delete('/verwaltung/sek-klassen/'.$this->class2a->id, ['lock_version' => $this->class2a->lock_version])->assertForbidden();
    }

    public function test_mit_einem_schulhaus_keine_beschraenkung(): void
    {
        $this->class2a->delete();
        $this->houseB->delete();
        $this->signIn('school_head');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen', ['house_id' => $this->houseA->id, 'name' => '1z'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_niemand_ordnet_sich_selbst_zu(): void
    {
        $other = User::factory()->role('school_head')->create();
        $user = $this->signIn('admin');
        // Schulleitung, die das Recht aus einer zweiten Rolle hätte
        $both = User::factory()->role('school_head')->create();
        $service = new SecondarySchoolHouseHeads;
        try {
            $service->assign($this->houseA, [$other->id, $both->id], $both);
            $this->fail('Selbstzuordnung muss scheitern');
        } catch (ValidationException $e) {
            $this->assertSame([SecondarySchoolHouseHeads::SELF], $e->errors()['user_ids']);
        }
        $this->assertSame(0, SecondarySchoolHouseHead::query()->count());

        // schon zugeordnet: darf bleiben, wenn die Person andere ändert, und sich entfernen
        $service->assign($this->houseA, [$both->id], $user);
        $service->assign($this->houseA, [$both->id, $other->id], $both);
        $service->assign($this->houseA, [$other->id], $both);
        $events = $this->events('class_assignment.house_heads_changed');
        $this->assertSame([[$both->id], []], [$events[0]['added'], $events[0]['removed']]);
        $this->assertSame([[], [$both->id]], [$events[2]['added'], $events[2]['removed']]);
    }

    public function test_protokoll_nennt_altes_und_neues_schulhaus(): void
    {
        $this->signIn('admin');
        $school = $this->primaryClass->sending_school_id;
        $rules = '/verwaltung/einschulungen/'.$this->round->id.'/schulhaus-regeln';
        $this->put($rules, ['rules' => [$school => $this->houseA->id]])->assertSessionHasNoErrors();
        $this->put($rules, ['rules' => [$school => $this->houseB->id]])->assertSessionHasNoErrors();
        $this->assertSame([['school_id' => $school, 'from' => $this->houseA->id, 'to' => $this->houseB->id]], $this->events('class_assignment.house_rules_changed')[1]['changes']);
        $this->assertSame(1, SecondaryHouseRule::query()->count());

        $anna = $this->kids['Anna'];
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung';
        $version = fn (): ?int => $anna->classAssignment()->value('lock_version');
        $this->post($url, ['versions' => [$anna->id => null], 'student_ids' => [$anna->id], 'house_id' => $this->houseA->id, 'class_id' => null])->assertSessionHasNoErrors();
        $this->post($url, ['versions' => [$anna->id => $version()], 'student_ids' => [$anna->id], 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])->assertSessionHasNoErrors();
        $this->post($url, ['versions' => [$anna->id => $version()], 'student_ids' => [$anna->id], 'house_id' => $this->houseB->id, 'class_id' => null])->assertSessionHasNoErrors();
        $this->post($url.'/entfernen', ['versions' => [$anna->id => $version()], 'student_ids' => [$anna->id]])->assertSessionHasNoErrors();
        // ein Wechsel nur der Klasse zählt nicht
        $this->assertSame([[null, $this->houseA->id], [$this->houseA->id, $this->houseB->id], [$this->houseB->id, null]],
            array_map(fn (array $e): array => [$e['from'], $e['to']], $this->events('class_assignment.house_changed')));
        $this->assertSame([$anna->id], $this->events('class_assignment.house_changed')[0]['student_ids']);
    }

    public function test_protokoll_beim_loeschen_und_beim_austritt(): void
    {
        $head = User::factory()->role('school_head')->create();
        $admin = $this->signIn('admin');
        $house = SecondarySchoolHouse::factory()->create();
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $head->id])->save();
        $school = $this->primaryClass->sending_school_id;
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $school, 'secondary_school_house_id' => $house->id])->save();
        // mit einer Regel nur archiviert: gelöscht sähen alle Schulleitungen diese Kinder (Auflage 1553)
        $this->delete('/verwaltung/sek-schulhaeuser/'.$house->id, ['lock_version' => $house->fresh()?->lock_version])->assertSessionHasNoErrors();
        $this->assertNotNull($house->fresh()?->archived_at);
        $this->assertSame(1, SecondaryHouseRule::query()->where('secondary_school_house_id', $house->id)->count());
        SecondaryHouseRule::query()->where('secondary_school_house_id', $house->id)->delete();
        $this->delete('/verwaltung/sek-schulhaeuser/'.$house->id, ['lock_version' => $house->fresh()?->lock_version])->assertSessionHasNoErrors();
        $this->assertSame([$head->id], $this->events('class_assignment.house_deleted')[0]['removed']);

        $url = '/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung';
        foreach (['Anna', 'Ben'] as $name) {
            $this->post($url, ['versions' => [$this->kids[$name]->id => null], 'house_id' => $this->houseA->id, 'class_id' => null])->assertSessionHasNoErrors();
        }
        app(NotEnteringService::class)->mark($this->kids['Anna']);
        ExitOutcomes::record($this->kids['Ben'], ExitOutcome::PrivateSchool, $admin);
        $left = array_values(array_filter($this->events('class_assignment.house_changed'), fn (array $e): bool => $e['to'] === null));
        $this->assertSame([[$this->kids['Anna']->id], [$this->kids['Ben']->id]], array_column($left, 'student_ids'));
        $this->assertSame([$this->houseA->id, $this->houseA->id], array_column($left, 'from'));
    }

    public function test_luecken_zaehlen_archivierte_schulhaeuser_mit(): void
    {
        $this->signIn('admin');
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen';
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->primaryClass->sending_school_id, 'secondary_school_house_id' => $this->houseB->id])->save();
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->withoutVite()->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('gaps.houses', ['Schulhaus Ahorn', 'Schulhaus Birke (archiviert)']));

        $this->class2a->delete();
        $this->houseB->delete();
        $this->withoutVite()->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('gaps', null));
    }

    public function test_verwaltung_sieht_luecken_der_zuordnung(): void
    {
        $head = User::factory()->role('school_head')->create(['name' => 'Beliebig Muster']);
        $this->signIn('admin');
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen';
        $this->withoutVite()->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('gaps.children', 7)->has('gaps.schools', 1)->where('gaps.heads', ['Beliebig Muster'])->where('gaps.houses', ['Schulhaus Ahorn', 'Schulhaus Birke']));

        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->primaryClass->sending_school_id, 'secondary_school_house_id' => $this->houseA->id])->save();
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $head->id])->save();
        $this->withoutVite()->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('gaps', ['children' => 0, 'schools' => [], 'heads' => [], 'houses' => ['Schulhaus Birke']])
            ->where('houses.0.heads.0.since', now()->toDateString())->where('houses.0.heads.0.ident', false));
    }
}
