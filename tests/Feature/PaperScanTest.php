<?php

namespace Tests\Feature;

use App\Http\Controllers\Verwaltung\PaperScanController;
use App\Models\DocumentCode as DocumentCodeModel;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\PaperConfirmation;
use App\Transition\Form\DocumentCode;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\NotEnteringService;
use App\Transition\ReopenReason;
use App\Transition\Scan\PaperScans;
use App\Transition\Scan\ScanPdf;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Scan einlesen (#231, Paket P, Auflagen 770–779): Stapel prüfen, «Papier liegt vor» bestätigen und Scan verschlüsselt
 * ablegen, ansehen mit Recht, Löschfristen. Erfundene Daten, Bilder ohne Personendaten.
 */
final class PaperScanTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    private const URL = '/verwaltung/zuteilung/dokumenteneingang/scan';

    private const PAGE = '/verwaltung/zuteilung/dokumenteneingang?reiter=scan';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        $this->requireSpecialNeeds($this->student);
    }

    private function prepared(): TransitionStudent
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->withSpecialNeeds()->create([
            'transition_student_id' => $student->id, 'submitted_at' => now(), 'special_needs_completed_at' => now(),
        ]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'disagreed', 'submitted_at' => now(), 'status' => 'submitted']);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => 'C', 'parent_consent' => 'agreed', 'submitted_at' => now(), 'status' => 'submitted']);

        return $student->refresh();
    }

    private static function jpeg(string $name = 'seite-grau.jpg'): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/scan/'.$name));
    }

    private static function upload(int $n, string $name = 'seite-grau.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("seite-{$n}.jpg", self::jpeg($name));
    }

    /**
     * Stapel-ID und Seitennummern des Eintrags, wie sie die Seite mitschickt.
     *
     * @return array{batch: string, page_numbers: list<int>}
     */
    private function batch(int $index): array
    {
        return [
            'batch' => (string) session('zuteilung_scan.batch'),
            'page_numbers' => session('zuteilung_scan.entries.'.$index.'.pages') ?? [1],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function store(int $index, array $data): TestResponse
    {
        return $this->post(self::URL.'/'.$index.'/ablegen', $data, ['Accept' => 'application/json']);
    }

    private function code(string $document): string
    {
        return DocumentCodeModel::query()->where('document', $document)->sole()->code;
    }

    public function test_stapel_wird_aufgeteilt_und_unklares_kommt_in_die_pruefliste(): void
    {
        $student = $this->prepared();
        $this->giveHandoverConsent($student);
        $pdf = app(FormPdf::class);
        $pdf->specialNeedsBytes($student);
        $pdf->placementDecisionBytes($student, 1);
        $back = $this->code('rueckseite');
        $first = $this->code('ze1');

        $this->signIn('editor');
        $this->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/zuteilung/dokumenteneingang')->where('stack.entries', [])->where('limits.pages', PaperScanController::MAX_PAGES));
        $this->post(self::URL, ['pages' => [
            ['page' => 1, 'code' => $back],
            ['page' => 2, 'code' => strtolower(DocumentCode::format($back))],
            ['page' => 3, 'code' => $first],
            ['page' => 4, 'code' => DocumentCode::generate()],
            ['page' => 5, 'code' => 'ABCD'],
        ]])->assertSessionHasNoErrors()->assertRedirect(self::PAGE);

        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('stack.entries', 4)
            ->where('stack.entries.0.pages', [1, 2])
            ->where('stack.entries.0.status', 'ready')
            ->where('stack.entries.0.document', 'rueckseite')
            ->where('stack.entries.0.student.name', 'Zoë Bärtschi')
            ->where('stack.entries.1.pages', [3])
            ->where('stack.entries.1.status', 'ready')
            ->where('stack.entries.1.document', 'ze1')
            // unbekannt und Tippfehler gleich, ohne Kind (Auflage 773)
            ->where('stack.entries.2.status', 'unknown')
            ->where('stack.entries.2.student', null)
            ->where('stack.entries.3.status', 'unknown')
            ->where('stack.entries.3.pages', [5]));

        // Protokoll ohne Code (Auflage 774)
        $this->assertDatabaseHas('security_events', ['action' => 'paper_codes.batch']);
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString($back, (string) $details);
            $this->assertStringNotContainsString($first, (string) $details);
        }
        // Sitzung nur mit IDs (Auflage 776)
        $this->assertStringNotContainsString($back, (string) json_encode(session()->all()));
    }

    public function test_papier_liegt_vor_und_scan_verschluesselt_ablegen(): void
    {
        $student = $this->prepared();
        $this->giveHandoverConsent($student);
        app(FormPdf::class)->specialNeedsBytes($student);
        $back = $this->code('rueckseite');

        $editor = $this->signIn('editor');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $back], ['page' => 2, 'code' => $back]]])->assertSessionHasNoErrors();

        // Bestätigung und passende Seiten sind Pflicht
        $this->store(0, $this->batch(0) + ['pages' => [self::upload(1), self::upload(2)]])->assertJsonValidationErrors('confirm');
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::PAGE_MISMATCH]);
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [UploadedFile::fake()->createWithContent('a.jpg', '%PDF-1.4 nicht ein Bild'), self::upload(2)]])->assertJsonValidationErrors(['scan' => PaperScanController::BAD_PAGES]);
        $this->store(7, $this->batch(7) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::NOT_READY]);
        $this->assertSame(0, PaperScan::query()->count());

        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1), self::upload(2, 'seite-farbe-quer.jpg')]])->assertOk()->assertJsonPath('state', 'processed');
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->paper_signature_confirmed_at);
        $scan = PaperScan::query()->sole();
        $this->assertSame('rueckseite', $scan->document);
        $this->assertSame('special_needs', $scan->key_ref);
        $this->assertSame(2, $scan->pages);
        $this->assertSame($editor->id, $scan->uploaded_by_id);
        $this->assertStringStartsWith('%PDF-1.4', $scan->pdf());
        $this->assertStringContainsString('/Count 2', $scan->pdf());
        // verschlüsselt: Bild nicht im Klartext in der Datenbank
        $raw = (string) DB::table('paper_scans')->value('content');
        $this->assertStringNotContainsString('%PDF', $raw);
        // Rückseite spätestens am 31. Oktober des ersten Sek-Jahres (Auflage 773)
        $this->assertSame(sprintf('%04d-10-31', $student->round->school_year_start), $scan->delete_after->toDateString());

        $confirmed = DB::table('security_events')->where('action', 'signatures.paper_confirmed')->sole();
        $this->assertSame('scan', json_decode((string) $confirmed->details, true)['via']);
        $stored = json_decode((string) DB::table('security_events')->where('action', 'paper_scans.stored')->sole()->details, true);
        $this->assertSame(['document', 'pages', 'replaced', 'round_id', 'student_id'], collect($stored)->keys()->sort()->values()->all());

        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'confirmed')->where('stack.entries.0.state', 'processed'));

        // bereits abgelegt: nicht noch einmal
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $back]]])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'confirmed'));
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::NOT_READY]);
        $this->assertSame(2, PaperScan::query()->sole()->pages);
    }

    /** Auflagen 1943, 1949: Antwort nur mit dem eigenen Eintrag, ohne Zwischenspeicher; ein mitgeschicktes Bild wird bei «Nur Papier» verworfen. */
    public function test_ablegen_antwortet_nur_mit_dem_eigenen_eintrag(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $pdf->specialNeedsBytes($student);
        DocumentCodeModel::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('formular')], ['page' => 2, 'code' => $this->code('rueckseite')]]])->assertSessionHasNoErrors();

        $response = $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk()
            ->assertJsonPath('index', 0)->assertJsonPath('document', 'formular')->assertJsonPath('state', 'processed')->assertJsonMissingPath('entries');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($this->code('formular'), (string) $response->getContent());
        $this->assertStringNotContainsString('rueckseite', (string) $response->getContent());
        $this->assertSame(0, PaperScan::query()->count());
        $this->assertNotNull(PaperConfirmation::confirmedOn($student->refresh()->load('form'), 'formular'));
    }

    /** Auflage 1942: Zwei Fenster legen gleichzeitig ab; der erste Scan zum selben Code bleibt. */
    public function test_abgelegter_scan_wird_nicht_ersetzt(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->specialNeedsBytes($student);
        $code = DocumentCodeModel::query()->sole();
        $user = $this->signIn('editor');
        $first = app(PaperScans::class)->store($student, $code, [self::jpeg()], $user);
        $this->assertNotNull($first);
        $this->assertNull(app(PaperScans::class)->store($student, $code, [self::jpeg(), self::jpeg()], $user));
        $this->assertSame([$first->id], PaperScan::query()->pluck('id')->all());
        $this->assertSame(1, PaperScan::query()->sole()->pages);
    }

    public function test_stapel_leeren_entfernt_das_ergebnis_aus_der_sitzung(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->specialNeedsBytes($student);
        $this->signIn('editor');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('rueckseite')]]])->assertSessionHasNoErrors();
        $old = $this->batch(0);
        $this->delete(self::URL)->assertRedirect(self::PAGE);
        $this->assertNull(session('zuteilung_scan'));
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries', [])->where('stack.batch', null));
        $this->store(0, $old + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::OTHER_BATCH]);
        $this->signIn('reader');
        $this->delete(self::URL)->assertForbidden();
    }

    public function test_eintrag_aus_einem_anderen_stapel_wird_abgelehnt(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $pdf->placementDecisionBytes($student, 1);
        $form = $this->code('formular');
        $first = $this->code('ze1');

        $this->signIn('admin');
        // Fenster A prüft das Formular
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $form]]])->assertSessionHasNoErrors();
        $old = $this->batch(0);
        // Fenster B prüft einen anderen Stapel (ZE1 auf Seite 3)
        $this->post(self::URL, ['pages' => [['page' => 3, 'code' => $first]]])->assertSessionHasNoErrors();
        // Fenster A legt ab: alte Stapel-ID → abgelehnt, nichts bestätigt
        $this->store(0, $old + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::OTHER_BATCH]);
        // richtige ID, falsche Seiten → ebenso
        $this->store(0, ['batch' => $this->batch(0)['batch'], 'page_numbers' => [1], 'confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::OTHER_BATCH]);
        $this->assertSame(0, PaperScan::query()->count());
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->sole()->signed_form_received_on);
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->form_paper_confirmed_at);

        // erneut prüfen derselben Codes zählt nicht doppelt gegen die Tagesgrenze
        $this->post(self::URL, ['pages' => [['page' => 3, 'code' => $first]]])->assertSessionHasNoErrors();
        $this->assertSame(2, RateLimiter::attempts('paper-scan-codes:'.auth()->id()));
    }

    public function test_ze2_ohne_recht_ohne_kind_und_nicht_ablegbar(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 2);
        $second = $this->code('ze2');

        $this->signIn('editor');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $second]]])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stack.entries.0.status', 'no_right')
            ->where('stack.entries.0.student', null)
            ->where('stack.entries.0.document', null));
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertJsonValidationErrors(['scan' => PaperScanController::NOT_READY]);
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->sole()->signed_form_received_on);
    }

    /** Auflage 1354: Ein Stapel mit mehreren ZE2 ist ein Zugriff; wer das Recht verliert, sieht das Kind nicht mehr. */
    public function test_ze2_im_neuen_rollenmodell_ein_eintrag_und_beim_oeffnen_neu_geprueft(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 2);
        $second = $this->code('ze2');
        app(FormPdf::class)->specialNeedsBytes($student);
        $this->switchOn();
        $head = $this->login($this->account('administration.pupils_head'));
        DB::table('security_events')->delete();
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $second], ['page' => 2, 'code' => $this->code('rueckseite')], ['page' => 3, 'code' => $second]]])->assertSessionHasNoErrors();
        $this->assertCount(1, array_filter($this->entries(), fn (array $entry): bool => $entry['ability'] === 'placement_decisions.read_sensitive'));

        DB::table('security_events')->delete();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.student.id', $student->id));
        $this->assertCount(1, array_filter($this->entries(), fn (array $entry): bool => $entry['ability'] === 'placement_decisions.read_sensitive'));

        DB::table('access_assignments')->where('subject', $head->id)->delete();
        $this->assign($head, 'administration.clerk');
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'no_right')->where('stack.entries.0.student', null)->where('stack.entries.0.document', null));
    }

    public function test_aelterer_stand_und_nicht_abgeschlossen_in_der_pruefliste(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->placementDecisionBytes($student, 1);
        $old = $this->code('ze1');
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->firstOrFail()->forceFill(['division' => 'A'])->save();
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->update(['submitted_at' => null, 'status' => 'draft']);
        $pdf->placementDecisionBytes($student->refresh(), 2);
        $second = $this->code('ze2');

        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $old], ['page' => 2, 'code' => $second]]])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stack.entries.0.status', 'stale')
            ->where('stack.entries.0.state', 'invalid')
            ->where('stack.entries.1.state', 'invalid')
            ->where('stack.entries.1.status', 'not_confirmable'));
    }

    public function test_zu_viele_unbekannte_codes_brechen_ab_und_grenzen_gelten_auf_dem_server(): void
    {
        $this->signIn('editor');
        $pages = [];
        for ($i = 1; $i <= PaperScanController::MAX_UNKNOWN + 1; $i++) {
            $pages[] = ['page' => $i, 'code' => DocumentCode::generate()];
        }
        $this->post(self::URL, ['pages' => $pages])->assertSessionHasErrors(['pages' => PaperScanController::TOO_MANY_UNKNOWN]);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries', []));
        $this->assertDatabaseHas('security_events', ['action' => 'paper_codes.batch']);

        // Seitennummern eindeutig, höchstens 300 (Auflage 778)
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => 'A'], ['page' => 1, 'code' => 'B']]])->assertSessionHasErrors('pages.0.page');
        $this->post(self::URL, ['pages' => array_map(fn (int $n) => ['page' => $n, 'code' => 'A'], range(1, 301))])->assertSessionHasErrors('pages');
        $this->post(self::URL, ['pages' => []])->assertSessionHasErrors('pages');
    }

    public function test_recht_und_rate_limit(): void
    {
        $this->signIn('reader');
        $this->get(self::PAGE)->assertForbidden();
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => 'A']]])->assertForbidden();

        $this->signIn('editor');
        for ($i = 0; $i < 20; $i++) {
            $this->post(self::URL, ['pages' => [['page' => 1, 'code' => DocumentCode::generate()]]])->assertSessionHasNoErrors();
        }
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => DocumentCode::generate()]]])->assertStatus(429);
    }

    public function test_scan_ansehen_nur_mit_recht_je_dokument(): void
    {
        $student = $this->prepared();
        $this->giveHandoverConsent($student);
        $pdf = app(FormPdf::class);
        $pdf->specialNeedsBytes($student);
        $pdf->formBytes($student);
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('rueckseite')], ['page' => 2, 'code' => $this->code('formular')]]])->assertSessionHasNoErrors();
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk();
        $this->store(1, $this->batch(1) + ['confirm' => true, 'pages' => [self::upload(2)]])->assertOk();
        $this->assertSame(2, PaperScan::query()->count());

        // admin: Formular ja, Rückseite (K4) nein (U15)
        $this->get('/verwaltung/kinder/'.$student->id.'/scan/formular.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'inline; filename="scan-formular-'.$student->id.'.pdf"');
        $this->get('/verwaltung/kinder/'.$student->id.'/scan/rueckseite.pdf')->assertNotFound();
        $this->get('/verwaltung/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('scans', 1)->where('scans.0.document', 'formular')->where('scans.0.pages', 1));
        $this->assertDatabaseHas('security_events', ['action' => 'paper_scans.read']);

        // editor: ohne read_sensitive kein Formular
        $this->signIn('editor');
        $this->get('/verwaltung/kinder/'.$student->id.'/scan/formular.pdf')->assertNotFound();
        $this->get('/verwaltung/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('scans', []));

        // Schulleitung: Rückseite mit K4-Recht und nur mit Einwilligung der Eltern (#1081)
        $this->signIn('school_head');
        $answered = TransitionGuardian::query()->where('transition_student_id', $student->id)->whereNotNull('handover_consent');
        $answered->toBase()->update(['handover_consent' => false]);
        $this->get('/verwaltung/kinder/'.$student->id.'/scan/rueckseite.pdf')->assertNotFound();
        $answered->toBase()->update(['handover_consent' => true]);
        $this->get('/verwaltung/kinder/'.$student->id.'/scan/rueckseite.pdf')->assertOk();
    }

    /** Altes Formular, auf dem die AHV-Nummer stehen kann (#446, Auflage 1350): Einsicht wie bei der AHV-Nummer selbst. */
    public function test_altes_formular_nur_mit_recht_auf_die_ahv_nummer(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        // vor dem Update abgelegter Scan, bis zum nächsten täglichen Lauf noch da: Der Code trägt den Vermerk
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('formular')]]])->assertSessionHasNoErrors();
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk();
        DocumentCodeModel::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        PaperScan::query()->update(['may_show_social_security_number' => true]);

        $url = '/verwaltung/kinder/'.$student->id;
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($url.'/scan/formular.pdf')->assertForbidden();
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('scans', 1)->where('scans.0.url', null));
        }
        // das Sekretariat darf die AHV-Nummer lesen, den Scan mit der Zuteilung aber weiterhin nicht
        $this->signIn('secretariat');
        $this->get($url.'/scan/formular.pdf')->assertNotFound();
        $this->assertDatabaseMissing('security_events', ['action' => 'paper_scans.read']);
        $this->assertDatabaseMissing('security_events', ['action' => 'social_security_numbers.read']);
        // nur der Code trägt den Vermerk (Scan von früherem Code nach einem Rückweg): gleich geschützt
        PaperScan::query()->update(['may_show_social_security_number' => false]);
        $this->signIn('admin');
        $this->get($url.'/scan/formular.pdf')->assertForbidden();

        config(['eduksx.access.roles.school_head' => [...(array) config('eduksx.access.roles.school_head'), 'transition_students.read_ahv_sensitive']]);
        $this->signIn('school_head');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('scans.0.url', $url.'/scan/formular.pdf'));
        $this->get($url.'/scan/formular.pdf')->assertOk();
        $this->assertDatabaseHas('security_events', ['action' => 'social_security_numbers.read']);
    }

    /** #520, Auflage 1530: Von einem alten Blatt zählt das Papier, der Scan wird nicht gespeichert. */
    public function test_altes_blatt_bestaetigt_das_papier_ohne_den_scan_zu_speichern(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        DocumentCodeModel::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        $this->signIn('admin');
        $pages = ['pages' => [['page' => 1, 'code' => $this->code('formular')]]];
        $this->post(self::URL, $pages)->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.state', 'paper_only')->where('stack.entries.0.stores_scan', false));
        // der Browser schickt das Bild gar nicht erst mit
        $this->store(0, $this->batch(0) + ['confirm' => true])->assertOk();
        $this->assertSame(0, PaperScan::query()->count());
        $this->assertNotNull(PaperConfirmation::confirmedOn($student->refresh()->load('form'), 'formular'));
        // auch beim erneuten Einlesen nicht als «Scan fehlt» zum Ablegen angeboten
        foreach ([null, $pages] as $again) {
            if ($again !== null) {
                $this->post(self::URL, $again)->assertSessionHasNoErrors();
            }
            $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'paper_only')->where('stack.entries.0.state', $again === null ? 'processed' : 'existing'));
        }
    }

    /** #556, Auflage 2159: Der neue Druck erhält einen eigenen Code ohne Vermerk, das alte Blatt bleibt gültig. */
    public function test_neu_gedrucktes_formular_erhaelt_einen_code_ohne_vermerk(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        DocumentCodeModel::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        $codes = fn (bool $old): string => DocumentCodeModel::query()->where('document', 'formular')->where('may_show_social_security_number', $old)->sole()->code;
        app(FormPdf::class)->formBytes($student);
        app(FormPdf::class)->formBytes($student);
        $this->assertSame(2, DocumentCodeModel::query()->where('document', 'formular')->count());
        $this->assertNotSame($codes(true), $codes(false));

        // altes Blatt: Papier zählt, kein Scan; neues Blatt danach: Scan wird abgelegt und bleibt
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $codes(true)]]])->assertSessionHasNoErrors();
        $this->store(0, $this->batch(0) + ['confirm' => true])->assertOk();
        $this->assertSame(0, PaperScan::query()->count());
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $codes(false)]]])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'scan_missing')->where('stack.entries.0.stores_scan', true));
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertFalse(PaperScan::query()->sole()->mayShowSocialSecurityNumber());

        // liegt noch ein alter Scan mit Vermerk, fehlt der des neuen Blatts trotzdem
        PaperScan::query()->update(['may_show_social_security_number' => true]);
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $codes(false)]]])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'scan_missing'));

        // andere Angaben: beide Codes sind veraltet
        $student->forceFill(['given_name' => 'Anders'])->save();
        foreach ([true, false] as $old) {
            $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $codes($old)]]])->assertSessionHasNoErrors();
            $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.status', 'stale'));
        }

        $this->expectException(\RuntimeException::class);
        (require database_path('migrations/2026_12_28_100200_allow_new_code_for_old_forms.php'))->down();
    }

    /** #520, Auflage 1530: Der tägliche Lauf löscht alte Formular-Scans, «Papier liegt vor» und andere Scans bleiben. */
    public function test_taeglicher_lauf_loescht_alte_formulare(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('formular')]]])->assertSessionHasNoErrors();
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk();
        $other = new PaperScan(['transition_student_id' => $student->id, 'document' => 'ze1', 'pages' => 1, 'delete_after' => now()->addYear()]);
        $other->setPdf('%PDF-1.4 erfunden');
        $other->save();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(2, PaperScan::query()->count());
        $this->assertDatabaseMissing('security_events', ['action' => 'paper_scans.deleted']);

        // nur der Code trägt den Vermerk
        DocumentCodeModel::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(['ze1'], PaperScan::query()->pluck('document')->all());
        $this->assertNotNull(PaperConfirmation::confirmedOn($student->refresh()->load('form'), 'formular'));
        $details = json_decode((string) DB::table('security_events')->where('action', 'paper_scans.deleted')->sole()->details, true);
        $this->assertEquals(['document' => 'formular', 'count' => 1, 'cause' => 'old_form'], $details);
    }

    /** Das Update kennzeichnet vorhandene Formulare und Codes, andere Blätter nicht. */
    public function test_update_kennzeichnet_vorhandene_formulare(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        app(FormPdf::class)->specialNeedsBytes($student);
        foreach (['formular', 'ze1'] as $document) {
            $scan = new PaperScan(['transition_student_id' => $student->id, 'document' => $document, 'pages' => 1, 'delete_after' => now()->addYear()]);
            $scan->setPdf('%PDF-1.4 erfunden');
            $scan->save();
        }
        if (DB::getDriverName() === 'pgsql') {
            // aufgeschobene Fremdschlüssel (#832) jetzt prüfen: Der Umbau läuft hier in der Transaktion des Tests
            DB::statement('set constraints all immediate');
        }
        // spätere Migration mit der Spalte in der Eindeutigkeit zuerst zurück (#556)
        (require database_path('migrations/2026_12_28_100200_allow_new_code_for_old_forms.php'))->down();
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_24_000700_add_may_show_social_security_number_to_paper_scans.php');
        $migration->down();
        $migration->up();
        $this->assertSame(['formular'], PaperScan::query()->where('may_show_social_security_number', true)->pluck('document')->all());
        $this->assertSame(['formular'], DocumentCodeModel::query()->where('may_show_social_security_number', true)->pluck('document')->all());
    }

    public function test_wiederoeffnen_nicht_eintretend_und_loeschfrist_loeschen_scans(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $this->signIn('admin');
        $this->post(self::URL, ['pages' => [['page' => 1, 'code' => $this->code('formular')]]])->assertSessionHasNoErrors();
        $this->store(0, $this->batch(0) + ['confirm' => true, 'pages' => [self::upload(1)]])->assertOk();
        $scan = PaperScan::query()->sole();
        $this->assertSame(sprintf('%04d-11-01', $student->round->school_year_start), $scan->delete_after->toDateString());

        // Wiederöffnen: Papier passt nicht mehr sicher zum Stand, das Blatt bleibt als «Ersetzt» mit derselben Frist (#833)
        app(TransitionFormService::class)->reopen($student->refresh(), ReopenReason::cases()[0]);
        $this->assertSame(0, PaperScan::query()->count());
        $replaced = SignedOriginal::query()->sole();
        $this->assertSame($scan->sha256, $replaced->sha256);
        $this->assertTrue($replaced->delete_after->equalTo($scan->delete_after));

        // nicht eintretend
        $scan = new PaperScan(['transition_student_id' => $student->id, 'document' => 'ze1', 'pages' => 1, 'delete_after' => now()->addYear()]);
        $scan->setPdf(ScanPdf::fromJpegs([self::jpeg()]));
        $scan->save();
        $result = app(NotEnteringService::class)->mark($student->refresh());
        $this->assertSame(1, $result['paper_scans']);
        $this->assertSame(0, PaperScan::query()->count());

        // Löschfrist
        $other = $this->foreignStudent;
        foreach (['ze1' => now()->subDay(), 'ze2' => now()->addDay()] as $document => $deleteAfter) {
            $row = new PaperScan(['transition_student_id' => $other->id, 'document' => $document, 'pages' => 1, 'delete_after' => $deleteAfter]);
            $row->setPdf(ScanPdf::fromJpegs([self::jpeg()]));
            $row->save();
        }
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(['ze2'], PaperScan::query()->pluck('document')->all());
        $this->assertSame(1, PaperScans::forget($other));
    }

    public function test_scan_pdf_nur_aus_gueltigen_jpegs(): void
    {
        $pdf = ScanPdf::fromJpegs([self::jpeg(), self::jpeg('seite-farbe-quer.jpg')]);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/DeviceGray', $pdf);
        $this->assertStringContainsString('/DeviceRGB', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 841.89 595.28]', $pdf);
        $this->assertStringNotContainsString('/JavaScript', $pdf);

        // leer, kein Bild, PNG statt JPEG
        foreach (['', 'kein Bild', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=')] as $bad) {
            try {
                ScanPdf::fromJpegs([$bad]);
                $this->fail('ungültige Seite angenommen');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        ScanPdf::fromJpegs(array_fill(0, ScanPdf::MAX_PAGES + 1, self::jpeg()));
    }
}
