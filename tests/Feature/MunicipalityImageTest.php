<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityImage;
use App\Support\Organization;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Eigenes Bild einer Primarschulgemeinde (#621): Rechte, Prüfung des Inhalts, Ersetzen, Entfernen, Auslieferung. */
final class MunicipalityImageTest extends TestCase
{
    use RefreshDatabase;

    private function jpeg(int $width = 100, int $height = 40, int $red = 200): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 30, 60));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function url(SendingMunicipality $municipality): string
    {
        return "/verwaltung/schulen/{$municipality->id}";
    }

    private function upload(SendingMunicipality $municipality, string $bytes): TestResponse
    {
        return $this->from($this->url($municipality))->post($this->url($municipality).'/bild', ['image' => UploadedFile::fake()->createWithContent('bild.jpg', $bytes)]);
    }

    public function test_nur_mit_recht_fuer_schulgemeinden(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        SendingMunicipalityImage::store($municipality, $this->jpeg());
        $this->get($this->url($municipality).'/bild')->assertRedirect('/anmelden');
        foreach (['reader', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->url($municipality).'/bild')->assertForbidden();
            $this->upload($municipality, $this->jpeg())->assertForbidden();
            $this->delete($this->url($municipality).'/bild')->assertForbidden();
        }
        $this->assertSame(1, SendingMunicipalityImage::query()->count());
    }

    public function test_hochladen_ersetzen_entfernen_je_schulgemeinde(): void
    {
        $this->signIn('editor');
        $municipality = SendingMunicipality::factory()->create();
        $other = SendingMunicipality::factory()->create();
        $this->get($this->url($municipality))->assertInertia(fn (AssertableInertia $page) => $page->where('image_url', null));

        $this->upload($municipality, $this->jpeg())->assertSessionHasNoErrors()->assertRedirect($this->url($municipality));
        $first = (string) SendingMunicipalityImage::url($municipality);
        $this->get($this->url($municipality))->assertInertia(fn (AssertableInertia $page) => $page->where('image_url', $first));
        $this->get($this->url($other))->assertInertia(fn (AssertableInertia $page) => $page->where('image_url', null));
        $response = $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->get($this->url($other).'/bild')->assertNotFound();

        $this->upload($municipality, $this->jpeg(red: 10))->assertSessionHasNoErrors();
        $this->assertSame(1, SendingMunicipalityImage::query()->count());
        $this->assertNotSame($first, SendingMunicipalityImage::url($municipality));

        $this->from($this->url($municipality))->delete($this->url($municipality).'/bild')->assertRedirect($this->url($municipality));
        $this->assertNull(SendingMunicipalityImage::of($municipality));

        // Protokoll und Historie nur mit IDs, nie mit dem Bild
        $events = DB::table('security_events')->whereIn('action', ['municipality.image_changed', 'municipality.image_removed'])->get();
        $this->assertCount(3, $events);
        $history = DB::table(DataChanges::table())->where('subject_type', 'sending_municipality_images')->get();
        $this->assertCount(3, $history);
        foreach ([$events, $history] as $rows) {
            $this->assertStringNotContainsString('\/9j\/', (string) json_encode($rows));
        }
    }

    public function test_metadaten_fallen_weg_und_falsche_dateien_werden_abgelehnt(): void
    {
        $this->signIn('editor');
        $municipality = SendingMunicipality::factory()->create();
        $comment = 'GEHEIMERORT';
        $jpeg = $this->jpeg();
        $this->upload($municipality, substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($comment, (string) SendingMunicipalityImage::of($municipality)?->bytes());

        $before = SendingMunicipalityImage::url($municipality);
        foreach (['%PDF-1.4 kein Bild', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', $this->jpeg(2001, 5)] as $bytes) {
            $this->upload($municipality, $bytes)->assertSessionHasErrors('image');
        }
        $this->post($this->url($municipality).'/bild')->assertSessionHasErrors('image');
        $this->assertSame($before, SendingMunicipalityImage::url($municipality));
    }

    public function test_bild_verschwindet_mit_der_schulgemeinde(): void
    {
        $this->signIn('admin');
        $municipality = SendingMunicipality::factory()->create();
        SendingMunicipalityImage::store($municipality, $this->jpeg());
        $this->delete($this->url($municipality))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('sending_municipality_images')->count());
    }

    public function test_bild_einer_anderen_organisation_bleibt_unerreichbar(): void
    {
        $other = (string) Str::uuid();
        $foreign = Organization::run($other, function (): SendingMunicipality {
            $municipality = SendingMunicipality::factory()->create();
            SendingMunicipalityImage::store($municipality, $this->jpeg());

            return $municipality;
        });
        $this->signIn('admin');

        $this->get($this->url($foreign).'/bild')->assertNotFound();
        $this->upload($foreign, $this->jpeg(red: 10))->assertNotFound();
        $this->delete($this->url($foreign).'/bild')->assertNotFound();
        $this->assertSame(1, DB::table('sending_municipality_images')->where('organization_id', $other)->count());
        $this->assertSame(0, DB::table('sending_municipality_images')->where('organization_id', '!=', $other)->count());
    }

    public function test_durchsichtiges_png_bleibt_durchsichtig_zu_grosse_und_beschaedigte_dateien_abgelehnt(): void
    {
        $this->signIn('editor');
        $municipality = SendingMunicipality::factory()->create();
        $image = imagecreatetruecolor(20, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $this->upload($municipality, $png)->assertSessionHasNoErrors();
        $stored = SendingMunicipalityImage::of($municipality);
        $this->assertSame('image/png', $stored?->mime);
        $clean = imagecreatefromstring((string) $stored?->bytes());
        $this->assertNotFalse($clean);
        $this->assertSame(127, imagecolorsforindex($clean, (int) imagecolorat($clean, 5, 5))['alpha']);

        foreach ([substr($png, 0, 40), $this->jpeg().str_repeat("\0", SendingMunicipalityImage::MAX_KILOBYTES * 1024)] as $bytes) {
            $this->upload($municipality, $bytes)->assertSessionHasErrors('image');
        }
        $this->assertSame($stored?->sha256, SendingMunicipalityImage::of($municipality)?->sha256);
    }
}
