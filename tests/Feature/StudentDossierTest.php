<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\FormPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Dossier der Lernenden (#999, U168): «Kontaktangaben geschützt» gilt auch hier. Adresse, Telefon und E-Mail sehen dann nur
 * Schulverwaltung und Administration, auf der Seite wie auf den Blättern (Auflagen 2520, 2521). Nur erfundene Daten.
 */
final class StudentDossierTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const PDF = "%PDF-1.7\nerfundenes Blatt\n%%EOF";

    /** Nichts davon darf bei Schutz in der Antwort stehen. */
    private const CONTACTS = ['Musterweg 77', '079 000 11 22', '044 000 33 44', 'erika.elternteil@eltern.example'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassWithStudents();
        $this->useLegacyForms();
        $this->student->update([
            'street_address' => 'Musterweg 77', 'postal_code' => '8888', 'locality' => 'Musterhausen', 'phone' => '044 000 33 44',
        ]);
        TransitionGuardian::factory()->create([
            'transition_student_id' => $this->student->id, 'position' => 1, 'last_name' => 'Elternteil', 'first_name' => 'Erika',
            'email' => 'erika.elternteil@eltern.example', 'mobile_phone' => '079 000 11 22',
        ]);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'special_needs_completed_at' => now()])
            ->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'parent_consent' => 'agreed',
        ]);
    }

    private function url(string $suffix = ''): string
    {
        return '/verwaltung/kinder/'.$this->student->id.$suffix;
    }

    private function protect(): void
    {
        TransitionStudent::query()->whereKey($this->student->id)->update(['contact_protected_at' => now()]);
    }

    private function original(): SignedOriginal
    {
        $original = new SignedOriginal([
            'transition_student_id' => $this->student->id, 'document' => 'formular', 'source' => 'onsite', 'version' => 1,
            'signed_at' => now(), 'delete_after' => now()->addYear(),
        ]);
        $original->setPdf(self::PDF);
        $original->save();

        return $original;
    }

    private function scan(): void
    {
        $scan = new PaperScan([
            'transition_student_id' => $this->student->id, 'document' => 'formular', 'pages' => 1, 'keep_replaced' => true,
            'delete_after' => now()->addMonth(),
        ]);
        $scan->setPdf(self::PDF);
        $scan->save();
    }

    /** @param  TestResponse<Response>  $response */
    private static function props(TestResponse $response): string
    {
        return json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_geschuetzte_kontaktangaben_fehlen_in_der_ganzen_antwort(): void
    {
        $this->protect();
        foreach (['school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $response = $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student.personal.contacts_hidden', true)
                ->where('student.personal.street_address', null)
                ->where('student.personal.postal_code', null)
                ->where('student.personal.locality', null)
                ->where('student.personal.phone', null)
                // der Name bleibt: die Schulleitung muss wissen, wer berechtigt ist
                ->where('student.personal.guardians.0.last_name', 'Elternteil')
                ->where('student.personal.guardians.0.email', null)
                ->where('student.personal.guardians.0.mobile_phone', null));
            foreach (self::CONTACTS as $value) {
                $this->assertStringNotContainsString($value, self::props($response), $role);
            }
        }
    }

    public function test_verwaltung_und_administration_sehen_sie_weiterhin(): void
    {
        $this->protect();
        foreach (['admin', 'secretariat', 'editor'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student.personal.contacts_hidden', false)
                ->where('student.personal.street_address', 'Musterweg 77')
                ->where('student.personal.guardians.0.email', 'erika.elternteil@eltern.example'));
        }
    }

    public function test_ohne_schutz_bleibt_alles_wie_bisher(): void
    {
        $this->signIn('school_head');
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.personal.contacts_hidden', false)
            ->where('student.personal.street_address', 'Musterweg 77')
            ->where('signature_downloads.form', true)
            ->where('school_year', $this->round->schoolYearLabel()));
    }

    public function test_gespeicherte_blaetter_oeffnet_die_schulleitung_bei_schutz_nicht(): void
    {
        $original = $this->original();
        $this->scan();
        $paths = ['/unterschriebene-blaetter/'.$original->id.'.pdf', '/scan/formular.pdf'];
        $this->signIn('school_head');
        foreach ($paths as $path) {
            $this->get($this->url($path))->assertOk();
        }

        $this->protect();
        $this->signIn('school_head');
        foreach ($paths as $path) {
            $this->get($this->url($path))->assertForbidden();
        }
        // die Seite sagt, dass es das Blatt gibt, und bietet es nicht an
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('signed_originals', 1)->where('signed_originals.0.url', null)
            ->has('scans', 1)->where('scans.0.url', null)->where('scans.0.contacts_hidden', true)
            ->where('signature_downloads.form', false)
            ->where('signature_downloads.ze2', false));

        $this->signIn('admin');
        foreach ($paths as $path) {
            $this->get($this->url($path))->assertOk();
        }
    }

    public function test_personalienblatt_bei_schutz_nur_fuer_die_verwaltung(): void
    {
        $this->round->forceFill(['form_version' => TransitionRound::FORMS_V8])->save();
        $this->signIn('school_head');
        $this->get($this->url('/personaldaten.pdf'))->assertOk();
        $this->protect();
        $this->get($this->url('/personaldaten.pdf'))->assertForbidden();
        $this->signIn('secretariat');
        $this->get($this->url('/personaldaten.pdf'))->assertOk();
    }

    public function test_aehnliche_adresse_nennt_bei_schutz_niemanden(): void
    {
        $this->student->guardians()->firstOrFail()->update(['details' => ['street_address' => 'Mustarweg 77', 'postal_code' => '8888']]);
        $this->signIn('school_head');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('similar_addresses', ['Erika Elternteil']));
        $this->protect();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('similar_addresses', []));
    }

    public function test_auskunft_bei_schutz_nur_fuer_konten_die_die_kontaktangaben_sehen(): void
    {
        $this->protect();
        foreach (['school_head' => false, 'secretariat' => true] as $role => $allowed) {
            $this->signInWithSubjectAccess($role);
            $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', $allowed));
            $response = $this->get($this->url('/auskunft'));
            $allowed ? $response->assertOk() : $response->assertForbidden();
        }
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url('/auskunft'), [
            'subject' => 'student', 'requester' => 'guardian_1', 'format' => 'json', 'reference' => 'DS-2027/4', 'confirmed' => '1', 'authority_confirmed' => '1',
        ])->assertForbidden();
        $this->postJson($this->url('/auskunft/vorschau'), [
            'subject' => 'student', 'requester' => 'guardian_1', 'format' => 'json', 'reference' => 'DS-2027/4', 'confirmed' => '1', 'authority_confirmed' => '1',
        ])->assertForbidden();
        $this->postJson($this->url('/auskunft/uebergabe'), [])->assertForbidden();
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.previewed')->exists());
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    /** Deepsign-PDF: gesperrt, was Kontaktangaben zeigen kann; die Beilage «Fördermassnahmen» bleibt (sie zeigt keine). */
    public function test_signierte_pdf_bei_schutz(): void
    {
        foreach ([SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION, SignatureRequest::KIND_SPECIAL_NEEDS] as $kind) {
            $this->signed($kind);
        }
        $this->giveHandoverConsent($this->student);
        $paths = ['signiert-formular' => false, 'signiert-b' => false, 'signiert-rueckseite' => true];
        $this->signIn('school_head');
        foreach (array_keys($paths) as $path) {
            $this->get($this->url('/unterschrift/'.$path.'.pdf'))->assertOk();
        }
        $this->protect();
        foreach ($paths as $path => $allowed) {
            $response = $this->get($this->url('/unterschrift/'.$path.'.pdf'));
            $allowed ? $response->assertOk() : $response->assertForbidden();
        }
    }

    /** Neu berechnete Blätter bleiben mit den Unterschriften zugänglich, das Formular ohne Adresse und Kontakte (#884). */
    public function test_berechnete_blaetter_bleiben_zugaenglich_ohne_kontaktangaben(): void
    {
        $this->protect();
        $this->signIn('school_head');
        foreach (['/formular.pdf', '/formular.pdf?ausgabe=vorschau', '/entscheid-a.pdf'] as $path) {
            $this->get($this->url($path))->assertOk();
        }
        $page = (new ReflectionMethod(FormPdf::class, 'formPage'))->invoke(app(FormPdf::class), TransitionStudent::query()->findOrFail($this->student->id), true, true, true, true);
        $values = json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->assertStringContainsString('Elternteil', $values);
        foreach (self::CONTACTS as $value) {
            $this->assertStringNotContainsString($value, $values);
        }
    }

    private function signInWithSubjectAccess(string $role): void
    {
        $user = User::factory()->role($role)->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function signed(string $kind): void
    {
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => $kind, 'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION, 'status' => 'stored', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'signed_sha256' => hash('sha256', self::PDF), 'remote_deleted_at' => now(),
        ])->save();
        $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
        $document->setPdf(self::PDF, SignedDocument::keyRefFor($kind));
        $document->save();
    }
}
