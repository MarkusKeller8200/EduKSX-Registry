<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\ClassAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\ClassStatus;
use App\Transition\Manual\ClassStudents;
use App\Transition\Manual\MunicipalityClasses;
use App\Transition\ParentConsent;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Klassen und Zugänge als Übersicht, Seite der Klasse (#633, #634, Auflagen 1720–1723). Nur erfundene Daten. */
final class ClassAccessPageTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    public function test_stand_der_klasse_aus_kindern_und_frist(): void
    {
        $this->signIn('reader');
        $this->assertSame('open', $this->classState());

        $form = TransitionForm::query()->create(['transition_student_id' => $this->student->id]);
        $this->assertSame('in_progress', $this->classState());

        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame('overdue', $this->classState());

        // Verlängerung hebt die Überschreitung auf
        $this->class->forceFill(['deadline_extended_until' => now()->addWeek()->toDateString()])->save();
        $this->assertSame('in_progress', $this->classState());

        // «nicht eintretend» zählt nicht
        TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->firstOrFail()
            ->forceFill(['not_entering_at' => now()])->save();
        $form->forceFill(['submitted_at' => now()])->save();
        $this->assertSame('done', $this->classState());
    }

    public function test_leere_klasse_ist_offen(): void
    {
        TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6c']);
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->signIn('reader');
        $this->assertSame('open', $this->classState('6c'));
    }

    public function test_uneinigkeit_der_eltern_ist_am_stand_nicht_erkennbar(): void
    {
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString(), 'second_submission_due_on' => now()->addMonth()->toDateString()])->save();
        TransitionForm::query()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => ParentConsent::Disagreed->value]);
        $this->signIn('reader');

        $this->get('/verwaltung/klassen/'.$this->class->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.name', 'Bärtschi, Zoë')->where('students.0.state', 'overdue')->where('students.1.state', 'overdue')
            // Entwurf der Lehrperson bleibt verborgen
            ->where('students.0.placement_recorded', false)->where('students.0.placement', null));
    }

    public function test_zuteilung_erfasst_erst_nach_dem_abschluss(): void
    {
        TransitionForm::query()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => ParentConsent::Agreed->value]);
        $this->signIn('reader');
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.placement_recorded', true)->where('students.0.placement', null)->where('students.0.state', 'done'));
    }

    public function test_seite_der_klasse_zeigt_adressen_nur_mit_recht_fuer_zugaenge(): void
    {
        $this->signIn('reader');
        $response = $this->get('/verwaltung/klassen/'.$this->class->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers', null)->where('teacher_names', ['Klara Lehrperson'])->has('classes', 2));
        $this->assertStringNotContainsString('klp.6a@example.org', (string) json_encode($response->viewData('page')['props']));

        $this->signIn('editor');
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers.0.email', 'klp.6a@example.org')->where('teachers.0.link', null));
    }

    public function test_uebersicht_zeigt_leserollen_nur_name_und_stand_des_links(): void
    {
        $link = AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $this->teacher->id]);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/klassen';
        $this->signIn('reader');
        $this->get($url)->assertOk()->assertDontSee($this->teacher->email)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('classes', fn ($classes): bool => collect($classes)->flatMap(fn ($c) => $c['teachers'])->every(
                fn ($t): bool => $t['email'] === null && $t['note'] === null && $t['new_link_classes'] === [] && ($t['link']['id'] ?? null) === null)
                && collect($classes)->flatMap(fn ($c) => $c['teachers'])->contains(fn ($t): bool => $t['link'] !== null)));
        $this->signIn('editor');
        $this->get($url)->assertOk()->assertSee($this->teacher->email)->assertSee($link->id);
    }

    public function test_folgen_einer_neuen_adresse_entsprechen_dem_versand(): void
    {
        $second = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6d']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $second->id, 'transition_teacher_id' => $this->teacher->id]);
        $this->signIn('admin');
        $url = '/verwaltung/klassen/'.$this->class->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('teachers.0.new_link_classes', []));

        // nur die Klasse mit bisherigem Link erhält einen neuen, auch aus Sicht der anderen Klasse
        app(InvitationService::class)->issue($this->class, $this->teacher);
        $this->get('/verwaltung/klassen/'.$second->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers.0.new_link_classes', ['6a'])->where('teachers.0.link', null));
        $this->assertSame(1, app(InvitationService::class)->changeEmail($this->teacher->refresh(), 'neu.6a@example.org'));

        // «Zugänge gültig bis» vorbei: Es geht keiner hinaus, also verspricht die Seite keinen
        $this->round->forceFill(['links_valid_until_on' => now()->subDay()->toDateString()])->save();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('teachers.0.new_link_classes', []));
    }

    public function test_linkstaende(): void
    {
        $link = app(InvitationService::class)->issue($this->class, $this->teacher);
        $this->signIn('editor');
        $state = fn (): string => ClassAccesses::rows($this->round, TransitionClass::query()->whereKey($this->class->id)->with('teachers')->get(), true)[$this->class->id][0]['link']['state'] ?? '';

        EmailDispatch::query()->where('message_type', 'access_link')->update(['status' => 'failed']);
        $this->assertSame('failed', $state());
        // Vorrang: abgelaufen vor gescheitert, gesperrt vor abgelaufen, widerrufen vor allem
        $link->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->assertSame('expired', $state());
        $link->forceFill(['locked_at' => now()])->save();
        $this->assertSame('locked', $state());
        $link->forceFill(['revoked_at' => now()])->save();
        $this->assertSame('revoked', $state());
    }

    public function test_verlauf_ohne_codes_und_nur_fuer_diese_klasse(): void
    {
        $this->signInTeacher();
        app(InvitationService::class)->issue($this->class, $this->teacher);
        $this->assertTrue(EmailDispatch::query()->where('message_type', 'one_time_code')->exists());
        $url = '/verwaltung/klassen/'.$this->class->id.'/lehrpersonen/'.$this->teacher->id.'/versand';

        $this->signIn('reader');
        $this->getJson($url)->assertForbidden();
        $this->signIn('editor');
        $response = $this->getJson($url)->assertOk()->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.type', 'access_link')->assertJsonPath('entries.0.ended_at', null)
            ->assertJsonPath('entries.0.email', 'klp.6a@example.org');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertNotNull($response->json('entries.1.ended_at'));
        $this->assertSame(['at', 'email', 'ended_at', 'id', 'status', 'type'], collect(array_keys($response->json('entries.0')))->sort()->values()->all());

        $other = TransitionClass::query()->where('name', '6b')->firstOrFail();
        $this->getJson('/verwaltung/klassen/'.$other->id.'/lehrpersonen/'.$this->teacher->id.'/versand')->assertNotFound();
    }

    public function test_lehrperson_zuweisen_ohne_telefon_und_notiz(): void
    {
        $municipality = $this->class->school->municipality;
        $free = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id,
            'given_name' => 'Mia', 'family_name' => 'Muster', 'email' => 'mia@example.org', 'phone' => '044 000 00 00', 'note' => 'Nur Montag']);
        $url = '/verwaltung/klassen/'.$this->class->id.'/lehrpersonen';
        foreach (['reader', 'school_head'] as $role) {
            $this->signIn($role);
            $this->getJson($url)->assertForbidden();
        }
        $this->signIn('editor');
        // die schon zugeordnete Lehrperson steht nicht zur Wahl
        $this->getJson($url)->assertOk()->assertExactJson(['teachers' => [
            ['id' => $free->id, 'given_name' => 'Mia', 'family_name' => 'Muster', 'email' => 'mia@example.org'],
        ]]);

        $this->post('/verwaltung/schulen/'.$municipality->id.'/einschulungen/'.$this->round->id.'/lehrpersonen', [
            'given_name' => 'Mia', 'family_name' => 'Muster', 'email' => 'mia@example.org', 'class_ids' => [$this->class->id],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->class->teachers()->whereKey($free->id)->exists());
        $this->assertSame(['044 000 00 00', 'Nur Montag'], [$free->refresh()->phone, $free->note]);
    }

    public function test_kinder_ohne_klasse_lesen_und_zuweisen(): void
    {
        $a = $this->unassigned('Muster', 'Lina', '2015-01-02');
        $b = $this->unassigned('Muster', 'Lina', '2015-03-04');
        $c = $this->unassigned('Beispiel', 'Noah');
        $this->unassigned('Weg', 'Tim')->forceFill(['not_entering_at' => now()])->save();
        TransitionStudent::factory()->create(['transition_round_id' => $this->round->id, 'transition_class_id' => null,
            'sending_municipality_id' => $this->foreignStudent->sending_municipality_id, 'family_name' => 'Anderswo']);
        $url = '/verwaltung/klassen/'.$this->class->id;

        foreach (['reader', 'school_head'] as $role) {
            $this->signIn($role);
            $this->getJson($url.'/kinder-ohne-klasse')->assertForbidden();
            $this->post($url.'/kinder', ['student_ids' => [$c->id]])->assertForbidden();
        }
        $editor = $this->signIn('editor');
        $response = $this->getJson($url.'/kinder-ohne-klasse')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(3, 'students')
            // Geburtsdatum nur bei gleichem Namen
            ->assertJsonPath('students.0.name', 'Beispiel, Noah')->assertJsonPath('students.0.born_on', null)
            ->assertJsonPath('students.1.same_name', true);
        $this->assertNotNull($response->json('students.1.born_on'));

        $this->post($url.'/kinder', ['student_ids' => [$a->id, $c->id]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$this->class->id, null, $this->class->id], [$a->refresh()->transition_class_id, $b->refresh()->transition_class_id, $c->refresh()->transition_class_id]);
        $event = DB::table('security_events')->where('action', 'class.students_assigned')->sole();
        $this->assertSame($editor->id, $event->actor_id);
        $this->assertStringNotContainsString('Muster', (string) $event->details);
        $this->assertSame(1, DB::table('security_events')->where('action', 'class.unassigned_read')->count());
    }

    public function test_unpassende_auswahl_wird_ganz_abgelehnt(): void
    {
        $free = $this->unassigned('Muster', 'Lina');
        $elsewhere = TransitionStudent::factory()->create(['transition_round_id' => $this->round->id, 'transition_class_id' => null,
            'sending_municipality_id' => $this->foreignStudent->sending_municipality_id]);
        $url = '/verwaltung/klassen/'.$this->class->id.'/kinder';
        $this->signIn('editor');
        // schon in einer Klasse bzw. andere Schulgemeinde
        foreach ([$this->foreignStudent->id, $elsewhere->id] as $id) {
            $this->post($url, ['student_ids' => [$free->id, $id]])->assertSessionHasErrors('student_ids');
        }
        $this->post($url, ['student_ids' => []])->assertSessionHasErrors('student_ids');
        $this->assertNull($free->refresh()->transition_class_id);
    }

    public function test_archivierte_schulgemeinde_ohne_zuweisen(): void
    {
        $free = $this->unassigned('Muster', 'Lina');
        $this->class->school->municipality->forceFill(['archived_at' => now()])->save();
        $url = '/verwaltung/klassen/'.$this->class->id;
        $this->signIn('editor');

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('class.assign_blocked', MunicipalityClasses::ARCHIVED));
        $this->getJson($url.'/kinder-ohne-klasse')->assertOk()->assertExactJson(['students' => []]);
        $this->post($url.'/kinder', ['student_ids' => [$free->id]])->assertSessionHasErrors();
        $this->assertNull($free->refresh()->transition_class_id);
    }

    public function test_geburtsdatum_nur_mit_leserecht(): void
    {
        $this->unassigned('Muster', 'Lina', '2015-01-02');
        $this->unassigned('Muster', 'Lina', '2015-03-04');
        $user = $this->signIn('editor');
        $read = fn (bool $withBirth): array => array_column(app(ClassStudents::class)->candidates($user, $this->class, $withBirth), 'born_on');

        $this->assertSame(['2015-01-02', '2015-03-04'], collect($read(true))->sort()->values()->all());
        $this->assertSame([null, null], $read(false));
    }

    public function test_gesperrt_bei_abgeschlossener_klasse_und_einschulung(): void
    {
        $free = $this->unassigned('Muster', 'Lina');
        $url = '/verwaltung/klassen/'.$this->class->id;
        $this->signIn('editor');

        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->post($url.'/kinder', ['student_ids' => [$free->id]])->assertSessionHasErrors(['student_ids' => ClassStudents::CLASS_SUBMITTED]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('class.assign_blocked', ClassStudents::CLASS_SUBMITTED));

        $this->getJson($url.'/kinder-ohne-klasse')->assertOk()->assertExactJson(['students' => []]);

        $this->class->forceFill(['status' => ClassStatus::Pending])->save();
        $this->round->forceFill(['restored_at' => now()])->save();
        $this->post($url.'/kinder', ['student_ids' => [$free->id]])->assertSessionHasErrors('student_ids');

        $this->round->forceFill(['restored_at' => null, 'status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        $this->post($url.'/kinder', ['student_ids' => [$free->id]])->assertSessionHasErrors();
        $this->assertNull($free->refresh()->transition_class_id);
    }

    private function classState(string $name = '6a'): string
    {
        $state = '';
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$state, $name): void {
                $classes = $page->toArray()['props']['classes'];
                $state = (string) collect($classes)->firstWhere('name', $name)['state'];
            });

        return $state;
    }

    private function unassigned(string $family, string $given, string $born = '2015-05-05'): TransitionStudent
    {
        return TransitionStudent::factory()->create(['transition_round_id' => $this->round->id, 'transition_class_id' => null,
            'sending_municipality_id' => $this->class->sending_municipality_id, 'family_name' => $family, 'given_name' => $given, 'born_on' => $born]);
    }
}
