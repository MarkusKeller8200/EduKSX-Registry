<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Models\ConversationAppointment;
use App\Models\DocumentCode;
use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\ParentConsent;
use App\Transition\ReadLog;
use App\Transition\Reminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Klassen-Cockpit der Klassenlehrperson (#673, Auflagen 1820–1824). */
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

    public function test_startseite_zeigt_nur_die_eigene_klasse(): void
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
            ->where('figures', ['students' => 2, 'not_entering' => 0, 'queries' => 0, 'planned_talks' => 1, 'to_sign' => 2,
                'checklist' => ['conversation' => 1, 'form' => 1, 'signature' => 1, 'submitted' => 1]])
            ->has('students', 2)
            ->where('tasks', fn ($tasks): bool => collect($tasks)->pluck('done', 'key')->all() === ['list' => 1, 'talks' => 1, 'decision' => 1, 'signatures' => 1]
                && collect($tasks)->pluck('total')->unique()->values()->all() === [2]));
        $props = $response->viewData('page')['props'];
        // Namen stehen nur in der Checkliste und bei den fehlenden Antworten zur Einwilligung (#1081), die fremde Klasse nirgends
        $this->assertStringNotContainsString('Fremdklasse', (string) json_encode($props));
        $sums = (string) json_encode(['class' => collect($props['class'])->except('consent_open'), ...collect($props)->only(['figures', 'tasks', 'next'])]);
        foreach (['Bärtschi', 'Testerin', $this->student->id] as $never) {
            $this->assertStringNotContainsString($never, $sums);
        }
    }

    public function test_checkliste_nur_noetige_angaben_je_kind(): void
    {
        $this->createClassWithStudents();
        $this->student->forceFill(['social_security_number' => null])->save();
        $this->signInTeacher();

        $child = fn (): array => collect($this->props('/uebertritt/uebersicht')['students'])->firstWhere('id', $this->student->id);
        $this->assertEqualsCanonicalizing(['id', 'name', 'born_on', 'note', 'locked', 'checklist', 'signature_needed',
            'data_checked', 'preinfo_given', 'ssn_missing', 'ssn_editable'], array_keys($child()));
        $this->assertNull($child()['born_on']);
        $this->assertTrue($child()['ssn_missing']);

        // Nachtragen nur, wo die AHV-Nummer fehlt (Auflage 1820)
        $this->student->forceFill(['social_security_number' => null])->save();
        $this->assertSame([true, true], [$child()['ssn_missing'], $child()['ssn_editable']]);
        $this->student->forceFill(['social_security_number' => '756.9217.0769.85'])->save();
        $this->assertSame([false, false], [$child()['ssn_missing'], $child()['ssn_editable']]);

        // keine Uneinigkeit je Kind in den Seitendaten (Auflagen 601, 1820)
        TransitionForm::query()->updateOrCreate(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'A', 'parent_consent' => 'disagreed']);
        $json = (string) json_encode($child());
        foreach (['disagreed', 'agreed', 'school_board', 'ze2'] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }

        // gleicher Name: mit Geburtsdatum
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => $this->student->family_name, 'given_name' => $this->student->given_name]);
        $this->assertSame($this->student->born_on->toDateString(), $child()['born_on']);

        // nach dem Abschluss lässt sich die AHV-Nummer nicht mehr nachtragen, also auch kein Hinweis
        $this->class->forceFill(['status' => 'submitted'])->save();
        $this->assertFalse($child()['ssn_missing']);
    }

    public function test_nicht_einzuteilendes_kind_braucht_keine_unterschrift_und_zeigt_kein_resultat(): void
    {
        $this->createClassWithStudents();
        $this->student->forceFill(['exit_outcome' => 'gymnasium_passed', 'exit_outcome_at' => now()])->save();
        $this->signInTeacher();

        foreach (['uebersicht', 'unterschriften', 'ablauf'] as $path) {
            $this->assertStringNotContainsString('gymnasium_passed', (string) json_encode($this->props('/uebertritt/'.$path)), $path);
        }
        $overview = $this->props('/uebertritt/uebersicht');
        $this->assertSame([2, 1], [$overview['figures']['students'], $overview['figures']['to_sign']]);
        $this->assertFalse(collect($overview['students'])->firstWhere('id', $this->student->id)['signature_needed']);
        $signatures = $this->props('/uebertritt/unterschriften');
        $this->assertSame(1, $signatures['signatures']['total']);
        $this->assertNotContains($this->student->id, array_column($signatures['unsigned'], 'id'));
        $signature = fn (): array => collect($this->props('/uebertritt/ablauf')['tasks'])->firstWhere('key', 'signature');
        $this->assertSame(['done' => 0, 'total' => 1], $signature()['progress']);

        // alle weg: «keine nötig» statt «noch keine Kinder erfasst»
        $this->class->students()->update(['exit_outcome' => 'private_school', 'exit_outcome_at' => now()]);
        $this->assertTrue($this->props('/uebertritt/unterschriften')['has_students']);
        $this->assertSame([['done' => 0, 'total' => 0], null], [$signature()['progress'], $signature()['state']]);
    }

    public function test_klasse_abschliessen_nur_mit_bestaetigung(): void
    {
        $this->createClassWithStudents();
        foreach ($this->class->students as $student) {
            $this->submit($student);
        }
        $this->signInTeacher();

        $this->post('/uebertritt/klasse/abschliessen')->assertSessionHasErrors('confirmed');
        $this->assertNotSame('submitted', $this->class->refresh()->status->value);
        // fehlende Blätter und AHV-Nummern warnen, sperren aber nicht
        $this->assertSame(2, $this->props('/uebertritt/uebersicht')['class']['unsigned']);
        $this->post('/uebertritt/klasse/abschliessen', ['confirmed' => true])->assertRedirect('/uebertritt/uebersicht')->assertSessionHasNoErrors();
        $this->assertSame('submitted', $this->class->refresh()->status->value);
    }

    public function test_klasse_ohne_kinder_gilt_nirgends_als_erledigt(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['signatures_due_on' => now()->subDay(), 'transfer_talks_to_on' => now()->subDay()])->save();
        $this->class->students()->delete();
        $this->signInTeacher();

        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('secondaryHouses')
            ->where('figures.students', 0)
            ->where('tasks', fn ($tasks): bool => collect($tasks)->every(
                fn (array $t): bool => $t['total'] === 0 && $t['state'] === 'open' && ! $t['overdue'] && ! $t['due_soon'])));
        $this->get('/uebertritt/unterschriften')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.total', 0)->has('unsigned', 0));
        $workflow = $this->props('/uebertritt/ablauf');
        $this->assertSame([0, 0], [$workflow['class']['students'], $workflow['class']['not_entering']]);
        foreach ($workflow['tasks'] as $task) {
            $this->assertSame([null, false, false], [$task['state'], $task['overdue'], $task['due_soon']], $task['key']);
        }
    }

    public function test_aufgaben_mit_frist_naehert_sich_und_ueberfaellig(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['transfer_talks_to_on' => now()->subDay(), 'signatures_due_on' => now()->addDays(14)])->save();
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

    public function test_gespraeche_ohne_enddatum_haben_keine_frist(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['preliminary_talk_due_on' => now()->subDay(), 'transfer_talks_to_on' => null])->save();
        $this->signInTeacher();

        $task = collect($this->props('/uebertritt/uebersicht')['tasks'])->firstWhere('key', 'talks');
        $this->assertSame([null, false, false], [$task['deadline'], $task['overdue'], $task['due_soon']]);
    }

    public function test_uneinigkeit_zaehlt_beim_zuteilungsentscheid_2(): void
    {
        $this->createClassWithStudents();
        $second = now()->addMonth()->toDateString();
        $this->round->forceFill(['submission_due_on' => now()->subDay(), 'second_submission_due_on' => $second])->save();
        [$done, $disagreed] = $this->class->students()->orderBy('family_name')->get()->all();
        $this->submit($done);
        PlacementDecision::factory()->create(['transition_student_id' => $disagreed->id, 'stage' => 1, 'parent_consent' => 'disagreed']);
        $this->signInTeacher();

        $tasks = collect($this->props('/uebertritt/uebersicht')['tasks'])->keyBy('key');
        $this->assertSame([2, 2, 'done', false], [$tasks['decision']['done'], $tasks['decision']['total'], $tasks['decision']['state'], $tasks['decision']['overdue']]);
        $this->assertSame([0, 1, $second, false],
            [$tasks['second_decision']['done'], $tasks['second_decision']['total'], $tasks['second_decision']['deadline'], $tasks['second_decision']['overdue']]);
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
        TransitionGuardian::factory()->create(['transition_student_id' => $onsite->id, 'position' => 1]);
        foreach ([DocumentCodes::FORM, DocumentCodes::FIRST_DECISION] as $document) {
            foreach (['teacher', 'guardian_1'] as $role) {
                $row = new OnsiteSignature(['transition_student_id' => $onsite->id, 'document' => $document, 'signer_role' => $role]);
                $row->setTypedName('Klara Lehrperson');
                $row->signed_at = now();
                $row->save();
            }
        }
        $this->signInTeacher();

        $this->get('/uebertritt/unterschriften')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/unterschriften')
            ->where('signatures.total', 4)
            ->where('signatures.signed', 3)
            ->where('signatures.missing', 1)
            ->where('signatures.channels', ['paper' => 1, 'digital' => 1, 'onsite' => 1])
            ->where('unsigned', [['id' => $open->id, 'name' => 'Kim Offen', 'submitted' => false]]));
        // dieselbe Zahl wie in der Erinnerung und in der Übersicht der Verwaltung
        $this->assertSame(['missing' => 1, 'total' => 4], app(Reminders::class)->missingSignatures($this->round, HouseSight::everyone())[$this->class->id]);
        $this->assertSame('paper', TeacherChecklist::channel($paper->fresh()));
    }

    public function test_blaetter_der_klasse_in_einem_pdf_mit_denselben_codes(): void
    {
        $this->createClassWithStudents();
        [$first, $second] = $this->class->students()->orderBy('family_name')->get()->all();
        TransitionGuardian::factory()->create(['transition_student_id' => $first->id, 'position' => 1]);
        // Formular noch offen: kein Blatt
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id]);
        $signed = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id]);
        $this->submit($first);
        $this->submit($second);
        $this->submit($signed, paper: true);
        $this->submit($this->foreignStudent);
        $pdf = app(FormPdf::class);
        $pdf->placementDecisionBytes($first->fresh(), 1);
        $code = DocumentCode::query()->sole();
        $this->signInTeacher();

        $this->get('/uebertritt/unterschriften')->assertInertia(fn (AssertableInertia $page) => $page->where('sheets', 2));
        $response = $this->get('/uebertritt/unterschriften/blaetter.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('uebertritt-unterschriften-klasse.pdf', (string) $response->headers->get('Content-Disposition'));
        // je Kind ein Zuteilungsentscheid 1 mit zwei Seiten (V8)
        $this->assertSame(4, preg_match_all('#/Type\s*/Page\b(?!s)#', (string) $response->getContent()));
        // derselbe Code wie einzeln gedruckt, keine Rückseite, nur die eigene Klasse
        $codes = DocumentCode::query()->get();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $codes->pluck('transition_student_id')->all());
        $this->assertTrue($codes->contains('id', $code->id));
        $this->assertSame(['ze1'], $codes->pluck('document')->unique()->values()->all());
        $event = DB::table('security_events')->where('action', ReadLog::ACTION)->where('details', 'like', '%"pdf"%')->sole();
        $this->assertStringContainsString('"count":2', (string) $event->details);
    }

    public function test_blaetter_der_klasse_ohne_offene_unterschrift_gibt_es_nicht(): void
    {
        $this->createClassWithStudents();
        $this->get('/uebertritt/unterschriften/blaetter.pdf')->assertRedirect();
        $this->signInTeacher();
        $this->get('/uebertritt/unterschriften/blaetter.pdf')->assertNotFound();
        $this->assertSame(0, DocumentCode::query()->count());
    }

    public function test_blaetter_ohne_eigenes_formular_mit_zweitem_entscheid_nur_bei_uneinigkeit(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['school_form' => false])->save();
        [$first, $second] = $this->class->students()->orderBy('family_name')->get()->all();
        $this->submit($first);
        $this->submit($second);
        $second->placementDecisions()->where('stage', 1)->firstOrFail()->forceFill(['parent_consent' => ParentConsent::Disagreed->value])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $second->id, 'stage' => 2, 'division' => 'B']);
        $this->signInTeacher();

        $this->get('/uebertritt/unterschriften/blaetter.pdf')->assertOk();
        $this->assertEqualsCanonicalizing(
            [[$first->id, 'ze1'], [$second->id, 'ze1'], [$second->id, 'ze2']],
            DocumentCode::query()->get()->map(fn (DocumentCode $c): array => [$c->transition_student_id, $c->document])->all(),
        );
    }

    public function test_daten_geprueft_ist_mit_erledigtem_formular_erledigt(): void
    {
        $this->createClassWithStudents();
        $this->submit($this->class->students()->orderBy('family_name')->firstOrFail());
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tasks.0.key', 'list')->where('tasks.0.done', 1));
    }

    public function test_weg_der_unterschrift_je_kind_das_schwaechste_dokument_ohne_rueckseite(): void
    {
        $this->createClassWithStudents();
        $this->submit($this->student, paper: true);
        TransitionForm::query()->where('transition_student_id', $this->student->id)->sole()->forceFill(['special_needs_required' => true])->save();
        // offene Rückseite ändert den Stand nicht (Auflage 248)
        $this->assertSame('paper', TeacherChecklist::channel($this->student->fresh()));

        // ohne Formular der Sekundarschule ist der ZE2 ein eigenes Dokument: ZE1 auf Papier, ZE2 offen bzw. digital
        $this->round->forceFill(['school_form' => false])->save();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->forceFill(['parent_consent' => 'disagreed'])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'A', 'parent_consent' => 'agreed']);
        $this->assertNull(TeacherChecklist::channel($this->student->fresh()));
        (new SignatureRequest)->forceFill(['transition_student_id' => $this->student->id, 'document_kind' => SignatureRequest::KIND_SECOND_DECISION, 'includes_second_stage' => true, 'status' => 'completed', 'provider' => 'fake', 'initiated_by_type' => 'user', 'completed_at' => now()])->save();
        $this->assertSame('digital', TeacherChecklist::channel($this->student->fresh()));
    }

    public function test_verlaengerung_gilt_auch_fuer_die_frist_ze2_wenn_sie_spaeter_liegt(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['submission_due_on' => now()->addDays(10), 'second_submission_due_on' => now()->addDays(40)])->save();
        $this->signInTeacher();
        foreach ([20 => 40, 50 => 50] as $extended => $second) {
            $this->class->refresh()->forceFill(['deadline_extended_until' => now()->addDays($extended)])->save();
            $class = $this->props('/uebertritt/uebersicht')['class'];
            $this->assertSame([now()->addDays($extended)->toDateString(), now()->addDays($second)->toDateString()], [$class['due_on'], $class['second_due_on']]);
        }
    }

    public function test_fruehere_adresse_fuehrt_zur_uebersicht(): void
    {
        $this->get('/uebertritt/klasse')->assertRedirect('/uebertritt');
        $this->createClassWithStudents();
        $this->signInTeacher();
        $this->get('/uebertritt/klasse')->assertRedirect('/uebertritt/uebersicht');
    }

    public function test_nur_mit_zugang_und_mit_leseprotokoll(): void
    {
        foreach (['uebersicht', 'unterschriften'] as $path) {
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
