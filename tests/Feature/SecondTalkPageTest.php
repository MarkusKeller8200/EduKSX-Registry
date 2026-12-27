<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SecondTalkTeacher;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Form\FormReviewService;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Seite «Zweitgespräche & ZE2» (#702, U90, Auflagen 1910–1914): Register je Recht, Bearbeitungsstand, Teilnehmende,
 * Angaben zu den Lehrpersonen, Formularprüfung. Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkPageTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
    }

    private function url(string $query = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/ze2'.$query;
    }

    private function decide(TransitionStudent $student, string $first, ?string $second = null): TransitionForm
    {
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => $first]);
        if ($second !== null) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => 'B', 'parent_consent' => $second]);
            $form->forceFill(['submitted_at' => now()->subDay()])->save();
        }

        return $form;
    }

    private function request(TransitionStudent $student): void
    {
        (new SecondTalkRequest)->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $student->id,
            'message' => 'Bitte am Dienstag.', 'requested_at' => now(), 'lock_version' => 1,
        ])->save();
    }

    private function state(TransitionStudent $student, bool $requested = false): SecondTalkState
    {
        return SecondTalkState::of(TransitionStudent::query()->with(['form', 'placementDecisions', 'secondTalkPlan'])->findOrFail($student->id), $requested);
    }

    public function test_bearbeitungsstand_vom_erfassen_bis_zum_geprueften_ze2(): void
    {
        $form = $this->decide($this->student, 'disagreed');
        $this->assertSame(SecondTalkState::Recorded, $this->state($this->student));
        $this->assertSame(SecondTalkState::Requested, $this->state($this->student, true));

        $plan = SecondTalkPlan::query()->create([
            'transition_student_id' => $this->student->id, 'secondary_teacher_name' => 'Erfundene Person', 'secondary_teacher_email' => 'person@example.org',
        ]);
        $this->assertSame(SecondTalkState::Assigned, $this->state($this->student, true));
        DB::table('second_talk_plans')->where('id', $plan->id)->update(['notified_at' => now(), 'notified_version' => $plan->refresh()->lock_version]);
        $this->assertSame(SecondTalkState::Notified, $this->state($this->student));
        // Lehrperson danach geändert: Mitteilung steht wieder aus
        $plan->refresh()->forceFill(['secondary_teacher_name' => 'Andere Person'])->save();
        $this->assertSame(SecondTalkState::Assigned, $this->state($this->student));
        $plan->refresh()->forceFill(['scheduled_at' => now()->addWeek()])->save();
        $this->assertSame(SecondTalkState::Scheduled, $this->state($this->student));

        $second = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'division' => 'B', 'parent_consent' => 'agreed']);
        $this->assertSame(SecondTalkState::Scheduled, $this->state($this->student));
        $form->forceFill(['submitted_at' => now()])->save();
        $this->assertSame(SecondTalkState::Completed, $this->state($this->student));
        $form->forceFill(['reviewed_at' => now()])->save();
        $this->assertSame(SecondTalkState::Reviewed, $this->state($this->student));
        $second->forceFill(['parent_consent' => 'disagreed'])->save();
        $this->assertSame(SecondTalkState::NoAgreement, $this->state($this->student));
        PlacementDecision::query()->where('stage', 1)->sole()->forceFill(['parent_consent' => 'agreed'])->save();
        $this->assertSame(SecondTalkState::Cancelled, $this->state($this->student));
    }

    public function test_ohne_recht_auf_die_faelle_nur_die_lehrpersonen(): void
    {
        $this->decide($this->student, 'disagreed');
        $this->request($this->student);
        $user = $this->signIn('school_head');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->has('students', 1)->has('requests', 1)->has('reviews', 0)
            ->where('students.0.state', 'requested'));

        // Rolle ohne Zweitgespräche: weder Fälle noch Zahlen noch Leseprotokoll (Auflage 1910)
        $this->withoutAbility('second_talks.write');
        $reads = DB::table('security_events')->where('action', 'like', '%read%')->count();
        $this->actingAs($user)->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', null)->where('requests', null)->where('reviews', null)->where('selection', null)
            ->where('pending', 0)->where('teachers', [])->where('round.second_talks_from_on', null)->has('listed_teachers', 0));
        $this->assertSame($reads, DB::table('security_events')->where('action', 'like', '%read%')->count());

        $this->withoutAbility('second_talk_teachers.write');
        $this->get($this->url())->assertForbidden();
    }

    private function withoutAbility(string $ability): void
    {
        foreach (['eduksx.access', 'eduksx.roles', 'access'] as $root) {
            config([$root => $this->without(config($root), $ability)]);
        }
    }

    private function without(mixed $value, string $ability): mixed
    {
        return is_array($value) ? array_filter(array_map(fn (mixed $v): mixed => $this->without($v, $ability), $value), fn (mixed $v): bool => $v !== $ability) : $value;
    }

    public function test_anfrage_nennt_die_schulleitung_primar_nur_mit_namen(): void
    {
        $this->decide($this->student, 'disagreed');
        $this->request($this->student);
        $school = $this->student->transitionClass()->value('sending_school_id');
        SendingSchoolHead::query()->create([
            'transition_round_id' => $this->round->id, 'sending_school_id' => $school, 'given_name' => 'Nora', 'family_name' => 'Muster', 'email' => 'nora.muster@primar.example',
        ]);
        // anderes Schulhaus und andere Einschulung: erscheinen nicht (Auflage 1913)
        $otherSchool = SendingSchool::query()->create(['sending_municipality_id' => $this->student->sending_municipality_id, 'name' => 'Schulhaus Anderswo']);
        $otherRound = TransitionRound::factory()->create();
        foreach ([[$this->round->id, $otherSchool->id, 'Fremd'], [$otherRound->id, $school, 'Frueher']] as [$round, $house, $name]) {
            SendingSchoolHead::query()->create([
                'transition_round_id' => $round, 'sending_school_id' => $house, 'given_name' => 'Erfunden', 'family_name' => $name, 'email' => mb_strtolower($name).'@primar.example',
            ]);
        }
        $this->signIn('school_head');
        $response = $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('requests.0.primary_heads', ['Nora Muster']));
        $response->assertDontSee('nora.muster@primar.example');
    }

    public function test_angaben_zu_lehrpersonen_und_ausschluss_bei_erster_klasse(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $this->signIn('school_head');
        $list = '/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen';
        $this->post($list, ['name' => 'Erfundene Person', 'email' => 'person@example.org', 'secondary_school_house_id' => (string) $this->student->id])->assertSessionHasErrors('secondary_school_house_id');
        $this->post($list, ['name' => 'Erfundene Person', 'email' => 'person@example.org', 'divisions' => ['D']])->assertSessionHasErrors('divisions.0');
        $this->post($list, ['name' => 'Erfundene Person', 'email' => 'Person@example.org', 'secondary_school_house_id' => $house->id, 'divisions' => ['B', 'A', 'B'], 'takes_first_class' => true])
            ->assertSessionHasNoErrors();
        $teacher = SecondTalkTeacher::query()->sole();
        $this->assertSame(['A', 'B'], $teacher->divisionValues());

        // Historie nur «geändert», nie der Wert (Auflage 1912)
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'name' => 'Erfundene Person', 'email' => 'person@example.org', 'secondary_school_house_id' => null, 'divisions' => ['C'], 'takes_first_class' => false])
            ->assertSessionHasNoErrors();
        $history = DB::table('data_changes')->where('subject_id', $teacher->id)->get()->map(fn (object $c): string => (string) json_encode($c))->implode('');
        foreach (['secondary_school_house_id', 'divisions', 'takes_first_class'] as $field) {
            $this->assertStringContainsString($field, $history);
        }
        $this->assertStringNotContainsString($house->id, $history);
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->refresh()->lock_version, 'name' => 'Erfundene Person', 'email' => 'person@example.org', 'secondary_school_house_id' => $house->id, 'divisions' => ['A', 'B'], 'takes_first_class' => true])
            ->assertSessionHasNoErrors();
        $teacher->refresh();

        $this->decide($this->student, 'disagreed');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers.0.house', 'Schulhaus Ahorn')->where('teachers.0.divisions', ['A', 'B'])->where('teachers.0.takes_first_class', true)
            ->where('listed_teachers.0.house_id', $house->id));
        $plan = ['lock_version' => 0, 'secondary_teacher_name' => 'Von Hand', 'secondary_teacher_email' => 'PERSON@example.org'];
        // auch von Hand eingetragen
        $this->put('/verwaltung/kinder/'.$this->student->id.'/ze2-planung', $plan)->assertSessionHasErrors(['secondary_teacher_email' => SecondTalkPlanning::FIRST_CLASS]);
        $this->assertSame(0, SecondTalkPlan::query()->count());

        // bestehende Zuteilung: Termin bleibt änderbar
        $teacher->forceFill(['takes_first_class' => false])->save();
        $this->put('/verwaltung/kinder/'.$this->student->id.'/ze2-planung', $plan)->assertSessionHasNoErrors();
        $teacher->refresh()->forceFill(['takes_first_class' => true])->save();
        $this->put('/verwaltung/kinder/'.$this->student->id.'/ze2-planung', ['lock_version' => SecondTalkPlan::query()->sole()->lock_version, 'date' => now()->addWeek()->toDateString(), 'time' => '16:00'] + $plan)
            ->assertSessionHasNoErrors();
        $this->assertNotNull(SecondTalkPlan::query()->sole()->scheduled_at);
    }

    public function test_formularpruefung_nur_mit_ze2_und_ohne_merkmal_in_der_adresse_des_kindes(): void
    {
        $second = TransitionStudent::factory()->create(['transition_class_id' => $this->student->transition_class_id, 'family_name' => 'Zweit']);
        $this->decide($this->student, 'disagreed', 'agreed');
        $this->decide($second, 'disagreed', 'disagreed');
        $this->decide(TransitionStudent::factory()->create(['transition_class_id' => $this->student->transition_class_id]), 'agreed')->forceFill(['submitted_at' => now()])->save();
        $this->signIn('admin');
        $this->get($this->url('?reiter=pruefung'))->assertInertia(fn (AssertableInertia $page) => $page->has('reviews', 2));

        $key = fn (string $url): string => (string) $this->get($url)->viewData('page')['props']['selection']['liste'];
        $list = $key($this->url());
        $child = fn (TransitionStudent $s, string $list): string => '/verwaltung/kinder/'.$s->id.'?pruefen=1&liste='.$list;
        $this->get($child($this->student, $list))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('review_queue.pending', 2)
            ->where('review_queue.next_url', $child($second, $list))
            ->where('review_queue.list_url', $this->url('?reiter=pruefung')));
        $review = fn (TransitionStudent $s) => $this->post('/verwaltung/kinder/'.$s->id.'/pruefung', [
            'result' => 'reviewed', 'selection' => ['sortierung' => 'eingang', 'liste' => $list], 'version' => FormReviewService::version(TransitionStudent::query()->with('form')->findOrFail($s->id)),
        ]);
        $review($this->student)->assertRedirect($child($second, $list));

        // Zuteilungsentscheid 1 in einem zweiten Fenster: gleich aussehende Kennung, beide Listen bleiben für sich
        $first = '/verwaltung/einschulungen/'.$this->round->id.'/pruefstand';
        $other = $key($first);
        $this->assertNotSame($list, $other);
        $this->assertSame(strlen($list), strlen($other));
        $this->assertSame($list, $key($this->url()));
        $this->get($child($this->student, $other))->assertInertia(fn (AssertableInertia $page) => $page->where('review_queue.list_url', $first));
        $this->get('/verwaltung/kinder/'.$this->student->id.'?pruefen=1')->assertInertia(fn (AssertableInertia $page) => $page->where('review_queue.list_url', $first));
        $review($second)->assertRedirect($this->url('?reiter=pruefung'));

        // ohne Recht auf die Elternerklärung zählt die Auswahl «nur ZE2» nicht (Auflage 1914)
        $this->signIn('editor');
        $this->withSession(['form_review.lists' => [$list => $this->round->id]])->get($child($this->student, $list))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('review_queue.list_url', $first));
    }
}
