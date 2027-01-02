<?php

namespace Tests\Feature;

use App\Http\Controllers\Verwaltung\PaperCodeController;
use App\Mail\SignatureReminderMail;
use App\Models\DocumentCode as DocumentCodeModel;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Signature\DigitalSignature;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Support\RegistrySettings;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\DocumentCode;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\OverlayPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Parents\Info\SignatureInfo;
use App\Transition\Process\NotEnteringService;
use App\Transition\ReopenReason;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Dokumentcode auf dem Blatt und «Papier zuordnen» (#199, Z5 aus #189, Auflagen 614–618). Erfundene Daten.
 */
final class PaperCodeTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const URL = '/verwaltung/zuteilung/dokumenteneingang/papier';

    private const PAGE = '/verwaltung/zuteilung/dokumenteneingang?reiter=papier';

    private const LAYOUTS = ['sek-formular', 'sek-rueckseite', 'ze1', 'ze2'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
    }

    /** Bestätigen wie die Seite: mit der Kennung der angezeigten Prüfung */
    private function confirm(bool $withdraw = false): TestResponse
    {
        return $this->post(self::URL.'/bestaetigen', ['confirm' => true, 'withdraw' => $withdraw, 'check' => session('zuteilung_papier_bestaetigen.check')]);
    }

    private function prepared(): TransitionStudent
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->withSpecialNeeds()->create([
            'transition_student_id' => $student->id, 'submitted_at' => now(), 'special_needs_completed_at' => now(),
        ]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'disagreed']);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => 'C', 'parent_consent' => 'agreed']);

        return $student->refresh();
    }

    /** Text aller Inhaltsströme (entpackt) eines PDFs. */
    private static function pdfText(string $bytes): string
    {
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $bytes, $matches, PREG_OFFSET_CAPTURE);
        $text = '';
        foreach ($matches[0] as $i => [$header, $offset]) {
            $stream = substr($bytes, $offset + strlen($header), (int) $matches[1][$i][0]);
            $inflated = @gzuncompress($stream);
            $text .= $inflated === false ? $stream : $inflated;
        }

        return $text;
    }

    /**
     * Enthält das PDF die Zeichenfolge in der Schrift des Dokumentcodes? TCPDF 7 schreibt Unicode-Schriften als
     * Glyphen-Nummern (2 Byte, Identity-H); die Zuordnung Zeichen → Glyphe steht in der `.ctg.z` der Schrift.
     */
    private static function pdfContains(string $bytes, string $needle): bool
    {
        $ctg = (string) gzuncompress((string) file_get_contents(resource_path('fonts/pdf/'.OverlayPdf::CODE_FONT.'.ctg.z')));
        $glyphs = '';
        foreach (mb_str_split($needle) as $char) {
            $glyphs .= substr($ctg, 2 * mb_ord($char), 2);
        }
        $escaped = str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', '\\r'], $glyphs);

        return str_contains(self::pdfText($bytes), $escaped);
    }

    public function test_jedes_pdf_traegt_den_code_auf_jeder_seite(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        foreach ([
            DocumentCodes::FORM => $pdf->formBytes($student),
            DocumentCodes::SPECIAL_NEEDS => $pdf->specialNeedsBytes($student),
            DocumentCodes::FIRST_DECISION => $pdf->placementDecisionBytes($student, 1),
            DocumentCodes::SECOND_DECISION => $pdf->placementDecisionBytes($student, 2),
        ] as $document => $bytes) {
            $row = DocumentCodeModel::query()->where('document', $document)->firstOrFail();
            $this->assertTrue(self::pdfContains($bytes, 'Dokumentcode (für die Verwaltung): '.DocumentCode::format($row->code)), $document);
            // Code nicht im Klartext in der Datenbank (verschlüsselt, Suche über HMAC)
            $this->assertStringNotContainsString($row->code, (string) DB::table('document_codes')->where('id', $row->id)->value('code'));
            $this->assertSame(DocumentCode::hash($row->code), $row->code_hash);
        }
        $this->assertSame(4, DocumentCodeModel::query()->count());
        // leere Vorlage ohne Kind: kein Code
        app(FormPdf::class)->blankFormBytes();
        $this->assertSame(4, DocumentCodeModel::query()->count());
    }

    public function test_code_liegt_auf_freiem_rand_nicht_ueber_feldern(): void
    {
        $overlay = new OverlayPdf;
        $textWidth = $overlay->codeWidth();
        foreach (self::LAYOUTS as $name) {
            $layout = OverlayPdf::layout($name);
            $spot = $layout['code'] ?? null;
            $this->assertNotNull($spot, $name);
            $qr = $spot['qr'];
            // QR mindestens 16 mm (2 cm, wo der Rand es zulässt; Formular Seite 1: 16 mm im rechten Rand)
            $this->assertGreaterThanOrEqual($name === 'sek-formular' ? 16 : 20, $qr['size'], $name);
            $text = $spot['text'];
            $boxes = [
                'qr' => [$qr['x'] - 3, $qr['y'] - 3, $qr['size'] + 6, $qr['size'] + 6],
                'text' => ($text['rotate'] ?? 0) === 90
                    ? [$text['x'], $text['y'] - $textWidth, OverlayPdf::codeHeight(), $textWidth]
                    : [$text['x'], $text['y'], $textWidth, OverlayPdf::codeHeight()],
            ];
            foreach ($boxes as $what => [$x, $y, $w, $h]) {
                // innerhalb des Druckbereichs (5 mm Rand); Ruhezone des QR darf bis an den Rand reichen
                $inset = $what === 'qr' ? 2 : 5;
                $this->assertGreaterThanOrEqual($inset, $x, "{$name} {$what}");
                $this->assertGreaterThanOrEqual($inset, $y, "{$name} {$what}");
                $this->assertLessThanOrEqual(210 - $inset, $x + $w, "{$name} {$what}");
                $this->assertLessThanOrEqual(297 - $inset, $y + $h, "{$name} {$what}");
                $fields = array_map(fn (array $f): array => [$f['x'], $f['y'], $f['w'] ?? $f['size'] ?? 3, $f['h'] ?? $f['size'] ?? 3], $layout['fields']);
                $signatures = match ($name) {
                    'sek-formular' => FormPdf::FORM_SIGNATURES,
                    'sek-rueckseite' => FormPdf::SPECIAL_NEEDS_SIGNATURES,
                    default => $layout['signatures'] ?? [],
                };
                foreach ($signatures as $key => $f) {
                    $fields['signature '.$key] = [$f['x'], $f['y'], $f['width'], $f['height']];
                }
                foreach ($fields as $key => [$fx, $fy, $fw, $fh]) {
                    $overlap = $x < $fx + $fw && $fx < $x + $w && $y < $fy + $fh && $fy < $y + $h;
                    $this->assertFalse($overlap, "{$name}: Code ({$what}) liegt über {$key}");
                }
            }
        }
    }

    public function test_gleicher_stand_gleicher_code_neuer_stand_neuer_code(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->placementDecisionBytes($student, 1);
        $first = DocumentCodeModel::query()->where('document', 'ze1')->sole()->code;
        // erneut drucken, auch mit anderen Rechten (Formular ohne Personalien): derselbe Code
        $pdf->placementDecisionBytes($student->refresh(), 1);
        $pdf->formBytes($student, true);
        $pdf->formBytes($student, false);
        $this->assertSame(1, DocumentCodeModel::query()->where('document', 'ze1')->count());
        $this->assertSame(1, DocumentCodeModel::query()->where('document', 'formular')->count());

        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->update(['decided_on' => '2027-01-20']);
        $pdf->placementDecisionBytes($student->refresh(), 1);
        $codes = DocumentCodeModel::query()->where('document', 'ze1')->get();
        $this->assertCount(2, $codes);
        $this->assertCount(2, $codes->pluck('code')->unique());
    }

    public function test_zuordnen_und_papier_liegt_vor_fuer_die_rueckseite(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->specialNeedsBytes($student);
        $code = DocumentCodeModel::query()->where('document', 'rueckseite')->sole()->code;

        $this->signIn('editor');
        $this->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/zuteilung/dokumenteneingang')->where('result', null));
        // ohne Einwilligung der Eltern nimmt die neue Schule das Blatt nicht an (#1081)
        $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.state', 'invalid'));
        $this->giveHandoverConsent($student);
        // tolerant: klein, Leerzeichen statt Bindestriche
        $this->post(self::URL, ['code' => strtolower(implode(' ', str_split($code, 4)))])->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.student.name', 'Zoë Bärtschi')
            ->where('result.student.class', '6a')
            ->where('result.document', 'rueckseite')
            ->where('result.current', true)
            ->where('result.state', 'recognized'));

        $this->post(self::URL.'/bestaetigen', ['check' => session('zuteilung_papier_bestaetigen.check')])->assertSessionHasErrors('confirm');
        $this->confirm()->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->paper_signature_confirmed_at);
        $this->assertDatabaseHas('security_events', ['action' => 'signatures.paper_confirmed']);
        // bestätigt wird nur der zuletzt geprüfte Code; danach erneut prüfen
        $this->confirm()->assertSessionHasErrors('code');

        // Sicherheitsprotokoll ohne Code (Auflage 616)
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString($code, (string) $details);
            $this->assertStringNotContainsString(DocumentCode::format($code), (string) $details);
        }
        $this->assertSame(3, DB::table('security_events')->where('action', 'paper_codes.lookup')->where('details', 'like', '%current%')->count());
    }

    public function test_ze1_erst_nach_abschluss_des_entscheids_bestaetigen(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 1);
        $code = DocumentCodeModel::query()->where('document', 'ze1')->sole()->code;

        $this->signIn('editor');
        $this->post(self::URL, ['code' => DocumentCode::format($code)])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.document', 'ze1')
            ->where('result.current', true)
            ->where('result.state', 'invalid')
            ->where('result.note', PaperCodeController::NOT_CONFIRMABLE));
        $this->confirm()->assertSessionHasErrors(['code' => PaperCodeController::NOT_CONFIRMABLE]);

        // Entscheid abgeschlossen: «Papier liegt vor» setzt signed_form_received_on (Entscheid 11.12.2026)
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['submitted_at' => now(), 'status' => 'submitted']);
        $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.state', 'recognized')
            ->where('result.signature_running', false));
        $this->confirm()->assertSessionHasNoErrors()->assertSessionHas('status', PaperConfirmation::DONE);
        $first = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->sole();
        $this->assertSame(now()->toDateString(), $first->signed_form_received_on?->toDateString());
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->sole()->signed_form_received_on);
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->paper_signature_confirmed_at);
        $this->assertDatabaseHas('security_events', ['action' => 'signatures.paper_confirmed']);
        $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.state', 'existing'));
    }

    public function test_formular_und_ze2_bestaetigen_und_wiederoeffnen_leert(): void
    {
        $student = $this->prepared();
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['submitted_at' => now(), 'status' => 'submitted']);
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $pdf->placementDecisionBytes($student, 2);
        $form = DocumentCodeModel::query()->where('document', 'formular')->sole()->code;
        $second = DocumentCodeModel::query()->where('document', 'ze2')->sole()->code;

        $this->signIn('admin');
        $this->post(self::URL, ['code' => $form])->assertSessionHasNoErrors();
        $this->confirm()->assertSessionHasNoErrors();
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->form_paper_confirmed_at);
        $this->post(self::URL, ['code' => $second])->assertSessionHasNoErrors();
        $this->confirm()->assertSessionHasNoErrors();
        $this->assertNotNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->sole()->signed_form_received_on);
        // Protokoll nur mit IDs, Dokumentart und Weg, nie mit dem Code (Auflagen 616, 621)
        $events = DB::table('security_events')->where('action', 'signatures.paper_confirmed')->pluck('details');
        $this->assertCount(2, $events);
        foreach ($events as $details) {
            $decoded = json_decode((string) $details, true);
            $this->assertIsArray($decoded);
            $this->assertSame(['kind', 'round_id', 'student_id', 'via'], collect($decoded)->keys()->sort()->values()->all());
            foreach ([$form, $second] as $code) {
                $this->assertStringNotContainsString($code, (string) $details);
                $this->assertStringNotContainsString(DocumentCode::format($code), (string) $details);
            }
        }

        // ohne read_sensitive keine Entscheide und keine Papierbestätigung der Entscheide auf der Seite des Kindes (Auflage 620)
        $this->signIn('editor');
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions', null)
            ->where('form_paper_confirmed_on', now()->toDateString()));

        // Seite des Kindes zeigt beides
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('form_paper_confirmed_on', now()->toDateString())
            ->where('decisions.1.paper_received_on', now()->toDateString()));

        // Wiederöffnen leert alle Bestätigungen (neuer Stand, neue Unterschrift)
        app(TransitionFormService::class)->reopen($student->refresh(), ReopenReason::cases()[0]);
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->form_paper_confirmed_at);
        $this->assertSame(0, PlacementDecision::query()->where('transition_student_id', $student->id)->whereNotNull('signed_form_received_on')->count());
    }

    public function test_ze2_bestaetigen_nur_mit_read_sensitive(): void
    {
        $student = $this->prepared();
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['submitted_at' => now(), 'status' => 'submitted']);
        app(FormPdf::class)->placementDecisionBytes($student, 2);
        $code = DocumentCodeModel::query()->where('document', 'ze2')->sole()->code;

        $this->signIn('admin');
        $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
        // Sitzung bleibt, Recht fällt weg (z. B. Rollenwechsel): Bestätigen prüft erneut
        $this->signIn('editor');
        $this->withSession(['zuteilung_papier_bestaetigen' => ['row' => DocumentCodeModel::query()->where('document', 'ze2')->sole()->id, 'check' => 'erfunden']])
            ->post(self::URL.'/bestaetigen', ['confirm' => true, 'check' => 'erfunden'])->assertSessionHasErrors(['code' => PaperCodeController::NO_RIGHT]);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result', null));
        // auch ohne Häkchen und mit einer noch vorhandenen Vorschau bleibt das Kind verborgen (Auflage 1948)
        $id = DocumentCodeModel::query()->where('document', 'ze2')->sole()->id;
        $this->withSession(['zuteilung_papier_bestaetigen' => ['row' => $id, 'check' => 'erfunden']])
            ->post(self::URL.'/bestaetigen', ['check' => 'erfunden'])->assertSessionHasErrors(['code' => PaperCodeController::NO_RIGHT]);
        $this->withSession(['zuteilung_papier_ergebnis' => $id])->get(self::PAGE)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('result', null));
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->sole()->signed_form_received_on);
    }

    public function test_ze2_nur_mit_read_sensitive_und_code_nicht_in_der_sitzung(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 2);
        $code = DocumentCodeModel::query()->where('document', 'ze2')->sole()->code;

        // ZE2 verrät eine Nichteinigung (Auflagen 600, 604)
        $this->signIn('editor');
        $this->post(self::URL, ['code' => $code])->assertSessionHasErrors(['code' => PaperCodeController::NO_RIGHT]);
        // Auflage 616: der Code liegt nie als «old input» in der Sitzung
        $this->assertNull(session()->getOldInput('code'));
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result', null));

        $this->signIn('admin');
        $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.document', 'ze2'));
    }

    public function test_aelterer_stand_und_unbekannter_code(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 1);
        $old = DocumentCodeModel::query()->where('document', 'ze1')->sole()->code;
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->firstOrFail()->forceFill(['division' => 'A'])->save();

        $this->signIn('editor');
        $this->post(self::URL, ['code' => $old])->assertSessionHasErrors(['code' => PaperCodeController::STALE]);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.current', false)->where('result.state', 'invalid'));

        // unbekannt und Tippfehler: dieselbe Meldung (kein Hinweis auf die Existenz)
        $unknown = DocumentCode::generate();
        $this->post(self::URL, ['code' => $unknown])->assertSessionHasErrors(['code' => PaperCodeController::UNKNOWN]);
        $this->post(self::URL, ['code' => 'ABCD'])->assertSessionHasErrors(['code' => PaperCodeController::UNKNOWN]);
        $this->assertSame(2, DB::table('security_events')->where('action', 'paper_codes.lookup')->where('details', 'like', '%unknown%')->count());
    }

    public function test_einloesen_nur_mit_recht_und_rate_limit(): void
    {
        $this->signIn('reader');
        $this->get(self::PAGE)->assertForbidden();
        $this->post(self::URL, ['code' => 'ABCD'])->assertForbidden();

        $this->signIn('editor');
        for ($i = 0; $i < 20; $i++) {
            $this->post(self::URL, ['code' => DocumentCode::generate()])->assertSessionHasErrors('code');
        }
        $this->post(self::URL, ['code' => DocumentCode::generate()])->assertStatus(429);
    }

    /** Auflage 1940: Ein zweites Fenster hat inzwischen ein anderes Blatt geprüft; bestätigt wird nur das angezeigte. */
    public function test_bestaetigen_nur_fuer_das_angezeigte_blatt(): void
    {
        $student = $this->prepared();
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $pdf->specialNeedsBytes($student);

        $this->signIn('editor');
        $this->post(self::URL, ['code' => DocumentCodeModel::query()->where('document', 'formular')->sole()->code])->assertSessionHasNoErrors();
        $shown = session('zuteilung_papier_bestaetigen.check');
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.check', $shown));
        $this->post(self::URL, ['code' => DocumentCodeModel::query()->where('document', 'rueckseite')->sole()->code])->assertSessionHasNoErrors();
        foreach ([$shown, '', null] as $check) {
            $this->post(self::URL.'/bestaetigen', ['confirm' => true, 'check' => $check])->assertSessionHasErrors(['code' => PaperCodeController::CHECK_FIRST]);
        }
        $form = TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail();
        $this->assertNull($form->form_paper_confirmed_at);
        $this->assertNull($form->paper_signature_confirmed_at);
    }

    /** Auflage 1941: Eine nach der Anzeige begonnene digitale Unterschrift wird nur mit Hinweis zurückgezogen. */
    public function test_laufende_unterschrift_nur_bewusst_zurueckziehen(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->formBytes($student);
        $kind = PaperConfirmation::kindFor($student, 'formular');
        $this->assertNotNull($kind);
        $this->signIn('editor');
        $this->post(self::URL, ['code' => DocumentCodeModel::query()->sole()->code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.signature_running', false));

        $running = new SignatureRequest;
        $running->forceFill([
            'transition_student_id' => $student->id, 'document_kind' => $kind,
            'status' => 'prepared', 'initiated_by_type' => 'user', 'provider' => 'fake',
        ])->save();
        $this->confirm()->assertSessionHasErrors(['code' => PaperCodeController::SIGNATURE_STARTED]);
        $this->assertSame('prepared', $running->refresh()->status);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('result.signature_running', true));
        $this->confirm(withdraw: true)->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $running->refresh()->status);
    }

    /** Auflagen 632, 1948: Ohne Recht für die Rückseite bleibt offen, ob dort eine digitale Unterschrift läuft. */
    public function test_laufende_unterschrift_der_rueckseite_ohne_recht_nicht_verraten(): void
    {
        $student = $this->prepared();
        $this->giveHandoverConsent($student);
        app(FormPdf::class)->specialNeedsBytes($student);
        $running = new SignatureRequest;
        $running->forceFill([
            'transition_student_id' => $student->id, 'document_kind' => SignatureRequest::KIND_SPECIAL_NEEDS,
            'status' => 'prepared', 'initiated_by_type' => 'user', 'provider' => 'fake',
        ])->save();
        $this->signIn('editor');
        $this->post(self::URL, ['code' => DocumentCodeModel::query()->sole()->code])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.signature_running', false)->where('result.signature_hidden', true));
        $this->confirm()->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $running->refresh()->status);
    }

    /** Auflage 1944: Die Kamera ist gesperrt ausser auf der eigens dafür geladenen Seite. */
    public function test_kamera_nur_mit_eigener_adresse(): void
    {
        $this->signIn('editor');
        $this->assertStringContainsString('camera=()', (string) $this->get(self::PAGE)->headers->get('Permissions-Policy'));
        $open = (string) $this->get(self::PAGE.'&kamera=1')->assertOk()->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $open);
        $this->assertStringContainsString('microphone=()', $open);
        // Link oder Lesezeichen von ausserhalb: gesperrt
        foreach (['none', 'cross-site'] as $site) {
            $this->assertStringContainsString('camera=()', (string) $this->get(self::PAGE.'&kamera=1', ['Sec-Fetch-Site' => $site])->assertOk()->headers->get('Permissions-Policy'));
        }
        $this->assertStringContainsString('camera=()', (string) $this->get('/verwaltung/zuteilung?kamera=1')->headers->get('Permissions-Policy'));
        $this->signIn('reader');
        $this->assertStringContainsString('camera=()', (string) $this->get(self::PAGE.'&kamera=1')->assertForbidden()->headers->get('Permissions-Policy'));
    }

    public function test_fruehere_adressen_leiten_weiter(): void
    {
        $this->signIn('editor');
        foreach (['papier', 'scan'] as $tab) {
            $this->get('/verwaltung/zuteilung/'.$tab.'?code=ABCD')->assertStatus(301)->assertRedirect('/verwaltung/zuteilung/dokumenteneingang?reiter='.$tab);
        }
        $this->signIn('reader');
        $this->get('/verwaltung/zuteilung/papier')->assertForbidden();
    }

    /** Auflage 615: Bestätigen zählt für sich, sonst wäre der Stapel nach der Hälfte der Blätter gesperrt. */
    public function test_bestaetigen_hat_eine_eigene_grenze(): void
    {
        $this->signIn('editor');
        for ($i = 0; $i < 30; $i++) {
            $this->post(self::URL.'/bestaetigen', ['confirm' => true])->assertSessionHasErrors('code');
        }
        $this->post(self::URL.'/bestaetigen', ['confirm' => true])->assertStatus(429);
        $this->post(self::URL, ['code' => 'ABCD'])->assertSessionHasErrors('code');
    }

    public function test_nicht_eintretend_loescht_die_codes(): void
    {
        $student = $this->prepared();
        app(FormPdf::class)->placementDecisionBytes($student, 1);
        $code = DocumentCodeModel::query()->sole()->code;
        $result = app(NotEnteringService::class)->mark($student);
        $this->assertSame(1, $result['document_codes']);
        $this->assertSame(0, DocumentCodeModel::query()->count());

        $this->signIn('editor');
        $this->post(self::URL, ['code' => $code])->assertSessionHasErrors(['code' => PaperCodeController::UNKNOWN]);
    }

    /**
     * #347: Papier gilt immer. Mit ausgeschaltetem Deepsign und ohne Unterschriftsfeld lässt sich ein Kind allein mit
     * Papier und Dokumentcode abschliessen; nichts im Ablauf verlangt eine digitale Unterschrift, kein Hinweis darauf.
     */
    public function test_allein_mit_papier_ohne_deepsign_und_ohne_unterschriftsfeld(): void
    {
        config(['registry.features.deepsign' => false, 'registry.features.onsite_signature' => false]);
        $student = $this->prepared();
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['submitted_at' => now(), 'status' => 'submitted']);
        $this->assertFalse(TeacherChecklist::signed($student->refresh()->load('signatureRequests')));

        // Klassenlehrperson: weder Abschnitt «Digitale Unterschrift» noch Unterschriftsfeld, Adressen 404
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.available', false)
            ->where('onsite.available', false)
            ->where('features.deepsign', false)
            ->where('features.onsite_signature', false));
        $this->post($url.'/unterschrift', [])->assertNotFound();
        $this->post($url.'/unterschrift-vor-ort', [])->assertNotFound();
        $this->get($url.'/unterschrift-vor-ort/code')->assertNotFound();
        $this->flushSession();

        // Verwaltung: Ausdruck mit Dokumentcode, Papier zuordnen und bestätigen
        $pdf = app(FormPdf::class);
        $pdf->formBytes($student);
        $pdf->placementDecisionBytes($student, 2);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$student->id.'/unterschrift/formular/erneut-senden')->assertNotFound();
        foreach (DocumentCodeModel::query()->whereIn('document', ['formular', 'ze2'])->pluck('code') as $code) {
            $this->post(self::URL, ['code' => $code])->assertSessionHasNoErrors();
            $this->confirm()->assertSessionHasNoErrors();
        }
        $this->assertTrue(TeacherChecklist::signed($student->refresh()->load('signatureRequests')));
        $this->assertSame(0, DB::table('signature_requests')->count());

        // Elterninformation ohne Deepsign und ohne Unterschrift vor Ort
        $info = json_encode(SignatureInfo::sections(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Deepsign', (string) $info);
        $this->assertStringNotContainsString('Vor Ort', (string) $info);
        $this->assertStringContainsString('Papier', (string) $info);
    }

    /** #347: Die Optionen sind einzeln einstellbar. */
    public function test_deepsign_und_unterschriftsfeld_einzeln_einstellbar(): void
    {
        $student = $this->prepared();
        $url = '/uebertritt/kinder/'.$student->id;
        foreach ([[true, false], [false, true]] as [$deepsign, $onsite]) {
            config(['registry.features.deepsign' => $deepsign, 'registry.features.onsite_signature' => $onsite]);
            $this->signInTeacher();
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('signature.available', $deepsign)
                ->where('onsite.available', fn ($available): bool => $onsite ? is_bool($available) : $available === false));
            $info = (string) json_encode(SignatureInfo::sections(), JSON_UNESCAPED_UNICODE);
            $this->assertSame($deepsign, str_contains($info, 'Deepsign'));
            $this->assertSame($onsite, str_contains($info, 'Vor Ort'));
            $this->assertStringContainsString('immer auf Papier', $info);
            $this->flushSession();
        }
    }

    /**
     * #731: Erst wenn die Schule es bestätigt, ersetzt die digitale Unterschrift das Papier, je Weg getrennt.
     */
    public function test_digitale_unterschrift_ersetzt_das_papier_nur_nach_bestaetigung(): void
    {
        config(['registry.features.deepsign' => true, 'registry.features.onsite_signature' => true]);
        $channels = ['paper' => 5, 'digital' => 3, 'onsite' => 2];
        $info = fn (): string => (string) json_encode(SignatureInfo::sections(), JSON_UNESCAPED_UNICODE);

        // Vorgabe: Papier
        $this->assertSame(DigitalSignature::NONE, RegistrySettings::digitalSignature());
        $this->assertSame(5, DigitalSignature::paperMissing($channels));
        $this->assertStringContainsString('in jedem Fall zusätzlich', DigitalSignature::paperHint());
        $this->assertSame(OnsiteSignatures::LEGAL_NOTE, DigitalSignature::onsiteNote(false));
        $this->assertStringContainsString('immer auf Papier', $info());

        app(Settings::class)->set([RegistrySettings::DIGITAL_SIGNATURE => DigitalSignature::DEEPSIGN], null);
        $this->assertSame(2, DigitalSignature::paperMissing($channels));
        $this->assertSame(OnsiteSignatures::LEGAL_NOTE, DigitalSignature::onsiteNote(false));
        $this->assertStringNotContainsString('immer auf Papier', $info());
        $this->assertStringContainsString('unterschreiben Sie bitte zusätzlich den Ausdruck auf Papier', $info());
        // ohne Deepsign nützt die Bestätigung den Eltern nichts: es bleibt beim Papier
        config(['registry.features.deepsign' => false]);
        $this->assertStringContainsString('immer auf Papier', $info());
        $this->assertStringContainsString('in jedem Fall zusätzlich', DigitalSignature::paperHint());
        config(['registry.features.deepsign' => true]);

        app(Settings::class)->set([RegistrySettings::DIGITAL_SIGNATURE => DigitalSignature::BOTH], null);
        $this->assertSame(0, DigitalSignature::paperMissing($channels));
        $this->assertNull(DigitalSignature::onsiteNote(false));
        $this->assertStringContainsString('Beilage «Fördermassnahmen»', (string) DigitalSignature::onsiteNote(true));
        $this->assertStringContainsString('Haben Sie digital unterschrieben, brauchen Sie kein Papier mehr.', $info());
        // Papier bleibt immer möglich; die Rückseite kommt in allgemeinen Hinweisen nie vor (Auflage 632)
        $this->assertStringContainsString('Das ist immer möglich', $info());
        $this->assertStringNotContainsString('Beilage «Fördermassnahmen»', $info().DigitalSignature::paperHint());

        // die Erinnerung übernimmt den Hinweis
        $mail = new SignatureReminderMail('Petra Muster', '6a', 'Schulhaus Muster', '30.04.2027', 2, '01.03.2027');
        $mail->assertSeeInText('brauchen keinen Papierausdruck');
        $mail->assertDontSeeInText('in jedem Fall zusätzlich');
    }
}
