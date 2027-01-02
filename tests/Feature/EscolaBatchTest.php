<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaBatch;
use App\Escola\EscolaClient;
use App\Escola\EscolaRoundProgress;
use App\Escola\FakeEscolaClient;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Assistant\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Escola-Sammellauf je Einschulung (#116, Plan P4, Datenschutz-Auflagen 270–273). Testliste des Issues: Probelauf über
 * alle Kinder, Abbrechen, Rückgängig je Kind. Nur Fake-Treiber, nur erfundene Daten.
 */
final class EscolaBatchTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const PASSWORD = 'erfundenes-escola-passwort-9';

    /** erlaubte Felder je Kind (Auflage 273) */
    private const STEP_KEYS = ['student_id', 'name', 'class_name', 'outcome', 'error_code', 'error', 'fatal', 'finished', 'expires_at'];

    private FakeEscolaClient $fake;

    private TransitionStudent $second;

    private TransitionStudent $third;

    /** @var list<string> */
    private array $logs = [];

    /** @var list<TestResponse<Response>> */
    private array $responses = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        $this->createClassWithStudents();
        $this->second = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->third = $this->foreignStudent;
        $this->fake = new FakeEscolaClient(EscolaAllowlist::fromConfig());
        $this->app->instance(EscolaClient::class, $this->fake);
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logs[] = $event->message.' '.json_encode($event->context);
        });
        // Auflage 278: der zweite Faktor muss bis zum Ende der Escola-Anmeldung (15 Minuten) frisch bleiben; die Tests
        // prüfen den Lauf, die Frische selbst prüft test_start_mit_zu_kurzer_frische_des_zweiten_faktors
        config(['registry.accounts.step_up_minutes' => 16]);
    }

    /** Planstand des Laufs (liegt im Cache unter der Kennung des Laufs, nicht in der Sitzung). */
    private function state(string $batch): ?array
    {
        $state = Cache::get(EscolaBatch::stateKey($batch));

        return is_array($state) ? $state : null;
    }

    private function storedDocuments(TransitionStudent $student, bool $transferred = false): void
    {
        foreach ([SignatureRequest::KIND_FORM, SignatureRequest::KIND_SPECIAL_NEEDS] as $kind) {
            $pdf = "%PDF-1.4\n% erfundenes signiertes Testdokument {$kind}\n%%EOF\n";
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
            ])->save();
            $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
            $document->setPdf($pdf, SignedDocument::keyRefFor($kind));
            if ($transferred) {
                $document->forceFill(['transferred_at' => now()]);
            }
            $document->save();
        }
        $this->giveHandoverConsent($student);
    }

    private function link(TransitionStudent $student, int $escolaId): void
    {
        $admin = User::query()->where('role', 'admin')->first();
        $student->forceFill(['escola_student_id' => $escolaId, 'escola_link_confirmed_at' => now(), 'escola_link_confirmed_by_id' => $admin?->id])->save();
    }

    /** Bärtschi (650) und Testerin (649) bereit; Fremdklasse ohne Dokumente. */
    private function twoReady(): void
    {
        $this->storedDocuments($this->student);
        $this->storedDocuments($this->second);
        $this->link($this->student, 650);
        $this->link($this->second, 649);
    }

    private function escolaLogin(): string
    {
        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/code', ['code' => FakeEscolaClient::CODE])->assertSessionHasNoErrors();

        return (string) $this->fake->lastToken;
    }

    private function page(): string
    {
        return '/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf';
    }

    /** @return TestResponse<Response> */
    private function send(string $url, array $data = []): TestResponse
    {
        $response = $this->postJson($url, $data);
        $this->responses[] = $response;

        return $response;
    }

    private function start(): string
    {
        return (string) $this->send($this->page())->assertOk()->json('batch_id');
    }

    /** @return TestResponse<Response> */
    private function step(string $batch, TransitionStudent $student, string $step = 'probelauf'): TestResponse
    {
        return $this->send('/verwaltung/escola/sammellauf/'.$batch.'/kinder/'.$student->id.'/'.$step);
    }

    /** @return list<array<string, mixed>> */
    private function securityEvents(string $action): array
    {
        return DB::table('security_events')->where('action', $action)->get()->map(fn ($row): array => (array) $row)->all();
    }

    private function realUploads(): int
    {
        return collect($this->fake->uploads)->where('dry_run', false)->count();
    }

    public function test_nur_mit_recht_und_frischem_zweitem_faktor(): void
    {
        $this->twoReady();
        foreach (['reader', 'editor', 'school_head', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->page())->assertForbidden();
            $this->postJson($this->page())->assertForbidden();
            $this->postJson('/verwaltung/escola/sammellauf/'.$this->round->id.'/beenden')->assertForbidden();
        }
        $this->signIn('admin');
        $this->get($this->page())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/escola/sammellauf'));
        $this->escolaLogin();

        // zweiter Faktor älter als 10 Minuten: JSON 423, nichts an Escola
        config(['registry.accounts.step_up_minutes' => 10]);
        $this->travel(11)->minutes();
        $calls = count($this->fake->calls);
        $this->postJson($this->page())->assertStatus(423)->assertJsonPath('message', 'Bitte mit dem zweiten Faktor bestätigen.');
        $this->get($this->page())->assertRedirect('/admin/bestaetigen');
        $this->assertCount($calls, $this->fake->calls);
        $this->assertSame([], $this->securityEvents('escola.batch_started'));
    }

    public function test_plan_nur_bereite_kinder_und_gruppen(): void
    {
        $this->storedDocuments($this->student);
        $this->link($this->student, 650);
        // ohne Zuordnung
        $this->storedDocuments($this->second);
        // schon übertragen
        $done = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Fertig', 'given_name' => 'Ida']);
        $this->storedDocuments($done, transferred: true);
        $this->link($done, 120);
        // nicht eintretend (mit Dokumenten und Zuordnung)
        $gone = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Weg', 'given_name' => 'Ole']);
        $this->storedDocuments($gone);
        $this->link($gone, 649);
        $gone->forceFill(['not_entering_at' => now()])->save();
        // andere Einschulung
        $otherRound = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 2]);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $otherRound->id, 'name' => '6c']);
        $foreign = TransitionStudent::factory()->create(['transition_class_id' => $otherClass->id, 'family_name' => 'Andere', 'given_name' => 'Runde']);
        $this->storedDocuments($foreign);
        $this->link($foreign, 3);

        $this->signIn('admin');
        $this->get($this->page())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('ready', 1)
            ->where('ready.0.id', $this->student->id)
            ->has('without_link', 1)
            ->where('without_link.0.id', $this->second->id)
            ->has('without_documents', 1)
            ->where('without_documents.0.id', $this->foreignStudent->id)
            ->has('transferred', 1)
            ->where('transferred.0.id', $done->id)
            ->where('not_entering_count', 1)
            ->where('progress.label', '1 von 4 übertragen')
            ->where('batch', null));
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rounds', fn ($rounds): bool => collect($rounds)->contains(fn ($r): bool => $r['id'] === $this->round->id && $r['progress']['label'] === '1 von 4 übertragen')));

        // ohne Escola-Anmeldung kein Start
        $this->postJson($this->page())->assertStatus(409)->assertJsonPath('error_code', 'login_required');
        $this->escolaLogin();
        $this->send($this->page())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('planned', [$this->student->id]);

        // Kind ausserhalb des Plans bzw. aus anderer Einschulung
        $batch = (string) session('escola.batch.batch_id');
        $this->step($batch, $this->second)->assertStatus(409)->assertJsonPath('error_code', 'not_in_plan');
        $this->step($batch, $foreign)->assertStatus(409)->assertJsonPath('error_code', 'not_in_plan');
        $this->step($batch, $gone)->assertStatus(409);
        $this->assertSame([], $this->fake->uploads);
    }

    public function test_probelauf_schreibt_nichts_und_setzt_vermerk(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();

        $this->step($batch, $this->student)->assertOk()
            ->assertJsonPath('outcome', 'ok')
            ->assertJsonPath('fatal', false)
            ->assertJsonPath('finished', false)
            ->assertJsonPath('name', 'Bärtschi Zoë')
            ->assertJsonPath('class_name', '6a');
        $this->assertTrue(collect($this->fake->uploads)->every(fn (array $u): bool => $u['dry_run'] === true));
        $this->assertSame([], $this->fake->storedFiles(650, 64));
        $this->assertIsArray(session('escola.dry_runs.'.$this->student->id));
        $this->assertSame(2, EscolaTransfer::query()->where('batch_id', $batch)->where('dry_run', true)->count());
        $this->assertSame(0, SignedDocument::query()->whereNotNull('transferred_at')->count());
    }

    public function test_uebertragen_nur_nach_freigabe_und_mit_vermerk(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();

        // ohne Freigabe: falsche Phase; Freigabe erst nach dem Probelauf aller Kinder
        $this->step($batch, $this->student, 'uebertragen')->assertStatus(409)->assertJsonPath('error_code', 'wrong_phase');
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertStatus(409)->assertJsonPath('error_code', 'not_finished');
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben')->assertStatus(422);
        // andere Kennung des Laufs
        $this->send('/verwaltung/escola/sammellauf/'.$this->round->id.'/freigeben', ['confirm' => true])->assertStatus(409)->assertJsonPath('error_code', 'batch_unknown');
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk()
            ->assertJsonPath('planned', [$this->student->id, $this->second->id]);
        $this->assertCount(1, $this->securityEvents('escola.batch_confirmed'));

        // Vermerk fehlt (z. B. abgelaufen) → übersprungen
        session()->forget('escola.dry_runs.'.$this->student->id);
        $this->step($batch, $this->student, 'uebertragen')->assertOk()
            ->assertJsonPath('outcome', 'skipped')
            ->assertJsonPath('error_code', 'dry_run_missing')
            ->assertJsonPath('fatal', false);
        $this->assertSame(0, $this->realUploads());
    }

    public function test_ganzer_lauf_meldet_nach_dem_letzten_kind_ab(): void
    {
        $this->twoReady();
        $admin = $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk();

        $this->step($batch, $this->student, 'uebertragen')->assertOk()->assertJsonPath('outcome', 'ok')->assertJsonPath('finished', false);
        $this->assertTrue($this->fake->isActive($token), 'eine Anmeldung für den ganzen Lauf');
        $this->step($batch, $this->second, 'uebertragen')->assertOk()->assertJsonPath('outcome', 'ok')->assertJsonPath('finished', true)
            ->assertJsonPath('expires_at', null);

        // Dateien in Escola, eine Anmeldung, danach abgemeldet, Sperre frei
        $this->assertSame(['Uebertritt-Formular-signiert.pdf'], $this->fake->storedFiles(650, 64));
        $this->assertSame(['Uebertritt-Rueckseite-signiert.pdf'], $this->fake->storedFiles(649, 65));
        $this->assertSame(1, collect($this->fake->calls)->filter(fn (string $c): bool => $c === 'login')->count());
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertTrue(Cache::lock(EscolaBatch::lockName($this->round->id), 10)->get(), 'Sperre freigegeben');

        // Kennung des Laufs im Protokoll und in den Ereignissen
        $this->assertSame(4, EscolaTransfer::query()->where('batch_id', $batch)->where('dry_run', false)->where('status', 'succeeded')->count());
        $this->assertSame(0, EscolaTransfer::query()->whereNull('batch_id')->count());
        $transferred = $this->securityEvents('escola.transferred');
        $this->assertCount(2, $transferred);
        foreach ($transferred as $event) {
            $this->assertStringContainsString($batch, (string) $event['details']);
            $this->assertSame($admin->id, $event['actor_id']);
        }
        $logout = $this->securityEvents('escola.logout');
        $this->assertStringContainsString('batch_finished', (string) end($logout)['details']);

        // Ereignisse des Laufs nur mit Einschulung, Kennung, Zählern und Grund (Auflage 273)
        foreach (['escola.batch_started', 'escola.batch_confirmed', 'escola.batch_ended'] as $action) {
            $events = $this->securityEvents($action);
            $this->assertCount(1, $events, $action);
            $details = (string) $events[0]['details'];
            $this->assertStringContainsString($this->round->id, $details);
            $this->assertStringContainsString($batch, $details);
            foreach ([$this->student, $this->second] as $student) {
                $this->assertStringNotContainsString($student->id, $details);
                $this->assertStringNotContainsString($student->family_name, $details);
            }
        }
        $this->assertStringContainsString('"reason":"finished"', (string) $this->securityEvents('escola.batch_ended')[0]['details']);

        $this->assertResponsesClean($token);
    }

    public function test_folder_missing_ueberspringt_kind_lauf_geht_weiter(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->fake->failNext('folder', 'folder_missing');
        $this->step($batch, $this->student)->assertOk()
            ->assertJsonPath('outcome', 'failed')
            ->assertJsonPath('error_code', 'folder_missing')
            ->assertJsonPath('error', 'Der Zielordner fehlt im Escola-Dossier.')
            ->assertJsonPath('fatal', false);
        $this->assertTrue($this->fake->isActive($token));
        $this->step($batch, $this->second)->assertOk()->assertJsonPath('outcome', 'ok');

        // nur das gelungene Kind wird übertragen
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk()
            ->assertJsonPath('planned', [$this->second->id]);
        $this->step($batch, $this->student, 'uebertragen')->assertStatus(409)->assertJsonPath('error_code', 'not_in_plan');
        $this->step($batch, $this->second, 'uebertragen')->assertOk()->assertJsonPath('finished', true);
        $this->assertSame(2, $this->realUploads());
    }

    /** Ohne Recht auf Nationalität und Erstsprache bleibt das Kind übersprungen (#322, Auflage 1357). */
    public function test_ohne_recht_fuer_das_formular_uebersprungen(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $roles = (array) config('eduksx.access.roles');
        config(['eduksx.access.roles' => array_map(fn (mixed $rights): array => array_values(array_diff((array) $rights, ['transition_students.read_protected'])), $roles)]);
        $this->step($batch, $this->student)->assertOk()->assertJsonPath('outcome', 'skipped')->assertJsonPath('error_code', 'form_right_missing')->assertJsonPath('fatal', false);
        $this->assertSame([], $this->fake->uploads);
    }

    public function test_teilweise_uebertragen_wenn_zweites_dokument_scheitert(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk();
        // Ordner der Rückseite fehlt inzwischen: Formular übertragen, Rückseite nicht
        $this->fake->setFolder(65, false, false, remove: true);

        $this->step($batch, $this->student, 'uebertragen')->assertOk()
            ->assertJsonPath('outcome', 'partial')
            ->assertJsonPath('error_code', 'folder_missing')
            ->assertJsonPath('fatal', false);
        $this->assertTrue($this->fake->isActive($token));
        $this->assertSame(['Uebertritt-Formular-signiert.pdf'], $this->fake->storedFiles(650, 64));
        $events = $this->securityEvents('escola.transferred');
        $this->assertCount(1, $events);
        $this->assertStringContainsString('"partial":true', (string) $events[0]['details']);
        $this->assertStringContainsString($batch, (string) $events[0]['details']);
    }

    public function test_drei_gleiche_fehler_in_folge_brechen_ab(): void
    {
        $this->twoReady();
        $this->storedDocuments($this->third);
        $this->link($this->third, 120);
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();

        $order = [$this->student, $this->second, $this->third];
        $planned = (array) $this->state($batch)['planned'];
        usort($order, fn (TransitionStudent $a, TransitionStudent $b): int => array_search($a->id, $planned, true) <=> array_search($b->id, $planned, true));
        foreach ($order as $i => $student) {
            $this->fake->failNext('folder', 'folder_missing');
            $response = $this->step($batch, $student)->assertOk()->assertJsonPath('error_code', 'folder_missing');
            $response->assertJsonPath('fatal', $i === 2);
        }
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertStringContainsString('repeated_error', (string) $this->securityEvents('escola.batch_ended')[0]['details']);
        $this->step($batch, $this->student)->assertStatus(409)->assertJsonPath('error_code', 'batch_unknown');
    }

    public function test_sichtbarer_ordner_bricht_ab_und_meldet_ab(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->fake->setFolder(64, true, false);

        $this->step($batch, $this->student)->assertOk()
            ->assertJsonPath('outcome', 'failed')
            ->assertJsonPath('error_code', 'folder_visible')
            ->assertJsonPath('fatal', true);
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $logout = $this->securityEvents('escola.logout');
        $this->assertStringContainsString('batch_error', (string) end($logout)['details']);
        $this->step($batch, $this->second)->assertStatus(409);

        // Sperre frei: nach neuer Anmeldung lässt sich ein neuer Lauf starten
        $this->fake->setFolder(64, false, false);
        $this->escolaLogin();
        $this->start();
    }

    public function test_beenden_meldet_ab_und_gibt_sperre_frei(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        // zweiter Start derselben Einschulung (gleiche Sitzung bzw. andere Person) → 409
        $this->send($this->page())->assertStatus(409)->assertJsonPath('error_code', 'batch_running');
        $this->assertFalse(Cache::lock(EscolaBatch::lockName($this->round->id), 10, 'fremd')->get());

        $this->step($batch, $this->student)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/beenden')->assertOk()->assertJsonPath('ended', true);
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertNull(session('escola.dry_runs.'.$this->student->id));
        $this->assertStringContainsString('"reason":"aborted"', (string) $this->securityEvents('escola.batch_ended')[0]['details']);
        $this->assertSame(0, $this->realUploads());

        // andere Sitzung hält die Sperre → 409
        $this->escolaLogin();
        $foreign = Cache::lock(EscolaBatch::lockName($this->round->id), 100, 'fremd');
        $this->assertTrue($foreign->get());
        $this->send($this->page())->assertStatus(409)->assertJsonPath('error_code', 'batch_running');
        $foreign->release();
        $this->start();
    }

    public function test_doppelter_schritt_ist_idempotent(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk()->assertJsonPath('outcome', 'ok');
        $dryRuns = count($this->fake->uploads);
        $this->step($batch, $this->student)->assertOk()->assertJsonPath('outcome', 'already');
        $this->assertCount($dryRuns, $this->fake->uploads);
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk();

        $this->step($batch, $this->student, 'uebertragen')->assertOk()->assertJsonPath('outcome', 'ok');
        $this->step($batch, $this->student, 'uebertragen')->assertOk()->assertJsonPath('outcome', 'already');
        $this->assertSame(2, $this->realUploads(), 'nur ein Upload je Dokument');

        // Sperre je Kind zusätzlich (z. B. Einzelseite in anderem Fenster): Kind übersprungen, Lauf geht weiter
        $lock = Cache::lock('escola-transfer:'.$this->second->id, 300);
        $this->assertTrue($lock->get());
        $this->step($batch, $this->second, 'uebertragen')->assertOk()
            ->assertJsonPath('outcome', 'skipped')
            ->assertJsonPath('error_code', 'busy')
            ->assertJsonPath('error', 'Für dieses Kind läuft gerade eine Übertragung.')
            ->assertJsonPath('fatal', false)
            ->assertJsonPath('finished', true);
        $lock->release();
        $this->assertSame(2, $this->realUploads());
        $this->assertFalse(EscolaBatch::isFatal('busy'));
    }

    public function test_wechsel_auf_nicht_eintretend_im_lauf_still_uebersprungen(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->second->forceFill(['not_entering_at' => now()])->save();

        $this->step($batch, $this->student)->assertOk()->assertJsonPath('outcome', 'ok');
        $response = $this->step($batch, $this->second)->assertOk()
            ->assertJsonPath('outcome', 'skipped')
            ->assertJsonPath('name', null)
            ->assertJsonPath('class_name', null)
            ->assertJsonPath('error_code', null)
            ->assertJsonPath('error', null);
        $this->assertStringNotContainsString('Testerin', (string) $response->getContent());
        $this->assertFalse(collect($this->fake->uploads)->contains(fn (array $u): bool => $u['student'] === 649));
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk()
            ->assertJsonPath('planned', [$this->student->id]);
    }

    public function test_anmeldung_abgelaufen_haelt_an(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        // Frist der Escola-Anmeldung ist hart (Auflage 270): nach 15 Minuten keine weiteren Kinder
        // (kurz nach Ablauf; der Planstand im Cache lebt wie die Sperre eine Minute länger)
        $this->travel(15 * 60 + 10)->seconds();
        $this->withSession([TwoFactor::SESSION_STEP_UP => now()->getTimestamp()]);
        $this->step($batch, $this->student)->assertOk()
            ->assertJsonPath('error_code', 'session_expired')
            ->assertJsonPath('fatal', true);
        $this->assertFalse($this->fake->isActive($token));
        $this->assertTrue(Cache::lock(EscolaBatch::lockName($this->round->id), 10)->get());
        $this->assertSame([], collect($this->fake->uploads)->all());
        // genau ein Ereignis «beendet», Grund «expired»
        $ended = $this->securityEvents('escola.batch_ended');
        $this->assertCount(1, $ended);
        $this->assertStringContainsString('"reason":"expired"', (string) $ended[0]['details']);
    }

    public function test_rueckgaengig_je_kind_nach_dem_lauf(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk();
        $this->step($batch, $this->student, 'uebertragen')->assertOk();
        $this->step($batch, $this->second, 'uebertragen')->assertOk();

        $transfer = EscolaTransfer::query()->where('batch_id', $batch)->where('dry_run', false)
            ->where('transition_student_id', $this->student->id)->where('document_kind', 'form')->firstOrFail();
        $this->escolaLogin();
        $this->post('/verwaltung/escola/transfers/'.$transfer->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame('undone', $transfer->refresh()->status);
        $this->assertSame([], $this->fake->storedFiles(650, 64));
        $this->assertSame(['Uebertritt-Formular-signiert.pdf'], $this->fake->storedFiles(649, 64));

        // Stand der Einschulung: ein Kind teilweise, eines übertragen
        $progress = EscolaRoundProgress::forRound($this->round);
        $this->assertSame(1, $progress->transferred);
        $this->assertSame(1, $progress->partial);
        $this->assertSame(0, $progress->pending);
        $this->assertSame(0, $progress->withoutLink);
        $this->assertSame(1, $progress->withoutDocuments);
        $this->assertSame(3, $progress->total);
        $this->assertSame('1 von 3 übertragen', $progress->label());
        $this->assertFalse($progress->isComplete());
    }

    public function test_stand_der_einschulung(): void
    {
        $empty = EscolaRoundProgress::forRound($this->round);
        $this->assertSame([3, 0, 0, 0, 0, 3, 0], [$empty->total, $empty->transferred, $empty->partial, $empty->withoutLink, $empty->pending, $empty->withoutDocuments, $empty->notEntering]);
        $this->assertFalse($empty->isComplete());

        $this->storedDocuments($this->student, transferred: true);
        $this->link($this->student, 650);
        $this->storedDocuments($this->second);
        $this->link($this->second, 649);
        $this->storedDocuments($this->third);
        $progress = EscolaRoundProgress::forRound($this->round);
        $this->assertSame(['total' => 3, 'transferred' => 1, 'ready' => 1, 'without_link' => 1, 'without_documents' => 0, 'not_entering' => 0, 'label' => '1 von 3 übertragen', 'complete' => false], $progress->toArray());

        $this->second->forceFill(['not_entering_at' => now()])->save();
        $this->third->forceFill(['not_entering_at' => now()])->save();
        $done = EscolaRoundProgress::forRound($this->round);
        $this->assertSame(2, $done->notEntering);
        $this->assertTrue($done->isComplete());
        $this->assertSame('1 von 1 übertragen', $done->label());
    }

    public function test_schritt_12_im_assistenten(): void
    {
        $this->storedDocuments($this->student, transferred: true);
        $this->link($this->student, 650);
        $this->storedDocuments($this->second);
        $this->link($this->second, 649);
        $assistant = app(Assistant::class);

        $admin = $this->signIn('admin');
        $step = collect($assistant->steps($assistant->snapshot($this->round, $admin)))->firstWhere('key', 'escola_import');
        $this->assertNotNull($step);
        $this->assertSame('1 von 3 übertragen', $step['progress']);
        $this->assertSame('running', $step['state']);
        $this->assertSame('/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf', $step['link']['href'] ?? null);

        $reader = $this->signIn('reader');
        $step = collect($assistant->steps($assistant->snapshot($this->round, $reader)))->firstWhere('key', 'escola_import');
        $this->assertNull($step['link'] ?? null);
        $this->assertSame('Durch die Administration.', $step['note']);
    }

    public function test_planstand_liegt_im_cache_nicht_in_der_sitzung(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();

        // Sitzung: nur Kennung des Laufs und Einschulung
        $this->assertSame(['batch_id' => $batch, 'round_id' => $this->round->id], session(EscolaBatch::SESSION_KEY));
        $state = $this->state($batch);
        $this->assertNotNull($state);
        $this->assertSame([$this->student->id], $state['done']);
        $this->assertSame(EscolaBatch::PHASE_DRY_RUN, $state['phase']);

        // Lauf beendet: Cache-Eintrag gelöscht; eine wiederhergestellte alte Sitzung gilt als beendet
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/beenden')->assertOk()->assertJsonPath('ended', true);
        $this->assertNull($this->state($batch));
        $this->escolaLogin();
        $this->withSession([EscolaBatch::SESSION_KEY => ['batch_id' => $batch, 'round_id' => $this->round->id]]);
        $this->step($batch, $this->second)->assertStatus(409)->assertJsonPath('error_code', 'batch_unknown');
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertSame(0, count(array_filter($this->fake->uploads, fn (array $u): bool => $u['student'] === 649)));
    }

    public function test_neue_escola_anmeldung_beendet_den_lauf(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();

        $this->escolaLogin();
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertNull($this->state($batch));
        $this->assertTrue(Cache::lock(EscolaBatch::lockName($this->round->id), 10)->get(), 'Sperre freigegeben');
        Cache::lock(EscolaBatch::lockName($this->round->id))->forceRelease();
        $ended = $this->securityEvents('escola.batch_ended');
        $this->assertCount(1, $ended);
        $this->assertStringContainsString('"reason":"replaced"', (string) $ended[0]['details']);
        $this->step($batch, $this->second)->assertStatus(409)->assertJsonPath('error_code', 'batch_unknown');
    }

    public function test_unbekannter_fehlercode_ist_schwer(): void
    {
        $this->assertTrue(EscolaBatch::isFatal('ganz_neuer_code'));
        $this->assertTrue(EscolaBatch::isFatal('provider_error'));
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        // kein kindbezogener Code (nicht in CHILD_CODES): bricht ab
        $this->fake->failNext('folder', 'rate_limited');
        $this->step($batch, $this->student)->assertOk()
            ->assertJsonPath('error_code', 'rate_limited')
            ->assertJsonPath('fatal', true);
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNull($this->state($batch));
        $this->assertStringContainsString('"reason":"error"', (string) $this->securityEvents('escola.batch_ended')[0]['details']);
    }

    public function test_zweiter_faktor_mitten_im_lauf_abgelaufen_beenden_trotzdem_moeglich(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();

        // zweiter Faktor nicht mehr frisch (z. B. kürzere Frist): 423, kein weiterer Aufruf an Escola
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(30)->getTimestamp(), TwoFactor::SESSION_STEP_UP => 0]);
        $calls = count($this->fake->calls);
        $this->step($batch, $this->second)->assertStatus(423);
        $this->assertCount($calls, $this->fake->calls);

        // Beenden und Abmelden brauchen keinen frischen zweiten Faktor (Auflage 278)
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/beenden')->assertOk()->assertJsonPath('ended', true);
        $this->assertFalse($this->fake->isActive($token));
        $this->assertTrue(Cache::lock(EscolaBatch::lockName($this->round->id), 10)->get(), 'Sperre freigegeben');
        $this->post('/verwaltung/escola/abmelden')->assertRedirect()->assertSessionHas('status', 'Bei Escola abgemeldet.');
        $this->assertStringContainsString('"reason":"aborted"', (string) $this->securityEvents('escola.batch_ended')[0]['details']);
    }

    public function test_start_mit_zu_kurzer_frische_des_zweiten_faktors(): void
    {
        config(['registry.accounts.step_up_minutes' => 10]);
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        // weniger als 2 Minuten Frische: abgelehnt, nichts begonnen
        $old = now()->subMinutes(9)->getTimestamp();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => $old, TwoFactor::SESSION_STEP_UP => $old]);
        $this->send($this->page())->assertStatus(423)
            ->assertJsonPath('error_code', 'two_factor_short')
            ->assertJsonPath('error', 'Bitte zuerst den zweiten Faktor neu bestätigen; er muss noch mindestens 2 Minuten gelten.');
        $this->assertNull(session(EscolaBatch::SESSION_KEY));
        $this->assertSame([], $this->securityEvents('escola.batch_started'));
        $this->assertTrue(Cache::lock(EscolaBatch::lockName($this->round->id), 10)->get());
        Cache::lock(EscolaBatch::lockName($this->round->id))->forceRelease();

        // frisch bestätigt (10 Minuten) bei 15 Minuten Escola-Anmeldung: Start möglich, Lauf endet mit der kürzeren Frist
        $now = now()->getTimestamp();
        $this->withSession([TwoFactor::SESSION_STEP_UP => $now]);
        $response = $this->send($this->page())->assertOk();
        $this->assertSame(date(DATE_ATOM, $now + 600), $response->json('expires_at'));
    }

    public function test_offener_lauf_in_anderer_einschulung(): void
    {
        $this->twoReady();
        $otherRound = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 2, 'name' => 'Erfundene Einschulung B']);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $otherRound->id, 'name' => '6c']);
        $other = TransitionStudent::factory()->create(['transition_class_id' => $otherClass->id, 'family_name' => 'Andere', 'given_name' => 'Runde']);
        $this->storedDocuments($other);
        $this->link($other, 3);
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();

        $otherPage = '/verwaltung/escola/einschulungen/'.$otherRound->id.'/sammellauf';
        $this->get($otherPage)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('batch', null)
            ->where('other_batch.id', $batch)
            ->where('other_batch.round_id', $this->round->id)
            ->where('other_batch.round_name', $this->round->name));
        $this->send($otherPage)->assertStatus(409)
            ->assertJsonPath('error_code', 'batch_running_other')
            ->assertJsonPath('round_id', $this->round->id)
            ->assertJsonPath('error', EscolaBatch::LABELS['batch_running_other']);
        $this->assertCount(1, $this->securityEvents('escola.batch_started'));
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('other_batch', null)->where('batch.id', $batch));
    }

    public function test_ereignisse_nur_mit_kennung_zaehlern_und_grund(): void
    {
        $this->twoReady();
        $this->signIn('admin');
        $this->escolaLogin();
        $batch = $this->start();
        $this->step($batch, $this->student)->assertOk();
        $this->step($batch, $this->second)->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/freigeben', ['confirm' => true])->assertOk();
        $this->step($batch, $this->student, 'uebertragen')->assertOk();
        $this->send('/verwaltung/escola/sammellauf/'.$batch.'/beenden')->assertOk();

        $counts = ['count_ok', 'count_partial', 'count_failed', 'count_skipped', 'count_already'];
        $expected = [
            'escola.batch_started' => ['round_id', 'batch_id', 'count'],
            'escola.batch_confirmed' => ['round_id', 'batch_id', 'count', ...$counts],
            'escola.batch_ended' => ['round_id', 'batch_id', 'phase', 'reason', 'planned', 'done', ...$counts],
        ];
        foreach ($expected as $action => $keys) {
            $events = $this->securityEvents($action);
            $this->assertCount(1, $events, $action);
            $details = (array) json_decode((string) $events[0]['details'], true);
            $this->assertEqualsCanonicalizing($keys, array_keys($details), $action);
            $this->assertSame($this->round->id, $details['round_id']);
            $this->assertSame($batch, $details['batch_id']);
            foreach ($details as $key => $value) {
                if (! in_array($key, ['round_id', 'batch_id', 'phase', 'reason'], true)) {
                    $this->assertIsInt($value, $action.'.'.$key);
                }
            }
            foreach ([$this->student, $this->second] as $student) {
                $this->assertStringNotContainsString($student->id, (string) $events[0]['details']);
                $this->assertStringNotContainsString($student->family_name, (string) $events[0]['details']);
                $this->assertStringNotContainsString($student->given_name, (string) $events[0]['details']);
            }
        }
        $ended = (array) json_decode((string) $this->securityEvents('escola.batch_ended')[0]['details'], true);
        $this->assertSame('aborted', $ended['reason']);
        $this->assertSame(1, $ended['count_ok']);
    }

    public function test_einschulung_und_kind_anderer_organisation_nicht_erreichbar(): void
    {
        $this->twoReady();
        $home = (string) config('registry.organization_id');
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);
        $foreignRound = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 3]);
        $foreignClass = TransitionClass::factory()->create(['transition_round_id' => $foreignRound->id, 'name' => '6x']);
        $foreignStudent = TransitionStudent::factory()->create(['transition_class_id' => $foreignClass->id, 'family_name' => 'Fremd', 'given_name' => 'Org']);
        config(['registry.organization_id' => $home]);

        $this->signIn('admin');
        $this->escolaLogin();
        $foreignPage = '/verwaltung/escola/einschulungen/'.$foreignRound->id.'/sammellauf';
        $this->get($foreignPage)->assertNotFound();
        $this->send($foreignPage)->assertNotFound();
        $batch = $this->start();
        $this->step($batch, $foreignStudent)->assertNotFound();
        $this->step($batch, $foreignStudent, 'uebertragen')->assertNotFound();
        $this->assertSame([], array_filter($this->fake->uploads, fn (array $u): bool => $u['dry_run'] === false));
        $this->assertSame(0, EscolaTransfer::query()->withoutGlobalScopes()->where('transition_student_id', $foreignStudent->id)->count());
    }

    /** Token nie in Antwort, Datenbank oder Protokoll; Antworten je Kind nur mit festen Feldern (Auflage 273). */
    private function assertResponsesClean(string $token): void
    {
        $this->assertNotSame('', $token);
        foreach ($this->responses as $response) {
            $content = (string) $response->getContent();
            $this->assertStringNotContainsString($token, $content);
            foreach (['items', 'folder', 'file_name', 'size', 'token'] as $key) {
                $this->assertStringNotContainsString('"'.$key.'"', $content);
            }
            $json = $response->json();
            if (is_array($json) && array_key_exists('outcome', $json)) {
                $this->assertSame([], array_diff(array_keys($json), self::STEP_KEYS));
            }
        }
        foreach (Schema::getTables() as $table) {
            $this->assertStringNotContainsString($token, (string) json_encode(DB::table($table['name'])->get()), "Token in {$table['name']}");
        }
        $this->assertStringNotContainsString($token, implode("\n", $this->logs));
    }
}
