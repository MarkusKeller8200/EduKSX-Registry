<?php

namespace Tests\Feature;

use App\Http\Controllers\Verwaltung\SignatureController;
use App\Jobs\SendSignatureRequest;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SignatureRequest;
use App\Models\SignatureSignee;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\ConnectorsSignatureService;
use App\Signature\CreatedDocument;
use App\Signature\FakeSignatureService;
use App\Signature\PaperConfirmation;
use App\Signature\RemoteStatus;
use App\Signature\SignatureDocument;
use App\Signature\SignatureException;
use App\Signature\SignatureFields;
use App\Signature\SignaturePosition;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedMeanwhile;
use App\Signature\SigneeInput;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\RoundClosing;
use App\Transition\RoundStatus;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Digitale Unterschrift über Deepsign (#16, U18–U23, Plan #16 mit Nachtrag, Datenschutz-Auflagen 148–154, 162, 165,
 * 166). Nur der Fake-Treiber bzw. Http::fake, nur erfundene Daten mit .example-Adressen.
 */
final class SignatureTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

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
        // Webhook nur mit https (Auflage 151)
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
    }

    /** Abgeschlossenes Formular mit zwei Erziehungsberechtigten; optional ZE2 (mit bzw. ohne Adressen). */
    private function submitted(bool $secondStage = false, bool $secondStageEmails = true): TransitionStudent
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Elternteil', 'first_name' => 'Emil', 'email' => 'emil.elternteil@eltern.example']);
        TransitionForm::factory()->create([
            'transition_student_id' => $this->student->id,
            'special_needs_completed_at' => now(),
        ])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => $secondStage ? 'disagreed' : 'agreed']);
        if ($secondStage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $this->student->id, 'stage' => 2, 'parent_consent' => 'agreed',
                'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'school_head_name' => 'Erfundene Schulleitung',
                'secondary_teacher_email' => $secondStageEmails ? 'sek.lehrperson@sek.example' : null,
                'school_head_email' => $secondStageEmails ? 'schulleitung@primar.example' : null,
            ]);
        }

        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    /** Leseprotokoll eines PDF-Downloads für dieses Kind (JSON in PHP lesen: PostgreSQL kennt LIKE auf json nicht). */
    /** Stand des Formulars für das Speichern als Klassenlehrperson (#26) */
    private function formVersion(): int
    {
        return TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id));
    }

    private function pdfReadLogged(string $action): bool
    {
        foreach (DB::table('security_events')->where('action', $action)->pluck('details') as $details) {
            $data = json_decode((string) $details, true);
            if (is_array($data) && ($data['context'] ?? null) === 'pdf' && ($data['student_id'] ?? null) === $this->student->id) {
                return true;
            }
        }

        return false;
    }

    private function request(string $kind): SignatureRequest
    {
        return SignatureRequest::query()->where('transition_student_id', $this->student->id)->where('document_kind', $kind)
            ->orderByRaw("case when status in ('prepared', 'sending', 'sent', 'partially_signed', 'completed', 'stored') then 1 else 0 end desc")
            ->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    public function test_versand_erst_nach_abschluss_und_nur_eigene_klasse(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        // Entwurf: noch nicht versendbar, keine Empfängerliste
        $this->post($url.'/unterschrift')->assertSessionHasErrors('signature');
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('signature.available', false)
            ->where('signature.documents.0.recipients', []));
        $this->assertSame(0, SignatureRequest::query()->count());

        $this->submitted();
        // BOLA (Auflage 162): fremdes Kind weder Empfängerliste noch Versand
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
        $this->post('/uebertritt/kinder/'.$this->foreignStudent->id.'/unterschrift')->assertNotFound();

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.available', true)
            ->where('signature.documents.0.kind', 'form')
            ->has('signature.documents.0.recipients', 3)
            ->where('signature.documents.0.recipients.0.email', 'klp.6a@example.org')
            ->where('signature.documents.0.recipients.1.email', 'erika.elternteil@eltern.example')
            ->where('signature.documents.1.kind', 'special_needs')
            ->has('signature.documents.1.recipients', 3)
            ->where('signature.documents.0.problems', []));

        $this->post($url.'/unterschrift')->assertSessionHasNoErrors()->assertRedirect();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        $this->assertSame('sent', $form->status);
        $this->assertSame('sent', $special->status);
        $this->assertSame('access_link', $form->initiated_by_type);
        $this->assertNotNull($form->initiated_by_access_link_id);
        $this->assertFalse($form->includes_second_stage);
        $this->assertCount(2, $this->fake->created);
        // Rückseite nur Klassenlehrperson und Eltern (U22)
        $this->assertSame(['teacher', 'guardian', 'guardian'], $special->signees()->pluck('role')->all());
        $this->assertSame(['teacher_special_needs', 'parents_completeness', 'parents_completeness'], $special->signees()->pluck('signature_field')->all());

        // ein zweiter Versand legt nichts doppelt an
        $this->post($url.'/unterschrift')->assertSessionHasErrors(['signature.form', 'signature.special_needs']);
        $this->assertSame(2, SignatureRequest::query()->count());
    }

    public function test_test_empfaengerin_neutraler_titel_und_pdf_ohne_ahv(): void
    {
        $spy = new class extends FormPdf
        {
            /** @var list<string|null> */
            public array $ssn = [];

            public function formBytes(TransitionStudent $student, bool $withPersonal = true, bool $withOnsite = true, bool $withProtected = true, bool $withOrigin = true): string
            {
                $this->ssn[] = $this->formValues($student)['social_security_number'];

                return parent::formBytes($student, $withPersonal, $withOnsite, $withProtected, $withOrigin);
            }
        };
        $this->app->instance(FormPdf::class, $spy);
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();

        // Auflage 148: Formular ohne AHV-Nummer, Titel neutral, Referenz ist Zufall und nicht die ID des Kindes
        $this->assertSame([null], $spy->ssn);
        foreach ($this->fake->created as $document) {
            $this->assertStringStartsWith('%PDF-', $document->pdf);
            $this->assertStringNotContainsString('Bärtschi', $document->title);
            $this->assertStringNotContainsString('Zoë', $document->title);
            $this->assertStringNotContainsString($this->student->id, $document->title.$document->reference);
            $this->assertMatchesRegularExpression('/^[A-F0-9]{8}$/', $document->reference);
            // Auflage 149: jede Person erhält eine eigene Plus-Adresse der Test-Empfängerin, keine echte Adresse
            $this->assertSame(
                ['signatur-test+1@schule.example', 'signatur-test+2@schule.example', 'signatur-test+3@schule.example'],
                array_map(fn (SigneeInput $s): string => $s->email, $document->signees),
            );
            $this->assertStringStartsWith('https://registry.example/webhooks/deepsign/', (string) $document->webhookUrl);
        }
        // Token nur als Hash gespeichert
        $token = substr((string) $this->fake->created[0]->webhookUrl, strlen('https://registry.example/webhooks/deepsign/'));
        $this->assertSame(hash('sha256', $token), DB::table('signature_requests')->where('document_kind', 'form')->value('webhook_token_hash'));
        $this->assertSame(0, DB::table('signature_requests')->where('webhook_token_hash', $token)->count());
    }

    public function test_ohne_test_empfaengerin_kein_versand(): void
    {
        config(['registry.signature.test_recipient' => '']);
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertRedirect();

        $this->assertSame([], $this->fake->created);
        $this->assertSame('failed', $this->request('form')->status);
        $this->assertSame('no_test_recipient', $this->request('form')->failure_code);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.documents.0.status', 'failed')
            ->where('signature.documents.0.active', false));
    }

    /** #735, Auflage 1984: Steht im ZE2 noch die Schulleitung Sek, geht nichts an Deepsign. */
    public function test_ze2_nie_an_die_schulleitung_der_sek(): void
    {
        $this->signInTeacher();
        $this->submitted(secondStage: true);
        $url = '/uebertritt/kinder/'.$this->student->id;
        SendingMunicipality::query()->update(['domain' => 'primar.example']);
        PlacementDecision::query()->where('stage', 2)->firstOrFail()->forceFill(['school_head_email' => 'schulleitung@sek.example'])->save();

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('signature.documents.0.problems', 1));
        $this->post($url.'/unterschrift')->assertSessionHasErrors('signature.form');
        $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'form')->count());
    }

    public function test_ze2_mit_und_ohne_adressen(): void
    {
        $this->signInTeacher();
        $this->submitted(secondStage: true, secondStageEmails: false);
        $url = '/uebertritt/kinder/'.$this->student->id;

        // ohne Adressen: Formular mit ZE2 nicht versendbar, Rückseite schon (E3)
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.documents.0.includes_second_stage', true)
            ->has('signature.documents.0.problems', 2)
            ->where('signature.documents.1.problems', []));
        $this->post($url.'/unterschrift')->assertSessionHasErrors('signature.form');
        $this->assertSame(1, SignatureRequest::query()->count());
        $this->assertSame('sent', $this->request('special_needs')->status);

        PlacementDecision::query()->where('stage', 2)->firstOrFail()->forceFill([
            'secondary_teacher_email' => 'sek.lehrperson@sek.example',
            'school_head_email' => 'schulleitung@primar.example',
        ])->save();
        $this->post($url.'/unterschrift')->assertSessionHasErrors('signature.special_needs');
        $form = $this->request('form');
        $this->assertTrue($form->includes_second_stage);
        $this->assertSame(['teacher', 'guardian', 'guardian', 'secondary_teacher', 'school_head'], $form->signees()->pluck('role')->all());
        $this->assertSame(['teacher_ze1', 'parents_conversation', 'parents_conversation', 'secondary_teacher_ze2', 'school_head_ze2'], $form->signees()->pluck('signature_field')->all());
        $this->assertCount(5, $this->fake->created[1]->signees);
        // E-Mail-Felder verschlüsselt gespeichert
        $raw = (string) DB::table('placement_decisions')->where('stage', 2)->value('school_head_email');
        $this->assertStringNotContainsString('primar.example', $raw);
    }

    public function test_ze2_adressen_im_formular_erfassen(): void
    {
        $this->signInTeacher();
        $this->put('/uebertritt/kinder/'.$this->student->id, [
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'ze1' => ['parent_consent' => 'disagreed', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false],
            'ze2' => ['secondary_teacher_email' => 'keine-adresse', 'school_head_email' => 'schulleitung@primar.example'],
            'lock_version' => $this->formVersion(),
        ])->assertSessionHasErrors('ze2.secondary_teacher_email');
        $this->put('/uebertritt/kinder/'.$this->student->id, [
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'ze1' => ['parent_consent' => 'disagreed', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false],
            'ze2' => ['secondary_teacher_email' => 'sek.lehrperson@sek.example', 'school_head_email' => 'schulleitung@primar.example'],
            'lock_version' => $this->formVersion(),
        ])->assertSessionHasNoErrors();
        $second = PlacementDecision::query()->where('stage', 2)->firstOrFail();
        $this->assertSame('sek.lehrperson@sek.example', $second->secondary_teacher_email);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze2.school_head_email', 'schulleitung@primar.example'));
    }

    public function test_abgleich_holt_ab_verschluesselt_und_loescht_bei_deepsign(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $special = $this->request('special_needs');

        // noch nicht fällig: nichts passiert
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('sent', $form->refresh()->status);

        $this->fake->sign((string) $form->provider_document_id, all: false);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('partially_signed', $form->refresh()->status);
        $this->assertSame(1, $form->signees()->whereNotNull('signed_at')->count());

        $this->fake->sign((string) $form->provider_document_id);
        $this->fake->sign((string) $special->provider_document_id);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();

        foreach ([$form->refresh(), $special->refresh()] as $request) {
            $this->assertSame('stored', $request->status);
            $this->assertNotNull($request->completed_at);
            $this->assertNotNull($request->remote_deleted_at);
            $this->assertNull($request->next_poll_at);
            $this->assertFalse($this->fake->exists((string) $request->provider_document_id), 'bei Deepsign gelöscht');
            $expected = FakeSignatureService::signedPdf((string) $request->provider_document_id);
            $this->assertSame(hash('sha256', $expected), $request->signed_sha256);
            $document = SignedDocument::query()->where('signature_request_id', $request->id)->firstOrFail();
            $this->assertSame($expected, $document->pdf());
            // verschlüsselt, nie im Klartext und nie in Ausgaben (Auflage 152)
            $raw = (string) DB::table('signed_documents')->where('id', $document->id)->value('content');
            $this->assertStringNotContainsString('%PDF', $raw);
            $this->assertArrayNotHasKey('content', $document->toArray());
        }
        // Rückseite mit dem K4-Schlüssel, nicht mit dem App-Schlüssel
        $specialDocument = SignedDocument::query()->where('signature_request_id', $special->id)->firstOrFail();
        $this->assertSame('special_needs', $specialDocument->key_ref);
        $this->assertSame('app', SignedDocument::query()->where('signature_request_id', $form->id)->firstOrFail()->key_ref);
        $this->expectException(DecryptException::class);
        Crypt::decryptString($specialDocument->content);
    }

    public function test_falsche_pruefsumme_wird_nicht_abgelegt(): void
    {
        Http::fake([
            'connectors.example/api/v1/documents/doc-1/signed' => Http::response("%PDF-1.4\nerfunden\n", 200, ['X-Sha256' => str_repeat('0', 64)]),
        ]);
        Http::preventStrayRequests();
        $service = new ConnectorsSignatureService('https://connectors.example', 'erfundener-schluessel', false);
        try {
            $service->download('doc-1');
            $this->fail('Prüfsumme nicht geprüft');
        } catch (SignatureException $e) {
            $this->assertSame('hash_mismatch', $e->errorCode);
        }
    }

    public function test_connectors_treiber_vertrag(): void
    {
        Http::fake([
            'connectors.example/api/v1/documents?probelauf=true' => Http::response(['probelauf' => true, 'sha256' => str_repeat('a', 64)], 200),
            'connectors.example/api/v1/documents' => Http::response(['dokument_id' => 'doc-1', 'vollstaendig' => true, 'unterzeichnende' => [['nr' => 1, 'signee_id' => 'sig-1'], ['nr' => 2, 'signee_id' => 'sig-2']]], 201),
            'connectors.example/api/v1/documents/doc-1' => Http::response(['dokument_id' => 'doc-1', 'status' => 'zur_unterschrift', 'unterzeichnende' => [['signee_id' => 'sig-1', 'status' => 'unterschrieben'], ['signee_id' => 'sig-2', 'status' => 'eingeladen']]]),
            'connectors.example/api/v1/documents/doc-2' => Http::response(['detail' => 'Deepsign: geheimer Fremdtext erika.elternteil@eltern.example'], 502),
            'connectors.example/api/v1/documents/doc-3*' => Http::response(['detail' => 'Bei Deepsign nicht gefunden'], 404),
        ]);
        Http::preventStrayRequests();
        $document = new SignatureDocument('Übertrittsformular Sekundarschule Musterhausen – Ref. 0A1B2C3D', '0A1B2C3D', "%PDF-1.4\n", [
            new SigneeInput('signatur-test+1@schule.example', 1, new SignaturePosition(2, 25.4, 50.8, 85, 20)),
            new SigneeInput('signatur-test+2@schule.example', 1, new SignaturePosition(2, 109, 150, 85, 20)),
        ], 'https://registry.example/webhooks/deepsign/'.str_repeat('a', 64));

        $created = (new ConnectorsSignatureService('https://connectors.example', 'erfundener-schluessel', false))->create($document);
        $this->assertSame('doc-1', $created->documentId);
        $this->assertSame(['sig-1', 'sig-2'], $created->signeeRefs);
        Http::assertSent(function (HttpRequest $request): bool {
            if ($request->url() !== 'https://connectors.example/api/v1/documents') {
                return false;
            }
            $order = null;
            foreach ($request->data() as $part) {
                if (($part['name'] ?? null) === 'auftrag') {
                    $order = json_decode((string) $part['contents'], true);
                }
            }
            $this->assertSame('erfundener-schluessel', $request->header('X-API-Key')[0] ?? null);
            $this->assertIsArray($order);
            $this->assertTrue($order['starten']);
            $this->assertSame('advanced', $order['modus']);
            // mm → Punkte (Annahme Z3): 25,4 mm = 72 pt
            $this->assertSame(['seite' => 2, 'x' => 72, 'y' => 144, 'breite' => 240.9, 'hoehe' => 56.7], $order['unterzeichnende'][0]['position']);

            return true;
        });

        // Probelauf: nichts angelegt
        try {
            (new ConnectorsSignatureService('https://connectors.example', 'erfundener-schluessel', true))->create($document);
            $this->fail('Probelauf nicht erkannt');
        } catch (SignatureException $e) {
            $this->assertSame('dry_run', $e->errorCode);
        }

        $service = new ConnectorsSignatureService('https://connectors.example', 'erfundener-schluessel', true);
        $status = $service->status('doc-1');
        $this->assertSame('in_progress', $status->status);
        $this->assertSame(['sig-1' => 'signed', 'sig-2' => 'invited'], $status->signees);
        // Fehler nur als fester Code, ohne Fremdtext oder Adresse (Auflagen 160, 165)
        try {
            $service->status('doc-2');
            $this->fail('Fehler nicht erkannt');
        } catch (SignatureException $e) {
            $this->assertSame('provider_error', $e->errorCode);
            $this->assertStringNotContainsString('eltern.example', $e->getMessage());
            $this->assertStringNotContainsString('Fremdtext', $e->getMessage());
        }
        // ungültige Dokument-ID geht nie in den Pfad
        try {
            $service->status('../admin');
            $this->fail('ID nicht geprüft');
        } catch (SignatureException $e) {
            $this->assertSame('invalid_request', $e->errorCode);
        }
        // gelöscht gilt als gelöscht; schreibende Aufrufe im Probelauf mit ?probelauf=true
        $service->delete('doc-3');
        Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/v1/documents/doc-3?probelauf=true'));
    }

    /** Vertrag 2.0 der Connectors (#371): Abholen und Zurückziehen auf den neuen Pfaden, gelöscht nur mit Bestätigung (Auflage 1561). */
    public function test_connectors_treiber_pfade_vertrag_2(): void
    {
        $pdf = "%PDF-1.4\nerfunden\n";
        Http::fake([
            'connectors.example/api/v1/documents/doc-1/signed' => Http::response($pdf, 200, ['X-Sha256' => hash('sha256', $pdf)]),
            'connectors.example/api/v1/documents/doc-1/withdraw' => Http::response(['probelauf' => false, 'status' => 'zurueckgezogen']),
            'connectors.example/api/v1/documents/doc-1' => Http::response(['detail' => 'Not Found'], 404),
            'connectors.example/api/v1/documents/doc-2' => Http::response(['probelauf' => true, 'status' => 'zurueckgezogen']),
            'connectors.example/api/v1/documents/doc-3' => Http::response('<h1>Wartung</h1>'),
            'connectors.example/api/v1/documents/doc-4' => Http::response(['probelauf' => false, 'geloescht' => true]),
        ]);
        Http::preventStrayRequests();
        $service = new ConnectorsSignatureService('https://connectors.example', 'erfundener-schluessel', false);

        $this->assertSame($pdf, $service->download('doc-1'));
        $service->withdraw('doc-1');
        Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'POST' && $r->url() === 'https://connectors.example/api/v1/documents/doc-1/withdraw');
        $service->delete('doc-4');
        foreach (['doc-1' => 'provider_error', 'doc-2' => 'dry_run', 'doc-3' => 'invalid_response'] as $id => $code) {
            try {
                $service->delete($id);
                $this->fail('Ohne Bestätigung gelöscht: '.$id);
            } catch (SignatureException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_webhook_nur_mit_gueltigem_token_und_hmac(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $token = substr((string) $this->fake->created[0]->webhookUrl, strlen('https://registry.example/webhooks/deepsign/'));
        $this->fake->sign((string) $form->provider_document_id);
        $body = (string) json_encode(['eventType' => 'document-completed', 'documentId' => $form->provider_document_id, 'timestamp' => '2026-12-06T10:00:00Z']);
        $hmac = hash_hmac('sha256', $body, 'nur-fuer-tests-webhook-geheimnis');
        $post = fn (string $t, string $b, string $signature) => $this->call('POST', '/webhooks/deepsign/'.$t, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_DEEPSIGN_SIGNATURE_256' => $signature,
        ], $b);

        // unbekanntes Token und falsche Signatur: 204 ohne Folgen
        $post(str_repeat('b', 64), $body, $hmac)->assertNoContent();
        $post($token, $body, str_repeat('0', 64))->assertNoContent();
        $this->assertSame('sent', $form->refresh()->status);
        // zu gross: vor der Prüfung abgewiesen
        $post($token, str_repeat('x', 70000), $hmac)->assertStatus(413);

        // gültig: stösst nur das Nachlesen an; der Inhalt wird nicht übernommen
        $post($token, $body, 'sha256='.$hmac)->assertNoContent();
        $this->assertSame('stored', $form->refresh()->status);
        $this->assertNotNull($form->remote_deleted_at);
        // Wiederholung folgenlos
        $post($token, $body, $hmac)->assertNoContent();
        $this->assertSame('stored', $form->refresh()->status);
        $this->assertSame(1, SignedDocument::query()->count());
        // ohne Sitzung und CSRF erreichbar, keine Cookies gesetzt
        $this->assertSame([], $post($token, $body, $hmac)->headers->getCookies());
        // Inhalt nirgends gespeichert
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString('document-completed', (string) $details);
        }
    }

    public function test_downloads_mit_recht_leseprotokoll_und_no_store(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        foreach (['form', 'special_needs'] as $kind) {
            $this->fake->sign((string) $this->request($kind)->provider_document_id);
        }
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $base = '/verwaltung/kinder/'.$this->student->id.'/unterschrift';

        // admin: Formular ja, Rückseite nie (U15, Auflage 152)
        $this->signIn('admin');
        $response = $this->get($base.'/signiert-formular.pdf')->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('uebertritt-formular-signiert-'.$this->student->id.'.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('rtschi', (string) $response->headers->get('Content-Disposition'));
        $this->assertTrue($this->pdfReadLogged('placement_decisions.read'));
        $this->get($base.'/signiert-rueckseite.pdf')->assertForbidden();
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.form.stored', true)
            ->where('signature_downloads.special_needs', false));

        $this->signIn('special_needs');
        $this->get($base.'/signiert-rueckseite.pdf')->assertNotFound();
        $this->giveHandoverConsent($this->student);
        $this->get($base.'/signiert-rueckseite.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue($this->pdfReadLogged('special_needs.read'));
        $this->get($base.'/signiert-formular.pdf')->assertForbidden();
        // Rückseite für die Sek sichtbar nach digitaler Ablage, auch ohne Papier
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->whereNot('student.special_needs', null)
            ->where('paper_confirmed', false));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="uebertritt-rueckseite-'.$this->student->id.'.pdf"');

        $this->signIn('reader');
        $this->get($base.'/signiert-formular.pdf')->assertForbidden();
    }

    public function test_rueckseite_nicht_sichtbar_waehrend_unterschrift_laeuft(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();

        $this->giveHandoverConsent($this->student);
        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('student.special_needs', null));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertNotFound();
        $this->get('/verwaltung/kinder/'.$this->student->id.'/unterschrift/signiert-rueckseite.pdf')->assertNotFound();
    }

    public function test_zurueckziehen_und_erneut_senden(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $first = $this->request('form');
        $base = '/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular';

        $this->signIn('reader');
        $this->post($base.'/zurueckziehen')->assertForbidden();
        $this->post($base.'/erneut-senden')->assertForbidden();

        $editor = $this->signIn('editor');
        $this->post($base.'/zurueckziehen')->assertSessionHasNoErrors()->assertRedirect();
        $first->refresh();
        $this->assertSame('withdrawn', $first->status);
        $this->assertNotNull($first->withdrawn_at);
        $this->assertNotNull($first->remote_deleted_at);
        $this->assertContains('withdraw:'.$first->provider_document_id, $this->fake->calls);
        $this->assertFalse($this->fake->exists((string) $first->provider_document_id));
        $this->assertTrue(DB::table('security_events')->where('action', 'signatures.withdrawn')->where('actor_id', $editor->id)->exists());
        $this->post($base.'/zurueckziehen')->assertSessionHasErrors('signature');

        $this->post($base.'/erneut-senden')->assertSessionHasNoErrors();
        $second = $this->request('form');
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('sent', $second->status);
        $this->assertSame('user', $second->initiated_by_type);
        $this->assertSame($editor->id, $second->initiated_by_user_id);
        // dieselbe Klassenlehrperson wie beim ersten Auftrag
        $this->assertSame($this->teacher->id, $second->signees()->where('role', 'teacher')->value('transition_teacher_id'));

        // erneut senden zieht einen laufenden Auftrag zuerst zurück
        $this->post($base.'/erneut-senden')->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $second->refresh()->status);
        $this->assertSame(1, SignatureRequest::query()->where('document_kind', 'form')->whereIn('status', SignatureRequest::ACTIVE)->count());

        // unbekannte Dokumentart
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/anderes/zurueckziehen')->assertNotFound();
    }

    /** Verzahnung mit D4 (#19): Wiederöffnen beendet die Unterschriften; nach erneutem Abschluss wird neu gesendet. */
    public function test_wiederoeffnen_zieht_laufende_zurueck_und_ersetzt_abgelegte(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        // Formular unterschrieben und abgelegt (und nach Escola übertragen), Rückseite läuft noch
        $this->fake->sign((string) $form->provider_document_id);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('stored', $form->refresh()->status);
        SignedDocument::query()->where('signature_request_id', $form->id)->firstOrFail()->forceFill(['transferred_at' => now()])->save();

        // Dienst nicht erreichbar: Formular bleibt abgeschlossen, nichts geändert
        $this->signIn('editor');
        $this->fake->failNext('withdraw', 'unreachable');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])
            ->assertSessionHasErrors('reason');
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
        $this->assertSame('sent', $special->refresh()->status);

        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Escola-Dossier'));
        $this->assertSame('withdrawn', $special->refresh()->status);
        $this->assertContains('withdraw:'.$special->provider_document_id, $this->fake->calls);
        $this->assertSame('superseded', $form->refresh()->status);
        // ersetztes signiertes PDF bleibt als «Ersetzt» mit derselben Prüfsumme (#833), Nachweis bleibt am Auftrag
        $this->assertSame($form->signed_sha256, SignedOriginal::query()->sole()->sha256);
        $this->assertFalse(SignedDocument::query()->where('signature_request_id', $form->id)->exists());
        $this->assertNotNull($form->signed_sha256);
        $this->assertSame(0, SignatureRequest::query()->where('transition_student_id', $this->student->id)->whereIn('status', SignatureRequest::ACTIVE)->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'signatures.superseded')->exists());
        // ersetztes PDF nicht mehr herunterladbar; die Rückseite gilt nicht mehr als unterschrieben
        $this->assertFalse(SignatureWorkflow::specialNeedsSigned($this->student->refresh()));
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id.'/unterschrift/signiert-formular.pdf')->assertNotFound();

        // nach dem erneuten Abschluss sendet die Klassenlehrperson neu
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->forceFill(['submitted_at' => now()])->save();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->assertNotSame($form->id, $this->request('form')->id);
        $this->assertSame('sent', $this->request('form')->status);
        $this->assertSame('sent', $this->request('special_needs')->status);
    }

    /** Verzahnung mit H1/H2 (#21): nach Fristablauf sendet nur noch die Verwaltung; abgeschlossene Einschulung nur lesen. */
    public function test_nach_fristablauf_kein_versand_durch_klassenlehrperson(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasErrors('signature');
        $this->assertSame(0, SignatureRequest::query()->count());

        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')->assertSessionHasNoErrors();
        $this->assertSame('sent', $this->request('form')->status);

        $this->round->forceFill(['status' => RoundStatus::Closed, 'closed_at' => now()])->save();
        // Rückseite ohne Recht dafür: 404 (Z7, #202, Auflage 632)
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/rueckseite/erneut-senden')->assertNotFound();
        $this->assertSame(0, SignatureRequest::query()->where('document_kind', 'special_needs')->count());
    }

    public function test_papier_rueckfall_mit_bestaetigung_und_protokoll(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $url = '/verwaltung/kinder/'.$this->student->id.'/unterschrift-bestaetigen';

        // ohne Recht für die Rückseite nicht auf der Seite des Kindes, 404 ohne Hinweis (Z7, #202, Auflage 632)
        $this->signIn('reader');
        $this->post($url, ['confirm' => true])->assertNotFound();

        $this->signIn('editor');
        $this->post($url, ['confirm' => true])->assertNotFound();

        $this->post($url)->assertNotFound();
        $this->assertNull(TransitionForm::query()->firstOrFail()->paper_signature_confirmed_at);

        // gleiche Logik wie «Papier zuordnen» (Code), für Personen mit signature_requests.write
        $this->giveHandoverConsent($this->student);
        $user = $this->signIn('editor');
        app(PaperConfirmation::class)->confirm(TransitionStudent::query()->findOrFail($this->student->id), $user, 'code');
        $this->assertNotNull(TransitionForm::query()->firstOrFail()->paper_signature_confirmed_at);
        // Auflage 153: Akteur im Sicherheitsprotokoll
        $event = DB::table('security_events')->where('action', 'signatures.paper_confirmed')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        // laufende digitale Unterschrift der Rückseite zurückgezogen, das Formular läuft weiter
        $this->assertSame('withdrawn', $this->request('special_needs')->status);
        $this->assertSame('sent', $this->request('form')->status);

        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->whereNot('student.special_needs', null));
    }

    public function test_loeschfristen_und_loeschjob(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        foreach (['form', 'special_needs'] as $kind) {
            $this->fake->sign((string) $this->request($kind)->provider_document_id);
        }
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $year = $this->round->school_year_start;
        $form = SignedDocument::query()->where('signature_request_id', $this->request('form')->id)->firstOrFail();
        $special = SignedDocument::query()->where('signature_request_id', $this->request('special_needs')->id)->firstOrFail();

        // Auflage 154: Formular 3 Monate nach dem Stichtag, Rückseite spätestens 31.10. des ersten Sek-Jahres
        $this->assertSame(sprintf('%d-11-01', $year), $form->delete_after->toDateString());
        $this->assertSame(sprintf('%d-10-31', $year), $special->delete_after->toDateString());
        // nach der Übertragung nach Escola (#17): 30 Tage, wenn früher
        app(SignatureWorkflow::class)->markTransferred($form);
        $this->assertSame(now()->addDays(30)->toDateString(), $form->refresh()->delete_after->toDateString());

        $this->artisan('registry:signierte-dokumente-aufraeumen')->assertSuccessful();
        $this->assertSame(2, SignedDocument::query()->count());

        $this->travelTo(Carbon::create($year, 11, 1));
        $this->artisan('registry:signierte-dokumente-aufraeumen')->assertSuccessful();
        $this->assertSame(0, SignedDocument::query()->count());
        // Nachweis bleibt
        $this->assertNotNull($this->request('form')->signed_sha256);
        $this->assertSame('stored', $this->request('form')->status);
    }

    public function test_recall_loescht_sofort(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->fake->sign((string) $this->request('form')->provider_document_id);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame(1, SignedDocument::query()->count());
        $special = $this->request('special_needs');

        app(SignatureWorkflow::class)->recall(TransitionStudent::query()->findOrFail($this->student->id));

        $this->assertSame(0, SignedDocument::query()->count());
        $this->assertSame('withdrawn', $special->refresh()->status);
        $this->assertNotNull($special->remote_deleted_at);
        $this->assertFalse($this->fake->exists((string) $special->provider_document_id));
        $this->assertTrue(DB::table('security_events')->where('action', 'signatures.recalled')->exists());
    }

    public function test_abgelehnt_und_fehler_mit_wartezeit(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $special = $this->request('special_needs');

        $this->fake->reject((string) $form->provider_document_id);
        $this->fake->failNext('status', 'unreachable');
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();

        // Fehler beim ersten Abgleich: Wartezeit, Stand bleibt; der andere Auftrag läuft normal weiter
        $failed = $form->refresh()->attempts === 1 ? $form : $special->refresh();
        $this->assertSame(1, $failed->attempts);
        $this->assertSame('sent', $failed->status);
        $this->assertTrue($failed->next_poll_at->greaterThan(now()->addMinutes(14)));

        $this->travel(31)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $declined = $form->refresh();
        $this->assertSame('declined', $declined->status);
        $this->assertSame('declined', $declined->failure_code);
        $this->assertNotNull($declined->remote_deleted_at);
        $this->assertSame(1, $declined->signees()->whereNotNull('declined_at')->count());
        $this->assertSame(0, $declined->attempts);

        // abgelehnt: erneut senden möglich (kein aktiver Auftrag)
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')->assertSessionHasNoErrors();
        $this->assertSame('sent', $this->request('form')->status);
    }

    public function test_jobs_nur_mit_ids(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();

        Queue::assertPushed(SendSignatureRequest::class, 2);
        Queue::assertPushed(SendSignatureRequest::class, function (SendSignatureRequest $job): bool {
            $payload = serialize($job);
            foreach (['eltern.example', 'example.org', 'Bärtschi', 'Elternteil', '%PDF'] as $needle) {
                $this->assertStringNotContainsString($needle, $payload);
            }
            $this->assertSame(['requestId', 'organizationId'], array_values(array_intersect(array_keys(get_object_vars($job)), ['requestId', 'organizationId', 'mailable'])));

            return true;
        });
        // vor dem Job: Auftrag vorbereitet, keine Adressen in den Tabellen
        $this->assertSame('prepared', $this->request('form')->status);
        $this->assertSame([], array_values(array_intersect(['email', 'mobile_phone', 'recipient_email'], array_keys((array) DB::table('signature_signees')->first()))));
    }

    public function test_felder_je_person_und_aufteilung(): void
    {
        $this->assertSame('teacher_ze1', SignatureFields::field('form', 'teacher'));
        $this->assertNull(SignatureFields::field('form', 'school_head'));
        $this->assertSame('school_head_ze2', SignatureFields::field('form', 'school_head', true));
        $this->assertNull(SignatureFields::field('special_needs', 'secondary_teacher'));
        // zwei Eltern teilen sich das Feld in der Breite
        [$a, $b] = SignatureFields::positions('special_needs', ['parents_completeness', 'parents_completeness']);
        $this->assertSame(86.0, $a->x);
        $this->assertSame(20.0, $a->width);
        $this->assertSame(106.0, $b->x);
        $this->assertSame(1, $b->page);   // Rückseite ist eine Seite (Overlay auf die Vorlage, #65)
    }

    /** Review PR #91: Zurückziehen während des Aufrufs bei Deepsign – das neue Dokument wird zurückgezogen und gelöscht. */
    public function test_zurueckziehen_waehrend_versand_raeumt_neues_dokument_auf(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $stale = SignatureRequest::query()->findOrFail($form->id);
        $editor = $this->signIn('editor');
        $hook = function () use ($form, $editor): void {
            // die Verwaltung zieht zurück, während der Job beim Dienst anlegt
            $current = SignatureRequest::query()->findOrFail($form->id);
            $this->assertSame('sending', $current->status);
            app(SignatureWorkflow::class)->withdraw($current, $editor);
        };
        $this->app->instance(SignatureService::class, $this->interceptingService($hook));

        (new SendSignatureRequest($form->id, $form->organization_id))->handle(app(SignatureWorkflow::class));

        $form->refresh();
        $this->assertSame('withdrawn', $form->status);
        $this->assertNull($form->provider_document_id);
        $created = collect($this->fake->calls)->first(fn (string $c): bool => str_starts_with($c, 'create:'));
        $this->assertIsString($created);
        $documentId = substr($created, strlen('create:'));
        $this->assertContains('withdraw:'.$documentId, $this->fake->calls);
        $this->assertContains('delete:'.$documentId, $this->fake->calls);
        $this->assertFalse($this->fake->exists($documentId));
        $this->assertSame(0, SignatureSignee::query()->where('signature_request_id', $form->id)->whereNotNull('provider_signee_ref')->count());

        // ein vor der Übernahme gelesener Stand überschreibt nichts (Controller meldet «erneut versuchen»)
        $this->expectException(StaleModel::class);
        app(SignatureWorkflow::class)->withdraw($stale, $editor);
    }

    public function test_zurueckziehen_mit_veraltetem_stand_meldet_erneut_versuchen(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $this->signIn('editor');
        // Versand übernimmt den Auftrag gerade, während die Verwaltung zurückzieht
        SignatureRequest::saving(function (SignatureRequest $request) use ($form): void {
            if ($request->id === $form->id && $request->status === 'withdrawn') {
                DB::table('signature_requests')->where('id', $form->id)->increment('lock_version');
            }
        });
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/zurueckziehen')
            ->assertSessionHasErrors(['signature' => SignatureController::STALE]);
        $this->assertSame('prepared', $form->refresh()->status);
    }

    public function test_abgebrochener_versand_wird_freigegeben(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        DB::table('signature_requests')->whereIn('id', [$form->id, $special->id])->update(['status' => 'sending']);

        // Job mit unerwartetem Fehler: failed() gibt frei
        (new SendSignatureRequest($form->id, $form->organization_id))->failed(null);
        $this->assertSame('failed', $form->refresh()->status);
        $this->assertSame('internal_error', $form->failure_code);

        // Prozess ohne failed() beendet: der Abgleich gibt nach einer Stunde frei
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('sending', $special->refresh()->status);
        $this->travel(61)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('failed', $special->refresh()->status);
        $this->assertSame('internal_error', $special->failure_code);
    }

    public function test_paralleles_abholen_legt_nur_einmal_ab(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = $this->request('form');
        $this->fake->sign((string) $form->provider_document_id);
        $workflow = app(SignatureWorkflow::class);
        Queue::fake();
        $workflow->poll($form->refresh());
        $this->assertSame('completed', $form->status);
        // Webhook und Abgleich halten beide den Stand «completed»
        $first = SignatureRequest::query()->findOrFail($form->id);
        $second = SignatureRequest::query()->findOrFail($form->id);

        $workflow->fetch($first);
        $workflow->fetch($second);

        $this->assertSame(1, SignedDocument::query()->where('signature_request_id', $form->id)->count());
        $this->assertSame('stored', $form->refresh()->status);
    }

    public function test_rueckgaengig_verlaengert_frist_nicht(): void
    {
        $this->signInTeacher();
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $this->fake->sign((string) $this->request('form')->provider_document_id);
        $this->travel(16)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $document = SignedDocument::query()->where('signature_request_id', $this->request('form')->id)->firstOrFail();
        $workflow = app(SignatureWorkflow::class);
        $workflow->markTransferred($document);
        $shortened = $document->refresh()->delete_after->toDateString();
        $this->assertSame(now()->addDays(30)->toDateString(), $shortened);

        $workflow->markNotTransferred($document);

        $document->refresh();
        $this->assertNull($document->transferred_at);
        $this->assertSame($shortened, $document->delete_after->toDateString(), 'früheste Frist bleibt');
    }

    /** Dienst, der nach dem Anlegen beim Fake einen Eingriff ausführt (Wettlauf nachstellen). */
    private function interceptingService(\Closure $afterCreate, ?\Closure $beforeWithdraw = null): SignatureService
    {
        return new class($this->fake, $afterCreate, $beforeWithdraw) implements SignatureService
        {
            public function __construct(private readonly FakeSignatureService $inner, private readonly \Closure $afterCreate, private readonly ?\Closure $beforeWithdraw) {}

            public function provider(): string
            {
                return $this->inner->provider();
            }

            public function create(SignatureDocument $document): CreatedDocument
            {
                $created = $this->inner->create($document);
                ($this->afterCreate)();

                return $created;
            }

            public function status(string $documentId): RemoteStatus
            {
                return $this->inner->status($documentId);
            }

            public function download(string $documentId): string
            {
                return $this->inner->download($documentId);
            }

            public function withdraw(string $documentId): void
            {
                if ($this->beforeWithdraw !== null) {
                    ($this->beforeWithdraw)($documentId);
                }
                $this->inner->withdraw($documentId);
            }

            public function delete(string $documentId): void
            {
                $this->inner->delete($documentId);
            }
        };
    }

    private function sendBoth(bool $fakeQueue = false): void
    {
        $this->signInTeacher();
        if ($fakeQueue) {
            Queue::fake();
        }
        $this->submitted();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
    }

    private function closeRound(): TestResponse
    {
        return $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version]);
    }

    /** @return list<array<string, mixed>> */
    private function eventDetails(string $action): array
    {
        return array_values(DB::table('security_events')->where('action', $action)->pluck('details')
            ->map(fn (mixed $details): array => (array) json_decode((string) $details, true))->all());
    }

    /** #513, Auflage 1519: Der Abschluss zieht laufende Unterschriften zurück, abgelegte bleiben. */
    public function test_abschluss_zieht_laufende_zurueck_und_laesst_abgelegte(): void
    {
        $this->sendBoth();
        $stored = $this->request('form');
        $running = $this->request('special_needs');
        $admin = $this->signIn('admin');
        // die Rückseite zählt nie mit (Auflage 1527)
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('round.running_signatures_count', 1));
        $this->fake->sign((string) $stored->provider_document_id);
        app(SignatureWorkflow::class)->poll($stored);
        $stored->refresh();
        $this->assertSame('stored', $stored->status);
        $this->fake->sign((string) $running->provider_document_id, all: false);
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('round.running_signatures_count', 0));

        $this->closeRound()->assertSessionHasNoErrors();

        $running->refresh();
        $this->assertSame('withdrawn', $running->status);
        $this->assertNotNull($running->round_ended_at);
        $this->assertNotNull($running->remote_deleted_at);
        $this->assertContains('withdraw:'.$running->provider_document_id, $this->fake->calls);
        $this->assertFalse($this->fake->exists((string) $running->provider_document_id));
        $before = $stored->getAttributes();
        $this->assertSame($before, $stored->refresh()->getAttributes());
        $this->assertSame(1, SignedDocument::query()->where('signature_request_id', $stored->id)->count());

        $withdrawn = $this->eventDetails('signatures.withdrawn');
        $this->assertCount(1, $withdrawn);
        $this->assertSame('round_closed', $withdrawn[0]['reason']);
        $this->assertTrue(DB::table('security_events')->where('action', 'signatures.withdrawn')->where('actor_id', $admin->id)->exists());
    }

    /** Beim Dienst schon fertig unterschrieben, hier noch nicht abgeglichen: abholen statt löschen, auch nach einem Fehler. */
    public function test_abschluss_holt_eben_fertig_unterschriebene_ab(): void
    {
        $this->sendBoth();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        $this->fake->sign((string) $form->provider_document_id);
        $this->fake->sign((string) $special->provider_document_id);
        $this->signIn('admin');
        $this->fake->failNext('status', 'rate_limited');

        $this->closeRound()->assertSessionHasNoErrors();
        $this->assertSame(1, SignatureRequest::query()->where('status', 'stored')->count());
        $this->assertSame(1, SignatureRequest::query()->where('status', 'withdrawn')->whereNull('remote_deleted_at')->count());

        $this->travel(SignatureWorkflow::pollMinutes() + 1)->minutes();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        foreach ([$form, $special] as $request) {
            $this->assertSame('stored', $request->refresh()->status);
            $this->assertNull($request->withdrawn_at);
            $this->assertNull($request->round_ended_at);
            $this->assertSame(1, SignedDocument::query()->where('signature_request_id', $request->id)->count());
        }
        $this->assertCount(2, $this->eventDetails('signatures.restored'));
    }

    /** Unterschrieben zwischen Nachlesen und Zurückziehen: Der Dienst meldet einen Konflikt, das Dokument bleibt erhalten. */
    public function test_unterschrift_waehrend_des_zurueckziehens_bleibt_erhalten(): void
    {
        $this->sendBoth();
        $form = $this->request('form');
        $workflow = new SignatureWorkflow($this->interceptingService(fn () => null, function (string $documentId): void {
            $this->fake->sign($documentId);
        }), app(FormPdf::class));
        Queue::fake();
        DB::transaction(fn () => $workflow->endRound($this->round, 'round_closed'));
        $workflow->deleteRemote($form->refresh());

        $this->assertSame('completed', $form->refresh()->status);
        $this->assertTrue($this->fake->exists((string) $form->provider_document_id));
    }

    /** #989: eben fertig unterschrieben, die Registry weiss es noch nicht */
    #[TestWith(['/zurueckziehen', SignedMeanwhile::MESSAGE])]
    #[TestWith(['/erneut-senden', 'Formular: '.SignedMeanwhile::MESSAGE])]
    public function test_fertig_unterschriebenes_dokument_wird_beim_zurueckziehen_uebernommen(string $action, string $message): void
    {
        $base = '/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular';
        $this->sendBoth();
        $form = $this->request('form');
        $this->fake->sign((string) $form->provider_document_id);
        $this->signIn('editor');
        $this->post($base.$action)->assertSessionHasErrors(['signature' => $message]);
        $this->assertSame('stored', $form->refresh()->status);
        $this->assertTrue(SignedDocument::query()->where('signature_request_id', $form->id)->exists());
        $this->assertFalse(DB::table('security_events')->where('action', 'signatures.withdrawn')->exists());
        $this->assertSame(1, SignatureRequest::query()->where('transition_student_id', $this->student->id)->where('document_kind', 'form')->count());
    }

    /** #989: Papier bestätigen, während die letzte Person digital unterschreibt; ohne Recht für die Beilage bleibt die Meldung neutral */
    public function test_papier_bestaetigen_loescht_kein_fertig_unterschriebenes_dokument(): void
    {
        $this->sendBoth();
        $special = $this->request('special_needs');
        $this->fake->sign((string) $special->provider_document_id);
        $this->giveHandoverConsent($this->student);
        try {
            app(PaperConfirmation::class)->confirm(TransitionStudent::query()->findOrFail($this->student->id), $this->signIn('editor'), 'code');
            $this->fail('Papier bestätigt');
        } catch (ValidationException $e) {
            $this->assertStringNotContainsString('Deepsign', $e->getMessage());
        }
        $this->assertSame('stored', $special->refresh()->status);
        $this->assertNull(TransitionForm::query()->firstOrFail()->paper_signature_confirmed_at);
    }

    /** Gilt das Dokument nicht mehr (neuer Stand des Formulars, von Hand zurückgezogen), wird es gelöscht statt abgeholt. */
    public function test_ueberholtes_dokument_wird_nicht_wieder_aufgenommen(): void
    {
        $this->sendBoth();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        $this->fake->sign((string) $form->provider_document_id);
        $workflow = app(SignatureWorkflow::class);
        $workflow->withdraw($special, $this->signIn('editor'));
        Queue::fake();
        DB::transaction(fn () => $workflow->endRound($this->round, 'round_closed'));
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->forceFill(['submitted_at' => now()->addMinute()])->save();
        $workflow->deleteRemote($form->refresh());

        foreach ([$form, $special] as $request) {
            $this->assertSame('withdrawn', $request->refresh()->status);
            $this->assertNotNull($request->remote_deleted_at);
        }
        $this->assertSame(0, SignedDocument::query()->count());
    }

    /**
     * Beim Dienst fertig unterschrieben, aber hier nicht mehr gültig: Papier zählt je Dokument, dazu Dauer und Löschfrist.
     *
     * @param  string|null  $stored  Dokumentart, die trotzdem abgeholt wird
     */
    #[DataProvider('restoreLimits')]
    public function test_abholen_nach_dem_ende_nur_wenn_das_dokument_noch_gilt(string $case, ?string $stored): void
    {
        if ($case === 'loeschfrist_vorbei') {
            // mit Stichtag 1. August enden beide Fristen am selben Tag
            config(['registry.school_year.cutoff' => '08-15']);
        }
        $this->sendBoth();
        $workflow = app(SignatureWorkflow::class);
        Queue::fake();
        $requests = [$this->request('form'), $this->request('special_needs')];
        DB::transaction(fn () => $workflow->endRound($this->round->refresh(), 'round_closed'));
        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
        match ($case) {
            'rueckseite_papier' => $form->forceFill(['paper_signature_confirmed_at' => now()])->save(),
            'formular_papier' => $form->forceFill(['form_paper_confirmed_at' => now()])->save(),
            'nach_sieben_tagen' => $this->travel(8)->days(),
            'loeschfrist_vorbei' => $this->afterSpecialNeedsRetention(),
            default => null,
        };
        foreach ($requests as $request) {
            $this->fake->sign((string) $request->provider_document_id);
            $workflow->deleteRemote($request->refresh());
            $kept = $case === 'gueltig' || $request->document_kind === $stored;
            $this->assertSame($kept ? 'completed' : 'withdrawn', $request->refresh()->status, $request->document_kind);
            $this->assertSame($kept, $request->remote_deleted_at === null);
        }
    }

    private function afterSpecialNeedsRetention(): void
    {
        $this->travelTo(Carbon::parse($this->round->school_year_start.'-11-01 08:00'));
        SignatureRequest::query()->update(['round_ended_at' => now(), 'sent_at' => now()]);
        // der Stand des Fake-Treibers läuft nach 30 Tagen ab: neu setzen
        foreach (SignatureRequest::query()->pluck('provider_document_id') as $id) {
            Cache::put('signature-fake:'.$id, ['status' => 'in_progress', 'signees' => []], now()->addDay());
        }
        TransitionForm::query()->update(['submitted_at' => now()]);
    }

    /** @return array<string, array{string, string|null}> */
    public static function restoreLimits(): array
    {
        return [
            'gültig' => ['gueltig', null],
            'Beilage «Fördermassnahmen» auf Papier' => ['rueckseite_papier', 'form'],
            'Formular auf Papier' => ['formular_papier', 'special_needs'],
            'mehr als sieben Tage' => ['nach_sieben_tagen', null],
            'Löschfrist der Beilage «Fördermassnahmen» vorbei' => ['loeschfrist_vorbei', 'form'],
        ];
    }

    /** Beim Dienst verschwunden oder Löschfrist vorbei: beenden statt endlos versuchen bzw. verspätet ablegen. */
    public function test_abholen_endet_ohne_dokument_oder_nach_der_loeschfrist(): void
    {
        $this->sendBoth();
        $workflow = app(SignatureWorkflow::class);
        Queue::fake();
        $form = $this->request('form');
        $special = $this->request('special_needs');
        foreach ([$form, $special] as $request) {
            $this->fake->sign((string) $request->provider_document_id);
            $workflow->poll($request);
            $this->assertSame('completed', $request->status);
        }
        $this->fake->failNext('download', 'not_found');
        $workflow->fetch($form);
        $this->assertSame(['expired', 'not_found'], [$form->refresh()->status, $form->failure_code]);
        $this->assertNotNull($form->remote_deleted_at);
        $this->assertNull($form->next_poll_at);

        $this->travelTo(Carbon::parse($this->round->school_year_start.'-11-01 08:00'));
        $workflow->fetch($special);
        $this->assertSame(['expired', 'retention_ended'], [$special->refresh()->status, $special->failure_code]);
        $workflow->deleteRemote($special);
        $this->assertNotNull($special->refresh()->remote_deleted_at);
        $this->assertSame(0, SignedDocument::query()->count());
    }

    /** Fertig unterschrieben, aber nicht abholbar: täglich weiter, nie aufgeben (Auflage 1528). */
    public function test_abholen_wird_nicht_aufgegeben(): void
    {
        config(['registry.signature.max_attempts' => 1]);
        $this->sendBoth();
        $form = $this->request('form');
        $this->fake->sign((string) $form->provider_document_id);
        $this->fake->failNext('download', 'unreachable');
        app(SignatureWorkflow::class)->poll($form);
        $this->assertSame('completed', $form->refresh()->status);
        $this->assertTrue($form->next_poll_at?->isFuture());

        $this->travel(25)->hours();
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('stored', $form->refresh()->status);
    }

    /** Der Abschluss hängt nie am Dienst; Zurückziehen und Löschen folgen mit dem Abgleich, auch nach vielen Fehlern (1528). */
    public function test_abschluss_gelingt_ohne_erreichbaren_dienst(): void
    {
        config(['registry.signature.max_attempts' => 2]);
        $this->sendBoth();
        $this->signIn('admin');
        Queue::fake();
        $this->closeRound()->assertSessionHasNoErrors();
        $this->assertTrue($this->round->refresh()->isClosed());
        $form = $this->request('form');
        $this->assertSame('withdrawn', $form->status);

        $workflow = app(SignatureWorkflow::class);
        foreach (['status', 'withdraw', 'delete'] as $method) {
            $this->fake->failNext($method, 'unreachable');
            $workflow->deleteRemote($form->refresh());
            $this->assertNull($form->refresh()->remote_deleted_at);
            $this->assertNotNull($form->next_poll_at);
        }
        $this->assertSame(2, $form->attempts);
        $this->assertCount(1, $this->eventDetails('signatures.sync_failed'));
        $this->assertTrue($this->fake->exists((string) $form->provider_document_id));

        $workflow->deleteRemote($form);
        $this->assertNotNull($form->refresh()->remote_deleted_at);
        $this->assertFalse($this->fake->exists((string) $form->provider_document_id));
    }

    /** Ohne Abschluss endet der Übertritt mit dem Beginn des Sek-Schuljahres; der Abgleich zieht zurück. */
    public function test_beginn_des_sek_schuljahres_zieht_laufende_zurueck(): void
    {
        $this->sendBoth();
        $form = $this->request('form');
        $this->round->refresh()->forceFill(['access_ends_on' => now()->addDays(3)->toDateString()])->save();
        $this->travelTo($this->round->accessEndsAt()->subMinute());
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('sent', $form->refresh()->status);

        $this->travelTo($this->round->accessEndsAt());
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('withdrawn', $form->refresh()->status);
        $this->assertNotNull($form->remote_deleted_at);
        $this->assertSame('withdrawn', $this->request('special_needs')->status);
        $this->assertSame(['round_ended', 'round_ended'], array_column($this->eventDetails('signatures.withdrawn'), 'reason'));
        $this->assertFalse($this->round->refresh()->isClosed());

        // danach sendet auch die Verwaltung nichts mehr
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')
            ->assertSessionHasErrors(['signature' => 'Formular: '.SignatureWorkflow::ROUND_NOT_OPEN]);
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertCount(2, $this->eventDetails('signatures.withdrawn'));
        $this->assertCount(2, $this->fake->created);
    }

    /** Vorbereitete Einschulung: nichts senden, eine laufende Unterschrift bleibt dabei erhalten. */
    public function test_erneut_senden_ausserhalb_offener_einschulung_laesst_laufende_stehen(): void
    {
        $this->sendBoth();
        $form = $this->request('form');
        $this->round->refresh()->forceFill(['status' => RoundStatus::Draft])->save();
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')->assertSessionHasErrors('signature');
        $this->artisan('registry:signaturen-abgleichen')->assertSuccessful();
        $this->assertSame('sent', $form->refresh()->status);

        $result = app(SignatureWorkflow::class)->initiate(TransitionStudent::query()->findOrFail($this->student->id), ['form'], User::query()->firstOrFail(), $this->teacher);
        $this->assertSame([], $result['created']);
        $this->assertSame(['form' => [SignatureWorkflow::ROUND_NOT_OPEN]], $result['problems']);
    }

    /** Zwischen Auftrag und Versand endet der Übertritt: Es geht nichts hinaus. */
    public function test_versand_prueft_offene_einschulung_erneut(): void
    {
        $this->sendBoth(fakeQueue: true);
        $form = $this->request('form');
        $this->assertSame('prepared', $form->status);
        $this->travelTo($this->round->refresh()->accessEndsAt());

        (new SendSignatureRequest($form->id, $form->organization_id))->handle(app(SignatureWorkflow::class));

        $form->refresh();
        $this->assertSame('failed', $form->status);
        $this->assertSame('round_not_open', $form->failure_code);
        $this->assertSame([], $this->fake->created);
    }

    /** Abschluss, während der Versand beim Dienst anlegt: Das neue Dokument wird dort zurückgezogen und gelöscht. */
    public function test_abschluss_waehrend_versand_raeumt_neues_dokument_auf(): void
    {
        $this->sendBoth(fakeQueue: true);
        $form = $this->request('form');
        $this->app->instance(SignatureService::class, $this->interceptingService(function (): void {
            app(RoundClosing::class)->close($this->round->refresh());
        }));

        (new SendSignatureRequest($form->id, $form->organization_id))->handle(app(SignatureWorkflow::class));

        $this->assertSame('withdrawn', $form->refresh()->status);
        $created = collect($this->fake->calls)->first(fn (string $c): bool => str_starts_with($c, 'create:'));
        $this->assertIsString($created);
        $documentId = substr($created, strlen('create:'));
        $this->assertContains('withdraw:'.$documentId, $this->fake->calls);
        $this->assertFalse($this->fake->exists($documentId));
        // der zweite, noch nicht übernommene Auftrag wird nicht mehr versendet
        $other = $this->request('special_needs');
        $this->assertSame('withdrawn', $other->status);
        (new SendSignatureRequest($other->id, $other->organization_id))->handle(app(SignatureWorkflow::class));
        $this->assertCount(1, $this->fake->created);
    }

    public function test_recht_signature_requests_write_nur_editor_und_admin(): void
    {
        foreach (['editor' => true, 'admin' => true, 'reader' => false, 'school_head' => false, 'special_needs' => false] as $role => $allowed) {
            $user = User::factory()->role($role)->create();
            $this->assertSame($allowed, $user->can('signature_requests.write'), $role);
        }
        $this->assertSame(SignatureSignee::ROLES, ['teacher', 'guardian', 'secondary_teacher', 'school_head']);
    }
}
