<?php

namespace Tests\Feature;

use App\Documents\DocumentDocx;
use App\Documents\DocumentMarkup;
use App\Documents\DocumentPdf;
use App\Documents\DocumentTemplates;
use App\Documents\MunicipalityAgreement;
use App\Models\SendingMunicipality;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Blöcke mit zweispaltigen Zeilen und die Word-Datei aus Dokumentvorlagen (#579). */
final class DocumentDocxTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @return array<string, string> Teile der Datei; jedes XML ist wohlgeformt */
    private function parts(string $bytes): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($file, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file, ZipArchive::CHECKCONS));
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $parts[$name] = (string) $zip->getFromIndex($i);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertTrue((new DOMDocument)->loadXML($parts[$name]), $name);
            }
        }
        $zip->close();
        unlink($file);

        return $parts;
    }

    /** @param  array<string, mixed>  $meta */
    private function meta(array $meta = []): array
    {
        return $meta + ['title' => 'T & <U>', 'sender' => 'Schule "A" & Co', 'footer' => 'Fuss <1>', 'draft' => false, 'parties' => [['name' => 'A & B'], ['name' => 'C']]];
    }

    public function test_zweispaltige_zeilen(): void
    {
        $blocks = DocumentMarkup::parse("Absatz\n| bis {x} | **Text** | mit Strich |\n| | weiter\n{unterschriften}", false);
        $this->assertSame(['paragraph', 'row', 'row', 'paragraph'], array_column($blocks, 'type'));
        $this->assertSame('bis {x}', $blocks[1]['runs'][0]['text']);
        $this->assertSame([], $blocks[2]['runs']);
        $this->assertSame('weiter', $blocks[2]['right'][0]['text']);
        $filled = DocumentTemplates::blocks('| {a} | {b} |', ['a' => '| x |', 'b' => '**y**'], false);
        // Werte werden nie zur Auszeichnung
        $this->assertSame(['| x |', '**y**'], [$filled[0]['runs'][0]['text'], $filled[0]['right'][0]['text']]);
        // ohne Unterschriften ist {unterschriften} ein gewöhnlicher Platzhalter und wird auch nicht angehängt
        $this->assertSame(['unterschriften'], DocumentTemplates::missing('{unterschriften}', [], false));
        $this->assertSame([], DocumentTemplates::missing('{unterschriften}', []));
        $this->assertStringStartsWith('%PDF-', (new DocumentPdf)->render($filled, $this->meta()));
    }

    public function test_word_datei(): void
    {
        $blocks = DocumentMarkup::parse("# Titel\n## Kopf\nA & B <script> \"x\" \x01\x0B Ende\nzweite\n- Punkt\n| l | r |\n---\n{unterschriften}");
        $png = (string) base64_decode(self::PNG, true);
        $parts = $this->parts((new DocumentDocx)->render($blocks, $this->meta([
            'draft' => true, 'logo' => ['bytes' => $png, 'mime' => 'image/png', 'width' => 600, 'height' => 180, 'placement' => 'right'],
        ])));
        $document = $parts['word/document.xml'];
        foreach (['w:val="Title"', 'w:val="Heading1"', 'w:val="ListBullet"', '<w:tbl>', 'w:type="page"', '<w:br/>', 'A &amp; B &lt;script&gt; &quot;x&quot;  Ende', 'A &amp; B', 'Ort, Datum'] as $expected) {
            $this->assertStringContainsString($expected, $document);
        }
        $this->assertStringContainsString('<w:numFmt w:val="bullet"/>', $parts['word/numbering.xml']);
        $this->assertStringContainsString('ENTWURF', $parts['word/header1.xml']);
        $this->assertStringContainsString('r:embed="rId1"', $parts['word/header1.xml']);
        $this->assertSame($png, $parts['word/media/logo.png']);
        $this->assertStringContainsString('NUMPAGES', $parts['word/footer1.xml']);

        $plain = $this->parts((new DocumentDocx)->render($blocks, $this->meta()));
        $this->assertStringContainsString('Schule &quot;A&quot; &amp; Co', $plain['word/header1.xml']);
        $this->assertStringNotContainsString('ENTWURF', $plain['word/header1.xml']);
        $this->assertArrayNotHasKey('word/media/logo.png', $plain);
    }

    public function test_vereinbarung_als_word(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde W']);
        $this->signIn('secretariat');
        $response = $this->get('/verwaltung/schulen/'.$municipality->id.'/vereinbarung.docx')->assertOk()
            ->assertHeader('Content-Type', DocumentDocx::MIME);
        $this->assertStringContainsString('Vereinbarung-Uebertritt-testgemeinde-w.docx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $parts = $this->parts((string) $response->getContent());
        $this->assertStringContainsString('Testgemeinde W', $parts['word/document.xml']);
        $this->assertStringContainsString('ENTWURF', $parts['word/header1.xml']);
        // Entwurf wegen fehlender Angaben (z. B. Schuljahr, Dritte), die Vorlage selbst hat keine offenen Punkte
        $this->assertNotSame([], MunicipalityAgreement::problems($municipality)['missing']);
    }
}
