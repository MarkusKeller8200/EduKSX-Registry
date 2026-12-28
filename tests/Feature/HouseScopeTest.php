<?php

namespace Tests\Feature;

use App\Access\HouseScope;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
}
