<?php

namespace Tests\Feature;

use App\Access\HouseScope;
use App\Models\PlacementDecision;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Assistant\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/** Schulleitung sieht nur Kinder ihres Schulhauses (#439 Paket 5b, R1–R8, Auflagen 1551, 1553, 1554). Nur erfundene Daten. */
final class HouseScopeTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    private function schoolHead(?SecondarySchoolHouse $house, string $role = 'school_head'): User
    {
        $user = $this->signIn($role);
        if ($house !== null) {
            (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();
        }

        return $user;
    }

    private function houseRule(SecondarySchoolHouse $house): void
    {
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->primaryClass->sending_school_id, 'secondary_school_house_id' => $house->id])->save();
    }

    private function placeIn(string $child, SecondarySchoolHouse $house): void
    {
        (new SecondaryClassAssignment)->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $this->kids[$child]->id, 'secondary_school_house_id' => $house->id,
            'secondary_class_id' => null, 'division_at_assignment' => 'A', 'assigned_at' => now(),
        ])->save();
    }

    /** @return list<string> Vornamen */
    private function seen(User $user, string $ability = 'placement_decisions.read'): array
    {
        $sight = HouseScope::sight($user, $ability);
        $names = $sight->students(TransitionStudent::query()->where('transition_round_id', $this->round->id))->orderBy('given_name')->pluck('given_name')->all();
        // dieselbe Regel für das einzelne Kind
        $this->assertSame($names, TransitionStudent::query()->where('transition_round_id', $this->round->id)->orderBy('given_name')->get()
            ->filter(fn (TransitionStudent $s): bool => $sight->includes($s))->pluck('given_name')->values()->all());

        return $names;
    }

    public function test_einteilung_vor_regel_und_ohne_schulhaus_fuer_alle(): void
    {
        $a = $this->schoolHead($this->houseA);
        $b = $this->schoolHead($this->houseB);
        $all = array_values(TransitionStudent::query()->orderBy('given_name')->pluck('given_name')->all());
        $this->assertSame($all, $this->seen($a));
        $this->assertSame($all, $this->seen($b));

        $this->houseRule($this->houseA);
        $this->assertSame($all, $this->seen($a));
        $this->assertSame([], $this->seen($b));

        $this->placeIn('Anna', $this->houseB);
        $this->assertSame(array_values(array_diff($all, ['Anna'])), $this->seen($a));
        $this->assertSame(['Anna'], $this->seen($b));

        // archiviert: bleibt bestimmt, öffnet nie für alle (1553)
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->assertNotContains('Anna', $this->seen($a));
        // auch nicht für die bisherige Schulleitung (H2)
        $this->assertSame([], $this->seen($b));
        $this->assertSame($all, $this->seen($this->signIn('admin')));
        $this->assertSame($all, $this->seen($this->signIn('secretariat')));
    }

    public function test_nur_ein_schulhaus_keine_beschraenkung(): void
    {
        $this->houseRule($this->houseA);
        $user = $this->schoolHead(null);
        $this->assertSame([], $this->seen($user));
        $this->class2a->delete();
        $this->houseB->delete();
        $this->assertCount(TransitionStudent::query()->count(), $this->seen($user));
    }

    public function test_fremdes_kind_antwortet_wie_ein_unbekanntes(): void
    {
        $this->houseRule($this->houseB);
        $this->placeIn('Anna', $this->houseA);
        $this->schoolHead($this->houseA);
        $foreign = $this->kids['Ben'];
        $this->withoutVite()->get('/verwaltung/kinder/'.$this->kids['Anna']->id)->assertOk();
        $unknown = '/verwaltung/kinder/01999999-9999-7999-8999-999999999999';
        $this->get($unknown)->assertNotFound();
        foreach (['', '/formular.pdf', '/rueckseite.pdf', '/gespraech/einladung.pdf', '/unterschrift/signiert-b.pdf'] as $path) {
            $this->get('/verwaltung/kinder/'.$foreign->id.$path)->assertNotFound();
        }
        $this->put('/verwaltung/kinder/'.$foreign->id.'/schulpflege')->assertNotFound();
        $this->post('/verwaltung/kinder/'.$foreign->id.'/wuensche')->assertNotFound();
        $this->post('/verwaltung/kinder/'.$foreign->id.'/nicht-eintretend')->assertNotFound();
        $details = DB::table('security_events')->where('action', 'access.foreign_house')->pluck('details');
        $this->assertCount(8, $details);
        $this->assertStringContainsString($foreign->id, (string) $details[0]);
        $this->assertStringNotContainsString($foreign->family_name, $details->implode(''));

        // fremdes Kind auch mit abgelaufener Bestätigung: 404 vor der Abfrage des Codes
        $this->travel(11)->minutes();
        $this->get('/verwaltung/kinder/'.$foreign->id.'/rueckseite.pdf')->assertNotFound();
    }

    /** Frist 30. April (#828, #829, Auflage 2430): Zahlen, Namen und Aufgabe nur aus dem eigenen Schulhaus */
    public function test_frist_fuer_die_ueberweisung_nur_im_eigenen_schulhaus(): void
    {
        $this->houseRule($this->houseB);
        $this->travelTo(now()->setDate(2027, 5, 10));
        // Anna: Einigung nach der Frist ohne Unterschrift, Ben: Überweisung fehlt, Cleo: verspätet überwiesen
        foreach (['Anna' => 'agreed', 'Ben' => 'disagreed', 'Cleo' => 'disagreed'] as $given => $consent) {
            PlacementDecision::query()->where('transition_student_id', $this->kids[$given]->id)->firstOrFail()->forceFill(['parent_consent' => 'disagreed'])->save();
            PlacementDecision::factory()->create(['transition_student_id' => $this->kids[$given]->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => $consent, 'parents_declared_on' => '2027-05-05']);
        }
        PlacementDecision::factory()->create(['transition_student_id' => $this->kids['Cleo']->id, 'stage' => 3, 'status' => 'submitted', 'division' => null,
            'decided_on' => null, 'referred_on' => '2027-05-06']);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/schulpflege';
        $numbers = fn (User $user): array => app(Assistant::class)->snapshot($this->round->refresh(), $user)->referrals() ?? [];

        $own = $this->schoolHead($this->houseB);
        $this->withoutVite()->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('referrals.open', 1)->where('referrals.undecided', 1)->where('referrals.late', 2)
            ->has('referrals.agreed_late', 1)->where('referrals.agreed_late.0.id', $this->kids['Anna']->id)
            ->has('referrals.clarify', 3));
        $this->assertSame([1, 1, 3], [$numbers($own)['open'], $numbers($own)['undecided'], $numbers($own)['clarify']]);

        $foreign = $this->schoolHead($this->houseA);
        $this->withoutVite()->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('referrals.open', 0)->where('referrals.undecided', 0)->where('referrals.late', 0)
            ->has('referrals.agreed_late', 0)->has('referrals.clarify', 0));
        $this->assertSame([0, 0, 0], [$numbers($foreign)['open'], $numbers($foreign)['undecided'], $numbers($foreign)['clarify']]);
    }
}
