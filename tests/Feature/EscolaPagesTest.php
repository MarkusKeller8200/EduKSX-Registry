<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Escola\ConnectorsEscolaClient;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaClient;
use App\Escola\EscolaSetup;
use App\Escola\EscolaTransfers;
use App\Escola\FakeEscolaClient;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Escola › Übersicht, Personenzuordnung, Übertragungsprotokoll und Schnittstellenstatus (#1001, #1002, Auflagen 2580–2583).
 * Nur der Fake-Treiber und erfundene Daten.
 */
final class EscolaPagesTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const K4_MARKER = 'ERFUNDENER-K4-INHALT';

    private const PAGES = ['/verwaltung/escola/zuordnung', '/verwaltung/escola/protokoll', '/verwaltung/escola/status'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        $this->createClassWithStudents();
        $this->app->instance(EscolaClient::class, new FakeEscolaClient(EscolaAllowlist::fromConfig()));
    }

    /**
     * Formular und Rückseite signiert abgelegt (wie nach #16), Rückseite mit dem K4-Schlüssel; optional auch der ZE2 als
     * eigenes Dokument (ohne Formular der Sekundarschule bei Nichteinigung, #124).
     *
     * @param  list<string>  $kinds
     */
    private function storedDocuments(?TransitionStudent $student = null, array $kinds = [SignatureRequest::KIND_FORM, SignatureRequest::KIND_SPECIAL_NEEDS]): void
    {
        $student ??= $this->student;
        foreach ($kinds as $kind) {
            $pdf = "%PDF-1.4\n% erfundenes signiertes Testdokument {$kind}"
                .($kind === SignatureRequest::KIND_SPECIAL_NEEDS ? ' '.self::K4_MARKER : '')."\n%%EOF\n";
            $request = new SignatureRequest;
            $request->forceFill([
                'transition_student_id' => $student->id,
                'document_kind' => $kind,
                'status' => 'stored',
                'provider' => 'fake',
                'initiated_by_type' => 'user',
                'sent_at' => now(),
                'completed_at' => now(),
                'stored_at' => now(),
                'signed_sha256' => hash('sha256', $pdf),
                'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION,
            ])->save();
            $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
            $document->setPdf($pdf, SignedDocument::keyRefFor($kind));
            $document->save();
        }
    }

    private function linked(int $escolaId = 650): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->student->forceFill(['escola_student_id' => $escolaId, 'escola_link_confirmed_at' => now(), 'escola_link_confirmed_by_id' => $admin->id])->save();
    }

    private function documentOf(TransitionStudent $student, string $kind): SignedDocument
    {
        return SignedDocument::query()->withoutContent()
            ->whereHas('request', fn ($q) => $q->where('transition_student_id', $student->id)->where('document_kind', $kind))->firstOrFail();
    }

    /** @param  array<string, mixed>  $values */
    private function transferAttempt(string $kind, array $values = [], ?TransitionStudent $student = null): EscolaTransfer
    {
        $student ??= $this->student;

        return EscolaTransfer::query()->create($values + [
            'transition_student_id' => $student->id,
            'signed_document_id' => $this->documentOf($student, $kind)->id,
            'document_kind' => $kind,
            'escola_student_id' => 650,
            'dry_run' => false,
            'status' => 'failed',
            'error_code' => 'folder_missing',
            'performed_at' => now(),
        ]);
    }

    private function assertState(string $state): void
    {
        $this->get('/verwaltung/escola')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('students', 1)->where('students.0.state', $state));
    }

    public function test_seiten_nur_mit_recht_und_frischem_zweitem_faktor(): void
    {
        foreach (self::PAGES as $url) {
            $this->get($url)->assertRedirect('/anmelden');
        }
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            foreach (self::PAGES as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->signIn('admin');
        foreach (self::PAGES as $url) {
            $this->get($url)->assertOk();
        }
        $this->travel(11)->minutes();
        foreach (self::PAGES as $url) {
            $this->get($url)->assertRedirect('/admin/bestaetigen');
        }
    }

    public function test_ausgeschaltete_uebertragung_ohne_seiten(): void
    {
        config(['registry.features.escola_transfer' => false]);
        $this->signIn('admin');
        foreach (self::PAGES as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_stand_je_person_in_der_uebersicht(): void
    {
        $this->signIn('admin');
        $this->storedDocuments(kinds: [SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION]);
        $this->assertState('without_link');
        $this->linked();
        $this->assertState('ready');

        // ein gescheiterter Probelauf ist keine gescheiterte Übertragung
        $this->transferAttempt('form', ['dry_run' => true]);
        $this->assertState('ready');
        $this->transferAttempt('form', ['performed_at' => now()->subHour()]);
        $this->assertState('failed');

        // später gelungen: der alte Fehler zählt nicht mehr
        $this->transferAttempt('form', ['status' => 'succeeded', 'error_code' => null, 'escola_file_id' => 9]);
        $this->documentOf($this->student, 'form')->forceFill(['transferred_at' => now()])->save();
        $this->assertState('partial');
        $this->documentOf($this->student, 'ze2')->forceFill(['transferred_at' => now()])->save();
        $this->assertState('transferred');
    }

    public function test_beilage_veraendert_den_stand_nicht(): void
    {
        $this->signIn('admin');
        $this->storedDocuments();
        $this->linked();
        $this->documentOf($this->student, 'form')->forceFill(['transferred_at' => now()])->save();
        $this->transferAttempt('special_needs');
        $this->assertState('transferred');

        $this->get('/verwaltung/escola/protokoll')->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 0)->where('total', 0));
        $this->get('/verwaltung/escola/status')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('last_failure', null)->where('recent.failed', 0));
    }

    public function test_zuordnung_zeigt_offene_und_bestaetigte(): void
    {
        $this->signIn('admin');
        $this->linked();
        $entering = TransitionStudent::query()->entering()->count();
        $this->get('/verwaltung/escola/zuordnung?einschulung='.$this->student->transition_round_id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('verwaltung/escola/zuordnung')
                ->where('round.id', $this->student->transition_round_id)
                ->has('students', $entering)
                ->where('students', fn ($students): bool => collect($students)->whereNotNull('confirmed_at')->pluck('escola_student_id')->all() === [650]));

        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->get('/verwaltung/escola/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page->has('students', $entering - 1));
        $this->get('/verwaltung/escola/zuordnung?einschulung=unbekannt')->assertOk();
    }

    public function test_protokoll_filter_und_ohne_namen_wenn_nicht_eintretend(): void
    {
        $this->signIn('admin');
        $this->storedDocuments();
        $batch = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $this->transferAttempt('form', ['dry_run' => true, 'status' => 'succeeded', 'error_code' => null]);
        $this->transferAttempt('form', ['batch_id' => $batch]);
        $this->transferAttempt('form', ['status' => 'succeeded', 'error_code' => null, 'escola_file_id' => 9]);
        $url = '/verwaltung/escola/protokoll';

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 3)->where('entries.0.student.id', $this->student->id));
        foreach (['ergebnis=probelauf' => 'succeeded', 'ergebnis=fehlgeschlagen' => 'failed', 'ergebnis=uebertragen' => 'succeeded'] as $query => $status) {
            $this->get($url.'?'.$query)->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 1)->where('entries.0.status', $status));
        }
        $this->get($url.'?ergebnis=fehlgeschlagen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entries.0.error', 'Der Zielordner fehlt im Escola-Dossier.')->where('entries.0.in_batch', true));
        $this->get($url.'?ergebnis=anderes')->assertSessionHasErrors('ergebnis');

        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('entries.0.student', null));
    }

    public function test_status_nennt_was_fehlt_aber_nie_werte(): void
    {
        config([
            'registry.escola.folder_transition' => '',
            'registry.escola.folder_special_needs' => 'Ordner-Erfunden',
            'registry.escola.connector_url' => 'https://connector.example',
            'registry.escola.connector_api_key' => 'erfundener-schluessel-4711',
        ]);
        $this->signIn('admin');
        foreach (['/verwaltung/escola', ...self::PAGES] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertStringNotContainsString('erfundener-schluessel-4711', (string) $response->getContent());
            $this->assertStringNotContainsString('connector.example', (string) $response->getContent());
        }
        $this->get('/verwaltung/escola/status')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('setup.driver', 'fake')
            ->where('setup.problems.0.detail', 'ESCOLA_FOLDER_TRANSITION')
            ->where('folders.0.ready', false)->where('folders.1.ready', true));
    }

    /** Protokoll je Lauf neben dem Ergebnis des Laufs verriete eine Beilage: ohne Recht dafür wirkt der Filter nicht. */
    public function test_eintraege_eines_laufs_nur_mit_recht_fuer_die_beilage(): void
    {
        $admin = $this->signIn('admin');
        $this->storedDocuments();
        $batch = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $this->transferAttempt('form', ['status' => 'succeeded', 'error_code' => null, 'escola_file_id' => 9])
            ->forceFill(['status' => 'undone', 'undone_at' => now(), 'undone_by_id' => $admin->id])->save();
        $this->transferAttempt('special_needs', ['batch_id' => $batch]);
        $url = '/verwaltung/escola/protokoll?lauf='.$batch;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filter.batch', null)->where('total', 1)->where('entries.0.undone_by', $admin->name));
        $batchPage = '/verwaltung/escola/einschulungen/'.$this->student->transition_round_id.'/sammellauf';
        $this->get($batchPage)->assertInertia(fn (AssertableInertia $page) => $page->where('batch_log', false));

        // nur die Testperson «Alle Rollen» hat beide Rechte
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => ['tester@schule.example'], 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
        TestMode::personas();
        $all = User::query()->where('role', User::TEST_ALL)->firstOrFail();
        $tester = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'tester@schule.example']);
        $this->actingAs($tester)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/testmodus/person/'.$all->id)->assertRedirect();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filter.batch', $batch)->has('entries', 1)->where('entries.0.label', EscolaTransfers::KIND_LABELS['special_needs']));
        $this->get($batchPage)->assertInertia(fn (AssertableInertia $page) => $page->where('batch_log', true));
    }

    public function test_einschulungen_laufende_zuerst_mit_bestaetigten_zuordnungen(): void
    {
        $this->signIn('admin');
        $this->linked();
        $later = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 3]);
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rounds', 2)
            ->where('rounds.0.id', $this->student->transition_round_id)->where('rounds.0.current', true)->where('rounds.0.linked', 1)
            ->where('rounds.1.id', $later->id)->where('rounds.1.current', false)
            // nie einzeln: verriete eine offene Beilage
            ->missing('rounds.0.progress.partial')->missing('rounds.0.progress.pending'));
    }

    public function test_protokoll_blaettert(): void
    {
        $this->signIn('admin');
        $this->storedDocuments(kinds: [SignatureRequest::KIND_FORM]);
        for ($i = 0; $i < 51; $i++) {
            $this->transferAttempt('form', ['performed_at' => now()->subMinutes($i)]);
        }
        $this->get('/verwaltung/escola/protokoll')->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 50)->where('page_count', 2));
        $this->get('/verwaltung/escola/protokoll?page=2')->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 1)->where('total', 51));
    }

    public function test_andere_schule_nie_sichtbar(): void
    {
        $this->signIn('admin');
        Organization::run('01937a00-0000-7000-8000-0000000000c3', function (): void {
            $round = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 2]);
            $class = TransitionClass::factory()->create(['transition_round_id' => $round->id]);
            $foreign = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Fremdschule']);
            $this->storedDocuments($foreign, [SignatureRequest::KIND_FORM]);
            $this->transferAttempt('form', student: $foreign);
        });
        $this->get('/verwaltung/escola/protokoll')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 0));
        $this->get('/verwaltung/escola/status')->assertInertia(fn (AssertableInertia $page) => $page->where('recent.failed', 0)->where('last_failure', null));
        $this->get('/verwaltung/escola/zuordnung')->assertDontSee('Fremdschule')->assertInertia(fn (AssertableInertia $page) => $page->has('rounds', 1));
        $this->get('/verwaltung/escola')->assertDontSee('Fremdschule');
    }

    public function test_einrichtung_nennt_verbindung_und_freigabeliste(): void
    {
        config(['registry.escola.connector_url' => '', 'registry.escola.connector_api_key' => '', 'registry.escola.write_allowlist' => []]);
        $setup = EscolaSetup::for(new ConnectorsEscolaClient('https://connector.example', 'erfunden', EscolaAllowlist::fromConfig()));
        $details = array_column($setup['problems'], 'detail');
        $this->assertContains('ESCOLA_CONNECTOR_URL, ESCOLA_CONNECTOR_API_KEY', $details);
        $this->assertContains('REGISTRY_ESCOLA_WRITE_ALLOWLIST', $details);
    }
}
