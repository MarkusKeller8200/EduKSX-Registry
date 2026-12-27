<?php

namespace Tests\Feature;

use App\Models\ConversationAppointment;
use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\DocumentCodes;
use App\Transition\ReadLog;
use App\Transition\Reminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Klassen-Cockpit der Klassenlehrperson (#673, Auflagen 1820–1823). */
final class TeacherCockpitTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function submit(TransitionStudent $student, bool $paper = false): void
    {
        TransitionForm::query()->updateOrCreate(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now(), 'form_paper_confirmed_at' => $paper ? now() : null])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'A',
            'conversation_held_on' => now()->toDateString(), 'signed_form_received_on' => $paper ? now() : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function props(string $url): array
    {
        return $this->get($url)->assertOk()->viewData('page')['props'];
    }

    public function test_startseite_zeigt_nur_zahlen_der_eigenen_klasse(): void
    {
        $this->createClassWithStudents();
        $this->submit($this->student, paper: true);
        $this->submit($this->foreignStudent, paper: true);
        foreach ([$this->student, $this->foreignStudent] as $student) {
            (new ConversationAppointment)->forceFill(['transition_student_id' => $student->id, 'scheduled_at' => now()->addWeek(), 'lock_version' => 1])->save();
        }
        $this->signInTeacher();

        $response = $this->get('/uebertritt/uebersicht?klasse='.$this->foreignStudent->transition_class_id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/uebersicht')
            ->where('class.name', '6a')
            ->where('teacher.name', 'Klara Lehrperson')
            ->where('figures', ['students' => 2, 'planned_talks' => 1, 'submitted' => 1, 'missing_signatures' => 1])
            ->where('tasks', fn ($tasks): bool => collect($tasks)->pluck('done', 'key')->all() === ['list' => 0, 'talks' => 1, 'decision' => 1, 'signatures' => 1]
                && collect($tasks)->pluck('total')->unique()->values()->all() === [2]
                && collect($tasks)->every(fn (array $t): bool => str_starts_with($t['href'], '/uebertritt/'))));
        $json = (string) json_encode(collect($response->viewData('page')['props'])->only(['class', 'figures', 'queries', 'tasks', 'next']));
        foreach (['Bärtschi', 'Testerin', 'Fremdklasse', $this->student->id] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }
    }

    public function test_klasse_ohne_kinder_gilt_nirgends_als_erledigt(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['signatures_due_on' => now()->subDay(), 'preliminary_talk_due_on' => now()->subDay()])->save();
        $this->class->students()->delete();
        $this->signInTeacher();

        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('figures.students', 0)
            ->where('tasks', fn ($tasks): bool => collect($tasks)->every(
                fn (array $t): bool => $t['total'] === 0 && $t['state'] === 'open' && ! $t['overdue'] && ! $t['due_soon'])));
        $this->get('/uebertritt/unterschriften')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.total', 0)->has('unsigned', 0));
        $this->assertStringContainsString('Noch keine Kinder erfasst', (string) json_encode($this->props('/uebertritt/ablauf')['steps'], JSON_UNESCAPED_UNICODE));
    }

    public function test_aufgaben_mit_frist_naehert_sich_und_ueberfaellig(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['preliminary_talk_due_on' => now()->subDay(), 'signatures_due_on' => now()->addDays(14)])->save();
        $this->signInTeacher();
        $tasks = fn () => collect($this->props('/uebertritt/uebersicht')['tasks'])->keyBy('key');

        $this->assertTrue($tasks()['talks']['overdue']);
        $this->assertTrue($tasks()['signatures']['due_soon']);
        $this->assertFalse($tasks()['decision']['due_soon']);
        $this->assertNull($tasks()['list']['deadline']);

        // erledigt ist nie überfällig
        foreach ($this->class->students as $student) {
            $this->submit($student, paper: true);
        }
        $this->assertSame(['done', false], [$tasks()['talks']['state'], $tasks()['talks']['overdue']]);
        $this->assertSame(['done', false], [$tasks()['signatures']['state'], $tasks()['signatures']['due_soon']]);
    }

    public function test_frist_zuteilungsentscheid_folgt_den_noch_offenen_kindern(): void
    {
        $this->createClassWithStudents();
        $second = now()->addMonth()->toDateString();
        $this->round->forceFill(['submission_due_on' => now()->subDay(), 'second_submission_due_on' => $second])->save();
        [$done, $disagreed] = $this->class->students()->orderBy('family_name')->get()->all();
        $this->submit($done);
        PlacementDecision::factory()->create(['transition_student_id' => $disagreed->id, 'stage' => 1, 'parent_consent' => 'disagreed']);
        $this->signInTeacher();

        $task = collect($this->props('/uebertritt/uebersicht')['tasks'])->firstWhere('key', 'decision');
        $this->assertSame([$second, false], [$task['deadline'], $task['overdue']]);
    }

    public function test_jedes_kind_zaehlt_bei_den_unterschriften_einmal(): void
    {
        $this->createClassWithStudents();
        [$paper, $digital] = $this->class->students()->orderBy('family_name')->get()->all();
        $onsite = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Vorort']);
        $open = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Offen', 'given_name' => 'Kim']);
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'not_entering_at' => now()]);
        $this->submit($paper, paper: true);
        $this->submit($digital);
        $this->submit($onsite);
        // auf Papier und zusätzlich digital: zählt nur als Papier
        foreach ([$paper, $digital] as $student) {
            $request = new SignatureRequest;
            $request->forceFill(['transition_student_id' => $student->id, 'document_kind' => SignatureRequest::KIND_FORM, 'status' => 'completed', 'provider' => 'fake', 'initiated_by_type' => 'user', 'completed_at' => now()])->save();
        }
        foreach ([DocumentCodes::FORM, DocumentCodes::FIRST_DECISION] as $document) {
            $row = new OnsiteSignature(['transition_student_id' => $onsite->id, 'document' => $document, 'signer_role' => 'teacher']);
            $row->setTypedName('Klara Lehrperson');
            $row->signed_at = now();
            $row->save();
        }
        $this->signInTeacher();

        $this->get('/uebertritt/unterschriften')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/unterschriften')
            ->where('signatures.total', 4)
            ->where('signatures.signed', 3)
            ->where('signatures.missing', 1)
            ->where('signatures.channels', ['paper' => 1, 'digital' => 1, 'onsite' => 1])
            ->where('unsigned', [['id' => $open->id, 'name' => 'Offen Kim', 'submitted' => false]]));
        // dieselbe Zahl wie in der Erinnerung und in der Übersicht der Verwaltung
        $this->assertSame(['missing' => 1, 'total' => 4], app(Reminders::class)->missingSignatures($this->round)[$this->class->id]);
        $this->assertSame('paper', TeacherChecklist::channel($paper->fresh()));
    }

    public function test_menuepunkte_oeffnen_die_eigene_klassenliste_mit_der_aufgabe(): void
    {
        $this->createClassWithStudents();
        $this->signInTeacher();

        foreach (['klasse' => 'daten', 'zuteilungsentscheid' => 'ze1', 'zweitgespraech' => 'ze2'] as $path => $task) {
            $this->get('/uebertritt/'.$path.'?task=x')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('uebertritt/klasse')->where('task', $task)->has('students', 2));
        }
    }

    public function test_nur_mit_zugang_und_mit_leseprotokoll(): void
    {
        foreach (['uebersicht', 'unterschriften', 'zuteilungsentscheid', 'zweitgespraech'] as $path) {
            $this->get('/uebertritt/'.$path)->assertRedirect('/uebertritt');
        }
        // Name der Lehrperson erst nach dem Code
        $this->createClassWithStudents();
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        $this->get('/uebertritt/code')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('teacher', null));
        $this->signInTeacher();
        $reads = fn (): int => DB::table('security_events')->where('action', ReadLog::ACTION)->count();
        foreach (['uebersicht', 'unterschriften'] as $path) {
            $before = $reads();
            $this->get('/uebertritt/'.$path)->assertOk();
            $this->assertSame($before + 1, $reads(), $path);
        }
    }
}
