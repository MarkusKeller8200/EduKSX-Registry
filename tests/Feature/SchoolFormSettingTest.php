<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureFields;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Signature\SigneeInput;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Sek-Formular und Rückseite je Schule wählbar (KONZEPT-MANDANTEN § 5, Entscheid M6, #124 Teil 3): Einstellungen
 * «Formular der Sekundarschule verwenden» und «Rückseite Sonderpädagogische Massnahmen verwenden», Kopie je
 * Einschulung (transition_rounds.school_form, special_needs_page). Ohne Formular nur ZE1/ZE2: kein
 * Gymnasium/Privatschule, keine Bemerkungen, kein PDF des Formulars; Deepsign unterschreibt dann den ZE1 (bei
 * Nichteinigung mit ZE2, Entscheid A). Ohne Rückseite kein K4 (Entscheid B). Datenschutz-Auflagen 328, 329, 332,
 * 335–338, 341 (alle vier Kombinationen). Nur Fake-Treiber, erfundene Daten.
 */
final class SchoolFormSettingTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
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
            'Formular und Rückseite' => [true, true],
            'Formular ohne Rückseite' => [true, false],
            'ohne Formular, mit Rückseite' => [false, true],
            'weder Formular noch Rückseite' => [false, false],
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
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'social_security_number' => '',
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

            public function formBytes(TransitionStudent $student, bool $withSocialSecurityNumber, bool $withPersonal = true): string
            {
                $this->calls[] = 'form:'.($withSocialSecurityNumber ? 'ahv' : 'ohne-ahv');

                return parent::formBytes($student, $withSocialSecurityNumber, $withPersonal);
            }

            public function placementDecisionsBytes(TransitionStudent $student, bool $withSecondStage): string
            {
                $this->calls[] = 'ze:'.($withSecondStage ? '1+2' : '1');

                return parent::placementDecisionsBytes($student, $withSecondStage);
            }

            public function specialNeedsBytes(TransitionStudent $student): string
            {
                $this->calls[] = 'special_needs';

                return parent::specialNeedsBytes($student);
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
        // bestehende Einschulungen behalten Formular und Rückseite (Sek Bülach)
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
        $this->get($url.'/zuteilungsentscheid-1.pdf')->assertOk();
    }

    /** Auflage 328: ohne Formular weder Gymnasium noch Bemerkungen; Abschluss ohne Rückseite, wenn es keine gibt. */
    public function test_ohne_formular_und_rueckseite_speichern_und_abschliessen(): void
    {
        $this->configure(false, false);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        // Partial Reload liefert ebenfalls nichts
        $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'uebertritt/kind', 'X-Inertia-Partial-Data' => 'remarks,ze1'])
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
        $this->get('/uebertritt/vorlagen/formular-sek-buelach')->assertOk();
        app(Settings::class)->set(['school_form.enabled' => false]);
        $this->get('/uebertritt/vorlagen/formular-sek-buelach')->assertNotFound();
    }

    /** Auflagen 328, 338, 341: Verwaltung in allen vier Kombinationen. */
    #[DataProvider('combinations')]
    public function test_kombinationen_verwaltung(bool $schoolForm, bool $specialNeedsPage): void
    {
        $this->configure($schoolForm, $specialNeedsPage);
        $student = $this->submitted();
        $student->form?->forceFill(['is_registered_gymnasium' => true])->save();
        $this->signIn('admin');
        $base = '/verwaltung/kinder/'.$student->id;

        $this->get($base)->assertOk()->assertInertia(function (AssertableInertia $page) use ($schoolForm, $specialNeedsPage) {
            $page->where('school_form', $schoolForm)
                ->where('special_needs_page', $specialNeedsPage)
                ->where('gymnasium', $schoolForm ? true : null)
                ->where('private_school', $schoolForm ? false : null)
                ->where('signatures.form.label', $schoolForm ? 'Formular' : 'Zuteilungsentscheid')
                ->where('signature_downloads.special_needs', false);
            $specialNeedsPage ? $page->has('signatures.special_needs') : $page->missing('signatures.special_needs');
        });
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', $specialNeedsPage)
            ->has('students.0.signatures', $specialNeedsPage ? 2 : 1));

        $formPdf = $this->get($base.'/formular.pdf');
        $schoolForm ? $formPdf->assertOk() : $formPdf->assertNotFound();
        $this->get($base.'/zuteilungsentscheid-1.pdf')->assertOk();

        // Papierbestätigung der Rückseite nur mit Rückseite
        $paper = $this->post($base.'/unterschrift-bestaetigen', ['confirm' => true]);
        $specialNeedsPage ? $paper->assertSessionHasNoErrors() : $paper->assertNotFound();
        $this->assertSame($specialNeedsPage, $student->form?->refresh()->paper_signature_confirmed_at !== null);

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
            ->where('signature.documents.0.label', $schoolForm ? 'Formular' : 'Zuteilungsentscheid')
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
        $this->get('/uebertritt/klasse')->assertInertia(fn (AssertableInertia $page) => $page->has('checklist_items.signature'));

        // Rückseite lässt sich ohne Rückseite auch über die Verwaltung nicht senden (Auflage 338)
        if (! $specialNeedsPage) {
            $this->signIn('admin');
            $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/rueckseite/erneut-senden')->assertSessionHasErrors('signature');
            $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'special_needs')->count());
        }
    }

    /** Auflage 335: ohne Formular bei Nichteinigung ZE1 und ZE2 in einem PDF, nie mit AHV-Nummer. */
    public function test_ohne_formular_nichteinigung_ze1_und_ze2_ohne_ahv(): void
    {
        $this->configure(false, false);
        $spy = $this->spyPdf();
        $student = $this->submitted(secondStage: true);
        $this->assertNotNull($student->social_security_number);
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();

        $this->assertSame(['ze:1+2'], $spy->calls);
        $request = SignatureRequest::query()->where('document_kind', 'form')->firstOrFail();
        $this->assertTrue($request->includes_second_stage);
        $this->assertSame('sent', $request->status);
        $document = $this->fake->created[0];
        $this->assertSame(2, self::pageCount($document->pdf));
        // Auflage 337: Sek-LP und Schulleitung nur auf dem ZE2 (Seite 2), jede Rolle mit eigenem Feld
        $this->assertSame(
            ['teacher' => 'ze1_teacher', 'guardian' => 'ze1_parents', 'secondary_teacher' => 'ze2_secondary_teacher', 'school_head' => 'ze2_school_head'],
            $request->signees()->pluck('signature_field', 'role')->all(),
        );
        $this->assertSame([1, 1, 2, 2], array_map(fn (SigneeInput $s): int => $s->position->page, $document->signees));
        // die Werte der VSA-Formulare enthalten keine AHV-Nummer
        foreach ([1, 2] as $stage) {
            $values = app(FormPdf::class)->placementDecisionValues($student, $stage);
            $this->assertArrayNotHasKey('social_security_number', $values);
            $this->assertNotContains($student->social_security_number, $values);
        }
    }

    /** Auflage 337: Felder je Modell, jede Rolle nur ihr eigenes Feld, Sek-LP/SL nur auf dem ZE2, alle auf A4. */
    public function test_signaturfelder_je_modell(): void
    {
        // Formular der Sekundarschule wie bisher
        $this->assertSame('teacher_ze1', SignatureFields::field('form', 'teacher'));
        $this->assertSame('school_head_ze2', SignatureFields::field('form', 'school_head', true));
        // VSA-Zuteilungsentscheide
        $this->assertSame(['ze1_teacher', 'ze1_parents'], array_keys(SignatureFields::available('form', false, false)));
        $this->assertSame(['ze1_teacher', 'ze1_parents', 'ze2_teacher', 'ze2_school_head', 'ze2_secondary_teacher', 'ze2_parents'], array_keys(SignatureFields::available('form', true, false)));
        $this->assertSame('ze1_teacher', SignatureFields::field('form', 'teacher', false, false));
        $this->assertSame('ze1_parents', SignatureFields::field('form', 'guardian', false, false));
        $this->assertNull(SignatureFields::field('form', 'secondary_teacher', false, false));
        $this->assertNull(SignatureFields::field('form', 'school_head', false, false));
        $roles = ['teacher', 'guardian', 'secondary_teacher', 'school_head'];
        $chosen = array_map(fn (string $role): ?string => SignatureFields::field('form', $role, true, false), $roles);
        $this->assertSame(['ze1_teacher', 'ze1_parents', 'ze2_secondary_teacher', 'ze2_school_head'], $chosen);
        $this->assertSame($chosen, array_unique($chosen));
        // Rückseite unabhängig vom Modell
        $this->assertSame('teacher_special_needs', SignatureFields::field('special_needs', 'teacher', false, false));
        $this->assertNull(SignatureFields::field('special_needs', 'school_head', true, false));

        foreach (SignatureFields::available('form', true, false) as $key => $field) {
            $this->assertSame(str_starts_with($key, 'ze2_') ? 2 : 1, $field['page'], $key);
            $this->assertLessThanOrEqual(210, $field['x'] + $field['width'], $key);
            $this->assertLessThanOrEqual(297, $field['y'] + $field['height'], $key);
        }
        // zwei Erziehungsberechtigte teilen sich das Feld der Eltern
        [$a, $b] = SignatureFields::positions('form', ['ze1_parents', 'ze1_parents'], false, false);
        $this->assertEqualsWithDelta($a->x + $a->width, $b->x, 0.001);
        $this->assertEqualsWithDelta(88.3 / 2, $a->width, 0.001);
    }

    /** Auflage 336: Titel und Meldungen ohne festen Namen «Sek Bülach»; Name der Schule aus den Einstellungen. */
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
        $this->assertStringStartsWith('Zuteilungsentscheid', $titles[0]);
        $this->assertStringNotContainsString('Bülach', SignatureWorkflow::NOT_ENTERING);
    }

    public function test_statistik_ohne_gymnasium_und_privatschule(): void
    {
        $this->withoutSchoolForm();
        $this->submitted(guardian: false)->form?->forceFill(['is_registered_gymnasium' => true])->save();
        $this->signIn('admin');

        $this->get('/admin/statistik?einschulung='.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.round_totals', fn ($totals) => ! collect($totals)->pluck('key')->intersect(['gymnasium', 'private_school'])->isNotEmpty()
                && collect($totals)->pluck('key')->contains('completed')));

        $this->round->forceFill(['school_form' => true])->save();
        $this->get('/admin/statistik?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.round_totals', fn ($totals) => collect($totals)->pluck('key')->contains('gymnasium')));
    }

    public function test_export_laeuft_ohne_formular_und_rueckseite(): void
    {
        $this->configure(false, false);
        $this->submitted(guardian: false);
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/einteilung.csv')->assertOk();
    }
}
