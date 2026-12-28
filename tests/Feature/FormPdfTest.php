<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\OverlayPdf;
use App\Transition\RelationshipType;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Formulare exakt nach Vorlage (#65, U26, U27): Overlay auf die Vorlagen-PDF, Layouts in resources/forms, VSA-Formulare
 * ZE1/ZE2. Erfundene Daten.
 */
final class FormPdfTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const LAYOUTS = ['sek-formular', 'sek-rueckseite', 'ze1', 'ze2'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    public function test_vorlagen_entsprechen_der_pruefsumme_und_liegen_nicht_oeffentlich(): void
    {
        foreach (self::LAYOUTS as $name) {
            $layout = OverlayPdf::layout($name);
            $this->assertStringStartsNotWith('public/', $layout['template'], $name);
            $this->assertFileExists(base_path($layout['template']), $name);
            $this->assertSame($layout['sha256'], hash_file('sha256', base_path($layout['template'])), "{$name}: Vorlage geändert, Koordinaten prüfen und Prüfsumme nachführen.");
        }
    }

    public function test_vorlage_ohne_metadaten_und_javascript(): void
    {
        // Auflage 83: Vorlage SJ 27/28 bereinigt (scripts/vorlage_bereinigen.py)
        $bytes = (string) file_get_contents(base_path(OverlayPdf::layout('sek-formular')['template']));
        foreach (['/Author', '/Keywords', '/Creator', '/Producer', 'xpacket', '/JavaScript', '/OpenAction', '/ObjStm', '/Metadata', '/JS'] as $needle) {
            $this->assertStringNotContainsString($needle, $bytes, $needle);
        }
        // leere Formularfelder: kein ausgefülltes Exemplar als Vorlage
        $this->assertDoesNotMatchRegularExpression('#/V\\s*[(<\\[]#', $bytes);
    }

    public function test_felder_liegen_auf_der_seite_und_ze_mit_kaestchen_der_anforderungsstufen(): void
    {
        foreach (self::LAYOUTS as $name) {
            foreach (OverlayPdf::layout($name)['fields'] as $key => $field) {
                $this->assertGreaterThanOrEqual(0, $field['x'], "{$name}.{$key}");
                $this->assertGreaterThanOrEqual(0, $field['y'], "{$name}.{$key}");
                $this->assertLessThanOrEqual(210, $field['x'] + ($field['w'] ?? $field['size'] ?? 0), "{$name}.{$key}");
                $this->assertLessThanOrEqual(297, $field['y'] + ($field['h'] ?? $field['size'] ?? 0), "{$name}.{$key}");
            }
        }
        // Anforderungsstufen (#124): je Fach drei Kästchen I/II/III; ohne Niveaus bleiben sie leer (U9, SchoolModelTest)
        foreach (['ze1', 'ze2'] as $name) {
            $keys = array_filter(array_keys(OverlayPdf::layout($name)['fields']), fn (string $k): bool => str_starts_with($k, 'level_'));
            $this->assertCount(12, $keys, $name);
        }
    }

    public function test_lange_eintraege_laufen_nicht_ueber_das_feld(): void
    {
        $overlay = new OverlayPdf;
        $long = str_repeat('Wolfeschlegelsteinhausenbergerdorff-Müller ', 3);
        $text = str_repeat('Erfundener Freitext mit Umlauten äöü und Zeichen ćšž. ', 10);
        $this->assertGreaterThanOrEqual(500, mb_strlen($text));
        foreach (self::LAYOUTS as $name) {
            foreach (OverlayPdf::layout($name)['fields'] as $key => $field) {
                if (in_array($field['type'], ['blank', 'image'], true)) {
                    continue;
                }
                if (in_array($field['type'], ['area', 'coverarea'], true)) {
                    $fit = $overlay->fitArea($field, $text);
                    $this->assertLessThanOrEqual($field['h'] ?? 0, $fit['height'], "{$name}.{$key}");
                    $fit = $overlay->fitArea($field, str_repeat($text, 3));
                    $this->assertLessThanOrEqual($field['h'] ?? 0, $fit['height'], "{$name}.{$key} gekürzt");
                    $this->assertStringEndsWith('…', $fit['text']);
                } elseif ($field['type'] !== 'check') {
                    $fit = $overlay->fitLine($field, $long);
                    $this->assertLessThanOrEqual(($field['w'] ?? 0) + 0.01, $fit['width'], "{$name}.{$key}");
                    $this->assertGreaterThanOrEqual(OverlayPdf::MIN_SIZE, $fit['size']);
                }
            }
        }
        // kurze Einträge bleiben unverändert
        $fit = $overlay->fitLine(OverlayPdf::layout('sek-formular')['fields']['family_name'], 'Bärtschi');
        $this->assertSame(['size' => OverlayPdf::SIZE, 'stretch' => 100, 'text' => 'Bärtschi'], array_intersect_key($fit, ['size' => 0, 'stretch' => 0, 'text' => 0]));
    }

    public function test_person_ohne_rolle_steht_nicht_unter_vater(): void
    {
        $student = $this->studentWithDecisions();
        $pdf = app(FormPdf::class);
        $printed = $pdf->labelled($student, $pdf->formValues($student));
        $this->assertSame(['Gerda Vormund', 'Erz.-ber. Person:', 'Email:', 'Mobile:'],
            [$printed['father'], $printed['father_label'], $printed['father_email_label'], $printed['father_mobile_label']]);
        // jede Beschriftung hat ihren Platz in der Vorlage
        $this->assertSame([], array_diff(preg_grep('/_label$/', array_keys($printed)), array_keys(OverlayPdf::layout('sek-formular')['fields'])));
        $this->assertSame('Erika Erfunden', $printed['mother']);
        $this->assertArrayNotHasKey('mother_label', $printed);
        // zwei Väter: der zweite steht nicht unter «Mutter»
        $student->guardians->each->forceFill(['relationship_type' => RelationshipType::Father]);
        $printed = $pdf->labelled($student, $pdf->formValues($student));
        $this->assertArrayNotHasKey('father_label', $printed);
        $this->assertSame(['Vater:', 'Email Vater:', 'Mobile Vater:'], [$printed['mother_label'], $printed['mother_email_label'], $printed['mother_mobile_label']]);
        // der Dokumentcode verteilter Blätter hängt an den bisherigen Einträgen und bleibt gleich
        $this->assertArrayNotHasKey('father_label', app(FormPdf::class)->documentValues($student, DocumentCodes::FORM));
    }

    public function test_formular_werte_und_pdf_ohne_kindernamen_in_metadaten(): void
    {
        $student = $this->studentWithDecisions();
        $values = app(FormPdf::class)->formValues($student);

        $this->assertSame('Bärtschi', $values['family_name']);
        $this->assertSame('12.03.2015', $values['born_on']);
        $this->assertTrue($values['ze1_disagreed']);
        $this->assertTrue($values['ze1_division_b']);
        $this->assertFalse($values['ze1_division_a']);
        $this->assertTrue($values['ze2_division_c']);
        $this->assertTrue($values['ze2_agreed']);
        $this->assertSame('Erika Erfunden', $values['mother']);
        $this->assertSame('Erziehungsberechtigte Person: Gerda Vormund', $values['father']);
        $this->assertNull($values['social_security_number']);

        foreach ([
            app(FormPdf::class)->formBytes($student),
            app(FormPdf::class)->specialNeedsBytes($student),
            app(FormPdf::class)->placementDecisionBytes($student, 1),
            app(FormPdf::class)->placementDecisionBytes($student, 2),
        ] as $bytes) {
            $this->assertStringStartsWith('%PDF', $bytes);
            // Metadaten (Auflage 20): Titel aus dem Layout, nie der Kindername
            $this->assertStringNotContainsString('Bärtschi', $bytes);
            $this->assertStringNotContainsString(mb_convert_encoding('Bärtschi', 'UTF-16BE', 'UTF-8'), $bytes);
            $this->assertStringNotContainsString('Zoë', $bytes);
            // Formularfelder der Vorlage gelangen nicht ins erzeugte Formular (Auflage 95)
            foreach (['/AcroForm', '/Widget'] as $needle) {
                $this->assertStringNotContainsString($needle, $bytes, $needle);
            }
        }
    }

    public function test_rueckseite_werte_mit_frist_der_einteilungsgesuche(): void
    {
        $student = $this->studentWithDecisions();
        $this->round->forceFill(['placement_requests_due_on' => '2027-03-15'])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $student->id, 'measure_type' => 'other_therapy', 'detail' => 'Reittherapie', 'provider_name' => 'Erfundene Fachperson', 'recommendation' => 'suspend']);
        $values = app(FormPdf::class)->specialNeedsValues($student->refresh());

        $this->assertSame('15.03.2027', $values['placement_requests_due']);
        $this->assertSame('Sehr gut begründete Wünsche, die nicht hier aufgeführt sind, können bis spätestens 15.03.2027 schriftlich direkt an die Sekundarschule Musterhausen, Musterweg 1, 8888 Musterhausen, gerichtet werden.', $values['placement_requests']);
        $this->assertTrue($values['other_therapy']);
        $this->assertTrue($values['other_therapy_suspend']);
        $this->assertSame('Reittherapie · Erfundene Fachperson', $values['other_therapy_person']);
        $this->assertTrue($values['disadvantage_compensation']);
    }

    public function test_angaben_der_schule_aus_den_einstellungen(): void
    {
        // Platzhalter (Entscheid 2026-12-08): andere Sekundarschule, ohne Logo → Name im Kopf
        app(Settings::class)->set([
            'school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Musterweg 7', 'school.locality' => '9999 Musterhausen',
            'school.phone' => '', 'school.email' => 'sek@musterhausen.example', 'school.website' => 'www.musterhausen.example',
        ]);
        config(['registry.school.logo' => '']);

        $header = FormPdf::headerValues();
        $this->assertNull($header['header_logo']);
        $this->assertSame('Sekundarschule Musterhausen', $header['header_name']);
        $this->assertSame('Musterweg 7', $header['header_street']);
        $this->assertNull($header['header_phone']);
        $this->assertSame('sek@musterhausen.example', $header['header_email']);
        $back = FormPdf::specialNeedsSchoolValues(null);
        $this->assertStringContainsString('(Die Sekundarschule Musterhausen hat keine Kenntnis', $back['special_needs_note']);
        $this->assertSame('Sehr gut begründete Wünsche, die nicht hier aufgeführt sind, können schriftlich direkt an die Sekundarschule Musterhausen, Musterweg 7, 9999 Musterhausen, gerichtet werden.', $back['placement_requests']);

        app(Settings::class)->set(['school.requests_address' => 'Schulverwaltung Musterhausen, Postfach, 9999 Musterhausen']);
        $this->assertStringContainsString('an die Schulverwaltung Musterhausen, Postfach, 9999 Musterhausen, gerichtet', FormPdf::specialNeedsSchoolValues('15.03.2028')['placement_requests']);

        // Logo der Instanz statt Name; leere Vorlage hat zwei Seiten und keine Formularfelder
        config(['registry.school.logo' => 'resources/vorlagen/logo_muster.png']);
        $this->assertFileExists((string) FormPdf::headerValues()['header_logo']);
        $this->assertNull(FormPdf::headerValues()['header_name']);
        // nicht gesetzt: kein Logo, Name im Kopf (#612); PNG mit Transparenz → Name statt Logo
        config(['registry.school.logo' => null]);
        $this->assertNull(FormPdf::logo());
        $this->assertSame('Sekundarschule Musterhausen', FormPdf::headerValues()['header_name']);
        $transparent = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($transparent, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAC0lEQVR4nGNgQAcAABIAAXfx+gAAAAAASUVORK5CYII='));
        config(['registry.school.logo' => $transparent]);
        $this->assertNull(FormPdf::logo());
        unlink($transparent);
        config(['registry.school.logo' => 'resources/vorlagen/logo_muster.png']);
        $bytes = app(FormPdf::class)->blankFormBytes();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $bytes));
        $this->assertStringNotContainsString('/AcroForm', $bytes);
    }

    public function test_ze_formulare_verwaltung_nur_abgeschlossen_und_mit_recht(): void
    {
        $this->useLegacyForms();
        $student = $this->studentWithDecisions(submitted: false);
        $url = '/verwaltung/kinder/'.$student->id.'/entscheid-';

        $this->signIn('admin');
        $this->get($url.'a.pdf')->assertNotFound();   // Entwurf (Auflage 26)
        $student->form?->forceFill(['submitted_at' => now()])->save();
        $response = $this->get($url.'a.pdf')->assertOk();
        // Verwaltung: Registry-ID im Dateinamen (#142, Auflage 850)
        $this->assertSame('inline; filename="uebertritt-zuteilungsentscheid-1-'.$student->id.'.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->get($url.'b.pdf')->assertOk();
        $this->get($url.'c.pdf')->assertNotFound();
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->delete();
        $this->get($url.'b.pdf')->assertNotFound();

        $this->assertSame(2, $this->pdfReads());   // Leseprotokoll je Ausgabe (Auflage 212)

        // Formular der Verwaltung ebenfalls mit Registry-ID (#142, Auflage 850)
        $this->get('/verwaltung/kinder/'.$student->id.'/formular.pdf')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="uebertritt-formular-'.$student->id.'.pdf"');

        $this->signIn('reader');
        $this->get($url.'a.pdf')->assertForbidden();
    }

    public function test_hinweis_rueckseite_haengt_nicht_vom_inhalt_ab(): void
    {
        // Auflage 210: Kreuz nur aus «Rückseite ausgefüllt», gleich mit und ohne Massnahmen
        $student = $this->studentWithDecisions();
        $with = app(FormPdf::class)->formValues($student)['special_needs_hint'];
        TransitionMeasure::query()->where('transition_student_id', $student->id)->delete();
        $student->form?->forceFill(['disadvantage_compensation' => false, 'disadvantage_compensation_note' => null])->save();
        $without = app(FormPdf::class)->formValues($student->refresh())['special_needs_hint'];

        $this->assertTrue($with);
        $this->assertSame($with, $without);
    }

    /** Einträge «placement_decisions.read» mit Zusammenhang pdf. */
    private function pdfReads(): int
    {
        return DB::table('security_events')->where('action', 'placement_decisions.read')->pluck('details')
            ->filter(fn (mixed $details): bool => (json_decode((string) $details, true)['context'] ?? null) === 'pdf')->count();
    }

    public function test_ze_formulare_klassenlehrperson_nur_eigene_klasse(): void
    {
        $this->signInTeacher();
        // Klassenlehrperson: Dateiname ohne Registry-ID (#142, Auflage 850)
        $this->get('/uebertritt/kinder/'.$this->student->id.'/entscheid-a.pdf')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="uebertritt-zuteilungsentscheid-1.pdf"');
        // ZE2 erst mit erfasstem Entscheid (Auflage 212)
        $this->get('/uebertritt/kinder/'.$this->student->id.'/entscheid-b.pdf')->assertNotFound();
        $this->studentWithDecisions(submitted: false);
        $this->get('/uebertritt/kinder/'.$this->student->id.'/entscheid-b.pdf')->assertOk();
        $this->assertSame(2, $this->pdfReads());
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id.'/entscheid-a.pdf')->assertNotFound();
    }

    public function test_korrespondenzweg_statt_datum_im_formular_und_ze1(): void
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now()]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'division' => 'A', 'parent_consent' => 'agreed',
            'conversation_mode' => 'correspondence', 'conversation_held_on' => null,
        ]);
        $student->refresh();

        // U35: «auf dem Korrespondenzweg» statt Gesprächsdatum (Formular der Sekundarschule und VSA-Formular ZE1)
        $this->assertSame(FormPdf::CORRESPONDENCE, app(FormPdf::class)->formValues($student)['conversation_on']);
        $ze1 = app(FormPdf::class)->placementDecisionValues($student, 1);
        $this->assertSame(FormPdf::CORRESPONDENCE, $ze1['conversation_on']);
        $this->assertNull($ze1['conversation_date']);
        $this->assertStringStartsWith('%PDF', app(FormPdf::class)->placementDecisionBytes($student, 1));

        // im Gespräch: Datum wie bisher
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)
            ->update(['conversation_mode' => 'in_person', 'conversation_held_on' => '2027-02-10']);
        $this->assertSame('10.02.2027', app(FormPdf::class)->placementDecisionValues($student->refresh(), 1)['conversation_on']);
    }

    private function studentWithDecisions(bool $submitted = true): TransitionStudent
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->withSpecialNeeds()->create([
            'transition_student_id' => $student->id,
            'submitted_at' => $submitted ? now() : null,
            'special_needs_completed_at' => now(),
        ]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'disagreed']);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => 'C', 'parent_consent' => 'agreed']);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'relationship_type' => 'mother', 'first_name' => 'Erika', 'last_name' => 'Erfunden']);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 2, 'relationship_type' => 'guardian', 'first_name' => 'Gerda', 'last_name' => 'Vormund']);

        return $student->refresh();
    }

    public function test_dateiname_nur_mit_gepruefter_uuid(): void
    {
        // Auflage 851: nur feste Teile und die UUID des Kindes
        $this->assertSame('scan-ze1.pdf', FormPdf::fileName('scan-ze1'));
        $student = new TransitionStudent;
        $student->id = '01234567-89ab-7def-8123-456789abcdef';
        $this->assertSame('scan-ze1-01234567-89ab-7def-8123-456789abcdef.pdf', FormPdf::fileName('scan-ze1', $student));
        $student->id = '../Bärtschi';
        $this->expectException(\InvalidArgumentException::class);
        FormPdf::fileName('scan-ze1', $student);
    }
}
