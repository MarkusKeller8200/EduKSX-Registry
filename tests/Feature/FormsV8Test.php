<?php

namespace Tests\Feature;

use App\Approvals\SchoolApprovals;
use App\Http\Controllers\Verwaltung\PaperCodeController;
use App\Http\Controllers\Verwaltung\PaperScanController;
use App\Models\DocumentCode as DocumentCodeModel;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Signature\PaperCodeState;
use App\Signature\SignatureFields;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCode;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Output;
use App\Transition\Form\OverlayPdf;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Formulare V8 (#825, U114, Auflagen 2190–2201): Personaldaten, Zuteilungsentscheid 1 und 2, Fördermassnahmen. Erfundene Daten.
 */
final class FormsV8Test extends TestCase
{
    use ApprovesTexts, RefreshDatabase, TransitionFixtures;

    private const DOCUMENTS = [DocumentCodes::PERSONAL_DATA, DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION, DocumentCodes::SPECIAL_NEEDS];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    private function prepared(bool $submitted = true): TransitionStudent
    {
        $id = $this->student->id;
        $this->student->forceFill(['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen', 'phone' => '044 000 00 01'])->save();
        TransitionGuardian::factory()->create(['transition_student_id' => $id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Erstperson', 'first_name' => 'Erika', 'email' => 'erika@eltern.example', 'details' => ['street_address' => 'Musterweg 1', 'postal_code' => '8888']]);
        TransitionGuardian::factory()->create(['transition_student_id' => $id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Zweitperson', 'first_name' => 'Emil', 'email' => 'emil@eltern.example', 'details' => ['street_address' => 'Anderswo 9', 'postal_code' => '7777']]);
        TransitionForm::factory()->create([
            'transition_student_id' => $id, 'submitted_at' => $submitted ? now() : null, 'remarks' => 'MERKWERTBEMERKUNG',
        ]);
        PlacementDecision::factory()->create(['transition_student_id' => $id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'disagreed', 'status' => 'submitted', 'submitted_at' => now(), 'conversation_remark' => 'MERKWERTGESPRAECH']);
        PlacementDecision::factory()->create(['transition_student_id' => $id, 'stage' => 2, 'division' => 'C', 'parent_consent' => 'agreed', 'status' => 'submitted', 'submitted_at' => now()]);

        return TransitionStudent::query()->findOrFail($id);
    }

    /** Text aller entpackten Inhaltsströme. */
    private static function streams(string $bytes): string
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

    /** Enthält das PDF den Eintrag in der fetten Schrift der Felder (Glyphen-Nummern, siehe PaperCodeTest)? */
    private static function shows(string $bytes, string $needle): bool
    {
        $ctg = (string) gzuncompress((string) file_get_contents(resource_path('fonts/pdf/'.OverlayPdf::FONT.'b.ctg.z')));
        $glyphs = implode('', array_map(fn (string $char): string => substr($ctg, 2 * mb_ord($char), 2), mb_str_split($needle)));

        return str_contains(self::streams($bytes), str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', '\\r'], $glyphs));
    }

    private static function pages(string $bytes): int
    {
        return (int) preg_match_all('#/Type\s*/Page\b(?!s)#', $bytes);
    }

    public function test_vorlagen_neutral_mit_pruefsumme_und_feldern_auf_der_seite(): void
    {
        foreach (self::DOCUMENTS as $document) {
            foreach (FormsV8::layouts($document) as $index => $layout) {
                $this->assertSame($layout['sha256'], hash_file('sha256', base_path($layout['template'])), $document);
                $this->assertSame($index + 1, $layout['page']);
                foreach ($layout['fields'] as $key => $field) {
                    $this->assertGreaterThanOrEqual(0, min($field['x'], $field['y']), "{$document}.{$key}");
                    $this->assertLessThanOrEqual(210, $field['x'] + ($field['w'] ?? $field['size'] ?? 0), "{$document}.{$key}");
                    $this->assertLessThanOrEqual(297, $field['y'] + ($field['h'] ?? $field['size'] ?? 0), "{$document}.{$key}");
                }
            }
            $bytes = (string) file_get_contents(base_path($layout['template']));
            foreach (['/Author', '/JavaScript', '/OpenAction', '/AcroForm', '/Widget', '/Metadata', 'xpacket'] as $needle) {
                $this->assertStringNotContainsString($needle, $bytes, $document);
            }
        }
    }

    public function test_neue_einschulung_hat_v8_und_jedes_blatt_zwei_seiten_mit_code_und_seitenzahl(): void
    {
        $this->assertSame(TransitionRound::FORMS_V8, TransitionRound::query()->findOrFail($this->round->id)->form_version);
        $student = $this->prepared();
        foreach (self::DOCUMENTS as $document) {
            $bytes = app(FormsV8::class)->bytes($student, $document);
            $this->assertSame(2, self::pages($bytes), $document);
            $this->assertStringNotContainsString('/AcroForm', $bytes);
            // Metadaten ohne Kindernamen
            $this->assertStringNotContainsString('Bärtschi', $bytes);
            $this->assertStringNotContainsString(mb_convert_encoding('Bärtschi', 'UTF-16BE', 'UTF-8'), $bytes);
            $this->assertTrue(self::shows($bytes, 'Bärtschi'), $document.': Einträge fett');
            $this->assertSame(1, DocumentCodeModel::query()->where('document', $document)->count());
        }
        // gleicher Stand, gleicher Code; jede leere Vorlage ohne Kind und ohne Code
        app(FormsV8::class)->bytes($student, DocumentCodes::FIRST_DECISION);
        foreach (self::DOCUMENTS as $document) {
            $this->assertSame(2, self::pages(app(FormsV8::class)->blankBytes($document)));
        }
        $this->assertSame(4, DocumentCodeModel::query()->count());
    }

    /** Auflage 2194: nicht erfasst ist «-», nicht enthalten ist leer; das Recht geht dem Wert vor. */
    public function test_strich_nur_bei_nicht_erfassten_angaben(): void
    {
        $student = $this->prepared();
        $values = app(FormsV8::class)->values($student, DocumentCodes::PERSONAL_DATA);
        $this->assertArrayHasKey('external_ref', $values);
        $teacher = FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView);
        $this->assertSame('Musterweg 1', $teacher['street_address']);
        foreach (['external_ref', 'emergency1_phone', 'gender', 'guardian_1_custody_yes', 'guardian_1_born_on', 'curriculum'] as $key) {
            $this->assertArrayNotHasKey($key, $teacher, $key);
        }
        $nothing = FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView(personal: false, nationality: false, language: false));
        foreach (['street_address', 'phone', 'nationality', 'first_language', 'guardian_1_last_name'] as $key) {
            $this->assertArrayNotHasKey($key, $nothing, $key);
        }
        // ohne gespeicherte Angabe bleibt das Recht massgebend
        $student->forceFill(['nationality_code' => null])->save();
        $values = app(FormsV8::class)->values($student->refresh(), DocumentCodes::PERSONAL_DATA);
        $this->assertArrayNotHasKey('nationality', FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView(nationality: false)));
        $this->assertNull(FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView)['nationality']);
        // Unterschriften und Kästchen ohne Eintrag: Ort und Datum bleiben für die Hand frei
        $this->assertArrayNotHasKey('teacher_place_date', app(FormsV8::class)->values($student, DocumentCodes::SPECIAL_NEEDS));
        // AHV-Nummer steht nie im Dokument, auch nicht, ob sie fehlt
        $this->assertSame([], preg_grep('/social|ahv/i', array_keys($values)));
    }

    /** #847: kein Feld und kein Text zu Gesundheit und Konfession auf den Personaldaten. */
    public function test_personaldaten_ohne_besondere_angaben(): void
    {
        $fields = array_merge(...array_map(fn (array $layout): array => array_keys($layout['fields']), FormsV8::layouts(DocumentCodes::PERSONAL_DATA)));
        $this->assertSame([], preg_grep('/^isr$|religion|diet|pork|complaints|allerg|medication|remarks/', $fields));
        $text = self::streams((string) file_get_contents(resource_path('forms/v8-personal.pdf')));
        $this->assertStringContainsString('Erziehungsberechtigte Person 2', $text);
        foreach (['esondere Angaben', 'Konfession', 'Allergien', 'Medikamente', 'Schweinefleisch', 'Beschwerden'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }
    }

    /** #826: Kästchen nur für geführte Abteilungen, Fächer und Stufen; ein gesetztes Kreuz bleibt sichtbar. */
    public function test_kaestchen_nur_fuer_gefuehrte_abteilungen_und_faecher(): void
    {
        $student = $this->prepared();
        $student->round->forceFill(['divisions' => 'A,B', 'level_subjects' => 'mathematics', 'levels' => 'I,II'])->save();
        $boxes = function (string $document) use ($student): array {
            $page = app(FormsV8::class)->pages($student->refresh(), $document, new FormView)[0];

            return array_values(preg_grep('/^division_|^level_/', array_keys($page[0]['fields'])) ?: []);
        };
        $this->assertEqualsCanonicalizing(['division_a', 'division_b', 'level_mathematics_i', 'level_mathematics_ii'], $boxes(DocumentCodes::FIRST_DECISION));
        // Beschriftung der fehlenden Kästchen ist abgedeckt
        $page = app(FormsV8::class)->pages($student->refresh(), DocumentCodes::FIRST_DECISION, new FormView)[0];
        $blank = array_values(preg_grep('/^blank_/', array_keys($page[0]['fields'])) ?: []);
        $this->assertEqualsCanonicalizing(['blank_division_c', 'blank_german', 'blank_french', 'blank_english', 'blank_III'], $blank);
        $this->assertStringStartsWith('%PDF', app(FormsV8::class)->blankBytes(DocumentCodes::FIRST_DECISION));
        // ZE2 trägt schon die Abteilung C
        $this->assertContains('division_c', $boxes(DocumentCodes::SECOND_DECISION));
    }

    /** Auflage 2192: je Person ein eigenes Blatt. */
    public function test_blatt_fuer_eine_person_ohne_die_andere(): void
    {
        $student = $this->prepared();
        $values = app(FormsV8::class)->values($student, DocumentCodes::PERSONAL_DATA);
        $first = FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView(office: true, guardian: 1));
        $second = FormsV8::limit($student, DocumentCodes::PERSONAL_DATA, $values, new FormView(office: true, guardian: 2));
        $this->assertSame(['Erstperson', 'Musterweg 1'], [$first['guardian_1_last_name'], $first['street_address']]);
        $this->assertSame('Zweitperson', $second['guardian_2_last_name']);
        $this->assertSame([], preg_grep('/^guardian_2_|^emergency|^external_ref$/', array_keys($first)));
        // andere Adresse: wo das Kind lebt, steht nicht auf dem Blatt
        $this->assertSame([], preg_grep('/^guardian_1_|^emergency|^street_address$|^phone$|^locality$/', array_keys($second)));
        // auch Schule, Klasse, Gemeinde und Klassenlehrperson nicht (#847)
        $this->assertSame('Musterweg 1', $first['street_address']);
        $this->assertArrayHasKey('school', $first);
        $this->assertSame([], preg_grep('/school|^class$|^municipality$|^division$|^curriculum|^teacher_|^entry_on$|kindergarten/', array_keys($second)));

        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $pdf = (string) $this->get($url.'/personaldaten.pdf?person=1')->assertOk()->getContent();
        $this->assertTrue(self::shows($pdf, 'Erstperson'));
        $this->assertFalse(self::shows($pdf, 'Zweitperson'));
        $this->get($url.'/personaldaten.pdf?person=3')->assertNotFound();
        TransitionGuardian::query()->where('position', 2)->update(['no_delivery_at' => now()]);
        $this->get($url.'/personaldaten.pdf?person=2')->assertNotFound();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('forms_v8', true)->where('school_form', true)
            ->has('personal_sheets', 1)->where('personal_sheets.0.position', 1));
    }

    /** Geschützte Kontaktangaben (#884, Auflage 2242): Entscheide und Fördermassnahmen verraten nicht, wo das Kind zur Schule geht. */
    public function test_entscheide_ohne_schule_und_klasse_bei_geschuetzten_kontaktangaben(): void
    {
        $student = $this->prepared();
        PlacementDecision::query()->toBase()->update(['decided_place' => 'Musterhausen', 'decided_on' => '2027-02-12', 'conversation_place' => 'Musterhausen', 'conversation_held_on' => '2027-02-11', 'school_head_name' => 'Leitung Muster']);
        $documents = [DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION, DocumentCodes::SPECIAL_NEEDS];
        $values = fn (string $document): array => FormsV8::limit($this->student->refresh()->load('guardians'), $document, (new FormsV8)->values($this->student->refresh(), $document), new FormView);
        $schooling = ['municipality', 'school', 'class', 'teacher_family_name', 'teacher_given_name', 'teacher_phone'];
        foreach ($documents as $document) {
            $this->assertSame([], array_diff($schooling, array_keys($values($document))), $document);
        }
        $this->assertSame('Musterhausen, 12.02.2027', $values(DocumentCodes::FIRST_DECISION)['decided_place_date']);
        $codes = array_map(fn (string $d): string => (new DocumentCodes)->codeFor($student->refresh(), $d, (new FormsV8)->values($student, $d)), $documents);

        $student->forceFill(['contact_protected_at' => now()])->save();
        foreach ($documents as $document) {
            $shown = $values($document);
            $this->assertSame([], array_intersect([...$schooling, 'school_head_name'], array_keys($shown)), $document);
            $this->assertStringNotContainsString('Musterhausen', (string) json_encode($shown), $document);
            $this->assertSame($student->family_name, $shown['family_name'], $document);
        }
        $this->assertSame('12.02.2027', $values(DocumentCodes::FIRST_DECISION)['decided_place_date']);
        // schon gedruckte Blätter lassen sich weiter einlesen
        $this->assertSame($codes, array_map(fn (string $d): string => (new DocumentCodes)->codeFor($student->refresh(), $d, (new FormsV8)->values($student, $d)), $documents));

        // «keine Zustellung» bei einer Person wirkt gleich
        $student->forceFill(['contact_protected_at' => null])->save();
        $this->assertArrayHasKey('school', $values(DocumentCodes::FIRST_DECISION));
        TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', 2)->sole()->forceFill(['no_delivery_at' => now()])->save();
        $this->assertArrayNotHasKey('school', $values(DocumentCodes::FIRST_DECISION));
    }

    public function test_klassenlehrperson_nur_eigene_klasse_und_kein_gemeinsames_formular(): void
    {
        $student = $this->prepared();
        $this->signInTeacher();
        foreach (['personaldaten', 'entscheid-a', 'entscheid-b'] as $file) {
            $response = $this->get("/uebertritt/kinder/{$student->id}/{$file}.pdf")->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('Bärtschi', (string) $response->headers->get('Content-Disposition'));
            $this->get("/uebertritt/kinder/{$this->foreignStudent->id}/{$file}.pdf")->assertNotFound();
        }
        $this->get("/uebertritt/kinder/{$student->id}/formular.pdf")->assertNotFound();
        $this->assertTrue(DB::table('security_events')->where('action', 'personal_data.read')->exists());
    }

    /** Auflage 2190: «Weitere Beilagen vorhanden» setzt die Klassenlehrperson; das ZE1 folgt nie dem Zusatzformular. */
    public function test_weitere_beilagen_unabhaengig_von_foerdermassnahmen(): void
    {
        $student = $this->prepared(submitted: false);
        $pdf = app(FormPdf::class);
        $before = $pdf->documentValues($student, DocumentCodes::FIRST_DECISION);
        $this->assertFalse($before['has_attachments']);
        $this->requireSpecialNeeds($student);
        $this->assertTrue($student->refresh()->form?->special_needs_required);
        $this->assertSame($before, $pdf->documentValues($student, DocumentCodes::FIRST_DECISION));
        $student->form->forceFill(['has_attachments' => true])->save();
        $this->assertTrue($pdf->documentValues($student->refresh(), DocumentCodes::FIRST_DECISION)['has_attachments']);

        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('ze1.has_attachments', true));
        // mit den Blättern vor V8 gibt es das Kästchen nicht
        $this->useLegacyForms();
        $this->get('/uebertritt/kinder/'.$student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('forms_v8', false)->missing('ze1.has_attachments'));
        $this->get("/uebertritt/kinder/{$student->id}/personaldaten.pdf")->assertNotFound();
    }

    /** Auflage 2197: ZE1 und ZE2 ohne read_sensitive nur ohne Bemerkungen. */
    public function test_verwaltung_sieht_auf_den_blaettern_nur_was_ihr_recht_erlaubt(): void
    {
        $student = $this->prepared();
        $url = '/verwaltung/kinder/'.$student->id;
        $this->signIn('secretariat');
        $office = (string) $this->get($url.'/entscheid-a.pdf')->assertOk()->getContent();
        $this->assertTrue(self::shows($office, 'Bärtschi'));
        $this->assertFalse(self::shows($office, 'MERKWERTBEMERKUNG'));
        $this->assertFalse(self::shows($office, 'MERKWERTGESPRAECH'));
        $this->get($url.'/entscheid-b.pdf')->assertOk();
        $this->get($url.'/personaldaten.pdf')->assertOk();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('decision_pdfs', true)->where('school_form', false)->where('has_attachments', false));

        $this->signIn('school_head');
        $head = (string) $this->get($url.'/entscheid-a.pdf')->assertOk()->getContent();
        $this->assertTrue(self::shows($head, 'MERKWERTBEMERKUNG'));
        $this->assertTrue(self::shows($head, 'MERKWERTGESPRAECH'));
        // derselbe Stand, derselbe Code, unabhängig vom Recht
        $this->assertSame(1, DocumentCodeModel::query()->where('document', 'ze1')->count());

        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($url.'/entscheid-a.pdf')->assertForbidden();
        }
    }

    /** Auflage 2199: die Vorschau hinterlässt ausser dem Leseprotokoll nichts. */
    public function test_vorschau_ohne_code_mit_leseprotokoll(): void
    {
        $student = $this->prepared();
        $this->signInTeacher();
        foreach (['personaldaten', 'entscheid-a', 'entscheid-b'] as $file) {
            $bytes = (string) $this->get("/uebertritt/kinder/{$student->id}/{$file}.pdf?vorschau=1")->assertOk()->getContent();
            $this->assertStringContainsString(mb_convert_encoding(OverlayPdf::PREVIEW, 'Windows-1252', 'UTF-8'), self::streams($bytes), $file);
        }
        $this->assertSame(0, DocumentCodeModel::query()->count());
        $this->assertSame(3, DB::table('security_events')->whereIn('action', ['placement_decisions.read', 'personal_data.read'])->count());
        // auch die Blätter vor V8
        $this->useLegacyForms();
        foreach (['formular', 'entscheid-a'] as $file) {
            $bytes = (string) $this->get("/uebertritt/kinder/{$student->id}/{$file}.pdf?vorschau=1")->assertOk()->getContent();
            $this->assertStringContainsString(mb_convert_encoding(OverlayPdf::PREVIEW, 'Windows-1252', 'UTF-8'), self::streams($bytes), $file);
        }
        $this->assertSame(0, DocumentCodeModel::query()->count());
    }

    /** Auflagen 2195, 2196: Platzhalter nur eingeschaltet, nur in Vorschau und Datei zum Hochladen, nie aus Eingaben. */
    public function test_platzhalter_fuer_deepsign(): void
    {
        $student = $this->prepared();
        $student->form?->forceFill(['remarks' => 'Text #deepsign#boese@example.org# Ende'])->save();
        $student->refresh();
        $placeholders = fn (string $bytes): int => substr_count(self::streams($bytes), OverlayPdf::PLACEHOLDER);
        $forms = app(FormsV8::class);
        $url = "/uebertritt/kinder/{$student->id}/entscheid-a.pdf?ausgabe=deepsign";
        $this->signInTeacher();
        $this->get($url)->assertNotFound();
        $this->assertSame(0, $placeholders($forms->bytes($student, DocumentCodes::FIRST_DECISION, new FormView(output: Output::Preview))));

        // eingeschaltet, aber Vertrag, Ablage und Löschung nicht bestätigt: weiter nichts (#847)
        app(Settings::class)->set([RegistrySettings::SIGNATURE_PLACEHOLDERS => true]);
        $this->get($url)->assertNotFound();
        $this->approve(SchoolApprovals::SIGNATURE_UPLOAD);
        $fields = count(FormsV8::signatures(DocumentCodes::FIRST_DECISION));
        $this->assertSame($fields, $placeholders((string) $this->get($url)->assertOk()->getContent()));
        $this->assertSame($fields, $placeholders($forms->bytes($student, DocumentCodes::FIRST_DECISION, new FormView(output: Output::Preview))));
        // Ausdruck, Versand über die Schnittstelle, Fördermassnahmen und leere Vorlage: nie
        $printed = $forms->bytes($student, DocumentCodes::FIRST_DECISION);
        $this->assertSame(0, $placeholders($printed));
        $this->assertFalse(self::shows($printed, '#deepsign#'));
        $this->assertTrue(self::shows($printed, 'boese@example.org'));
        $this->assertSame(0, $placeholders($forms->bytes($student, DocumentCodes::SPECIAL_NEEDS, new FormView(output: Output::Preview))));
        $this->assertSame(0, $placeholders($forms->blankBytes(DocumentCodes::FIRST_DECISION)));
        // Verwaltung: keine Datei zum Hochladen
        $this->signIn('admin');
        $this->get("/verwaltung/kinder/{$student->id}/entscheid-a.pdf?ausgabe=deepsign")->assertNotFound();
    }

    /** Je Person ein eigenes Feld auf der richtigen Seite. */
    public function test_unterschriftsfelder_je_person_und_seite(): void
    {
        $this->assertSame('ze1_teacher', SignatureFields::field(SignatureRequest::KIND_FORM, 'teacher', false, false, true));
        $this->assertSame('ze1_parents', SignatureFields::field(SignatureRequest::KIND_FORM, 'guardian', false, false, true, 1));
        $this->assertSame('ze1_parents_2', SignatureFields::field(SignatureRequest::KIND_FORM, 'guardian', false, false, true, 2));
        $this->assertSame('ze2_parents_2', SignatureFields::field(SignatureRequest::KIND_SECOND_DECISION, 'guardian', true, false, true, 2));
        $pages = array_column(FormsV8::signatures(DocumentCodes::FIRST_DECISION), 'page');
        sort($pages);
        $this->assertSame([1, 2, 2, 2], $pages);
        // Blätter vor V8 unverändert: beide Eltern im selben Feld
        $this->assertSame(
            SignatureFields::field(SignatureRequest::KIND_FORM, 'guardian', false, false, false, 1),
            SignatureFields::field(SignatureRequest::KIND_FORM, 'guardian', false, false, false, 2),
        );
    }

    /** Auflage 2200: Seiten nach dem QR-Code ordnen, Unvollständiges und Doppeltes nicht ablegen. */
    public function test_stapel_ordnet_die_seiten_und_meldet_unvollstaendige_blaetter(): void
    {
        $student = $this->prepared();
        $forms = app(FormsV8::class);
        $forms->bytes($student, DocumentCodes::FIRST_DECISION);
        $forms->bytes($student, DocumentCodes::SECOND_DECISION);
        $code = fn (string $document): string => DocumentCodeModel::query()->where('document', $document)->sole()->code;
        [$first, $second] = [$code('ze1'), $code('ze2')];
        $this->signIn('admin');
        $status = function (array $pages): array {
            $this->post('/verwaltung/zuteilung/dokumenteneingang/scan', ['pages' => $pages])->assertSessionHasNoErrors();

            return array_map(fn (array $e): array => [$e['status'], $e['pages']], session('zuteilung_scan.entries'));
        };
        // zwei Blätter durcheinander
        $this->assertSame([['ready', [2, 1]], ['ready', [4, 3]]], $status([
            ['page' => 1, 'code' => DocumentCode::withPage($first, 2)], ['page' => 2, 'code' => DocumentCode::withPage($first, 1)],
            ['page' => 3, 'code' => DocumentCode::withPage($second, 2)], ['page' => 4, 'code' => DocumentCode::withPage($second, 1)],
        ]));
        $this->get('/verwaltung/zuteilung/dokumenteneingang?reiter=scan')->assertInertia(fn (AssertableInertia $page) => $page->where('stack.entries.0.complete', true));
        // Seite fehlt, Seite doppelt, eine Seite zu viel
        $this->assertSame([['incomplete', [1]]], $status([['page' => 1, 'code' => DocumentCode::withPage($first, 1)]]));
        $this->assertSame([['incomplete', [1, 2]]], $status([['page' => 1, 'code' => DocumentCode::withPage($first, 2)], ['page' => 2, 'code' => DocumentCode::withPage($first, 2)]]));
        // eine Seite von Hand eingegeben: die fehlende Seitenzahl ergibt sich
        $this->assertSame([['ready', [2, 1]]], $status([['page' => 1, 'code' => DocumentCode::withPage($first, 2)], ['page' => 2, 'code' => $first]]));
        // ein unvollständiges Blatt lässt sich nicht ablegen
        $status([['page' => 1, 'code' => DocumentCode::withPage($first, 1)]]);
        $this->post('/verwaltung/zuteilung/dokumenteneingang/scan/0/ablegen', ['confirm' => true, 'batch' => session('zuteilung_scan.batch'), 'page_numbers' => [1]], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['scan' => PaperScanController::NOT_READY]);
        $this->assertNull($student->refresh()->placementDecisions()->where('stage', 1)->sole()->signed_form_received_on);
    }

    /** Auflage 2201: Personaldaten werden weder bestätigt noch als Scan gespeichert; Codes gehen mit den Angaben. */
    public function test_personaldaten_nie_bestaetigt_oder_abgelegt(): void
    {
        $student = $this->prepared();
        app(FormsV8::class)->bytes($student, DocumentCodes::PERSONAL_DATA);
        $row = DocumentCodeModel::query()->sole();
        $this->assertFalse(PaperCodeState::confirmable($row));
        $this->signIn('admin');
        $this->post('/verwaltung/zuteilung/dokumenteneingang/papier', ['code' => $row->code.'/1'])->assertSessionHasNoErrors();
        $this->get('/verwaltung/zuteilung/dokumenteneingang?reiter=papier')->assertInertia(fn (AssertableInertia $page) => $page->where('result.note', PaperCodeController::NO_SIGNATURE));
        $this->post('/verwaltung/zuteilung/dokumenteneingang/scan', ['pages' => [['page' => 1, 'code' => $row->code.'/1'], ['page' => 2, 'code' => $row->code.'/2']]]);
        $this->assertSame('not_confirmable', session('zuteilung_scan.entries.0.status'));
        $this->assertSame(0, DB::table('paper_scans')->count());
    }

    public function test_leere_vorlagen_nur_angemeldet(): void
    {
        $this->get('/verwaltung/vorlagen/v8-personaldaten')->assertRedirect();
        $this->signInTeacher();
        foreach (['personaldaten', 'zuteilungsentscheid-1', 'zuteilungsentscheid-2', 'foerdermassnahmen'] as $name) {
            $this->get('/uebertritt/vorlagen/v8-'.$name)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        app(Settings::class)->set([RegistrySettings::SPECIAL_NEEDS_PAGE => false]);
        $this->get('/uebertritt/vorlagen/v8-foerdermassnahmen')->assertNotFound();
    }
}
