<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\DeleteRemoteDocument;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\FakeSignatureService;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureFields;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Signature\SigneeInput;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Sek-Formular und Rückseite je Schule wählbar (KONZEPT-MANDANTEN § 5, Entscheid M6, #124 Teil 3): Einstellungen
 * «Formular der Sekundarschule verwenden» und «Rückseite Sonderpädagogische Massnahmen verwenden», Kopie je
 * Einschulung (transition_rounds.school_form, special_needs_page). Ohne Formular nur ZE1/ZE2: kein
 * Gymnasium/Privatschule, keine Bemerkungen, kein PDF des Formulars; Deepsign unterschreibt dann den ZE1 und bei
 * Nichteinigung den ZE2 als zweiten Auftrag (Entscheid A, Entscheid 08.12.2026 14:32). Ohne Rückseite kein K4
 * (Entscheid B). Datenschutz-Auflagen 328, 329, 332,
 * 335–338, 341 (alle vier Kombinationen). Nur Fake-Treiber, erfundene Daten.
 */
final class SchoolFormSettingTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
        $this->fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->fake);
    }

    private function withoutSchoolForm(): void
    {
        $this->configure(false, true);
    }

    /** Eingefrorene Kopie der Einschulung setzen (Formular, Rückseite). */
    private function configure(bool $schoolForm, bool $specialNeedsPage): void
    {
        $this->round->forceFill(['school_form' => $schoolForm, 'special_needs_page' => $specialNeedsPage])->save();
    }

    /** @return array<string, array{bool, bool}> */
    public static function combinations(): array
    {
        return [
            'Formular und Beilage «Fördermassnahmen»' => [true, true],
            'Formular ohne Beilage «Fördermassnahmen»' => [true, false],
            'ohne Formular, mit Beilage «Fördermassnahmen»' => [false, true],
            'weder Formular noch Beilage «Fördermassnahmen»' => [false, false],
        ];
    }

    /**
     * @param  array<string, mixed>  $ze1
     * @return array<string, mixed>
     */
    private function payload(array $ze1 = []): array
    {
        return [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de', 'street_address' => 'Musterweg 1', 'postal_code' => '8000',
                'locality' => 'Beispielstadt', 'phone' => '', 'reviewed' => true,
            ],
            'guardians' => ['1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Eva', 'email' => 'eltern@familie.example', 'mobile_phone' => '']],
            'ze1' => $ze1 + [
                'division' => 'B', 'levels' => [],
                'decided_place' => 'Beispielstadt', 'decided_on' => now()->toDateString(), 'conversation_held_on' => now()->toDateString(),
                'conversation_place' => 'Schulhaus', 'conversation_remark' => '', 'parent_consent' => 'agreed',
                'parents_declared_place' => 'Beispielstadt', 'parents_declared_on' => now()->toDateString(),
            ],
            'ze2' => [],
        ];
    }

    /** Abgeschlossenes Formular mit ZE1 (direkt angelegt), Rückseite ausgefüllt; optional Nichteinigung mit ZE2. */
    private function submitted(bool $secondStage = false, bool $guardian = true): TransitionStudent
    {
        if ($guardian) {
            TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Eva', 'email' => 'eva.baertschi@eltern.example']);
        }
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['submitted_at' => now(), 'special_needs_completed_at' => now()])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => $secondStage ? 'disagreed' : 'agreed',
        ]);
        if ($secondStage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $this->student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'C', 'parent_consent' => 'agreed',
                'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'school_head_name' => 'Erfundene Schulleitung',
                'secondary_teacher_email' => 'sek.lehrperson@sek.example', 'school_head_email' => 'schulleitung@primar.example',
            ]);
        }

        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    /** FormPdf mit Protokoll, welches PDF für Deepsign erzeugt wird (Auflagen 148, 335). */
    private function spyPdf(): FormPdf
    {
        $spy = new class extends FormPdf
        {
            /** @var list<string> */
            public array $calls = [];

            public function formBytes(TransitionStudent $student, bool $withPersonal = true, bool $withOnsite = true, bool $withProtected = true, bool $withOrigin = true): string
            {
                $this->calls[] = 'form:'.($this->formValues($student)['social_security_number'] !== null ? 'ahv' : 'ohne-ahv');

                return parent::formBytes($student, $withPersonal, $withOnsite, $withProtected, $withOrigin);
            }

            public function placementDecisionBytes(TransitionStudent $student, int $stage, bool $withOnsite = true, ?string $password = null): string
            {
                $this->calls[] = 'ze:'.$stage;

                return parent::placementDecisionBytes($student, $stage, $withOnsite, $password);
            }

            public function specialNeedsBytes(TransitionStudent $student, bool $withOnsite = true): string
            {
                $this->calls[] = 'special_needs';

                return parent::specialNeedsBytes($student, $withOnsite);
            }
        };
        $this->app->instance(FormPdf::class, $spy);

        return $spy;
    }

    private static function pageCount(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    public function test_vorgabe_an_und_kopie_je_einschulung(): void
    {
        $settings = app(Settings::class);
        $this->assertTrue($settings->bool('school_form.enabled'));
        $this->assertTrue($settings->bool('special_needs.enabled'));
        // bestehende Einschulungen behalten Formular und Rückseite
        $this->assertTrue($this->round->refresh()->school_form);
        $this->assertTrue($this->round->special_needs_page);

        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups) => collect($groups)->contains(fn ($g) => collect($g['settings'])->contains('key', 'school_form.enabled')
                && collect($g['settings'])->contains('key', 'special_needs.enabled'))));
        $this->put('/admin/einstellungen', ['values' => ['school_form.enabled' => 'false']])->assertSessionHasNoErrors();
        $this->assertFalse($settings->bool('school_form.enabled'));
        $this->assertTrue($settings->bool('special_needs.enabled'));

        $this->signIn('editor');
        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2031, 'submission_due_on' => '2031-03-31', 'links_valid_until_on' => '2031-06-15',
        ])->assertSessionHasNoErrors();
        $round = TransitionRound::query()->where('school_year_start', 2031)->firstOrFail();
        $this->assertFalse($round->school_form);
        $this->assertTrue($round->special_needs_page);

        // Rückseite unabhängig vom Formular (Entscheid B)
        $settings->set(['school_form.enabled' => true, 'special_needs.enabled' => false]);
        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2032, 'submission_due_on' => '2032-03-31', 'links_valid_until_on' => '2032-06-15',
        ])->assertSessionHasNoErrors();
        $round = TransitionRound::query()->where('school_year_start', 2032)->firstOrFail();
        $this->assertTrue($round->school_form);
        $this->assertFalse($round->special_needs_page);
    }

    public function test_vorgabe_aus_der_umgebung(): void
    {
        config(['registry.school.form' => false, 'registry.school.special_needs_page' => false]);
        $this->assertFalse(app(Settings::class)->bool('school_form.enabled'));
        $this->assertFalse(app(Settings::class)->bool('special_needs.enabled'));
    }

    /** Auflagen 329, 338: eingefrorene Kopie; eine spätere Änderung der Einstellung berührt laufende Einschulungen nicht. */
    public function test_aenderung_der_einstellung_beruehrt_laufende_einschulungen_nicht(): void
    {
        $this->configure(false, false);
        app(Settings::class)->set(['school_form.enabled' => true, 'special_needs.enabled' => true]);
        $this->round->refresh();
        $this->assertFalse($this->round->school_form);
        $this->assertFalse($this->round->special_needs_page);
        app(Settings::class)->set(['school_form.enabled' => false, 'special_needs.enabled' => false]);
        $other = TransitionRound::factory()->open()->create(['school_year_start' => 2032]);
        $this->assertTrue($other->refresh()->school_form);
        $this->assertTrue($other->special_needs_page);

        // Bearbeiten der Einschulung ändert die Kopie nicht
        $this->signIn('admin');
        $this->put('/verwaltung/einschulungen/'.$this->round->id, [
            'lock_version' => $this->round->lock_version, 'name' => $this->round->name, 'school_year_start' => $this->round->school_year_start,
            'submission_due_on' => $this->round->submission_due_on->toDateString(), 'links_valid_until_on' => $this->round->links_valid_until_on->toDateString(),
            'school_form' => true, 'special_needs_page' => true,
        ]);
        $this->round->refresh();
        $this->assertFalse($this->round->school_form);
        $this->assertFalse($this->round->special_needs_page);
    }

    /** Auflagen 328, 338, 341: Formular der Klassenlehrperson in allen vier Kombinationen. */
    #[DataProvider('combinations')]
    public function test_kombinationen_klassenlehrperson(bool $schoolForm, bool $specialNeedsPage): void
    {
        $this->configure($schoolForm, $specialNeedsPage);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill([
            'is_registered_gymnasium' => true, 'remarks' => 'Altdaten-Bemerkung',
        ])->save();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $response = $this->get($url)->assertInertia(function (AssertableInertia $page) use ($schoolForm, $specialNeedsPage) {
            $page->where('school_form', $schoolForm)
                ->where('special_needs_page', $specialNeedsPage)
                ->where('missing', fn ($m) => collect($m)->has('special_needs') === $specialNeedsPage)
                ->where('signature.available', false);
            $schoolForm
                ? $page->where('ze1.is_registered_gymnasium', true)->has('remarks.remarks')
                : $page->missing('ze1.is_registered_gymnasium')->missing('ze1.is_registered_private_school')->where('remarks', null);
        });
        $this->assertSame($schoolForm, str_contains((string) json_encode($response->viewData('page')), 'Altdaten-Bemerkung'));

        // PDF des Formulars nur mit Formular, Rückseite nur mit Rückseite; 404 ohne Bezug zum Kind (Auflage 332)
        $formPdf = $this->get($url.'/formular.pdf');
        $schoolForm ? $formPdf->assertOk() : $formPdf->assertNotFound();
        foreach (['/rueckseite', '/rueckseite.pdf'] as $path) {
            $back = $this->get($url.$path);
            if ($specialNeedsPage) {
                $this->assertNotSame(404, $back->getStatusCode(), $path);
            } else {
                $back->assertNotFound();
                $this->assertStringNotContainsString('Bärtschi', (string) $back->getContent());
            }
        }
        $this->get($url.'/entscheid-a.pdf')->assertOk();
    }

    /** Auflage 328: ohne Formular weder Gymnasium noch Bemerkungen; Abschluss ohne Rückseite, wenn es keine gibt. */
    public function test_ohne_formular_und_rueckseite_speichern_und_abschliessen(): void
    {
        $this->configure(false, false);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        // Partial Reload liefert ebenfalls nichts
        $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'uebertritt/kind', 'X-Inertia-Partial-Data' => 'remarks,ze1'])
            ->assertJsonPath('props.remarks', null)
            ->assertJsonMissingPath('props.ze1.is_registered_gymnasium');

        $this->put($url, $this->payload(['is_registered_gymnasium' => true]))->assertSessionHasErrors('ze1.is_registered_gymnasium');
        $this->put($url, $this->payload() + ['remarks' => ['remarks' => 'Text']])->assertSessionHasErrors('remarks');
        $this->put($url, $this->payload())->assertSessionHasNoErrors();

        $this->post($url.'/abschliessen', ['lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id))])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'zur Unterschrift'));
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
    }

    /** Ohne Formular, mit Rückseite: Abschluss erst mit ausgefüllter Rückseite (wie bisher). */
    public function test_ohne_formular_mit_rueckseite_verlangt_rueckseite(): void
    {
        $this->withoutSchoolForm();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', ['lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id))])
            ->assertSessionHasErrors();
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
    }

    public function test_mit_formular_bleibt_alles_wie_bisher(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload(['is_registered_gymnasium' => true]) + ['remarks' => ['remarks' => 'Text']])->assertSessionHasNoErrors();
        $this->assertTrue((bool) TransitionForm::query()->where('transition_student_id', $this->student->id)->value('is_registered_gymnasium'));
    }

    /** Leere Vorlage nach der aktuellen Einstellung (Auflage 332). */
    public function test_leere_vorlage_nur_mit_formular(): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/vorlagen/sek-formular')->assertOk();
        app(Settings::class)->set(['school_form.enabled' => false]);
        $this->get('/uebertritt/vorlagen/sek-formular')->assertNotFound();
    }

    /** Auflagen 328, 338, 341: Verwaltung in allen vier Kombinationen. */
    #[DataProvider('combinations')]
    public function test_kombinationen_verwaltung(bool $schoolForm, bool $specialNeedsPage): void
    {
        $this->configure($schoolForm, $specialNeedsPage);
        $student = $this->submitted();
        $student->form?->forceFill(['is_registered_gymnasium' => true])->save();
        $this->giveHandoverConsent($this->student);
        $this->signIn('admin');
        $base = '/verwaltung/kinder/'.$student->id;

        // admin ohne Recht für die Rückseite sieht keinen Stand der Rückseite (Z7, #202, Auflage 632)
        $this->get($base)->assertOk()->assertInertia(function (AssertableInertia $page) use ($schoolForm) {
            $page->where('school_form', $schoolForm)
                ->where('special_needs_page', false)
                ->where('gymnasium', $schoolForm ? true : null)
                ->where('private_school', $schoolForm ? false : null)
                ->where('signatures.form.label', $schoolForm ? 'Formular' : 'Zuteilungsentscheid 1')
                ->where('signature_downloads.special_needs', false)
                ->missing('signatures.special_needs');
        });
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', false)
            ->has('students.0.signatures', 1));
        // mit dem Recht für die Rückseite wie bisher
        $this->signIn('special_needs');
        $this->get($base)->assertOk()->assertInertia(function (AssertableInertia $page) use ($specialNeedsPage) {
            $page->where('special_needs_page', $specialNeedsPage)->where('signature_downloads.special_needs', $specialNeedsPage);
            $specialNeedsPage ? $page->has('signatures.special_needs') : $page->missing('signatures.special_needs');
        });
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', $specialNeedsPage)
            ->has('students.0.signatures', $specialNeedsPage ? 2 : 1));
        $this->signIn('admin');

        $formPdf = $this->get($base.'/formular.pdf');
        $schoolForm ? $formPdf->assertOk() : $formPdf->assertNotFound();
        $this->get($base.'/entscheid-a.pdf')->assertOk();

        // Papierbestätigung der Rückseite auf der Seite des Kindes nur mit dem Recht für die Rückseite (Z7, Auflage 632);
        // sonst über «Papier zuordnen»
        $this->post($base.'/unterschrift-bestaetigen', ['confirm' => true])->assertNotFound();
        if ($specialNeedsPage) {
            app(PaperConfirmation::class)->confirm($student->refresh(), User::query()->where('role', 'admin')->firstOrFail(), 'code');
        }
        $this->assertSame($specialNeedsPage, TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->paper_signature_confirmed_at !== null);

        // Rückseite auch mit Recht auf K4 nur, wenn es sie gibt (Auflage 338)
        $this->signIn('special_needs');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $specialNeedsPage
            ? $page->has('student.special_needs')
            : $page->missing('student.special_needs'));
        // 404 ohne Eintrag im Leseprotokoll (Auflage 332)
        $logged = DB::table('security_events')->count();
        $back = $this->get($base.'/rueckseite.pdf');
        $specialNeedsPage ? $back->assertOk() : $back->assertNotFound();
        if (! $specialNeedsPage) {
            $this->assertSame($logged, DB::table('security_events')->count());
        }
        if (! $schoolForm) {
            $this->signIn('admin');
            $logged = DB::table('security_events')->count();
            $this->get($base.'/formular.pdf')->assertNotFound();
            $this->assertSame($logged, DB::table('security_events')->count());
        }
    }

    /** Auflagen 335, 338, 341: Deepsign in allen vier Kombinationen (ohne Nichteinigung). */
    #[DataProvider('combinations')]
    public function test_kombinationen_digitale_unterschrift(bool $schoolForm, bool $specialNeedsPage): void
    {
        $this->configure($schoolForm, $specialNeedsPage);
        $spy = $this->spyPdf();
        $student = $this->submitted();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;

        $kinds = $specialNeedsPage ? ['form', 'special_needs'] : ['form'];
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.available', true)
            ->has('signature.documents', count($kinds))
            ->where('signature.documents.0.label', $schoolForm ? 'Formular' : 'Zuteilungsentscheid 1')
            ->where('signature.documents.0.problems', [])
            ->has('signature.documents.0.recipients', 2));
        $plan = app(SignatureWorkflow::class)->plan($student, $this->teacher);
        $this->assertSame($kinds, array_keys($plan));

        $this->post($url.'/unterschrift')->assertSessionHasNoErrors();
        $this->assertSame($kinds, SignatureRequest::query()->orderBy('document_kind')->pluck('document_kind')->all());
        $this->assertCount(count($kinds), $this->fake->created);
        $expected = [$schoolForm ? 'form:ohne-ahv' : 'ze:1'];
        if ($specialNeedsPage) {
            $expected[] = 'special_needs';
        }
        $this->assertSame($expected, $spy->calls);
        // Dokument «form» ohne Formular: nur die Seite des ZE1 (Auflage 335)
        $this->assertSame(1, self::pageCount($this->fake->created[0]->pdf));
        $fields = SignatureRequest::query()->where('document_kind', 'form')->firstOrFail()->signees()->pluck('signature_field')->all();
        $this->assertSame($schoolForm ? ['teacher_ze1', 'parents_conversation'] : ['ze1_teacher', 'ze1_parents'], $fields);

        // Checkliste der Klasse mit «Unterschrift» in jeder Variante
        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->has('checklist_items.signature'));

        // Rückseite lässt sich ohne Rückseite auch über die Verwaltung nicht senden (Auflage 338)
        if (! $specialNeedsPage) {
            $this->signIn('admin');
            // ohne Recht für die Rückseite 404 (Z7, #202, Auflage 632)
            $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/rueckseite/erneut-senden')->assertNotFound();
            $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'special_needs')->count());
        }
    }

    /**
     * Auflagen 335, 337 (Entscheid 08.12.2026 14:32): ohne Formular bei Nichteinigung ZE1 und ZE2 als zwei Aufträge mit
     * je eigenen Feldern; Sek-LP und Schulleitung nur im ZE2, Klassenlehrperson und Eltern in beiden; nie AHV-Nummer.
     */
    #[DataProvider('specialNeedsPages')]
    public function test_ohne_formular_nichteinigung_zwei_auftraege_ohne_ahv(bool $specialNeedsPage): void
    {
        $this->configure(false, $specialNeedsPage);
        $spy = $this->spyPdf();
        $student = $this->submitted(secondStage: true);
        $this->assertNotNull($student->social_security_number);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $kinds = $specialNeedsPage ? ['form', 'ze2', 'special_needs'] : ['form', 'ze2'];
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('signature.documents', count($kinds))
            ->where('signature.documents.0.label', 'Zuteilungsentscheid 1')
            ->where('signature.documents.0.includes_second_stage', false)
            ->has('signature.documents.0.recipients', 2)
            ->where('signature.documents.1.kind', 'ze2')
            ->where('signature.documents.1.label', 'Zuteilungsentscheid 2')
            ->where('signature.documents.1.problems', [])
            ->has('signature.documents.1.recipients', 4));

        $this->post($url.'/unterschrift')->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_starts_with($s, $specialNeedsPage
                ? 'Zuteilungsentscheid 1, Zuteilungsentscheid 2 und Beilage «Fördermassnahmen» zur Unterschrift gesendet.'
                : 'Zuteilungsentscheid 1 und Zuteilungsentscheid 2 zur Unterschrift gesendet.'));

        $this->assertSame($specialNeedsPage ? ['ze:1', 'ze:2', 'special_needs'] : ['ze:1', 'ze:2'], $spy->calls);
        $this->assertNotContains('form:ahv', $spy->calls);
        $first = SignatureRequest::query()->where('document_kind', 'form')->firstOrFail();
        $second = SignatureRequest::query()->where('document_kind', 'ze2')->firstOrFail();
        $this->assertFalse($first->includes_second_stage);
        $this->assertTrue($second->includes_second_stage);
        $this->assertSame('sent', $first->status);
        $this->assertSame('sent', $second->status);
        // ZE1: nur Klassenlehrperson und Eltern auf den ZE1-Linien
        $this->assertSame(['teacher' => 'ze1_teacher', 'guardian' => 'ze1_parents'], $first->signees()->pluck('signature_field', 'role')->all());
        // ZE2: jede Rolle auf ihrer eigenen ZE2-Linie (Auflage 337)
        $this->assertSame(
            ['teacher' => 'ze2_teacher', 'guardian' => 'ze2_parents', 'secondary_teacher' => 'ze2_secondary_teacher', 'school_head' => 'ze2_school_head'],
            $second->signees()->pluck('signature_field', 'role')->all(),
        );
        [$ze1, $ze2] = $this->fake->created;
        $this->assertSame(1, self::pageCount($ze1->pdf));
        $this->assertSame(1, self::pageCount($ze2->pdf));
        $this->assertCount(2, $ze1->signees);
        $this->assertCount(4, $ze2->signees);
        $this->assertSame([1, 1, 1, 1], array_map(fn (SigneeInput $s): int => $s->position->page, $ze2->signees));
        $this->assertStringStartsWith('Zuteilungsentscheid 1', $ze1->title);
        $this->assertStringStartsWith('Zuteilungsentscheid 2', $ze2->title);
        // die Werte der VSA-Formulare enthalten keine AHV-Nummer
        foreach ([1, 2] as $stage) {
            $values = app(FormPdf::class)->placementDecisionValues($student, $stage);
            $this->assertArrayNotHasKey('social_security_number', $values);
            $this->assertNotContains($student->social_security_number, $values);
        }

        // Checkliste «Unterschrift» erst, wenn beide Zuteilungsentscheide unterschrieben sind
        $checklist = fn (): bool => $this->get('/uebertritt/uebersicht')->viewData('page')['props']['students'][0]['checklist']['signature'];
        $this->assertFalse($checklist());
        $first->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        $this->assertFalse($checklist());
        $second->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        $this->assertTrue($checklist());

        // Verwaltung: Stand und Aktionen je Auftrag, auch für den ZE2
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.form.label', 'Zuteilungsentscheid 1')
            ->where('signatures.ze2.label', 'Zuteilungsentscheid 2')
            ->where('signatures.ze2.status', 'completed')
            ->has('signature_downloads.ze2'));
    }

    /** @return array<string, array{bool}> */
    public static function specialNeedsPages(): array
    {
        return ['mit Beilage «Fördermassnahmen»' => [true], 'ohne Beilage «Fördermassnahmen»' => [false]];
    }

    /** Ohne Nichteinigung kein ZE2-Auftrag; auch nicht über «erneut senden» der Verwaltung. */
    public function test_ohne_formular_ohne_nichteinigung_nur_ze1(): void
    {
        $this->configure(false, false);
        $student = $this->submitted();
        $this->assertSame(['form'], SignatureWorkflow::kinds($student));
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->assertSame(['form'], SignatureRequest::query()->pluck('document_kind')->all());

        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/b/erneut-senden')
            ->assertSessionHasErrors(['signature' => 'Zuteilungsentscheid 2: '.SignatureWorkflow::NOT_NEEDED]);
        $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'ze2')->count());
    }

    /** Mit Formular der Sekundarschule bleibt die Nichteinigung ein Dokument «form» mit ZE2. */
    public function test_mit_formular_nichteinigung_ein_dokument(): void
    {
        $this->configure(true, true);
        $student = $this->submitted(secondStage: true);
        $this->assertSame(['form', 'special_needs'], SignatureWorkflow::kinds($student));
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'ze2')->count());
        $form = SignatureRequest::query()->where('document_kind', 'form')->firstOrFail();
        $this->assertTrue($form->includes_second_stage);
        $this->assertSame(
            ['teacher' => 'teacher_ze1', 'guardian' => 'parents_conversation', 'secondary_teacher' => 'secondary_teacher_ze2', 'school_head' => 'school_head_ze2'],
            $form->signees()->pluck('signature_field', 'role')->all(),
        );
    }

    /** Datenbank: «ze2» nur mit includes_second_stage (CHECK, Migration 2026_12_10_020400). */
    public function test_ze2_nur_mit_zweiter_stufe(): void
    {
        $this->expectException(QueryException::class);
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => 'ze2', 'includes_second_stage' => false,
            'provider' => 'fake', 'initiated_by_type' => 'user',
        ])->save();
    }

    /** Auflage 337: Felder je Modell, jede Rolle nur ihr eigenes Feld, Sek-LP/SL nur auf dem ZE2, alle auf A4. */
    public function test_signaturfelder_je_modell(): void
    {
        // Formular der Sekundarschule wie bisher
        $this->assertSame('teacher_ze1', SignatureFields::field('form', 'teacher'));
        $this->assertSame('school_head_ze2', SignatureFields::field('form', 'school_head', true));
        // VSA-Zuteilungsentscheide: ZE1 (Dokument «form») und ZE2 (eigenes Dokument «ze2»)
        $this->assertSame(['ze1_teacher', 'ze1_parents'], array_keys(SignatureFields::available('form', false, false)));
        $this->assertSame(['ze1_teacher', 'ze1_parents'], array_keys(SignatureFields::available('form', true, false)));
        $this->assertSame(['ze2_teacher', 'ze2_school_head', 'ze2_secondary_teacher', 'ze2_parents'], array_keys(SignatureFields::available('ze2', true, false)));
        $roles = ['teacher', 'guardian', 'secondary_teacher', 'school_head'];
        $ze1 = array_map(fn (string $role): ?string => SignatureFields::field('form', $role, false, false), $roles);
        $this->assertSame(['ze1_teacher', 'ze1_parents', null, null], $ze1);
        $ze2 = array_map(fn (string $role): ?string => SignatureFields::field('ze2', $role, true, false), $roles);
        $this->assertSame(['ze2_teacher', 'ze2_parents', 'ze2_secondary_teacher', 'ze2_school_head'], $ze2);
        $this->assertSame($ze2, array_unique($ze2));
        // Rückseite unabhängig vom Modell
        $this->assertSame('teacher_special_needs', SignatureFields::field('special_needs', 'teacher', false, false));
        $this->assertNull(SignatureFields::field('special_needs', 'school_head', true, false));

        foreach (['form', 'ze2'] as $kind) {
            foreach (SignatureFields::available($kind, true, false) as $key => $field) {
                $this->assertSame(1, $field['page'], $key);
                $this->assertLessThanOrEqual(210, $field['x'] + $field['width'], $key);
                $this->assertLessThanOrEqual(297, $field['y'] + $field['height'], $key);
            }
        }
        // zwei Erziehungsberechtigte teilen sich das Feld der Eltern
        [$a, $b] = SignatureFields::positions('form', ['ze1_parents', 'ze1_parents'], false, false);
        $this->assertEqualsWithDelta($a->x + $a->width, $b->x, 0.001);
        $this->assertEqualsWithDelta(88.3 / 2, $a->width, 0.001);
    }

    /** Auflage 336: Titel und Meldungen ohne festen Schulnamen; Name der Schule aus den Einstellungen. */
    public function test_titel_mit_name_der_schule_aus_den_einstellungen(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Beispielstadt']);
        $this->configure(false, true);
        $student = $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();

        $titles = array_map(fn ($d): string => $d->title, $this->fake->created);
        $this->assertCount(2, $titles);
        foreach ($titles as $title) {
            $this->assertStringContainsString('Sekundarschule Beispielstadt', $title);
            $this->assertStringNotContainsString('Bülach', $title);
            $this->assertStringNotContainsString('Bärtschi', $title);
        }
        $this->assertStringStartsWith('Zuteilungsentscheid 1', $titles[0]);
        $this->assertStringNotContainsString('Bülach', SignatureWorkflow::NOT_ENTERING);
    }

    public function test_statistik_ohne_gymnasium_und_privatschule(): void
    {
        $this->withoutSchoolForm();
        $this->submitted(guardian: false)->form?->forceFill(['is_registered_gymnasium' => true])->save();
        $this->signIn('admin');

        $this->get('/verwaltung/statistik?einschulung='.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.round_totals', fn ($totals) => ! collect($totals)->pluck('key')->intersect(['gymnasium', 'private_school'])->isNotEmpty()
                && collect($totals)->pluck('key')->contains('completed')));

        $this->round->forceFill(['school_form' => true])->save();
        $this->get('/verwaltung/statistik?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.round_totals', fn ($totals) => collect($totals)->pluck('key')->contains('gymnasium')));
    }

    public function test_export_laeuft_ohne_formular_und_rueckseite(): void
    {
        $this->configure(false, false);
        $this->submitted(guardian: false);
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/einteilung.csv')->assertOk();
    }

    /** Ohne Formular, Nichteinigung: ZE1 und ZE2 gesendet, ZE2 (und ZE1) unterschrieben und abgelegt. */
    private function storedSecondDecision(): SignatureRequest
    {
        $this->configure(false, false);
        $student = $this->submitted(secondStage: true);
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        foreach (SignatureRequest::query()->get() as $request) {
            $this->fake->sign((string) $request->provider_document_id);
        }
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $second = SignatureRequest::query()->where('document_kind', 'ze2')->firstOrFail();
        $this->assertSame('stored', $second->status);
        $this->assertTrue(SignedDocument::query()->where('signature_request_id', $second->id)->exists());

        return $second;
    }

    /** Leseprotokoll eines PDF-Downloads (placement_decisions.read, Kontext pdf) für dieses Kind. */
    private function pdfReadLogged(): bool
    {
        foreach (DB::table('security_events')->where('action', 'placement_decisions.read')->pluck('details') as $details) {
            $data = json_decode((string) $details, true);
            if (is_array($data) && ($data['context'] ?? null) === 'pdf' && ($data['student_id'] ?? null) === $this->student->id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Auflage 342: signierter ZE2 nur mit placement_decisions.read_sensitive, mit Leseprotokoll und no-store; neutraler
     * 404 ohne abgelegtes Dokument; kein Zugriff auf Kinder anderer Klassen ohne Dokument oder anderer Mandanten (BOLA).
     */
    public function test_signierter_ze2_herunterladen_mit_recht_protokoll_und_bola(): void
    {
        $this->configure(false, false);
        $student = $this->submitted(secondStage: true);
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        $url = '/verwaltung/kinder/'.$student->id.'/unterschrift/signiert-b.pdf';

        // Auftrag läuft noch: neutraler 404, kein Leseprotokoll
        $this->signIn('admin');
        $this->get($url)->assertNotFound();
        $this->assertFalse($this->pdfReadLogged());

        $second = SignatureRequest::query()->where('document_kind', 'ze2')->firstOrFail();
        $this->fake->sign((string) $second->provider_document_id);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('stored', $second->refresh()->status);

        foreach (['reader', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($url)->assertForbidden();
        }
        $this->assertFalse($this->pdfReadLogged());

        $this->signIn('admin');
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(FakeSignatureService::signedPdf((string) $second->provider_document_id), $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('/uebertritt-zuteilungsentscheid-2-signiert-[0-9a-f-]{36}\.pdf/', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('rtschi', (string) $response->headers->get('Content-Disposition'));
        $this->assertTrue($this->pdfReadLogged());

        // Kind einer anderen Klasse ohne Dokument, unbekannte ID: neutraler 404
        $this->get('/verwaltung/kinder/'.$this->foreignStudent->id.'/unterschrift/signiert-b.pdf')->assertNotFound();
        $this->get('/verwaltung/kinder/01937a00-0000-7000-8000-00000000dead/unterschrift/signiert-b.pdf')->assertNotFound();

        // anderer Mandant: weder herunterladen noch zurückziehen oder erneut senden
        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);
        $this->signIn('admin');
        $this->get($url)->assertNotFound();
        $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/b/zurueckziehen')->assertNotFound();
        $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/b/erneut-senden')->assertNotFound();
        $this->assertSame('stored', $second->refresh()->status);
    }

    /** Auflage 342: ZE2-Auftrag über die Verwaltung zurückziehen und erneut senden, nur mit signature_requests.write. */
    public function test_ze2_zurueckziehen_und_erneut_senden(): void
    {
        $this->configure(false, false);
        $student = $this->submitted(secondStage: true);
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        $first = SignatureRequest::query()->where('document_kind', 'ze2')->firstOrFail();
        $base = '/verwaltung/kinder/'.$student->id.'/unterschrift/b';

        $this->signIn('reader');
        $this->post($base.'/zurueckziehen')->assertForbidden();
        $this->post($base.'/erneut-senden')->assertForbidden();
        $this->assertSame('sent', $first->refresh()->status);

        $this->signIn('editor');
        $this->post($base.'/zurueckziehen')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Zuteilungsentscheid 2: Unterschrift zurückgezogen.');
        $this->assertSame('withdrawn', $first->refresh()->status);
        $this->assertContains('withdraw:'.$first->provider_document_id, $this->fake->calls);
        // der ZE1 bleibt unberührt
        $this->assertSame('sent', SignatureRequest::query()->where('document_kind', 'form')->value('status'));

        $this->post($base.'/erneut-senden')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Zuteilungsentscheid 2: erneut zur Unterschrift gesendet.');
        $second = SignatureRequest::query()->where('document_kind', 'ze2')->whereIn('status', SignatureRequest::ACTIVE)->firstOrFail();
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('sent', $second->status);
        $this->assertTrue($second->includes_second_stage);
        $this->assertEqualsCanonicalizing(['ze2_teacher', 'ze2_parents', 'ze2_secondary_teacher', 'ze2_school_head'], $second->signees()->pluck('signature_field')->all());
        $this->assertSame($this->teacher->id, $second->signees()->where('role', 'teacher')->value('transition_teacher_id'));
    }

    /** Auflage 342, U31 (#67): recall löscht den abgelegten ZE2 sofort und stösst die Löschung beim Dienst an. */
    public function test_recall_loescht_abgelegten_ze2(): void
    {
        $second = $this->storedSecondDecision();
        // Löschen beim Dienst nach dem Abholen noch nicht bestätigt
        $second->forceFill(['remote_deleted_at' => null])->save();
        Queue::fake([DeleteRemoteDocument::class]);

        $counts = app(SignatureWorkflow::class)->recall(TransitionStudent::query()->findOrFail($this->student->id));

        $this->assertSame(2, $counts['documents']);
        $this->assertFalse(SignedDocument::query()->where('signature_request_id', $second->id)->exists());
        $this->assertSame('withdrawn', $second->refresh()->status);
        $this->assertNotNull($second->next_poll_at);
        Queue::assertPushed(DeleteRemoteDocument::class, fn (DeleteRemoteDocument $job): bool => $job->requestId === $second->id);
        $this->assertSame(0, SignatureRequest::query()->whereIn('status', SignatureRequest::ACTIVE)->count());
    }

    /** Auflage 342, D4 (#19): Wiederöffnen ersetzt den abgelegten ZE2, löscht das PDF und stösst die Löschung an. */
    public function test_wiederoeffnen_ersetzt_abgelegten_ze2(): void
    {
        $second = $this->storedSecondDecision();
        $second->forceFill(['remote_deleted_at' => null])->save();
        Queue::fake([DeleteRemoteDocument::class]);

        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();

        $this->assertSame('superseded', $second->refresh()->status);
        $this->assertNotNull($second->signed_sha256);
        $this->assertFalse(SignedDocument::query()->where('signature_request_id', $second->id)->exists());
        Queue::assertPushed(DeleteRemoteDocument::class, fn (DeleteRemoteDocument $job): bool => $job->requestId === $second->id);
        $this->assertTrue(DB::table('security_events')->where('action', 'signatures.superseded')->exists());
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id.'/unterschrift/signiert-b.pdf')->assertNotFound();
    }

    /** Abgelegter bzw. laufender ZE2 bleibt im Stand sichtbar, auch wenn er kein eigenes Dokument mehr wäre. */
    public function test_stand_zeigt_ze2_auftrag_auch_ohne_eigenes_dokument(): void
    {
        $second = $this->storedSecondDecision();
        // nachträglich Einigung im ZE1: kein eigener ZE2 mehr nötig
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->firstOrFail()->forceFill(['parent_consent' => 'agreed'])->save();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertSame(['form'], SignatureWorkflow::kinds($student));
        $summary = SignatureWorkflow::summary($student);
        $this->assertSame(['form', 'ze2'], array_keys($summary));
        $this->assertTrue($summary['ze2']['stored']);
        $this->assertSame('Zuteilungsentscheid 2', $summary['ze2']['label']);

        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.ze2.stored', true)
            ->where('signature_downloads.ze2', true));
        $this->get('/verwaltung/kinder/'.$student->id.'/unterschrift/signiert-b.pdf')->assertOk();

        // laufender Auftrag ebenso; beendeter (zurückgezogener) nicht mehr
        $second->forceFill(['status' => 'sent'])->save();
        $this->assertTrue(SignatureWorkflow::summary($student->refresh())['ze2']['withdrawable']);
        $second->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now()])->save();
        $this->assertSame(['form'], array_keys(SignatureWorkflow::summary($student->refresh())));
    }
}
