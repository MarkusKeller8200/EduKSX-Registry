<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Auth\TwoFactor;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Schullaufbahn je Schulhaus (#439 Paket 5d, R2, H5, Auflagen 1553, 1560, 2169). Nur erfundene Daten. */
final class HouseCareerTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase, RoleModelFixtures;

    private TransitionStudent $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-10-15 10:00:00');
        $this->createClassAssignmentRound();
        $this->withoutVite();
        $this->child = $this->kids['Anna'];
    }

    private function schoolHead(?SecondarySchoolHouse $house = null): User
    {
        $user = $this->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => ($house ?? $this->houseA)->id, 'user_id' => $user->id])->save();

        return $user;
    }

    private function learner(string $name): Learner
    {
        $learner = Learner::factory()->create(['family_name' => $name]);
        CareerEvent::factory()->create(['learner_id' => $learner->id]);

        return $learner;
    }

    private function period(Learner $learner, ?SecondarySchoolHouse $house, string $from, ?string $to = null): void
    {
        (new CareerClassAssignment)->forceFill([
            'learner_id' => $learner->id, 'school_year_start' => (int) substr($from, 0, 4), 'starts_on' => $from, 'ends_on' => $to,
            'secondary_school_house_id' => $house?->id, 'school_house_name' => $house->name ?? 'Früheres Schulhaus',
        ])->save();
    }

    private function sees(User $user, Learner $learner, string $ability = 'career_events.read'): bool
    {
        $one = HouseScope::hasLearner($user, $learner, $ability);
        // Abfrage und einzelne Person müssen dasselbe sagen
        $this->assertSame($one, HouseScope::sight($user, $ability)->learners(Learner::query(), str_starts_with($ability, 'career_measures.'))->whereKey($learner->id)->exists());

        return $one;
    }

    private function rule(TransitionStudent $student, SecondarySchoolHouse $house): void
    {
        $school = TransitionClass::query()->findOrFail($student->transition_class_id)->sending_school_id;
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $school, 'secondary_school_house_id' => $house->id])->save();
    }

    public function test_massgebender_zeitraum(): void
    {
        $user = $this->schoolHead();
        $cases = [
            'laufend eigenes' => [true, [[$this->houseB, '2026-08-01', '2027-07-31'], [$this->houseA, '2027-08-01', null]]],
            'laufend fremdes' => [false, [[$this->houseA, '2026-08-01', '2027-07-31'], [$this->houseB, '2027-08-01', null]]],
            'endet heute' => [true, [[$this->houseA, '2027-08-01', '2027-10-15'], [$this->houseB, '2027-10-16', null]]],
            'beginnt heute' => [false, [[$this->houseA, '2027-08-01', '2027-10-14'], [$this->houseB, '2027-10-15', null]]],
            'überlappend, späterer Beginn' => [true, [[$this->houseB, '2027-08-01', null], [$this->houseA, '2027-09-01', null]]],
            'nächster künftiger' => [true, [[$this->houseB, '2026-08-01', '2027-07-31'], [$this->houseA, '2028-01-01', null], [$this->houseB, '2028-08-01', null]]],
            'letzter' => [true, [[$this->houseB, '2025-08-01', '2026-07-31'], [$this->houseA, '2026-08-01', '2027-07-31']]],
            'gelöschtes Schulhaus nie für alle' => [false, [[$this->houseA, '2026-08-01', '2027-07-31'], [null, '2027-08-01', null]]],
        ];
        foreach ($cases as $name => [$expected, $periods]) {
            $learner = $this->learner('Muster');
            foreach ($periods as $period) {
                $this->period($learner, ...$period);
            }
            $this->assertSame($expected, $this->sees($user, $learner), $name);
            $this->assertSame($expected, $this->sees($user, $learner, 'career_measures.read'), $name);
        }
    }

    public function test_ohne_zeitraum_gilt_das_verknuepfte_kind(): void
    {
        $user = $this->schoolHead();
        $alone = $this->learner('Ohneschulhaus');
        $this->assertTrue($this->sees($user, $alone));
        // H5: ohne bekanntes Schulhaus keine Massnahmen
        $this->assertFalse($this->sees($user, $alone, 'career_measures.read'));

        $linked = $this->learner('Verknuepft');
        $this->child->forceFill(['learner_id' => $linked->id])->save();
        $this->assertTrue($this->sees($user, $linked));
        $this->assertFalse($this->sees($user, $linked, 'career_measures.read'));
        $this->rule($this->child, $this->houseA);
        $this->assertTrue($this->sees($user, $linked, 'career_measures.read'));
        SecondaryHouseRule::query()->update(['secondary_school_house_id' => $this->houseB->id]);
        $this->assertFalse($this->sees($user, $linked));
        $this->assertFalse($this->sees($user, $linked, 'career_measures.read'));
    }

    public function test_nach_dem_wechsel_auch_keine_uebertrittsdaten_mehr(): void
    {
        $user = $this->schoolHead();
        $this->rule($this->child, $this->houseA);
        $learner = $this->learner('Verknuepft');
        $this->child->forceFill(['learner_id' => $learner->id])->save();
        $this->get('/verwaltung/kinder/'.$this->child->id)->assertOk();
        $this->period($learner, $this->houseB, '2027-08-01');
        $this->get('/verwaltung/kinder/'.$this->child->id)->assertNotFound();
        $this->assertFalse(HouseScope::has($user, $this->child->refresh(), 'transition_students.read_special_needs'));
        // das neue Schulhaus sieht das Kind, obwohl die Regel noch das frühere nennt
        $this->schoolHead($this->houseB);
        $this->get('/verwaltung/kinder/'.$this->child->id)->assertOk();
    }

    public function test_liste_suche_und_zahl_nur_eigenes_schulhaus(): void
    {
        $own = $this->learner('Musterkind');
        $foreign = $this->learner('Musterfremd');
        $this->period($own, $this->houseA, '2027-08-01');
        $this->period($foreign, $this->houseB, '2027-08-01');
        $this->signIn('admin');
        $this->get('/verwaltung/schullaufbahn?q=muster')->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 2));
        $this->schoolHead();
        foreach (['', '?q=muster', '?status=all'] as $query) {
            $this->get('/verwaltung/schullaufbahn'.$query)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pagination.total', 1)->has('learners', 1)->where('learners.0.id', $own->id));
        }
        $this->get('/verwaltung/schullaufbahn?q=fremd')->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 0));
    }

    public function test_filter_nach_schulhaus_nur_fuer_die_verwaltung(): void
    {
        $inA = $this->learner('Alpha');
        $inB = $this->learner('Beta');
        $none = $this->learner('Gamma');
        $this->period($inA, $this->houseA, '2027-08-01');
        // massgebend ist der laufende Zeitraum, nicht der frühere
        $this->period($inB, $this->houseA, '2026-08-01', '2027-07-31');
        $this->period($inB, $this->houseB, '2027-08-01');
        $ids = fn (string $query): array => array_column($this->get('/verwaltung/schullaufbahn'.$query)->assertOk()->viewData('page')['props']['learners'], 'id');

        $this->signIn('admin');
        $this->assertSame([$inA->id], $ids('?house='.$this->houseA->id));
        $this->assertSame([$inB->id], $ids('?house='.$this->houseB->id));
        $this->assertSame([$none->id], $ids('?house=none'));
        // zusammen mit der Suche
        $this->assertSame([], $ids('?q=beta&house='.$this->houseA->id));
        $this->assertSame([$inB->id], $ids('?q=beta&house='.$this->houseB->id));
        // unbekanntes Schulhaus filtert nicht (Auflage 2560)
        $this->get('/verwaltung/schullaufbahn?house=unbekannt')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pagination.total', 3)->where('filters.house', ''));

        // Schulleitung: Filter ohne Wirkung und ohne Auswahl, sie sieht nur ihr Schulhaus und Personen ohne
        $this->schoolHead();
        $this->get('/verwaltung/schullaufbahn?house='.$this->houseB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pagination.total', 2)->where('filters.house', '')->where('houses', [])->where('can_filter_house', false));
    }

    public function test_dossier_nur_wenn_das_kind_sichtbar_ist(): void
    {
        $learner = $this->learner('Verknuepft');
        $url = '/verwaltung/schullaufbahn/'.$learner->id;
        $dossier = fn (?string $value) => fn (AssertableInertia $page) => $page->where('dossier_url', $value);
        $this->signIn('admin');
        $this->get($url)->assertInertia($dossier(null));
        $this->child->forceFill(['learner_id' => $learner->id])->save();
        $this->get($url)->assertInertia($dossier('/verwaltung/kinder/'.$this->child->id));
        // Schulleitung: nur mit dem Kind im eigenen Schulhaus (Auflage 2562)
        $this->period($learner, $this->houseA, '2027-08-01', '2027-10-31');
        $this->schoolHead();
        $this->get($url)->assertInertia($dossier('/verwaltung/kinder/'.$this->child->id));
        // nach dem Wechsel in ein anderes Schulhaus weder Person noch Dossier
        $this->period($learner, $this->houseB, '2027-11-01');
        $this->travelTo('2027-11-15 10:00:00');
        // neue Sitzung, die frühere gilt nach der Zeitreise als abgelaufen
        $this->flushSession();
        $this->schoolHead();
        $this->get($url)->assertNotFound();
        $this->get('/verwaltung/kinder/'.$this->child->id)->assertNotFound();
    }

    public function test_fremde_person_wie_unbekannt_und_protokolliert(): void
    {
        $foreign = $this->learner('Musterfremd');
        $this->period($foreign, $this->houseB, '2027-08-01');
        $measure = new CareerMeasure(['measure_type' => 'speech_therapy', 'starts_on' => '2027-08-01']);
        $measure->forceFill(['learner_id' => $foreign->id])->save();
        $this->schoolHead();
        $unknown = '01999999-9999-7999-8999-999999999999';
        $message = $this->getJson('/verwaltung/schullaufbahn/'.$unknown)->assertNotFound()->json('message');
        $this->assertSame(str_replace($unknown, $foreign->id, (string) $message), $this->getJson('/verwaltung/schullaufbahn/'.$foreign->id)->assertNotFound()->json('message'));
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.foreign_house')->where('details->learner_id', $foreign->id)->count());

        $data = ['measure_type' => 'speech_therapy', 'starts_on' => '2027-09-01', 'lock_version' => 0];
        $this->post('/verwaltung/schullaufbahn/'.$foreign->id.'/massnahmen', $data)->assertNotFound();
        $this->put('/verwaltung/schullaufbahn/'.$foreign->id.'/massnahmen/'.$measure->id, $data)->assertNotFound();
        $this->delete('/verwaltung/schullaufbahn/'.$foreign->id.'/massnahmen/'.$measure->id, ['lock_version' => 0])->assertNotFound();
        $this->assertSame(1, CareerMeasure::query()->count());
        $this->assertSame('2027-08-01', $measure->refresh()->starts_on);
    }

    public function test_massnahmen_ohne_schulhaus_nur_mit_hinweis(): void
    {
        $learner = $this->learner('Ohneschulhaus');
        $url = '/verwaltung/schullaufbahn/'.$learner->id;
        $this->schoolHead();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('measures', null)->where('measures_hidden', true));
        $this->post($url.'/massnahmen', ['measure_type' => 'speech_therapy', 'starts_on' => '2027-09-01'])->assertNotFound();
        $this->signIn('special_needs');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('measures.items', 0)->where('measures_hidden', false));
        $this->period($learner, $this->houseA, '2027-08-01');
        $this->schoolHead();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('measures.items', 0)->where('measures_hidden', false));
        $this->post($url.'/massnahmen', ['measure_type' => 'speech_therapy', 'starts_on' => '2027-09-01'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, CareerMeasure::query()->count());
    }

    public function test_auskunft_nur_zu_sichtbaren_personen(): void
    {
        $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();
        [$own, $foreign, $open] = [$this->learner('Eigen'), $this->learner('Fremd'), $this->learner('Offen')];
        $this->period($own, $this->houseA, '2027-08-01');
        $this->period($foreign, $this->houseB, '2027-08-01');
        $url = fn (Learner $learner): string => '/verwaltung/schullaufbahn/'.$learner->id.'/auskunft';
        $form = ['requester' => 'learner', 'format' => 'json', 'reference' => 'G-2027-1', 'confirmed' => true, 'authority_confirmed' => true];
        $status = fn (Learner $learner): array => array_column($this->post($url($learner), $form)->assertOk()->json('categories'), 'status', 'key');

        $this->get($url($own))->assertInertia(fn (AssertableInertia $page) => $page->where('omitted', []));
        $this->assertNotSame('omitted', $status($own)['career_measures']);
        $this->get($url($foreign))->assertNotFound();
        $this->post($url($foreign), $form)->assertNotFound();
        $this->postJson($url($foreign).'/vorschau', $form)->assertNotFound();
        $this->postJson($url($foreign).'/uebergabe', [])->assertNotFound();
        // ohne bekanntes Schulhaus: Auskunft ohne Massnahmen, und die Datei nennt die Lücke
        $this->get($url($open))->assertInertia(fn (AssertableInertia $page) => $page->where('omitted', ['Sonderpädagogische Massnahmen der Schullaufbahn']));
        $this->assertSame('omitted', $status($open)['career_measures']);
        $this->assertNotSame('omitted', $status($open)['career']);
    }

    /** Sekretariat (ganze Schule) und Schulleitung (Schulhaus A) */
    private function secretaryAndHead(): User
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'pedagogy.principal'));
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();

        return $user;
    }

    public function test_zweite_rolle_aendert_abteilung_und_bemerkung_nur_im_eigenen_schulhaus(): void
    {
        $user = $this->secretaryAndHead();
        $this->assertTrue(AccountRights::has($user, 'career_events.write'));
        foreach ([[$this->houseB, 'B', 'Vermerk'], [$this->houseA, null, null]] as [$house, $division, $note]) {
            $learner = Learner::factory()->create();
            $this->period($learner, $house, '2027-08-01');
            $event = CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'entry', 'occurred_on' => '2027-08-16', 'school_level' => 'secondary', 'grade' => 1, 'division' => 'B', 'note' => 'Vermerk']);
            $url = '/verwaltung/schullaufbahn/'.$learner->id;
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('sensitive', $house->is($this->houseA))->where('measures_hidden', $house->is($this->houseB)));
            // ohne die beiden Felder, wie das Formular ohne Einblick
            $this->put($url.'/ereignisse/'.$event->id, ['event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'secondary', 'grade' => 1, 'lock_version' => $event->lock_version])->assertSessionHasNoErrors();
            $event->refresh();
            $this->assertSame('2027-08-17', $event->occurred_on->toDateString());
            $this->assertSame([$division, $note], [$event->division, $event->note]);
        }
        // fremde Person: auch nicht blind überschreiben
        $foreign = CareerEvent::query()->where('note', '!=', '')->whereNotNull('division')->firstOrFail();
        $this->put('/verwaltung/schullaufbahn/'.$foreign->learner_id.'/ereignisse/'.$foreign->id, ['event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'secondary', 'grade' => 1, 'division' => 'A', 'note' => 'Neu', 'lock_version' => $foreign->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(['B', 'Vermerk'], [$foreign->refresh()->division, $foreign->note]);
    }

    public function test_grund_rekurs_nur_fuer_die_ganze_schule(): void
    {
        $user = $this->secretaryAndHead();
        $this->assertTrue(AccountRights::has($user, 'learners.delete', 'placement_decisions.read_sensitive'));
        $this->get('/verwaltung/schullaufbahn/loeschvorschlag')->assertInertia(fn (AssertableInertia $page) => $page->where('held', null));
        $foreign = $this->learner('Fremd');
        $own = $this->learner('Eigen');
        foreach ([[$foreign, $this->houseB], [$own, $this->houseA]] as [$learner, $house]) {
            $this->period($learner, $house, '2027-08-01');
            CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'exit', 'occurred_on' => '2027-09-30', 'school_level' => null, 'grade' => null]);
        }
        $this->get('/verwaltung/schullaufbahn/'.$foreign->id)->assertInertia(fn (AssertableInertia $page) => $page->has('deletion.exit_on')->where('deletion.held', null));
        $this->get('/verwaltung/schullaufbahn/'.$own->id)->assertInertia(fn (AssertableInertia $page) => $page->where('deletion.held', false));
    }

    public function test_loeschen_der_uebertrittsdaten_oeffnet_nie_fuer_alle(): void
    {
        $this->rule($this->child, $this->houseB);
        $byRule = $this->learner('Regel');
        $this->child->forceFill(['learner_id' => $byRule->id])->save();
        $assigned = $this->learner('Einteilung');
        $other = $this->kids['Ben'] ?? collect($this->kids)->first(fn (TransitionStudent $kid): bool => ! $kid->is($this->child));
        $other->forceFill(['learner_id' => $assigned->id])->save();
        (new SecondaryClassAssignment)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $other->id, 'secondary_school_house_id' => $this->houseB->id, 'secondary_class_id' => null, 'assigned_at' => now()])->save();
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $user = $this->schoolHead();
        foreach ([[$this->child, $byRule], [$other, $assigned]] as [$student, $learner]) {
            $this->assertFalse($this->sees($user, $learner));
            $student->delete();
            $this->assertFalse($this->sees($user, $learner));
            $this->assertSame($this->houseB->id, CareerClassAssignment::query()->where('learner_id', $learner->id)->value('secondary_school_house_id'));
        }
        // ein bestehender Zeitraum bleibt unverändert, ohne Schulhaus entsteht keiner
        $third = collect($this->kids)->first(fn (TransitionStudent $kid): bool => ! $kid->is($this->child) && ! $kid->is($other));
        $third->forceFill(['learner_id' => $byRule->id])->save();
        $third->delete();
        $this->assertSame(2, CareerClassAssignment::query()->count());
    }

    public function test_mehrere_verknuepfte_kinder_muessen_alle_sichtbar_sein(): void
    {
        $user = $this->schoolHead();
        $this->rule($this->child, $this->houseA);
        $learner = $this->learner('Zweimal');
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6f']);
        $second = $this->placedStudent('Zweimal', 'Zora', 'A');
        $second->forceFill(['transition_class_id' => $class->id, 'sending_municipality_id' => $class->sending_municipality_id, 'learner_id' => $learner->id])->save();
        $this->child->forceFill(['learner_id' => $learner->id])->save();
        $this->assertTrue($this->sees($user, $learner));
        // ein Kind ohne Schulhaus: für Massnahmen nicht bestimmt
        $this->assertFalse($this->sees($user, $learner, 'career_measures.read'));
        $this->rule($second, $this->houseB);
        $this->assertFalse($this->sees($user, $learner));
        // Löschen des Kindes aus Schulhaus A: es gilt das spätere Kind, A sieht weiterhin nichts
        TransitionStudent::query()->whereKey($second->id)->update(['created_at' => now()->addMinute()]);
        $this->child->delete();
        $this->assertSame($this->houseB->id, CareerClassAssignment::query()->where('learner_id', $learner->id)->value('secondary_school_house_id'));
        $this->assertFalse($this->sees($user, $learner));
        $this->assertFalse(HouseScope::has($user, $second->refresh(), 'placement_decisions.read'));
    }

    public function test_vorschau_der_auskunft_zum_kind_nennt_fehlende_massnahmen(): void
    {
        $user = $this->schoolHead();
        $this->child->forceFill(['learner_id' => $this->learner('Verknuepft')->id])->save();
        $title = 'Sonderpädagogische Massnahmen der Schullaufbahn';
        $this->assertContains($title, SubjectAccessReport::omittedFor($user, $this->child));
        $this->rule($this->child, $this->houseA);
        $this->assertNotContains($title, SubjectAccessReport::omittedFor($user, $this->child));
    }

    public function test_verwaltung_sieht_die_zahl_ohne_schulhaus(): void
    {
        $this->learner('Offen');
        $this->period($this->learner('Bestimmt'), $this->houseB, '2027-08-01');
        $this->signIn('admin');
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->where('without_house', 1));
        $this->schoolHead();
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->where('without_house', null));
    }

    public function test_schulhaus_mit_personen_wird_nur_archiviert(): void
    {
        $house = SecondarySchoolHouse::factory()->create();
        $learner = $this->learner('Muster');
        $this->period($learner, $house, '2027-08-01');
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses', fn ($houses): bool => collect($houses)->firstWhere('id', $house->id)['in_use'] === true));
        $this->delete('/verwaltung/sek-schulhaeuser/'.$house->id, ['lock_version' => $house->lock_version])->assertSessionHas('status', fn (string $text): bool => str_contains($text, 'archiviert') && str_contains($text, '1 Person in der Schullaufbahn'));
        $this->assertNotNull($house->refresh()->archived_at);
        $this->assertSame($house->id, CareerClassAssignment::query()->value('secondary_school_house_id'));
    }

    public function test_nur_ein_schulhaus_wie_bisher(): void
    {
        SecondaryClass::query()->where('secondary_school_house_id', '!=', $this->houseA->id)->delete();
        SecondarySchoolHouse::query()->whereKeyNot($this->houseA->id)->delete();
        $learner = $this->learner('Muster');
        $user = $this->signIn('school_head');
        $this->assertTrue($this->sees($user, $learner, 'career_measures.read'));
    }

    /** Liste «Personen und Auskunft» (#1024, Auflage 2621): fremdes Schulhaus nicht in der Liste, auch nicht die Eltern und die Schullaufbahn. */
    public function test_personenliste_nur_eigenes_schulhaus(): void
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->child->id, 'first_name' => 'Erika', 'last_name' => 'Fremdhaus']);
        $this->child->forceFill(['given_name' => 'Kim', 'family_name' => 'Fremdhaus'])->save();
        $this->period($this->learner('Laufbahnfremd'), $this->houseB, '2027-08-16');
        (new SecondaryClassAssignment)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->child->id, 'secondary_school_house_id' => $this->houseB->id,
            'secondary_class_id' => null, 'division_at_assignment' => 'A', 'assigned_at' => now()])->save();
        foreach ([[$this->houseA, 0], [$this->houseB, 3]] as [$house, $expected]) {
            $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
            (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();
            $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
            $this->post('/admin/personen', ['q' => 'fremd'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('people', $expected)->where('limited', true));
        }
    }
}
