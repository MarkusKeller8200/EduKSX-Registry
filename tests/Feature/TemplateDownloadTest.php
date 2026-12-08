<?php

namespace Tests\Feature;

use App\Http\Controllers\TemplateController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Vorlagen zum Herunterladen (Datenschutz-Auflagen 82, 83): nicht öffentlich, Allowlist, Metadaten bereinigt.
 */
final class TemplateDownloadTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    public function test_nicht_oeffentlich_erreichbar(): void
    {
        $this->assertDirectoryDoesNotExist(public_path('vorlagen'));
        $this->get('/verwaltung/vorlagen/zuteilungsentscheid-1')->assertRedirect('/anmelden');
        $this->get('/uebertritt/vorlagen/zuteilungsentscheid-1')->assertRedirect('/uebertritt');
    }

    public function test_verwaltung_laedt_alle_vorlagen(): void
    {
        $this->signIn('reader');

        foreach (array_keys(TemplateController::FILES) as $key) {
            $response = $this->get('/verwaltung/vorlagen/'.$key)->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }
        $this->get('/verwaltung/vorlagen/unbekannt')->assertNotFound();
        $this->get('/verwaltung/vorlagen/..%2F..%2F.env')->assertNotFound();
    }

    public function test_klassenlehrperson_mit_zugang_laedt_vorlagen(): void
    {
        Mail::fake();
        $this->createClassWithStudents();
        $this->signInTeacher();

        $response = $this->get('/uebertritt/vorlagen/formular-sek-buelach')->assertOk();
        // Formular mit den Angaben der Schule erzeugt, nie zwischengespeichert, Dateiname ohne Schule und Kind
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('filename="Uebertrittsformular.pdf"', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_word_vorlagen_ohne_personenbezogene_metadaten(): void
    {
        foreach (['uebertritt_ps_sek_antrag_1.docx', 'uebertritt_ps_sek_antrag_2.docx'] as $file) {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open(resource_path('vorlagen/'.$file)) === true);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $this->assertStringStartsNotWith('customXml/', $name, $file);
                $content = (string) $zip->getFromIndex($i);
                $this->assertDoesNotMatchRegularExpression('/@vsa\.zh\.ch|C:\\\\Users\\\\/i', $content, $file.' '.$name);
            }
            $core = (string) $zip->getFromName('docProps/core.xml');
            $this->assertStringContainsString('<dc:creator></dc:creator>', $core);
            $zip->close();
        }
    }
}
