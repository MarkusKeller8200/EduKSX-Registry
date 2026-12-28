<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\SchoolLogo;
use App\Models\TransitionRound;
use App\Support\Organization;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Logo der Sekundarschule (#578): Rechte, Prüfung des Inhalts, Neuschreiben ohne Metadaten, Ersetzen, Entfernen,
 * Auslieferung. Alle Bilder erzeugt der Test.
 */
final class SchoolLogoTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/einstellungen/logo/document';

    private function image(string $type, int $width = 120, int $height = 40, int $red = 200): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, $red, 30, 60, $type === 'png' ? 127 : 0));
        ob_start();
        $type === 'png' ? imagepng($image) : imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function upload(string $bytes, string $name = 'logo.png'): TestResponse
    {
        return $this->from('/admin/einstellungen')->post(self::URL, ['image' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    public function test_nur_administration_mit_frischem_zweitem_faktor(): void
    {
        $this->upload($this->image('png'))->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            $this->upload($this->image('png'))->assertForbidden();
            $this->delete(self::URL)->assertForbidden();
        }
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->upload($this->image('png'))->assertRedirect('/admin/bestaetigen');
        $this->assertNull(SchoolLogo::current());
    }

    public function test_hochladen_ersetzen_und_entfernen_mit_protokoll(): void
    {
        $this->signIn('admin');
        $this->get('/schullogo')->assertNotFound();

        $this->upload($this->image('png'))->assertSessionHasNoErrors()->assertRedirect('/admin/einstellungen');
        $first = SchoolLogo::url();
        $logo = SchoolLogo::current();
        $this->assertSame(['image/png', 120, 40], [$logo?->mime, $logo?->width, $logo?->height]);
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logos.document.width', 120)->where('logos.document.height', 40)->where('logos.document.placement', 'right')->where('logos.mail', null));

        $this->upload($this->image('jpeg', 60, 60, 10), 'neu.jpg')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('school_logos')->count());
        $this->assertSame('image/jpeg', SchoolLogo::current()?->mime);
        $this->assertNotSame($first, SchoolLogo::url());

        $this->delete(self::URL)->assertRedirect('/admin/einstellungen');
        $this->assertNull(SchoolLogo::current());
        $this->assertNull(SchoolLogo::url());
        $this->get('/schullogo')->assertNotFound();

        $events = DB::table('security_events')->where('action', 'settings.updated')->get();
        $this->assertCount(3, $events);
        $history = DB::table(DataChanges::table())->where('subject_type', 'school_logos')->get();
        $this->assertCount(3, $history);
        // nie der Bildinhalt: PNG bzw. JPEG als Base64 beginnen so
        foreach ([(string) json_encode($events), (string) json_encode($history)] as $json) {
            $this->assertStringNotContainsString('iVBORw0', $json);
            $this->assertStringNotContainsString('\/9j\/', $json);
        }
    }

    public function test_auslieferung_oeffentlich_mit_kopfzeilen_und_transparenz(): void
    {
        SchoolLogo::store($this->image('png'));
        $url = (string) SchoolLogo::url();

        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('max-age=86400', (string) $response->headers->get('Cache-Control'));
        $image = imagecreatefromstring((string) $response->getContent());
        $this->assertNotFalse($image);
        $this->assertSame(127, (imagecolorat($image, 0, 0) >> 24) & 0x7F);

        // alte oder keine Angabe zum Stand: nicht auf Vorrat behalten; die Angabe wählt nie eine Datei
        foreach (['/schullogo', '/schullogo?v=../../.env'] as $other) {
            $this->assertStringContainsString('no-cache', (string) $this->get($other)->assertOk()->headers->get('Cache-Control'));
        }
    }

    public function test_palettenbild_mit_transparenz(): void
    {
        $image = imagecreate(20, 20);
        $transparent = (int) imagecolorallocate($image, 0, 255, 0);
        imagecolortransparent($image, $transparent);
        ob_start();
        imagepng($image);
        $logo = SchoolLogo::store((string) ob_get_clean());

        $stored = imagecreatefromstring($logo->bytes());
        $this->assertNotFalse($stored);
        $this->assertSame(127, (imagecolorat($stored, 0, 0) >> 24) & 0x7F);
    }

    public function test_metadaten_und_angehaengtes_fallen_weg(): void
    {
        $this->signIn('admin');
        // JPEG mit Kommentarblock, PNG mit angehängtem Code
        $comment = 'GEHEIMERKOMMENTAR';
        $jpeg = $this->image('jpeg');
        $jpeg = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2);
        $this->upload($jpeg, 'logo.jpg')->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($comment, (string) SchoolLogo::current()?->bytes());

        $this->upload($this->image('png').'<?php echo 1; ?>')->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('<?php', (string) SchoolLogo::current()?->bytes());
    }

    public function test_falsche_dateien_werden_abgelehnt(): void
    {
        $this->signIn('admin');
        $gif = imagecreatetruecolor(5, 5);
        ob_start();
        imagegif($gif);
        $gifBytes = (string) ob_get_clean();

        foreach ([
            'logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>',
            'logo.png' => '<?php echo "kein Bild"; ?>',
            'bild.png' => $gifBytes,
            'kaputt.png' => substr($this->image('png'), 0, 40),
            'breit.png' => $this->image('png', SchoolLogo::MAX_SIDE + 1, 1),
            'gross.png' => $this->image('png').str_repeat('x', SchoolLogo::MAX_KILOBYTES * 1024),
        ] as $name => $bytes) {
            $this->upload($bytes, $name)->assertSessionHasErrors('image');
            $this->assertNull(SchoolLogo::current(), $name);
        }
        $this->from('/admin/einstellungen')->post(self::URL)->assertSessionHasErrors('image');
    }

    public function test_druckblatt_erhaelt_das_logo_und_andere_schule_nicht(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $url = '/verwaltung/einschulungen/'.$round->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('print_sheet.logo', null));

        SchoolLogo::store($this->image('png'));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('print_sheet.logo', SchoolLogo::url()));

        Organization::run('01937a00-0000-7000-8000-0000000000bb', function (): void {
            $this->assertNull(SchoolLogo::current());
        });
    }
}
