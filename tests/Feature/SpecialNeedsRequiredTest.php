<?php

namespace Tests\Feature;

use App\Http\Middleware\RealDataLock;
use App\Models\DocumentCode;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\FakeSignatureService;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\SchoolModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Zusatzformular «Sonderpädagogische Massnahmen» nur wenn erforderlich (Z7, #202, Entscheid U47; Auflagen 631–636).
 * Der Schalter je Kind (transition_forms.special_needs_required) steuert Pflicht, PDF, Dokumentcode und Unterschriften der
 * Rückseite; schon «erforderlich» ist K4 (nur KLP der eigenen Klasse und Recht für die Rückseite). Erfundene Daten.
 */
final class SpecialNeedsRequiredTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MIGRATION = 'database/migrations/2026_12_13_070100_add_special_needs_required_to_transition_forms.php';

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        $this->fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->fake);
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_replace_recursive([
            'lock_version' => $this->version(),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de',
                'street_address' => 'Musterweg 1', 'postal_code' => '8000', 'locality' => 'Beispielstadt', 'phone' => '',
                'reviewed' => true,
            ],
            'guardians' => [
                '1' => ['relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example', 'mobile_phone' => ''],
                '2' => ['relationship_type' => 'father', 'last_name' => 'Elternteil', 'first_name' => 'Emil', 'email' => 'emil.elternteil@eltern.example', 'mobile_phone' => ''],
            ],
            'ze1' => [
                'division' => 'B', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
                'decided_place' => 'Beispielstadt', 'decided_on' => now()->toDateString(),
                'conversation_held_on' => now()->toDateString(), 'conversation_place' => 'Schulhaus',
                'guardians_present' => [1, 2], 'conversation_remark' => '', 'parent_consent' => 'agreed',
                'parents_declared_place' => 'Beispielstadt', 'parents_declared_on' => now()->toDateString(),
            ],
            'ze2' => [],
            'remarks' => ['remarks' => '', 'remarks_signed_place' => '', 'remarks_signed_on' => ''],
        ], $extra);
    }

    private function version(): int
    {
        return TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id));
    }

    private function url(string $suffix = ''): string
    {
        return '/uebertritt/kinder/'.$this->student->id.$suffix;
    }

    private function fresh(): TransitionStudent
    {
        return TransitionStudent::query()->with(['form', 'round', 'guardians', 'placementDecisions'])->findOrFail($this->student->id);
    }

    private function completeSpecialNeeds(): void
    {
        $this->put($this->url('/rueckseite'), ['lock_version' => $this->version(),
            'measures' => [['measure_type' => 'speech_therapy', 'detail' => '', 'started_in' => '2024', 'provider_name' => 'Erfunden', 'recommendation' => 'continue']],
            'disadvantage_compensation' => true, 'disadvantage_compensation_note' => 'Erfundener Nachteilsausgleich',
            'special_attention' => false, 'special_attention_note' => '', 'records_access_status' => 'signed', 'complete' => true,
        ])->assertSessionHasNoErrors();
    }

    public function test_schalter_aus_abschluss_ohne_rueckseite_ohne_pdf_code_und_unterschrift(): void
    {
        $this->signInTeacher();
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', true)
            ->where('special_needs_required', false)
            ->missing('missing.special_needs'));
        $this->put($this->url(), $this->payload())->assertSessionHasNoErrors();
        $this->assertFalse(TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->special_needs_required);

        // Rückseite gibt es nicht: Seite, Speichern und PDF 404 ohne Hinweis
        $this->get($this->url('/rueckseite'))->assertNotFound();
        $this->put($this->url('/rueckseite'), ['lock_version' => $this->version(), 'complete' => true])->assertNotFound();
        $this->get($this->url('/rueckseite.pdf'))->assertNotFound();

        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertRedirect($this->url());
        $student = $this->fresh();
        $this->assertNotNull($student->form?->submitted_at);
        $this->assertNotContains(SignatureRequest::KIND_SPECIAL_NEEDS, SignatureWorkflow::kinds($student));
        $this->assertArrayNotHasKey(DocumentCodes::SPECIAL_NEEDS, OnsiteSignatures::documents($student));

        // Deepsign nur das Formular, keine Rückseite
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $this->assertSame(['form'], SignatureRequest::query()->pluck('document_kind')->all());
        // Unterschrift vor Ort für die Rückseite: gibt es nicht
        $this->post($this->url('/unterschrift-vor-ort'), ['document' => 'rueckseite', 'role' => 'teacher', 'method' => 'typed', 'typed_name' => 'Klara Lehrperson'])
            ->assertNotFound();
        $this->assertSame(0, DB::table('onsite_signatures')->where('document', 'rueckseite')->count());
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.documents', fn ($documents): bool => collect($documents)->pluck('document')->doesntContain('rueckseite'))
            ->where('signature.documents', fn ($documents): bool => collect($documents)->pluck('kind')->doesntContain('special_needs')));
        // kein Dokumentcode der Rückseite, auch nicht beim Druck der anderen Dokumente
        $this->get($this->url('/formular.pdf'))->assertOk();
        $this->assertSame(0, DocumentCode::query()->where('document', DocumentCodes::SPECIAL_NEEDS)->count());

        // Verwaltung: keine Papierbestätigung, kein PDF der Rückseite (auch mit dem Recht dafür)
        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', false)
            ->missing('student.special_needs')
            ->missing('signatures.special_needs'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertNotFound();
    }

    public function test_schalter_an_wie_bisher(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_required', true)
            ->has('missing.special_needs'));
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertSessionHasErrors('special_needs');
        $this->completeSpecialNeeds();
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertRedirect($this->url());

        $student = $this->fresh();
        $this->assertContains(SignatureRequest::KIND_SPECIAL_NEEDS, SignatureWorkflow::kinds($student));
        $this->assertArrayHasKey(DocumentCodes::SPECIAL_NEEDS, OnsiteSignatures::documents($student));
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['form', 'special_needs'], SignatureRequest::query()->pluck('document_kind')->all());
    }

    /** #1044, Auflage 2720: Mit echten Daten genügt der Code per E-Mail nicht; die Beilage fehlt im Zugang ohne Konto ganz. */
    public function test_mit_echten_daten_fehlt_die_beilage_im_zugang_ohne_konto(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $before = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->getAttributes();

        // auch ein unbekannter Name gilt als Umgebung mit echten Daten
        foreach (['production', 'unbekannt'] as $environment) {
            $this->app['env'] = $environment;
            try {
                $this->get($this->url('/rueckseite'))->assertNotFound();
                $this->get($this->url('/rueckseite.pdf'))->assertNotFound();
                $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('special_needs_page', false)
                    ->where('special_needs_required', false)
                    ->where('special_needs_has_data', false)
                    ->where('student.special_needs_completed', false)
                    ->where('progress.sonderpaedagogik', false)
                    ->where('protected_elsewhere', 'special_needs')
                    // ohne Bestätigung der Schule führt die Registry das Feld nicht (#1081)
                    ->where('social_security_number', null)
                    ->missing('missing.special_needs')
                    ->where('onsite.documents', fn ($documents): bool => collect($documents)->pluck('document')->doesntContain('rueckseite'))
                    ->where('signature.documents', fn ($documents): bool => collect($documents)->pluck('kind')->doesntContain('special_needs')));
            } finally {
                $this->app['env'] = 'testing';
            }
        }
        $after = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->getAttributes();
        $this->assertSame($before, $after);
        $this->assertSame(1, TransitionMeasure::query()->count());
    }

    /** #1044: Ein leerer Wert schaltet nichts aus und fragt nicht nach vorhandenen Angaben; eine offene Beilage verrät sich nicht. */
    public function test_gesperrte_beilage_laesst_sich_weder_abfragen_noch_ausschalten(): void
    {
        // nur die Regel der Beilage prüfen, nicht die Sperre vor echten Daten (#1070)
        $this->withoutMiddleware([RealDataLock::class, PreventRequestForgery::class]);
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $required = fn (): bool => TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->special_needs_required;
        $production = function (callable $step): void {
            $this->app['env'] = 'production';
            try {
                $step();
            } finally {
                $this->app['env'] = 'testing';
            }
        };
        $send = function (mixed $value): void {
            $this->put($this->url(), $this->payload(['special_needs_required' => $value]))->assertSessionHasNoErrors();
        };
        foreach ([null, ''] as $empty) {
            $production(fn () => $send($empty));
            $this->assertTrue($required());
        }
        $production(fn () => $this->put($this->url(), $this->payload(['special_needs_required' => false]))->assertSessionHasErrors('special_needs_required'));
        $this->completeSpecialNeeds();
        $production(fn () => $send(null));
        $this->assertTrue($required());
        $this->assertSame(1, TransitionMeasure::query()->count());

        // offen und gesperrt: abschliessen wie bei jedem anderen Kind
        TransitionForm::query()->where('transition_student_id', $this->student->id)->toBase()->update(['special_needs_completed_at' => null]);
        $production(function (): void {
            $this->assertSame([], $this->get($this->url())->assertOk()->inertiaProps('missing'));
            $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertSessionHasNoErrors();
        });
        $this->assertNotNull($this->fresh()->form?->submitted_at);

        // eine offene Beilage geht auch durch die Verwaltung nie an Deepsign
        $this->giveHandoverConsent($this->student);
        $this->signIn('special_needs');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/rueckseite/erneut-senden')->assertSessionHasErrors();
        $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'special_needs')->count());
    }

    /** #1044, Auflage 2710: Speichern, Code, Unterschrift vor Ort und digital sind für die Beilage mit echten Daten gesperrt. */
    public function test_schreibende_wege_der_beilage_sind_mit_echten_daten_gesperrt(): void
    {
        $this->withoutMiddleware([RealDataLock::class, PreventRequestForgery::class]);
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertSessionHasNoErrors();
        $this->app['env'] = 'production';
        try {
            $this->put($this->url('/rueckseite'), ['lock_version' => $this->version(), 'measures' => []])->assertNotFound();
            $this->post($this->url('/unterschrift-vor-ort'), ['document' => 'rueckseite', 'role' => 'teacher',
                'method' => 'typed', 'typed_name' => 'Erfunden Muster'])->assertNotFound();
            $this->get($this->url('/unterschrift-vor-ort/code?document=rueckseite'))->assertNotFound();
            $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(['form'], SignatureRequest::query()->pluck('document_kind')->all());
        $this->assertSame(1, TransitionMeasure::query()->count());
    }

    /** #1044, Auflage 2709: Übersicht, Checkliste und Zahlen der Klasse verraten nie, dass einem Kind die Beilage fehlt. */
    public function test_uebersicht_der_klasse_nennt_die_beilage_nie(): void
    {
        $this->signInTeacher();
        $form = fn (): mixed => collect($this->get('/uebertritt/uebersicht')->assertOk()->inertiaProps('students'))->firstWhere('id', $this->student->id)['checklist'];
        $this->put($this->url(), $this->payload())->assertSessionHasNoErrors();
        $without = $form();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->assertSame($without, $form());
        $this->assertTrue($without['form']);
    }

    /** Auflage 632: «erforderlich» nur für die KLP der eigenen Klasse und mit dem Recht für die Rückseite. */
    public function test_erforderlich_nur_fuer_klp_und_recht_rueckseite(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertRedirect();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        // KLP einer anderen Klasse: 404
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();

        foreach (['reader', 'editor', 'admin', 'secretariat'] as $role) {
            $this->signIn($role);
            foreach (['/verwaltung/kinder/'.$this->student->id, '/verwaltung/klassen/'.$this->class->id] as $page) {
                $response = $this->get($page)->assertOk();
                $props = json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
                $this->assertIsString($props);
                $this->assertStringNotContainsString('special_needs_required', $props, $role);
                $this->assertStringNotContainsString('Beilage «Fördermassnahmen»', $props, $role.' '.$page);
            }
            $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('special_needs_page', false)
                ->where('special_needs_completed', false)
                ->where('paper_confirmed', false)
                ->missing('signatures.special_needs'));
            $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('special_needs_page', false)
                ->has('students.0.signatures', 1));
        }
        // ohne Recht keine Steuerung der Rückseite auf der Seite des Kindes (404 ohne Hinweis)
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/rueckseite/zurueckziehen')->assertNotFound();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift-bestaetigen', ['confirm' => true])->assertNotFound();

        // mit dem Recht für die Rückseite und der Einwilligung der Eltern sichtbar
        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('special_needs_page', false)->missing('signatures.special_needs'));
        $this->giveHandoverConsent($this->student);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_page', true)
            ->has('signatures.special_needs'));

        // Hinweis-Kästchen auf dem Formular hängt nicht vom Schalter ab (Auflage 210)
        $other = TransitionStudent::query()->where('given_name', 'Léa')->firstOrFail();
        TransitionForm::factory()->create(['transition_student_id' => $other->id])->forceFill(['submitted_at' => now()])->save();
        $pdf = app(FormPdf::class);
        $this->assertSame(
            $pdf->formValues($other->refresh())['special_needs_hint'],
            $pdf->formValues($this->fresh())['special_needs_hint'],
        );
    }

    public function test_ausschalten_loescht_angaben_nur_nach_rueckfrage_und_historie_ohne_wert(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('special_needs_has_data', true));
        // Code der Rückseite entsteht beim Druck
        $this->get($this->url('/rueckseite.pdf'))->assertOk();
        $this->assertSame(1, DocumentCode::query()->where('document', DocumentCodes::SPECIAL_NEEDS)->count());

        // ohne Bestätigung: nichts gelöscht
        $this->put($this->url(), $this->payload(['special_needs_required' => false]))->assertSessionHasErrors('special_needs_required');
        $this->assertTrue(TransitionForm::query()->firstOrFail()->special_needs_required);
        $this->assertSame(1, TransitionMeasure::query()->count());

        $this->put($this->url(), $this->payload(['special_needs_required' => false, 'special_needs_discard' => true]))->assertSessionHasNoErrors();
        $form = TransitionForm::query()->firstOrFail();
        $this->assertFalse($form->special_needs_required);
        foreach ([...TransitionForm::SPECIAL_NEEDS_COLUMNS, 'paper_signature_confirmed_at'] as $column) {
            $this->assertNull($form->getAttributes()[$column], $column);
        }
        $this->assertSame(0, TransitionMeasure::query()->count());
        $this->assertSame(0, DocumentCode::query()->where('document', DocumentCodes::SPECIAL_NEEDS)->count());
        // Protokoll nur mit IDs und Zahlen
        $event = DB::table('security_events')->where('action', 'special_needs.discarded')->first();
        $this->assertNotNull($event);
        $details = (array) json_decode((string) $event->details, true);
        $this->assertSame(['student_id', 'round_id', 'measures', 'document_codes', 'onsite_signatures', 'paper_scans', 'signed_originals'], array_keys($details));
        // Historie: Schalter nur als «geändert», ohne Wert
        $history = DB::table('data_changes')->where('subject_type', 'transition_forms')->pluck('changes')->implode("\n");
        $this->assertStringContainsString('special_needs_required', $history);
        $this->assertStringNotContainsString('Erfundener Nachteilsausgleich', $history);
        $this->assertDoesNotMatchRegularExpression('/"special_needs_required"\s*:\s*\{[^}]*(true|false)/', $history);
        foreach (DB::table('data_changes')->where('subject_type', 'transition_forms')->pluck('changes') as $changes) {
            $decoded = (array) json_decode((string) $changes, true);
            if (array_key_exists('special_needs_required', $decoded)) {
                $this->assertNotContains($decoded['special_needs_required'], [true, false, 1, 0, '1', '0'], 'Wert in der Historie');
            }
        }

        // danach gibt es die Rückseite nicht mehr; wieder einschalten ohne Rückfrage
        $this->get($this->url('/rueckseite'))->assertNotFound();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('special_needs_required', true)->where('special_needs_has_data', false));
    }

    public function test_schalter_nur_mit_rueckseite_in_der_einschulung(): void
    {
        $this->round->forceFill(['special_needs_page' => false])->save();
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasErrors('special_needs_required');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('special_needs_required', false));
        TransitionForm::query()->firstOrCreate(['transition_student_id' => $this->student->id])->forceFill(['special_needs_required' => true])->save();
        $this->assertFalse(SchoolModel::specialNeedsRequiredFor($this->fresh()));
    }

    /** Auflage 633: Das Zusatzformular geht nie per Mail (Absicherung für den späteren Versand an die Eltern, Z6). */
    public function test_rueckseite_nie_per_mail(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertRedirect();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();

        // keine versendete Mail hat einen Anhang
        $mailer = Mail::getFacadeRoot();
        $sent = (fn (): array => $this->mailables)->call($mailer);
        $this->assertNotEmpty($sent);
        foreach ($sent as $mailable) {
            /** @var Mailable $mailable */
            $this->assertSame([], $mailable->attachments, $mailable::class);
            $this->assertSame([], $mailable->rawAttachments, $mailable::class);
            $this->assertSame([], $mailable->diskAttachments, $mailable::class);
        }
        // und keine Mail-Klasse greift auf das PDF der Rückseite zu
        foreach (glob(app_path('Mail/*.php')) ?: [] as $file) {
            $code = (string) file_get_contents($file);
            $this->assertStringNotContainsString('specialNeeds', $code, $file);
            $this->assertStringNotContainsString('FormPdf', $code, $file);
            $this->assertDoesNotMatchRegularExpression('/->attach(Data|FromStorage)?\(/', $code, $file);
            // einzige Anhänge: das verschlüsselte PDF des Zuteilungsentscheids an die Eltern (#205, Auflage 629), die
            // Kalenderdatei der Terminbestätigung und der Buchung (#292, #723, Auflagen 1130, 2154, ohne Angaben zum Kind) und die Vereinbarung mit der
            // Primarschulgemeinde (#585, Auflage 1620, ohne Angaben zu Kindern)
            if (str_contains($code, 'function attachments(') || str_contains($code, 'Attachment::')) {
                $this->assertContains(basename($file), ['AgreementMail.php', 'DecisionPdfParentsMail.php', 'ParentAppointmentMail.php', 'ParentBookingMail.php']);
            }
        }
    }

    public function test_migration_bestand_mit_rueckseite_wird_erforderlich_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('transition_forms', 'special_needs_required'));

        $students = TransitionStudent::query()->where('transition_class_id', $this->class->id)->orderBy('given_name')->get();
        [$lea, $zoe] = [$students[0], $students[1]];
        // Zoë: Rückseite ausgefüllt; Léa: kein Eintrag zur Rückseite; fremdes Kind: nur Massnahme (Entwurf)
        DB::table('transition_forms')->insert([
            ['id' => (string) str()->uuid7(), 'organization_id' => $zoe->organization_id, 'transition_student_id' => $zoe->id, 'is_registered_gymnasium' => false, 'is_registered_private_school' => false, 'special_needs_completed_at' => now(), 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => (string) str()->uuid7(), 'organization_id' => $lea->organization_id, 'transition_student_id' => $lea->id, 'is_registered_gymnasium' => false, 'is_registered_private_school' => false, 'special_needs_completed_at' => null, 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => (string) str()->uuid7(), 'organization_id' => $this->foreignStudent->organization_id, 'transition_student_id' => $this->foreignStudent->id, 'is_registered_gymnasium' => false, 'is_registered_private_school' => false, 'special_needs_completed_at' => null, 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        TransitionMeasure::factory()->create(['transition_student_id' => $this->foreignStudent->id]);
        // Dokumentcodes der Rückseite (Prüfung #202, S2): bleiben nur bei «erforderlich»; Codes anderer Dokumente bleiben
        $code = fn (TransitionStudent $s, string $document): array => ['id' => (string) str()->uuid7(), 'organization_id' => $s->organization_id,
            'transition_student_id' => $s->id, 'document' => $document, 'state_hash' => hash('sha256', $s->id.$document),
            'code' => 'erfunden', 'code_hash' => hash('sha256', 'code'.$s->id.$document), 'created_at' => now(), 'updated_at' => now()];
        DB::table('document_codes')->insert([$code($zoe, 'rueckseite'), $code($lea, 'rueckseite'), $code($lea, 'formular')]);

        $migration->up();
        $this->assertEqualsCanonicalizing([$zoe->id.' rueckseite', $lea->id.' formular'],
            DB::table('document_codes')->get()->map(fn ($r): string => $r->transition_student_id.' '.$r->document)->all());
        $required = DB::table('transition_forms')->pluck('special_needs_required', 'transition_student_id')->map(fn ($v): bool => (bool) $v);
        $this->assertTrue($required[$zoe->id]);
        $this->assertFalse($required[$lea->id]);
        $this->assertTrue($required[$this->foreignStudent->id]);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('transition_forms', 'special_needs_required'));
        $this->assertNotNull(DB::table('transition_forms')->where('transition_student_id', $zoe->id)->value('special_needs_completed_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('transition_forms', 'special_needs_required'));
    }

    /** Auflage 650: Steuerung der Rückseite mit eigenem Recht (Schulleitung, SHP), andere Dokumente unverändert. */
    public function test_steuerung_der_rueckseite_mit_eigenem_recht(): void
    {
        foreach (['school_head' => true, 'special_needs' => true, 'reader' => false, 'editor' => false, 'admin' => false, 'secretariat' => false] as $role => $allowed) {
            $this->assertSame($allowed, User::factory()->role($role)->create()->can('signature_requests.write_special_needs'), $role);
        }
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['special_needs_required' => true]))->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->post($this->url('/abschliessen'), ['lock_version' => $this->version()])->assertRedirect();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $base = '/verwaltung/kinder/'.$this->student->id;
        $special = fn (): SignatureRequest => SignatureRequest::query()->where('document_kind', 'special_needs')->latest('created_at')->latest('id')->firstOrFail();

        // editor: Formular wie bisher, Rückseite 404 ohne Hinweis und keine Knöpfe
        $this->signIn('editor');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature_control.form', true)->where('signature_control.special_needs', false));
        $this->post($base.'/unterschrift/rueckseite/zurueckziehen')->assertNotFound();
        $this->post($base.'/unterschrift/rueckseite/erneut-senden')->assertNotFound();

        // ohne Einwilligung auch mit dem Recht: 404 ohne Hinweis (#1081)
        $this->signIn('special_needs');
        $this->post($base.'/unterschrift/rueckseite/zurueckziehen')->assertNotFound();
        $this->post($base.'/unterschrift/rueckseite/erneut-senden')->assertNotFound();
        $this->giveHandoverConsent($this->student);
        foreach (['special_needs', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('signature_control.form', false)->where('signature_control.special_needs', true));
            // Formular weiterhin nur mit signature_requests.write
            $this->post($base.'/unterschrift/formular/zurueckziehen')->assertForbidden();
            $this->post($base.'/unterschrift/formular/erneut-senden')->assertForbidden();
            $this->assertSame('sent', SignatureRequest::query()->where('document_kind', 'form')->firstOrFail()->status);

            $this->post($base.'/unterschrift/rueckseite/zurueckziehen')->assertSessionHasNoErrors();
            $this->assertSame('withdrawn', $special()->status);
            $this->post($base.'/unterschrift/rueckseite/erneut-senden')->assertSessionHasNoErrors();
            $this->assertSame('sent', $special()->status);
        }

        // Papier der Rückseite auf der Seite des Kindes
        $this->signIn('special_needs');
        $this->post($base.'/unterschrift-bestaetigen', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(TransitionForm::query()->firstOrFail()->paper_signature_confirmed_at);
        $this->assertSame('withdrawn', $special()->status);

        // Sicherheitsprotokoll nur mit IDs und festen Codes
        foreach (['signatures.withdrawn', 'signatures.paper_confirmed'] as $action) {
            $events = DB::table('security_events')->where('action', $action)->pluck('details');
            $this->assertNotEmpty($events, $action);
            foreach ($events as $details) {
                $decoded = (array) json_decode((string) $details, true);
                $this->assertSame([], array_diff(array_keys($decoded), ['request_id', 'student_id', 'round_id', 'kind', 'reason', 'via']), $action);
                $this->assertStringNotContainsString('Erfunden', (string) $details);
            }
        }
    }

    /** Prüfung #202 (S1): «Rückseite auf Papier» zählt in der Checkliste der KLP nicht als Unterschrift (Auflage 248). */
    public function test_checkliste_papier_rueckseite_ist_keine_unterschrift(): void
    {
        TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $this->student->id, 'submitted_at' => now(), 'paper_signature_confirmed_at' => now()]);
        $student = TransitionStudent::query()->with(['form', 'placementDecisions', 'signatureRequests', 'round'])->findOrFail($this->student->id);
        $this->assertFalse(TeacherChecklist::of($student, app(TransitionFormService::class))['signature']);
    }

    /** Prüfung #202 (S1): «nicht eintretend» – offene Zahlen ohne Recht für die Rückseite ohne die Rückseite. */
    public function test_offene_zahlen_nicht_eintretend_ohne_rueckseite_ohne_recht(): void
    {
        TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $this->student->id]);
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => 'special_needs', 'status' => 'withdrawn',
            'provider' => 'fake', 'provider_document_id' => 'erfunden-1', 'initiated_by_type' => 'user', 'sent_at' => now(), 'withdrawn_at' => now(),
        ])->save();
        $base = '/verwaltung/kinder/'.$this->student->id;
        $this->signIn('admin');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->where('not_entering.deepsign_open', 0)->where('not_entering.escola_open', 0));
        $this->signIn('school_head');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->where('not_entering.deepsign_open', 1));
    }

    /** «nicht eintretend» setzt den Schalter zurück (K4 löschen). */
    public function test_nicht_eintretend_setzt_schalter_zurueck(): void
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1]);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/nicht-eintretend', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertFalse(TransitionForm::query()->firstOrFail()->special_needs_required);
    }
}
