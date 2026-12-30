<?php

namespace Tests\Feature;

use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Career\LearnerHouses;
use App\Career\TransitionTakeover;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\Learner;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Schulhaus einer Person der Schullaufbahn von Hand (#805, Auflagen 2460–2463). Nur erfundene Daten. */
final class LearnerHouseTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    private SecondarySchoolHouse $houseA;

    private SecondarySchoolHouse $houseB;

    private Learner $learner;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-10-15 10:00:00');
        $this->withoutVite();
        $this->houseA = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn', 'sort_order' => 1]);
        $this->houseB = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke', 'sort_order' => 2]);
        $this->learner = $this->learner('Musterkind');
        $this->url = '/verwaltung/schullaufbahn/'.$this->learner->id;
    }

    private function learner(string $name): Learner
    {
        $learner = Learner::factory()->create(['family_name' => $name]);
        CareerEvent::factory()->create(['learner_id' => $learner->id]);

        return $learner;
    }

    private function schoolHead(SecondarySchoolHouse $house): User
    {
        $user = $this->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();

        return $user;
    }

    /** @return list<array{string|null, string, string|null, string|null}> */
    private function periods(): array
    {
        return CareerClassAssignment::query()->where('learner_id', $this->learner->id)->orderBy('starts_on')->get()
            ->map(fn (CareerClassAssignment $a): array => [$a->secondary_school_house_id, $a->starts_on->toDateString(), $a->ends_on?->toDateString(), $a->class_name])->all();
    }

    private function period(SecondarySchoolHouse $house, string $from, ?string $to = null, ?string $class = null): CareerClassAssignment
    {
        $period = new CareerClassAssignment;
        $period->forceFill([
            'learner_id' => $this->learner->id, 'school_year_start' => (int) substr($from, 0, 4), 'starts_on' => $from, 'ends_on' => $to,
            'secondary_school_house_id' => $house->id, 'school_house_name' => $house->name, 'class_name' => $class,
        ])->save();

        return $period;
    }

    /** @return array<string, mixed> */
    private function newPerson(?string $house = null): array
    {
        return ['family_name' => 'Neuperson', 'given_name' => 'Nora', 'born_on' => '2014-05-12', 'occurred_on' => '2027-09-01', 'school_level' => 'secondary', 'grade' => 1]
            + ($house !== null ? ['house_id' => $house] : []);
    }

    public function test_sekretariat_und_administration_ordnen_zu_und_die_zahl_sinkt(): void
    {
        foreach (['editor', 'admin'] as $n => $role) {
            $this->learner = $this->learner('Person'.$n);
            $this->signIn($role);
            $this->get('/verwaltung/schullaufbahn?house=none')->assertInertia(fn (AssertableInertia $page) => $page
                ->where('without_house', 2)->where('pagination.total', 2)->where('can_filter_house', true)->where('filters.house', 'none'));
            $this->post('/verwaltung/schullaufbahn/'.$this->learner->id.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2027-08-16'])
                ->assertSessionHasNoErrors()->assertRedirect('/verwaltung/schullaufbahn/'.$this->learner->id);
            $this->assertSame([[$this->houseB->id, '2027-08-16', null, null]], $this->periods());
            $this->get('/verwaltung/schullaufbahn?house=none')->assertInertia(fn (AssertableInertia $page) => $page->where('without_house', 1)->where('pagination.total', 1));
        }
        $this->schoolHead($this->houseA);
        $this->get('/verwaltung/schullaufbahn/'.$this->learner->id)->assertNotFound();
        $this->schoolHead($this->houseB);
        $this->get('/verwaltung/schullaufbahn/'.$this->learner->id)->assertOk();
    }

    public function test_protokoll_nur_mit_kennungen(): void
    {
        $this->signIn('editor');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseA->id, 'starts_on' => '2027-08-16'])->assertSessionHasNoErrors();
        $period = CareerClassAssignment::query()->sole();
        $this->put($this->url.'/schulhaus/'.$period->id, ['house_id' => $this->houseB->id, 'starts_on' => '2027-08-16', 'lock_version' => $period->lock_version])->assertSessionHasNoErrors();
        $details = DB::table('security_events')->where('action', 'career.house_changed')->orderBy('id')->pluck('details')->map(fn (string $d): array => json_decode($d, true))->all();
        $this->assertEqualsCanonicalizing([
            ['learner_id' => $this->learner->id, 'assignment_id' => $period->id, 'from' => null, 'to' => $this->houseA->id],
            ['learner_id' => $this->learner->id, 'assignment_id' => $period->id, 'from' => $this->houseA->id, 'to' => $this->houseB->id],
        ], $details);
    }

    public function test_schulleitung_kann_nicht_aendern(): void
    {
        $period = $this->period($this->houseA, '2027-08-01');
        $this->schoolHead($this->houseA);
        $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('house_choices', null)->missing('class_assignments.0.house_id')->missing('class_assignments.0.lock_version'));
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2027-09-01'])->assertForbidden();
        $this->put($this->url.'/schulhaus/'.$period->id, ['house_id' => $this->houseB->id, 'starts_on' => '2027-08-01', 'lock_version' => 0])->assertForbidden();
        $this->get('/verwaltung/schullaufbahn?house=none')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_filter_house', false)->where('filters.house', '')->where('without_house', null)->where('pagination.total', 1));
        $this->post('/verwaltung/schullaufbahn', $this->newPerson($this->houseA->id))->assertForbidden();
        $this->signIn('reader');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2027-09-01'])->assertForbidden();
        $this->assertSame([[$this->houseA->id, '2027-08-01', null, null]], $this->periods());
    }

    public function test_wechsel_beendet_den_frueheren_und_achtet_den_spaeteren_zeitraum(): void
    {
        $this->signIn('editor');
        $this->period($this->houseA, '2026-08-01', null, '1a');
        $this->period($this->houseA, '2028-08-01');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2027-10-01'])->assertSessionHasNoErrors();
        $this->assertSame([
            [$this->houseA->id, '2026-08-01', '2027-09-30', '1a'], [$this->houseB->id, '2027-10-01', '2028-07-31', null], [$this->houseA->id, '2028-08-01', null, null],
        ], $this->periods());
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2027-10-01'])->assertSessionHasErrors('starts_on');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2010-10-01'])->assertSessionHasErrors('starts_on');
        $this->assertCount(3, $this->periods());
    }

    public function test_korrigieren(): void
    {
        $this->signIn('editor');
        $this->period($this->houseA, '2026-08-01', '2027-07-31', '1a');
        $period = $this->period($this->houseA, '2027-08-01', null, '2a');
        $put = fn (array $data) => $this->put($this->url.'/schulhaus/'.$period->id, $data + ['house_id' => $this->houseA->id, 'starts_on' => '2027-08-01', 'lock_version' => $period->refresh()->lock_version]);
        // nur der Beginn: Klasse bleibt, der frühere Zeitraum schliesst an, in beide Richtungen
        $put(['starts_on' => '2027-09-01'])->assertSessionHasNoErrors();
        $this->assertSame([[$this->houseA->id, '2026-08-01', '2027-08-31', '1a'], [$this->houseA->id, '2027-09-01', null, '2a']], $this->periods());
        $put(['starts_on' => '2027-06-01'])->assertSessionHasNoErrors();
        $this->assertSame([[$this->houseA->id, '2026-08-01', '2027-05-31', '1a'], [$this->houseA->id, '2027-06-01', null, '2a']], $this->periods());
        // nicht über den früheren Zeitraum hinaus
        $put(['starts_on' => '2026-07-01'])->assertSessionHasErrors('starts_on');
        // anderes Schulhaus: Klasse fällt weg
        $put(['house_id' => $this->houseB->id, 'starts_on' => '2027-06-01'])->assertSessionHasNoErrors();
        $this->assertSame([$this->houseB->id, '2027-06-01', null, null], $this->periods()[1]);
        $put(['lock_version' => 0])->assertSessionHasErrors('lock_version');
        // archiviert: nur das bisherige bleibt
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $put(['house_id' => $this->houseB->id, 'starts_on' => '2027-07-01'])->assertSessionHasNoErrors();
        $this->houseA->forceFill(['archived_at' => now()])->save();
        $put(['starts_on' => '2027-07-01'])->assertSessionHasErrors('house_id');
        // Eintrag einer anderen Person
        $other = $this->learner('Andereperson');
        $this->put('/verwaltung/schullaufbahn/'.$other->id.'/schulhaus/'.$period->id, ['house_id' => $this->houseB->id, 'starts_on' => '2027-07-01', 'lock_version' => $period->refresh()->lock_version])->assertNotFound();
    }

    public function test_beim_erfassen_pflicht_bei_mehreren_schulhaeusern(): void
    {
        $this->signIn('editor');
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->has('houses', 2));
        $this->post('/verwaltung/schullaufbahn', $this->newPerson())->assertSessionHasErrors('house_id');
        $this->assertSame(1, Learner::query()->count());
        $this->post('/verwaltung/schullaufbahn', $this->newPerson($this->houseB->id))->assertSessionHasNoErrors();
        $this->learner = Learner::query()->where('family_name', 'Neuperson')->sole();
        $this->assertSame([[$this->houseB->id, '2027-09-01', null, null]], $this->periods());
        $this->signIn('reader');
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->has('houses', 0));
    }

    public function test_mit_einem_schulhaus_wie_bisher(): void
    {
        $this->houseB->delete();
        $this->signIn('editor');
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->has('houses', 0)->where('can_filter_house', false)->where('without_house', null));
        $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('house_choices', null));
        $this->post('/verwaltung/schullaufbahn', $this->newPerson())->assertSessionHasNoErrors();
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseA->id, 'starts_on' => '2027-08-16'])->assertNotFound();
        $this->assertSame(0, CareerClassAssignment::query()->count());
    }

    /** Schulleitung mit zweiter Rolle Sekretariat: öffnet sich die Massnahmen nicht selbst (Auflage 2460) */
    public function test_niemand_ordnet_dem_eigenen_schulhaus_zu(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'pedagogy.principal'));
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseA->id, 'starts_on' => '2027-08-16'])->assertSessionHasErrors(['house_id' => LearnerHouses::OWN]);
        $period = $this->period($this->houseB, '2027-08-01');
        $this->put($this->url.'/schulhaus/'.$period->id, ['house_id' => $this->houseA->id, 'starts_on' => '2027-08-01', 'lock_version' => 0])->assertSessionHasErrors(['house_id' => LearnerHouses::OWN]);
        $this->assertFalse(HouseScope::hasLearner($user, $this->learner, 'career_measures.read'));
        // beim Erfassen gibt es noch keine Angaben
        $this->post('/verwaltung/schullaufbahn', $this->newPerson($this->houseA->id))->assertSessionHasNoErrors();
    }

    /** Auch über den Beginn wird das eigene Schulhaus nicht massgebend (Auflage 2460) */
    public function test_eigenes_schulhaus_gilt_durch_eine_korrektur_nie_frueher_oder_laenger(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'pedagogy.principal'));
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();
        $put = fn (CareerClassAssignment $p, string $begin) => $this->put($this->url.'/schulhaus/'.$p->id, ['house_id' => $p->secondary_school_house_id, 'starts_on' => $begin, 'lock_version' => $p->refresh()->lock_version]);
        // vorziehen: heute in B, später in A
        $this->period($this->houseB, '2026-08-01', '2028-07-31');
        $own = $this->period($this->houseA, '2028-08-01');
        foreach (['2027-10-15', '2028-05-01'] as $begin) {
            $put($own, $begin)->assertSessionHasErrors(['starts_on' => LearnerHouses::OWN_PERIOD]);
        }
        $put($own, '2028-09-01')->assertSessionHasNoErrors();
        // zurückholen: bis gestern in A, seit heute in B
        CareerClassAssignment::query()->delete();
        $this->period($this->houseA, '2026-08-01', '2027-10-14');
        $current = $this->period($this->houseB, '2027-10-15');
        $before = $this->periods();
        $put($current, '2028-08-01')->assertSessionHasErrors(['starts_on' => LearnerHouses::OWN_PERIOD]);
        $this->assertSame($before, $this->periods());
        $this->assertFalse(HouseScope::hasLearner($user, $this->learner, 'career_measures.read'));
        $put($current, '2027-10-01')->assertSessionHasNoErrors();
    }

    public function test_kuenftiger_wechsel_nur_mit_heute_gueltigem_zeitraum(): void
    {
        $this->signIn('editor');
        $this->period($this->houseA, '2026-08-01', '2027-07-31');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2028-08-01'])->assertSessionHasErrors('starts_on');
        $this->assertCount(1, $this->periods());
    }

    public function test_kuenftiger_wechsel_gilt_erst_ab_beginn(): void
    {
        $this->signIn('editor');
        $future = ['house_id' => $this->houseB->id, 'starts_on' => '2028-08-01'];
        $this->post($this->url.'/schulhaus', $future)->assertSessionHasErrors('starts_on');
        $period = $this->period($this->houseA, '2027-08-01');
        $this->put($this->url.'/schulhaus/'.$period->id, ['house_id' => $this->houseA->id, 'starts_on' => '2028-08-01', 'lock_version' => 0])->assertSessionHasErrors('starts_on');
        $this->post($this->url.'/schulhaus', $future)->assertSessionHasNoErrors();
        $this->assertTrue((new HouseSight([$this->houseA->id]))->includesLearner($this->learner));
        $this->assertFalse((new HouseSight([$this->houseB->id]))->includesLearner($this->learner));
        $this->travelTo('2028-08-01 10:00:00');
        $this->assertFalse((new HouseSight([$this->houseA->id]))->includesLearner($this->learner));
        $this->assertTrue((new HouseSight([$this->houseB->id]))->includesLearner($this->learner));
    }

    private function linkedChild(int $year = 2027): TransitionStudent
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => $year]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id]);
        $child = TransitionStudent::factory()->create(['transition_class_id' => $class->id]);
        $child->forceFill(['learner_id' => $this->learner->id])->save();

        return $child;
    }

    public function test_schulhaus_aus_der_regel_bleibt_als_frueherer_zeitraum(): void
    {
        $child = $this->linkedChild();
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $child->transition_round_id, 'sending_school_id' => $child->transitionClass?->sending_school_id, 'secondary_school_house_id' => $this->houseA->id])->save();
        $begin = TransitionTakeover::schoolYearBegin($child->round)->toDateString();
        $this->signIn('editor');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2028-02-01'])->assertSessionHasNoErrors();
        $this->assertSame([[$this->houseA->id, $begin, '2028-01-31', null], [$this->houseB->id, '2028-02-01', null, null]], $this->periods());
        $this->assertTrue((new HouseSight([$this->houseA->id]))->includesLearner($this->learner));
        $this->assertSame($this->houseA->id, json_decode((string) DB::table('security_events')->where('action', 'career.house_changed')->value('details'), true)['from']);
    }

    /** Zwei verknüpfte Kinder: Das Festhalten des Schulhauses aus dem Übertritt öffnet die Person nicht (Auflage 2460) */
    public function test_festhalten_aus_dem_uebertritt_oeffnet_das_eigene_schulhaus_nicht(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'pedagogy.principal'));
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();
        foreach ([[2026, $this->houseB], [2027, $this->houseA]] as [$year, $house]) {
            $child = $this->linkedChild($year);
            (new SecondaryClassAssignment)->forceFill(['transition_round_id' => $child->transition_round_id, 'transition_student_id' => $child->id, 'secondary_school_house_id' => $house->id, 'assigned_at' => now()])->save();
        }
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => '2099-01-01'])->assertSessionHasErrors(['starts_on' => LearnerHouses::OWN_PERIOD]);
        $this->assertSame([], $this->periods());
        $this->assertFalse(HouseScope::hasLearner($user, $this->learner, 'career_measures.read'));
    }

    public function test_was_die_klasseneinteilung_fuehrt_nur_dort_aendern(): void
    {
        $child = $this->linkedChild();
        (new SecondaryClassAssignment)->forceFill(['transition_round_id' => $child->transition_round_id, 'transition_student_id' => $child->id, 'secondary_school_house_id' => $this->houseA->id, 'assigned_at' => now()])->save();
        $begin = TransitionTakeover::schoolYearBegin($child->round)->toDateString();
        $this->signIn('editor');
        $this->post($this->url.'/schulhaus', ['house_id' => $this->houseB->id, 'starts_on' => $begin])->assertSessionHasErrors(['house_id' => LearnerHouses::ASSIGNED]);
        $period = $this->period($this->houseA, $begin);
        $this->put($this->url.'/schulhaus/'.$period->id, ['house_id' => $this->houseB->id, 'starts_on' => $begin, 'lock_version' => 0])->assertSessionHasErrors(['house_id' => LearnerHouses::ASSIGNED]);
        $this->assertSame([[$this->houseA->id, $begin, null, null]], $this->periods());
    }
}
