<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Auth\TwoFactor;
use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Categories\FormTemplateDraftCategory;
use App\Retention\Categories\FormTemplateVersionCategory;
use App\Signature\FakeSignatureService;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureFields;
use App\Signature\SignatureService;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Export\SignedDecisions;
use App\Transition\Form\DocumentCode as Code;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Output;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormExample;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplateIncomplete;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\Form\Templates\PdfText;
use App\Transition\SchoolModel;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use TCPDF;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Übertrittsformulare hochladen und Felder platzieren (#933, U146, Auflagen 2331–2340). Alle PDF erzeugt der Test, erfundene Daten.
 */
final class FormTemplateTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const URL = '/verwaltung/formulare/zuteilungsentscheid-1';

    private const ZE1 = DocumentCodes::FIRST_DECISION;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Formular mit zwei Seiten; $draw zeichnet auf jede Seite. */
    private static function form(string $text = 'EIGENESFORMULAR', int $pages = 2, string $format = 'A4', string $orientation = 'P', ?callable $draw = null, ?string $password = null): string
    {
        $pdf = new TCPDF($orientation, 'mm', $format, true, 'UTF-8', false);
        if ($password !== null) {
            $pdf->setProtection([], $password, null, 4);
        }
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAuthor('GEHEIMEAUTORIN');
        $pdf->SetTitle('GEHEIMERTITEL');
        for ($page = 1; $page <= $pages; $page++) {
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 11);
            $pdf->Text(20, 60, $text.' '.$page);
            $draw !== null && $draw($pdf, $page);
        }

        return $pdf->Output('', 'S');
    }

    /** @return array<string, mixed> */
    private static function moved(string $document = self::ZE1, float $x = 20.0): array
    {
        $layout = FormLayout::standard($document);
        $layout['fields']['1.family_name']['x'] = $x;

        return $layout;
    }

    private function send(string $bytes, ?array $layout = null, ?int $lock = null, string $url = self::URL, ?string $draft = null): TestResponse
    {
        return $this->from($url)->post($url.'/datei', [
            'file' => UploadedFile::fake()->createWithContent('formular.pdf', $bytes), 'layout' => json_encode($layout ?? self::moved()), 'lock' => $lock, 'draft' => $draft,
        ]);
    }

    private function released(string $document = self::ZE1, string $text = 'EIGENESFORMULAR', ?array $layout = null): FormTemplate
    {
        $store = new FormTemplates;
        $draft = $store->upload($document, FormBackground::normalize(self::form($text)), FormLayout::clean($document, $layout ?? self::moved($document)), null);

        return $store->release($document, $draft->lock_version, $draft->id);
    }

    private function prepared(): TransitionStudent
    {
        $this->createClassWithStudents();
        $id = $this->student->id;
        TransitionGuardian::factory()->create(['transition_student_id' => $id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Muster', 'first_name' => 'Eva']);
        TransitionForm::factory()->create(['transition_student_id' => $id, 'submitted_at' => now()]);
        PlacementDecision::factory()->create(['transition_student_id' => $id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'agreed', 'status' => 'submitted', 'submitted_at' => now()]);

        return TransitionStudent::query()->findOrFail($id);
    }

    private static function printed(TransitionStudent $student, Output $output = Output::Document): string
    {
        return PdfText::of((new FormsV8)->bytes($student, self::ZE1, new FormView(output: $output))) ?? '';
    }

    // ---------------------------------------------------------------- Rechte und Seite

    public function test_ansehen_mit_uebertritt_bearbeiten_nur_mit_einstellungen(): void
    {
        $this->get('/verwaltung/formulare')->assertRedirect('/anmelden');
        $this->signIn('reader');
        $this->get('/verwaltung/formulare')->assertForbidden();
        $draft = (new FormTemplates)->upload(self::ZE1, FormBackground::normalize(self::form()), FormLayout::clean(self::ZE1, self::moved()), null);

        $this->signIn('editor');
        $this->get('/verwaltung/formulare')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/formulare/index')->has('forms', 4)->where('can_edit', false)->where('forms.1.draft', null)->where('forms.1.version', null));
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit', false)->where('draft', null)->where('background', 'standard'));
        $this->get(self::URL.'/vorschau/aktuell.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        // Entwürfe gibt es für sie nicht (Auflage 2338)
        $this->get(self::URL."/hintergrund/{$draft->id}.pdf")->assertNotFound();
        $this->get(self::URL."/vorschau/{$draft->id}.pdf")->assertNotFound();
        $this->send(self::form())->assertForbidden();
        $this->put(self::URL.'/entwurf', ['layout' => self::moved()])->assertForbidden();
        $this->post(self::URL.'/freigeben', ['lock' => 0])->assertForbidden();
        $this->delete(self::URL.'/entwurf', ['lock' => 0])->assertForbidden();
        $this->post(self::URL.'/fassungen/standard/gelten-lassen')->assertForbidden();
        $this->post(self::URL.'/vorschau', ['layout' => self::moved()])->assertForbidden();

        $this->signIn('admin');
        $this->get('/verwaltung/formulare')->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit', true)->where('forms.1.draft.open', 0));
        $this->get(self::URL."/hintergrund/{$draft->id}.pdf")->assertOk();
        // Speichern ohne, Hochladen und Freigeben nur mit frischem zweitem Faktor
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(3)->getTimestamp()]);
        $this->send(self::form())->assertRedirectContains('bestaetigen');
        $this->post(self::URL.'/freigeben', ['lock' => 0])->assertRedirectContains('bestaetigen');
        $this->delete(self::URL.'/entwurf', ['lock' => 0])->assertRedirectContains('bestaetigen');
        $this->post(self::URL.'/fassungen/standard/gelten-lassen')->assertRedirectContains('bestaetigen');
        $this->delete(self::URL.'/fassungen/'.$draft->id)->assertRedirectContains('bestaetigen');
        $this->assertNull(FormTemplates::current(self::ZE1));
        $this->assertNotNull(FormTemplates::draft(self::ZE1));
    }

    public function test_fassung_einer_anderen_schule_gibt_es_nicht(): void
    {
        $foreign = Organization::run('01937a00-0000-7000-8000-0000000000bb', fn (): FormTemplate => $this->released());
        $this->signIn('admin');
        $this->assertNull(FormTemplates::current(self::ZE1));
        $this->get(self::URL."/hintergrund/{$foreign->id}.pdf")->assertNotFound();
        $this->get(self::URL."/vorschau/{$foreign->id}.pdf")->assertNotFound();
        $this->post(self::URL."/fassungen/{$foreign->id}/gelten-lassen")->assertNotFound();
        $this->delete(self::URL."/fassungen/{$foreign->id}")->assertNotFound();
    }

    public function test_foerdermassnahmen_nur_wenn_die_schule_sie_verwendet(): void
    {
        $this->signIn('admin');
        $this->get('/verwaltung/formulare/foerdermassnahmen')->assertOk();
        app(Settings::class)->set([RegistrySettings::SPECIAL_NEEDS_PAGE => false], null);
        $this->get('/verwaltung/formulare/foerdermassnahmen')->assertNotFound();
        $this->get('/verwaltung/formulare')->assertInertia(fn (AssertableInertia $page) => $page->has('forms', 3));
        $this->get('/verwaltung/formulare/anderes')->assertNotFound();
    }

    // ---------------------------------------------------------------- Datei

    public function test_gespeichert_wird_nur_der_seiteninhalt_ohne_metadaten_felder_und_skripte(): void
    {
        $bytes = FormBackground::normalize(self::form(draw: function (TCPDF $pdf): void {
            $pdf->TextField('GEHEIMESFELD', 60, 6, [], ['v' => 'GEHEIMERWERT', 'dv' => 'GEHEIMERWERT'], 20, 90);
            $pdf->IncludeJS('GEHEIMESSKRIPT();');
            $pdf->Annotation(20, 120, 10, 10, 'GEHEIMENOTIZ', ['Subtype' => 'Text']);
            $pdf->Link(20, 130, 30, 5, 'https://geheim.example');
        }));
        $text = (string) PdfText::of($bytes);
        $this->assertStringContainsString('EIGENESFORMULAR 1', $text);
        $this->assertStringContainsString('EIGENESFORMULAR 2', $text);
        $utf16 = fn (string $value): string => mb_convert_encoding($value, 'UTF-16BE');
        foreach (['GEHEIMEAUTORIN', 'GEHEIMERTITEL', 'GEHEIMESFELD', 'GEHEIMERWERT', 'GEHEIMESSKRIPT', 'GEHEIMENOTIZ', 'geheim.example'] as $secret) {
            $this->assertStringNotContainsString($secret, $bytes.$text, $secret);
            $this->assertStringNotContainsString($utf16($secret), $bytes, $secret);
        }
        foreach (['/JavaScript', '/AcroForm', '/Annots', '/EmbeddedFiles', '/PieceInfo'] as $feature) {
            $this->assertStringNotContainsString($feature, $bytes, $feature);
        }
    }

    public function test_metadaten_in_bildern_werden_entfernt_das_bild_bleibt(): void
    {
        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $segment = fn (int $marker, string $data): string => "\xFF".chr($marker).pack('n', strlen($data) + 2).$data;
        $jpeg = "\xFF\xD8".$segment(0xE1, "Exif\0\0GEHEIMEXIF").$segment(0xED, 'GEHEIMIPTC').$segment(0xFE, 'GEHEIMKOMMENTAR').substr($jpeg, 2);
        $bytes = FormBackground::normalize(self::withImage($jpeg, '/DCTDecode'));
        $this->assertStringNotContainsString('GEHEIM', $bytes);
        $this->assertStringContainsString('/DCTDecode', $bytes);
        $start = (int) strpos($bytes, "\xFF\xD8");
        $clean = imagecreatefromstring(substr($bytes, $start, strlen($jpeg)));
        $this->assertNotFalse($clean);
        $this->assertGreaterThan(190, imagecolorat($clean, 20, 20) >> 16);
        // angehängtes Vorschaubild mit eigenen Angaben
        $this->assertStringNotContainsString('GEHEIM', FormBackground::normalize(self::withImage($jpeg."\xFF\xD8".$segment(0xE1, 'GEHEIMZWEI')."\xFF\xD9", '/DCTDecode')));
        // Metadaten als Verweis auf weitere Objekte und direkt am Bild
        $this->assertStringNotContainsString('GEHEIM', FormBackground::normalize(self::withImage($jpeg, '/DCTDecode /PieceInfo << /Muster << /Private (GEHEIM\\) >> TEXT) /Weiter 8 0 R >> >>')));
        // Filter steht anderswo: nicht zu beurteilen
        $this->assertThrows(fn () => FormBackground::normalize(self::withImage($jpeg, '9 0 R', more: ['/DCTDecode'])), InvalidArgumentException::class);
        // gepackt: gleich behandelt
        $packed = FormBackground::normalize(self::withImage((string) gzcompress($jpeg), '[/FlateDecode /DCTDecode]'));
        $this->assertSame(1, preg_match('/\/Filter (\[?[^\]>]*DCTDecode\]?).*?stream\r?\n(.*?)endstream/s', $packed, $m));
        $this->assertStringNotContainsString('GEHEIM', str_contains($m[1], 'Flate') ? (string) gzuncompress($m[2]) : $m[2]);
    }

    /**
     * Zwei Seiten A4 mit einem Bild, von Hand geschrieben, mit XMP am Bild.
     *
     * @param  list<string>  $more  weitere Objekte ab Nummer 9
     */
    private static function withImage(string $data, string $filter, string $font = '/Subtype /Type1 /BaseFont /Helvetica', string $text = 'Formular', array $more = []): string
    {
        $content = "BT /F1 12 Tf 50 700 Td ({$text}) Tj ET q 60 0 0 60 50 500 cm /I1 Do Q";
        $page = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Contents 5 0 R /Resources << /Font << /F1 6 0 R >> /XObject << /I1 7 0 R >> >> >>';
        $xmp = '<x:xmpmeta>GEHEIMXMP</x:xmpmeta>';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>', $page, $page,
            '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream", "<< /Type /Font {$font} >>",
            "<< /Type /XObject /Subtype /Image /Width 40 /Height 40 /BitsPerComponent 8 /ColorSpace /DeviceRGB /Metadata 8 0 R /Filter {$filter} /Length ".strlen($data)." >>\nstream\n{$data}\nendstream",
            '<< /Type /Metadata /Subtype /XML /Length '.strlen($xmp)." >>\nstream\n{$xmp}\nendstream",
            ...$more,
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = '';
        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $size = count($objects) + 1;

        return $pdf."xref\n0 {$size}\n0000000000 65535 f \n{$offsets}trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    /** Querverweise nach einer Änderung neu schreiben. */
    private static function reindexed(string $pdf): string
    {
        $pdf = substr($pdf, 0, (int) strpos($pdf, "xref\n"));
        preg_match_all('/^(\d+) 0 obj$/m', $pdf, $m, PREG_OFFSET_CAPTURE);
        $size = count($m[0]) + 1;

        return $pdf."xref\n0 {$size}\n0000000000 65535 f \n".implode('', array_map(fn (array $o): string => sprintf("%010d 00000 n \n", $o[1]), $m[0]))
            ."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    public function test_schrift_mit_eigener_belegung_wird_abgelehnt(): void
    {
        $image = str_repeat("\x80", 40 * 40 * 3);
        $data = (string) gzcompress($image);
        $this->assertStringStartsWith('%PDF', FormBackground::normalize(self::withImage($data, '/FlateDecode')));
        $this->assertStringStartsWith('%PDF', FormBackground::normalize(self::withImage($data, '/FlateDecode', '/Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding')));
        foreach (['/Subtype /Type1 /BaseFont /Helvetica /Encoding << /Type /Encoding /Differences [65 /numbersign] >>', '/Subtype /Type3 /FontBBox [0 0 1 1] /FontMatrix [1 0 0 1 0 0] /CharProcs << >> /Encoding << /Differences [65 /a] >> /FirstChar 65 /LastChar 65 /Widths [1]'] as $font) {
            $this->assertThrows(fn () => FormBackground::normalize(self::withImage($data, '/FlateDecode', $font)), InvalidArgumentException::class, 'nicht prüfen');
            // Schrift direkt in den Ressourcen der Seite
            $direct = str_replace('/F1 6 0 R', "/F1 << /Type /Font {$font} >>", self::withImage($data, '/FlateDecode'));
            $this->assertNull(PdfText::of(self::reindexed($direct)));
        }
    }

    public function test_untaugliche_dateien_werden_mit_grund_abgelehnt(): void
    {
        $cases = [
            'kein PDF' => ['<html></html>', 'kein PDF'],
            'beschädigt' => ['%PDF-1.7 kaputt', 'nicht einlesen'],
            'eine Seite' => [self::form(pages: 1), 'hat 1 Seite'],
            'drei Seiten' => [self::form(pages: 3), 'hat 3 Seiten'],
            'quer' => [self::form(orientation: 'L'), 'nicht im Format A4 hoch'],
            'A5' => [self::form(format: 'A5'), 'nicht im Format A4 hoch'],
            'Passwort' => [self::form(password: 'Muster-Passwort-1'), 'Passwort'],
            'DeepSign' => [self::form('#deepsign#'), 'DeepSign'],
            'DeepSign gross und getrennt' => [self::form('# DeepSign observer'), 'DeepSign'],
            'zu gross' => ['%PDF-'.str_repeat('0', FormBackground::MAX_BYTES), '5 MB'],
        ];
        foreach ($cases as $case => [$bytes, $message]) {
            try {
                FormBackground::normalize($bytes);
                $this->fail($case);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $case);
            }
        }
        $this->signIn('admin');
        $this->send(self::form(pages: 1))->assertSessionHasErrors('file');
        $this->assertSame(0, FormTemplate::query()->count());
    }

    // ---------------------------------------------------------------- Stellen

    public function test_standard_aller_formulare_ist_gueltig_und_ergibt_dieselben_layouts(): void
    {
        foreach (FormCatalog::DOCUMENTS as $document) {
            $standard = FormLayout::standard($document);
            $clean = FormLayout::clean($document, json_decode((string) json_encode($standard), true));
            $this->assertEquals($standard, $clean, $document);
            $this->assertSame([], FormLayout::problems($document, $clean), $document);
            foreach (FormLayout::layouts($document, $clean) as $index => $layout) {
                $original = FormsV8::layouts($document)[$index];
                unset($original['fields']['social_security_number']);
                $this->assertSame(array_keys($original['fields']), array_keys($layout['fields']), $document);
                foreach ($original['fields'] as $key => $field) {
                    $this->assertEquals($field, array_intersect_key($layout['fields'][$key], $field), $document.' '.$key);
                }
                $this->assertEqualsWithDelta($original['code']['qr'], $layout['code']['qr'], 0.05, $document);
                $this->assertEqualsWithDelta($original['code']['text'], $layout['code']['text'], 0.05, $document);
            }
            $this->assertArrayNotHasKey('social_security_number', array_column(FormCatalog::entries($document), null, 'key'));
        }
    }

    public function test_eingaben_des_browsers_werden_geprueft(): void
    {
        $change = function (callable $edit): array {
            $layout = FormLayout::standard(self::ZE1);
            $edit($layout);

            return $layout;
        };
        $cases = [
            'unbekanntes Feld' => fn (array &$l) => $l['fields']['1.ahv'] = $l['fields']['1.family_name'],
            'neben dem Blatt' => fn (array &$l) => $l['fields']['1.family_name']['x'] = 180,
            'negativ' => fn (array &$l) => $l['fields']['1.family_name']['y'] = -1,
            'zu klein' => fn (array &$l) => $l['fields']['1.family_name']['w'] = 1,
            'keine Zahl' => fn (array &$l) => $l['fields']['1.family_name']['x'] = 'abc',
            'unendlich' => fn (array &$l) => $l['fields']['1.family_name']['x'] = '1e999',
            'Seite 3' => fn (array &$l) => $l['fields']['1.family_name']['page'] = 3,
            'zweimal auf einer Seite' => fn (array &$l) => $l['fields']['2.family_name']['page'] = 1,
            'Unterschrift fehlt' => function (array &$l): void {
                unset($l['signatures']['ze1_parents']);
            },
            'Code fehlt' => function (array &$l): void {
                unset($l['code'][2]);
            },
            'Pflichtfeld weggelassen' => function (array &$l): void {
                unset($l['fields']['1.family_name']);
                $l['omitted'][] = '1.family_name';
            },
            'Abteilung weggelassen' => function (array &$l): void {
                unset($l['fields']['1.division_a']);
                $l['omitted'][] = '1.division_a';
            },
        ];
        foreach ($cases as $case => $edit) {
            try {
                FormLayout::clean(self::ZE1, $change($edit));
                $this->fail($case);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('layout', $e->errors(), $case);
            }
        }
        // Feldart und Schrift kommen nie vom Browser
        $clean = FormLayout::clean(self::ZE1, $change(fn (array &$l) => $l['fields']['1.family_name'] += ['type' => 'image', 'font' => 'x']));
        $this->assertSame(['page', 'x', 'y', 'w', 'h'], array_keys($clean['fields']['1.family_name']));
    }

    public function test_freigabe_erst_wenn_alles_zugeordnet_ist_und_code_und_unterschriften_frei_liegen(): void
    {
        $store = new FormTemplates;
        $layout = self::moved();
        unset($layout['fields']['1.sport_school']);
        $draft = $store->save(self::ZE1, FormLayout::clean(self::ZE1, $layout), null);
        $this->assertThrows(fn () => $store->release(self::ZE1, $draft->lock_version, $draft->id), ValidationException::class, 'Sportschule');
        $layout['omitted'] = ['1.sport_school'];
        $layout['fields']['1.remarks'] = ['page' => 1, 'x' => 150, 'y' => 30, 'w' => 50, 'h' => 10];
        $draft = $store->save(self::ZE1, FormLayout::clean(self::ZE1, $layout), $draft->lock_version, $draft->id);
        $this->assertThrows(fn () => $store->release(self::ZE1, $draft->lock_version, $draft->id), ValidationException::class, 'Dokumentcode');
        $layout['fields']['1.remarks'] = ['page' => 1, 'x' => 80, 'y' => 255, 'w' => 50, 'h' => 10];
        $draft = $store->save(self::ZE1, FormLayout::clean(self::ZE1, $layout), $draft->lock_version, $draft->id);
        $this->assertThrows(fn () => $store->release(self::ZE1, $draft->lock_version, $draft->id), ValidationException::class, 'Unterschrift');
        $this->assertNull(FormTemplates::current(self::ZE1));
    }

    public function test_neu_gefuehrte_abteilung_muss_auf_dem_entscheid_stehen(): void
    {
        app(Settings::class)->set(['school_model.divisions' => 'A,B'], null);
        $layout = self::moved();
        unset($layout['fields']['1.division_c']);
        $layout['omitted'] = ['1.division_c'];
        $store = new FormTemplates;
        $draft = $store->save(self::ZE1, FormLayout::clean(self::ZE1, $layout), null);
        $this->assertSame([], FormLayout::problems(self::ZE1, FormTemplates::placement($draft)));
        // die Schule führt neu C, oder eine laufende Einschulung führt es noch
        $student = $this->prepared();
        TransitionRound::query()->update(['divisions' => 'A,B,C']);
        $this->assertThrows(fn () => $store->release(self::ZE1, $draft->lock_version, $draft->id), ValidationException::class, 'Abteilung C');

        // schon freigegeben: lieber kein Blatt als eines ohne das Kreuz
        TransitionRound::query()->update(['divisions' => 'A,B']);
        $store->release(self::ZE1, $draft->lock_version, $draft->id);
        $this->assertNotSame('', self::printed($student));
        TransitionRound::query()->update(['divisions' => 'A,B,C']);
        PlacementDecision::query()->sole()->update(['division' => 'C']);
        $this->assertThrows(fn () => self::printed($student->fresh() ?? $student), FormTemplateIncomplete::class, 'Abteilung C');
        // kein Dokumentcode für das Blatt, das nicht entsteht: Er bände das Kind an diese Fassung (#941)
        $this->assertSame(1, DocumentCode::query()->count());
        // und nicht wieder in Kraft setzen
        $old = FormTemplates::current(self::ZE1);
        $store->restore(self::ZE1, null);
        // mit einer vollständigen Fassung gelingt der Druck für dasselbe Kind (#941)
        $this->assertNotSame('', self::printed($student->fresh() ?? $student));
        $this->assertThrows(fn () => $store->restore(self::ZE1, $old), ValidationException::class, 'Abteilung C');
    }

    public function test_neuer_entwurf_nur_auf_der_fassung_die_beim_oeffnen_galt(): void
    {
        $this->signIn('admin');
        $first = $this->released();
        // ohne Entwurf geöffnet, inzwischen gibt jemand anderes eine Fassung frei: Stellen und Hintergrund passen nicht mehr zusammen
        $this->from(self::URL)->put(self::URL.'/entwurf', ['layout' => self::moved()])->assertSessionHasErrors('layout');
        $this->put(self::URL.'/entwurf', ['layout' => self::moved(), 'basis' => $first->id])->assertSessionHasNoErrors();
        $this->assertTrue(FormTemplates::draft(self::ZE1)?->ownBackground());
    }

    // ---------------------------------------------------------------- Ablauf

    public function test_hochladen_freigeben_wiederherstellen_und_loeschen_mit_nachweis_ohne_inhalt(): void
    {
        $this->signIn('admin');
        $this->send(self::form())->assertRedirect(self::URL)->assertSessionHas('status');
        $draft = FormTemplates::draft(self::ZE1);
        $this->assertNotNull($draft);
        $this->assertNull(FormTemplates::current(self::ZE1));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('draft.own', true)->where('background', $draft->id)->where('placement.fields', fn ($fields): bool => (float) $fields['1.family_name']['x'] === 20.0)->missing('draft.content'));
        // zweites Hochladen ohne den Stand des Entwurfs: jemand anderes hat ihn angelegt
        $this->send(self::form())->assertSessionHasErrors('layout');

        // Bestätigungen sind Pflicht (Auflagen 2331, 2337)
        $this->from(self::URL)->post(self::URL.'/freigeben', ['lock' => $draft->lock_version, 'draft' => $draft->id])->assertSessionHasErrors(['blank', 'questions']);
        $confirmed = ['blank' => true, 'questions' => true];
        $this->from(self::URL)->post(self::URL.'/freigeben', $confirmed + ['lock' => 99, 'draft' => $draft->id])->assertSessionHasErrors('layout');
        $this->post(self::URL.'/freigeben', $confirmed + ['lock' => $draft->lock_version, 'draft' => $draft->id])->assertRedirect(self::URL)->assertSessionHasNoErrors();
        $first = FormTemplates::current(self::ZE1);
        $this->assertSame([$draft->id, 1], [$first?->id, $first?->version]);
        $this->assertNull(FormTemplates::draft(self::ZE1));
        $this->assertStringContainsString('EIGENESFORMULAR', (string) PdfText::of((string) $this->get('/verwaltung/vorlagen/v8-zuteilungsentscheid-1')->assertOk()->getContent()));

        // die geltende lässt sich nicht löschen
        $this->from(self::URL)->delete(self::URL.'/fassungen/'.$first->id)->assertSessionHasErrors('version');
        $this->post(self::URL.'/fassungen/standard/gelten-lassen')->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('EIGENESFORMULAR', (string) PdfText::of((string) $this->get('/verwaltung/vorlagen/v8-zuteilungsentscheid-1')->getContent()));
        $this->post(self::URL."/fassungen/{$first->id}/gelten-lassen")->assertSessionHasNoErrors();
        $third = FormTemplates::current(self::ZE1);
        $this->assertSame([3, $first->sha256], [$third?->version, $third?->sha256]);
        // die geltende ist eine Kopie derselben Datei: zuerst eine andere gelten lassen
        $this->from(self::URL)->delete(self::URL.'/fassungen/'.$first->id)->assertSessionHasErrors('version');
        $this->post(self::URL.'/fassungen/standard/gelten-lassen')->assertSessionHasNoErrors();
        (new FormTemplates)->upload(self::ZE1, FormTemplate::query()->findOrFail($first->id)->background(), FormLayout::clean(self::ZE1, self::moved()), null);
        $this->delete(self::URL.'/fassungen/'.$first->id)->assertSessionHasNoErrors();
        // überall weg, auch in der Kopie und im Entwurf (Auflage 2332)
        $this->assertSame(0, FormTemplate::query()->where('sha256', $first->sha256)->count());
        $this->assertNull(FormTemplates::draft(self::ZE1));

        $entries = DB::table('security_events')->get()->toJson();
        foreach (['uploaded', 'released', 'restored', 'withdrawn', $first->id, (string) $first->sha256] as $expected) {
            $this->assertStringContainsString($expected, $entries);
        }
        $history = DB::table(DataChanges::table())->where('subject_type', 'form_templates')->pluck('changes')->implode("\n");
        $this->assertNotSame('', $history);
        $this->assertStringNotContainsString(substr((string) $third?->content, 0, 40) ?: 'JVBERi', $history);
        $this->assertStringNotContainsString('JVBERi', $history.$entries);
    }

    public function test_felder_ohne_eigene_datei_verschieben_und_entwurf_verwerfen(): void
    {
        $this->signIn('admin');
        $this->put(self::URL.'/entwurf', ['layout' => self::moved()])->assertRedirect(self::URL)->assertSessionHasNoErrors();
        $draft = FormTemplates::draft(self::ZE1);
        $this->assertFalse($draft?->ownBackground());
        $this->put(self::URL.'/entwurf', ['layout' => self::moved(x: 30), 'lock' => $draft?->lock_version, 'draft' => $draft?->id])->assertSessionHasNoErrors();
        // veralteter Stand
        $this->from(self::URL)->put(self::URL.'/entwurf', ['layout' => self::moved(), 'lock' => $draft?->lock_version, 'draft' => $draft?->id])->assertSessionHasErrors('layout');
        $draft = FormTemplates::draft(self::ZE1);
        $this->delete(self::URL.'/entwurf', ['lock' => $draft?->lock_version, 'draft' => $draft?->id])->assertSessionHasNoErrors();
        $this->assertStringContainsString('discarded', DB::table('security_events')->get()->toJson());
        $this->assertSame(0, FormTemplate::query()->count());
    }

    /** Jeder neue Entwurf beginnt mit Stand 0: Ein alter Reiter darf den Entwurf einer anderen Person nicht treffen (#940). */
    public function test_alter_reiter_trifft_keinen_neuen_entwurf_mit_gleichem_stand(): void
    {
        $this->signIn('admin');
        $store = new FormTemplates;
        $seen = $store->save(self::ZE1, FormLayout::clean(self::ZE1, self::moved()), null);
        $store->discard(self::ZE1, $seen->lock_version, $seen->id);
        $new = $store->save(self::ZE1, FormLayout::clean(self::ZE1, self::moved(x: 40)), null);
        $this->assertSame($seen->lock_version, $new->lock_version);

        $old = ['lock' => $seen->lock_version, 'draft' => $seen->id];
        $this->from(self::URL)->put(self::URL.'/entwurf', $old + ['layout' => self::moved(x: 55)])->assertSessionHasErrors('layout');
        $this->send(self::form(), lock: $seen->lock_version, draft: $seen->id)->assertSessionHasErrors('layout');
        $this->from(self::URL)->post(self::URL.'/freigeben', $old + ['blank' => true, 'questions' => true])->assertSessionHasErrors('layout');
        $this->from(self::URL)->delete(self::URL.'/entwurf', $old)->assertSessionHasErrors('layout');
        $this->assertSame($new->layout, FormTemplates::draft(self::ZE1)?->layout);
        $this->assertNull(FormTemplates::current(self::ZE1));

        $this->from(self::URL)->delete(self::URL.'/entwurf', ['lock' => $new->lock_version, 'draft' => $new->id])->assertSessionHasNoErrors();
        $this->assertNull(FormTemplates::draft(self::ZE1));
    }

    public function test_vorschau_mit_erfundenen_angaben_speichert_nichts(): void
    {
        $this->signIn('admin');
        $this->assertNull(Code::normalize(FormExample::CODE), 'Der Beispielcode darf kein gültiger Code sein.');
        foreach (FormCatalog::DOCUMENTS as $slug => $document) {
            $text = (string) PdfText::of((string) $this->postJson("/verwaltung/formulare/{$slug}/vorschau", ['layout' => FormLayout::standard($document)])->assertOk()->getContent());
            $this->assertStringContainsString('Lina', $text);
            $this->assertStringContainsString('VORSCHAU', $text);
        }
        $this->postJson(self::URL.'/vorschau', ['layout' => []])->assertStatus(422);
        $this->assertSame([0, 0], [FormTemplate::query()->count(), DocumentCode::query()->count()]);
    }

    /** @return list<string> Stellen aller Texte eines PDF in Punkten, «x y» ab der linken unteren Ecke */
    private static function spots(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $content = implode("\n", array_map(fn (string $stream): string => (string) @gzuncompress($stream), $streams[1]));
        preg_match_all('/(-?[\d.]+ -?[\d.]+) Td/', $content, $m);

        return $m[1];
    }

    public function test_verschobenes_feld_steht_in_der_vorschau_am_neuen_ort(): void
    {
        $this->signIn('admin');
        $layout = FormLayout::standard(self::ZE1);
        $preview = fn (array $layout): array => self::spots((string) $this->postJson(self::URL.'/vorschau', ['layout' => $layout])->assertOk()->getContent());
        $before = $preview($layout);
        $layout['fields']['1.family_name'] = ['page' => 1, 'x' => 101.3, 'y' => 141.7, 'w' => 60, 'h' => 6];
        $after = $preview($layout);
        // genau ein Eintrag steht anders, und zwar im neuen Feld
        $this->assertCount(count($before), $after);
        $new = array_values(array_diff($after, $before));
        $this->assertCount(1, $new);
        [$x, $y] = array_map(fn (string $value): float => (float) $value * 25.4 / 72, explode(' ', $new[0]));
        $this->assertEqualsWithDelta(101.3, $x, 2.0);
        $this->assertGreaterThan(141.7, 297 - $y);
        $this->assertLessThan(147.7, 297 - $y);
    }

    public function test_formular_eines_kindes_und_uebersicht_folgen_erst_der_freigabe_und_wieder_dem_standard(): void
    {
        $student = $this->prepared();
        $student->forceFill(['locality' => 'Musterhausen'])->save();
        $child = fn (): string => self::printed($student, Output::Preview);
        $status = fn (string $key, mixed $value): TestResponse => $this->get('/verwaltung/formulare')->assertInertia(fn (AssertableInertia $page) => $page->where('forms.1.'.$key, $value));
        $this->signIn('admin');
        $this->send(self::form())->assertSessionHasNoErrors();
        $status('version', null);
        $status('draft.open', 0);
        $this->assertStringNotContainsString('EIGENESFORMULAR', $child(), 'Entwurf ohne Wirkung');

        $open = FormTemplates::draft(self::ZE1);
        $this->post(self::URL.'/freigeben', ['lock' => $open?->lock_version, 'draft' => $open?->id, 'blank' => true, 'questions' => true])->assertSessionHasNoErrors();
        $status('version.own', true);
        $status('draft', null);
        $this->assertStringContainsString('EIGENESFORMULAR', $child());
        // auch ohne Recht zum Bearbeiten: leeres Formular und Vorschau in der geltenden Fassung
        $this->signIn('editor');
        foreach (['/verwaltung/vorlagen/v8-zuteilungsentscheid-1', self::URL.'/vorschau/aktuell.pdf'] as $url) {
            $this->assertStringContainsString('EIGENESFORMULAR', (string) PdfText::of((string) $this->get($url)->assertOk()->getContent()), $url);
        }

        $this->signIn('admin');
        $this->post(self::URL.'/fassungen/standard/gelten-lassen')->assertSessionHasNoErrors();
        $status('version.own', false);
        $status('version.moved', false);
        $this->assertStringNotContainsString('EIGENESFORMULAR', $child());
    }

    // ---------------------------------------------------------------- Fassung je Kind (Auflage 2340)

    public function test_gedrucktes_blatt_behaelt_seine_fassung_neuer_stand_erhaelt_die_geltende(): void
    {
        $student = $this->prepared();
        self::printed($student);
        $code = DocumentCode::query()->sole();
        $this->assertNull($code->form_template_id);
        $first = $this->released();
        $this->assertStringNotContainsString('EIGENESFORMULAR', self::printed($student), 'schon mit dem Standard gedruckt');

        $student->forceFill(['given_name' => 'Neuername'])->save();
        $this->assertStringContainsString('EIGENESFORMULAR', self::printed($student, Output::Preview));
        $this->assertSame(1, DocumentCode::query()->count(), 'Vorschau ohne Code');
        $this->assertStringContainsString('EIGENESFORMULAR', self::printed($student));
        $this->assertSame($first->id, DocumentCode::query()->where('id', '!=', $code->id)->sole()->form_template_id);

        $this->released(text: 'ZWEITEFASSUNG');
        $text = self::printed($student);
        $this->assertStringContainsString('EIGENESFORMULAR', $text);
        $this->assertStringNotContainsString('ZWEITEFASSUNG', $text);
    }

    public function test_unterschrift_liegt_im_feld_der_fassung_und_haelt_sie_fest(): void
    {
        $student = $this->prepared();
        $layout = self::moved();
        $layout['signatures']['ze1_teacher'] = ['page' => 2, 'x' => 12, 'y' => 230, 'w' => 80, 'h' => 20];
        $first = $this->released(layout: $layout);
        $this->assertSame($first->id, (new FormsV8)->pin($student, self::ZE1)?->id);
        $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => self::ZE1, 'signer_role' => OnsiteSignatures::TEACHER]);
        $row->setTypedName('Nora Muster');
        $row->signed_at = now();
        $row->save();

        $this->released(text: 'ZWEITEFASSUNG');
        // auch wenn sich der Stand nach der Unterschrift ändert: Es gilt das unterschriebene Blatt
        $student->forceFill(['given_name' => 'Neuername'])->save();
        $template = (new FormsV8)->template($student->fresh() ?? $student, self::ZE1);
        $this->assertSame($first->id, $template?->id);
        $marks = OnsiteSignatures::marks($student, self::ZE1, $template);
        $this->assertEquals([2, 12, 230, 80, 20], [$marks[0]['page'], $marks[0]['x'], $marks[0]['y'], $marks[0]['width'], $marks[0]['height']]);
        $position = SignatureFields::positions(SignatureRequest::KIND_FORM, ['ze1_teacher'], false, false, true, $template)[0];
        $this->assertEquals([2, 12, 230], [$position->page, $position->x, $position->y]);
    }

    public function test_unterschriebenes_blatt_gilt_auch_wenn_ein_anderer_stand_schon_gedruckt_war(): void
    {
        $student = $this->prepared();
        $name = function (string $name) use ($student): void {
            $student->forceFill(['given_name' => $name])->save();
        };
        $sign = function (string $role) use ($student): void {
            (new FormsV8)->pin($student, self::ZE1);
            $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => self::ZE1, 'signer_role' => $role]);
            $row->setTypedName('Nora Muster');
            $row->signed_at = now();
            $row->save();
        };
        $name('Anna');
        $first = $this->released();
        self::printed($student);
        $second = $this->released(text: 'ZWEITEFASSUNG');
        $name('Berta');
        self::printed($student);
        // zurück auf den ersten Stand und unterschreiben: gilt für jeden späteren Stand, auch einen schon gedruckten
        $name('Anna');
        $sign(OnsiteSignatures::TEACHER);
        foreach (['Clara', 'Berta', 'Anna'] as $given) {
            $name($given);
            $this->assertStringContainsString('EIGENESFORMULAR', self::printed($student), $given);
        }

        // umgekehrt: unter dem zweiten Stand unterschrieben, dann zurück auf den ersten
        OnsiteSignatures::forget($student);
        DocumentCode::query()->delete();
        FormTemplate::query()->whereKey($second->id)->update(['version' => 99]);
        DocumentCode::query()->create(['transition_student_id' => $student->id, 'document' => self::ZE1, 'state_hash' => DocumentCodes::stateHash((new FormsV8)->values($student, self::ZE1), self::ZE1),
            'code' => 'ABCDEFGHJKMN', 'code_hash' => str_repeat('a', 64), 'form_template_id' => $first->id]);
        $name('Berta');
        $sign(OnsiteSignatures::TEACHER);
        $name('Anna');
        $this->assertStringContainsString('ZWEITEFASSUNG', self::printed($student));
    }

    public function test_geloeschte_fassung_haelt_die_unterschriebenen_entscheide_der_uebrigen_nicht_auf(): void
    {
        $student = $this->prepared();
        $first = $this->released();
        $sign = function () use ($student): void {
            (new FormsV8)->pin($student, self::ZE1);
            foreach (array_keys(OnsiteSignatures::signers($student->fresh() ?? $student, self::ZE1)) as $role) {
                $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => self::ZE1, 'signer_role' => $role]);
                $row->setTypedName('Nora Muster');
                $row->signed_at = now();
                $row->save();
            }
        };
        $state = function () use ($student): string {
            $class = app(SignedDecisions::class)->classes($this->round->refresh(), SignedDecisions::BY_CLASS, HouseSight::everyone(), null)[$student->transition_class_id];

            return collect($class['entries'])->first(fn (array $e): bool => $e['student']->id === $student->id)['state'] ?? '';
        };
        $sign();
        $this->assertSame(SignedDecisions::ONSITE, $state());

        // steht vor dem Laden da und kommt nicht ins ZIP, statt es für alle abzubrechen
        $second = $this->released(text: 'ZWEITEFASSUNG');
        (new FormTemplates)->withdraw($first);
        $this->assertSame('withdrawn', $state());
        $this->assertNotContains('withdrawn', SignedDecisions::READY);
        $this->assertArrayHasKey('withdrawn', SignedDecisions::LABELS);

        // wieder geöffnet und mit der geltenden Fassung unterschrieben
        OnsiteSignatures::forget($student);
        $this->travel(1)->minutes();
        $student->forceFill(['given_name' => 'Neuername'])->save();
        $sign();
        $this->assertSame($second->id, (new FormsV8)->template($student->fresh() ?? $student, self::ZE1)?->id);
        $this->assertSame(SignedDecisions::ONSITE, $state());
    }

    public function test_vor_ort_unterschreiben_nur_mit_der_gezeigten_fassung(): void
    {
        $student = $this->prepared();
        $first = $this->released();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $sign = fn (?string $version): TestResponse => $this->from($url)->post($url.'/unterschrift-vor-ort', [
            'document' => self::ZE1, 'role' => 'guardian_1', 'method' => 'typed', 'typed_name' => 'Eva Muster', 'form_version' => $version]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('onsite.documents.0.form_version', $first->id));
        foreach (['standard', null] as $old) {
            $sign($old)->assertSessionHasErrors(['onsite' => OnsiteSignatures::OTHER_VERSION]);
        }
        $this->assertSame([0, 0], [OnsiteSignature::query()->count(), DocumentCode::query()->count()], 'nichts festgehalten');
        $sign($first->id)->assertSessionHasNoErrors();
        $this->assertSame($first->id, DocumentCode::query()->whereNotNull('signed_at')->sole()->form_template_id);
        // eine neue Freigabe ändert an diesem Dokument nichts mehr
        $this->released(text: 'ZWEITEFASSUNG');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('onsite.documents.0.form_version', $first->id));
    }

    public function test_deepsign_erhaelt_pdf_und_stellen_aus_derselben_fassung(): void
    {
        $fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $fake);
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
        $student = $this->prepared();
        TransitionGuardian::query()->sole()->update(['email' => 'eva@eltern.example']);
        $layout = self::moved();
        $layout['signatures']['ze1_teacher'] = ['page' => 2, 'x' => 12, 'y' => 230, 'w' => 80, 'h' => 20];
        $first = $this->released(layout: $layout);
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$student->id.'/unterschrift')->assertSessionHasNoErrors();
        $document = $fake->created[0];
        $this->assertStringContainsString('EIGENESFORMULAR', (string) PdfText::of($document->pdf));
        $this->assertContains([2, 12.0, 230.0], array_map(fn ($signee): array => [$signee->position->page, (float) $signee->position->x, (float) $signee->position->y], $document->signees));
        $this->assertSame($first->id, DocumentCode::query()->whereNotNull('signed_at')->sole()->form_template_id);
    }

    public function test_papier_haelt_das_bestaetigte_blatt_fest(): void
    {
        $student = $this->prepared();
        $first = $this->released();
        self::printed($student);
        $this->released(text: 'ZWEITEFASSUNG');
        $user = $this->signIn('admin');
        app(PaperConfirmation::class)->confirmDocument($student->fresh() ?? $student, $user, self::ZE1);
        $student->forceFill(['given_name' => 'Neuername'])->save();
        $this->assertSame($first->id, (new FormsV8)->template($student->fresh() ?? $student, self::ZE1)?->id);
    }

    public function test_papier_ohne_passendes_blatt_haelt_die_letzte_gedruckte_oder_die_geltende_fassung_fest(): void
    {
        $student = $this->prepared();
        $user = $this->signIn('admin');
        $confirm = fn (?DocumentCode $sheet = null): string => app(PaperConfirmation::class)->confirmDocument($student->fresh() ?? $student, $user, self::ZE1, 'code', $sheet);
        $signed = fn (): ?string => (new FormsV8)->template($student->fresh() ?? $student, self::ZE1)?->id;
        $first = $this->released();
        $confirm();
        $second = $this->released(text: 'ZWEITEFASSUNG');
        $this->assertSame($first->id, $signed(), 'nie gedruckt: die geltende');

        // wieder geöffnet, neu gedruckt und danach noch geändert: das zuletzt gedruckte, nicht das früher unterschriebene
        PlacementDecision::query()->sole()->forceFill(['signed_form_received_on' => null])->save();
        $this->travel(1)->minutes();
        $student->forceFill(['given_name' => 'Neuername'])->save();
        self::printed($student);
        $student->forceFill(['given_name' => 'Anderername'])->save();
        $this->released(text: 'DRITTEFASSUNG');
        $confirm();
        $this->assertSame($second->id, $signed());

        // zugeordnet: genau dieses Blatt
        PlacementDecision::query()->sole()->forceFill(['signed_form_received_on' => null])->save();
        $this->travel(1)->minutes();
        $confirm(DocumentCode::query()->where('form_template_id', $first->id)->sole());
        $this->assertSame($first->id, $signed());
    }

    public function test_unterschrift_ohne_blatt_aus_der_zeit_davor_bleibt_beim_standard(): void
    {
        $student = $this->prepared();
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['signed_form_received_on' => '2027-02-12']);
        $this->released();
        $this->assertNull((new FormsV8)->template($student->fresh() ?? $student, self::ZE1));
    }

    public function test_zurueckgezogene_fassung_nur_bei_unterschriebenen_gesperrt(): void
    {
        $student = $this->prepared();
        $first = $this->released();
        self::printed($student);
        $second = $this->released(text: 'ZWEITEFASSUNG');
        (new FormTemplates)->withdraw($first);
        $first = $first->fresh();
        $this->assertNotNull($first?->withdrawn_at);
        $this->assertNull($first->content);
        $this->assertNull($first->layout);

        // gedruckt, aber nicht unterschrieben: gleicher Code, geltende Fassung
        $code = DocumentCode::query()->sole()->code;
        $this->assertStringContainsString('ZWEITEFASSUNG', self::printed($student));
        $this->assertSame([$code, $second->id], [DocumentCode::query()->sole()->code, DocumentCode::query()->sole()->form_template_id]);

        DocumentCode::query()->update(['form_template_id' => $first->id]);
        PlacementDecision::query()->where('transition_student_id', $student->id)->update(['signed_form_received_on' => '2027-02-12']);
        $this->expectException(FormTemplateWithdrawn::class);
        self::printed($student->fresh() ?? $student);
    }

    public function test_eigener_hintergrund_ohne_weisse_flaechen_verschobenes_feld_bleibt_sichtbar(): void
    {
        app(Settings::class)->set(['school_model.divisions' => 'A,B'], null);
        $offered = (new \ReflectionClass(FormsV8::class))->getMethod('offered');
        $blanks = fn (array $layout): array => preg_grep('/^blank_/', array_keys($offered->invoke(null, $layout, SchoolModel::fromSettings(), [])[0]['fields'])) ?: [];
        $moved = FormLayout::layouts(self::ZE1, self::moved())[0];
        $this->assertNotSame([], $blanks($moved), 'mitgelieferter Hintergrund: Beschriftung der Abteilung C abdecken');
        $first = array_key_first($offered->invoke(null, $moved, SchoolModel::fromSettings(), [])[0]['fields']);
        $this->assertStringStartsWith('blank_', (string) $first);
        $this->assertSame([], $blanks(FormTemplates::onBackground([$moved], fn (): string => '')[0]));
    }

    // ---------------------------------------------------------------- Datenbank und Fristen

    public function test_datenbank_ein_entwurf_je_dokument_und_verweis_nur_auf_dasselbe_dokument_der_schule(): void
    {
        $student = $this->prepared();
        $template = $this->released();
        self::printed($student);
        $row = (array) DB::table('form_templates')->where('id', $template->id)->first();
        $insert = fn (array $change): bool => DB::transaction(fn (): bool => DB::table('form_templates')->insert([...$row, 'id' => (string) Str::uuid7(), 'version' => null, 'released_at' => null, ...$change]));
        $insert([]);
        foreach ([[], ['document' => 'formular'], ['document' => 'ze2', 'version' => 1], ['document' => 'ze2', 'content' => null]] as $change) {
            $this->assertThrows(fn () => $insert($change), QueryException::class);
        }
        $other = $this->released(DocumentCodes::SECOND_DECISION);
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('document_codes')->update(['form_template_id' => $other->id])), QueryException::class);
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('form_templates')->where('id', $template->id)->delete()), QueryException::class);
        // mit dem Kind gehen nur seine Codes
        $student->delete();
        $this->assertSame(0, DB::table('document_codes')->count());
        $this->assertNotNull($template->fresh());
        $this->assertSame(Organization::id(), $template->organization_id);
    }

    public function test_zehn_fassungen_bleiben_und_jene_mit_gedruckten_blaettern(): void
    {
        $student = $this->prepared();
        $first = $this->released();
        self::printed($student);
        $store = new FormTemplates;
        for ($i = 0; $i < 12; $i++) {
            $store->restore(self::ZE1, null);
        }
        $versions = FormTemplates::versions(self::ZE1)->pluck('version')->all();
        $this->assertSame([13, 12, 11, 10, 9, 8, 7, 6, 5, 4, 1], $versions);
        $this->assertNotNull($first->fresh()?->content);

        // der Verweis fällt erst später weg: Dann löscht der tägliche Lauf die Fassung (#956, Auflage 2341)
        $category = new FormTemplateVersionCategory;
        $this->assertSame(0, $category->process(CarbonImmutable::now(), true)->deleted);
        DocumentCode::query()->delete();
        $this->assertSame(1, $category->process(CarbonImmutable::now(), false)->deleted);
        $this->assertNotNull($first->fresh());
        $this->assertSame(1, $category->process(CarbonImmutable::now(), true)->deleted);
        $this->assertNull($first->fresh());
        $this->assertSame(10, FormTemplate::query()->whereNotNull('version')->count());
    }

    public function test_liegen_gebliebene_entwuerfe_nach_neunzig_tagen_geloescht(): void
    {
        $this->released();
        (new FormTemplates)->save(self::ZE1, FormLayout::clean(self::ZE1, self::moved()), null, null, FormTemplates::current(self::ZE1)?->id);
        $category = new FormTemplateDraftCategory;
        $this->assertSame(0, $category->process(CarbonImmutable::now()->addDays(89), true)->deleted);
        $this->assertSame(1, $category->process(CarbonImmutable::now()->addDays(91), false)->deleted);
        $this->assertSame(1, $category->process(CarbonImmutable::now()->addDays(91), true)->deleted);
        $this->assertNull(FormTemplates::draft(self::ZE1));
        $this->assertNotNull(FormTemplates::current(self::ZE1));
    }
}
