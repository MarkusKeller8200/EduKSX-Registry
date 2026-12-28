<?php

namespace Tests\Feature;

use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseImage;
use App\Models\TransitionRound;
use App\Support\Organization;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Eigenes Bild eines Schulhauses der Sekundarschule (#720): Rechte, Prüfung des Inhalts, Ersetzen, Entfernen, Auslieferung. */
final class SecondarySchoolHouseImageTest extends TestCase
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

    private function url(SecondarySchoolHouse $house): string
    {
        return "/verwaltung/sek-schulhaeuser/{$house->id}";
    }

    private function upload(SecondarySchoolHouse $house, string $bytes): TestResponse
    {
        return $this->from($this->url($house))->post($this->url($house).'/bild', ['image' => UploadedFile::fake()->createWithContent('bild.jpg', $bytes)]);
    }

    private function imageUrl(SecondarySchoolHouse $house): ?string
    {
        return SecondarySchoolHouseImage::urls()[$house->id] ?? null;
    }

    public function test_nur_mit_den_rechten_der_seite(): void
    {
        $house = SecondarySchoolHouse::factory()->create();
        SecondarySchoolHouseImage::store($house, $this->jpeg());
        $this->get($this->url($house).'/bild')->assertRedirect('/anmelden');
        foreach (['reader', 'editor'] as $role) {
            $this->signIn($role);
            $this->get($this->url($house).'/bild')->assertForbidden();
            $this->upload($house, $this->jpeg())->assertForbidden();
            $this->delete($this->url($house).'/bild')->assertForbidden();
        }
        $this->assertSame(1, SecondarySchoolHouseImage::query()->count());
    }

    public function test_hochladen_ersetzen_entfernen_je_schulhaus(): void
    {
        $this->signIn('admin');
        $house = SecondarySchoolHouse::factory()->create(['sort_order' => 1]);
        $other = SecondarySchoolHouse::factory()->create(['sort_order' => 2]);
        $page = '/verwaltung/einschulungen/'.TransitionRound::factory()->open()->create()->id.'/sek-klassen';
        $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('houses.0.image_url', null));

        $this->upload($house, $this->jpeg())->assertSessionHasNoErrors()->assertSessionHas('status', 'Bild gespeichert.');
        $first = (string) $this->imageUrl($house);
        $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('houses.0.image_url', $first)->where('houses.1.image_url', null));
        $response = $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->get($this->url($other).'/bild')->assertNotFound();

        $this->upload($house, $this->jpeg(red: 10))->assertSessionHasNoErrors();
        $this->assertSame(1, SecondarySchoolHouseImage::query()->count());
        $this->assertNotSame($first, $this->imageUrl($house));

        $this->delete($this->url($house).'/bild')->assertRedirect();
        $this->assertNull(SecondarySchoolHouseImage::of($house));

        // Protokoll und Historie nur mit IDs, nie mit dem Bild
        $events = DB::table('security_events')->whereIn('action', ['class_assignment.house_image_changed', 'class_assignment.house_image_removed'])->get();
        $this->assertCount(3, $events);
        $history = DB::table(DataChanges::table())->where('subject_type', 'secondary_school_house_images')->get();
        $this->assertCount(3, $history);
        foreach ([$events, $history] as $rows) {
            $this->assertStringNotContainsString('\/9j\/', (string) json_encode($rows));
        }
    }

    public function test_metadaten_fallen_weg_und_falsche_dateien_werden_abgelehnt(): void
    {
        $this->signIn('admin');
        $house = SecondarySchoolHouse::factory()->create();
        $comment = 'GEHEIMERORT';
        $jpeg = $this->jpeg();
        $this->upload($house, substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($comment, (string) SecondarySchoolHouseImage::of($house)?->bytes());

        $before = $this->imageUrl($house);
        foreach (['%PDF-1.4 kein Bild', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', $this->jpeg(2001, 5)] as $bytes) {
            $this->upload($house, $bytes)->assertSessionHasErrors('image');
        }
        $this->post($this->url($house).'/bild')->assertSessionHasErrors('image');
        $this->assertSame($before, $this->imageUrl($house));
    }

    public function test_bild_verschwindet_mit_dem_schulhaus(): void
    {
        $this->signIn('admin');
        $house = SecondarySchoolHouse::factory()->create();
        SecondarySchoolHouseImage::store($house, $this->jpeg());
        $this->delete($this->url($house), ['lock_version' => $house->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('secondary_school_house_images')->count());
    }

    public function test_bild_einer_anderen_organisation_bleibt_unerreichbar(): void
    {
        $other = (string) Str::uuid();
        $foreign = Organization::run($other, function (): SecondarySchoolHouse {
            $house = SecondarySchoolHouse::factory()->create();
            SecondarySchoolHouseImage::store($house, $this->jpeg());

            return $house;
        });
        $this->signIn('admin');

        $this->get($this->url($foreign).'/bild')->assertNotFound();
        $this->upload($foreign, $this->jpeg(red: 10))->assertNotFound();
        $this->delete($this->url($foreign).'/bild')->assertNotFound();
        $this->assertSame(1, DB::table('secondary_school_house_images')->where('organization_id', $other)->count());
        $this->assertSame(0, DB::table('secondary_school_house_images')->where('organization_id', '!=', $other)->count());
    }
}
