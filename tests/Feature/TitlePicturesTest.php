<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\TitleImage;
use App\Support\Organization;
use App\Support\TitlePictures;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Titelbilder (#654, #655, #932): Übersicht, Austauschen je Seite, eigene Bilder und vollständige Ebenen je Jahreszeit. */
final class TitlePicturesTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    public function test_seite_nur_mit_recht_administration_oeffnen(): void
    {
        $this->get('/admin/titelbilder')->assertRedirect('/anmelden');

        $this->signIn('reader');
        $this->get('/admin/titelbilder')->assertForbidden();

        $this->signIn('admin');
        $this->get('/admin/titelbilder')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/titelbilder'));
    }

    public function test_jedes_motiv_hat_alle_ebenen_in_vier_jahreszeiten(): void
    {
        $seasons = ['winter', 'fruehling', 'sommer', 'herbst'];
        $files = ['sekundarschule-briefkasten', 'sekundarschule-briefkasten-winter', 'bruecke-kinder', 'bruecke-kinder-winter',
            'sekundarschule-kalender', 'sekundarschule-kalender-winter', 'sekundarschule-schild', 'sekundarschule-schild-winter',
            'sekundarschule-laufbahn', 'sekundarschule-laufbahn-winter', 'sekundarschule-uebernahme', 'sekundarschule-uebernahme-winter',
            'sekundarschule-archiv', 'sekundarschule-archiv-winter',
            'sekundarschule-tabelle', 'sekundarschule-tabelle-winter'];
        foreach ($seasons as $season) {
            $files[] = "sekundarschule-eltern-{$season}";
        }
        foreach (['sekundarschule', 'bruecke', 'schulgemeinde'] as $picture) {
            array_push($files, "{$picture}-wolken", "{$picture}-motiv");
            foreach ($seasons as $season) {
                array_push($files, "{$picture}-hinten-{$season}", "{$picture}-vorn-{$season}", "{$picture}-baum-{$season}");
            }
        }

        foreach ($files as $file) {
            $svg = (string) file_get_contents(resource_path("images/titelbilder/{$file}.svg"));
            $this->assertNotFalse(simplexml_load_string($svg), $file);
            $this->assertStringNotContainsString('<script', $svg, $file);
        }
    }

    public function test_jede_ebene_hat_dasselbe_format(): void
    {
        $files = (array) glob(resource_path('images/titelbilder/*.svg'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertStringContainsString('viewBox="0 0 1000 230"', (string) file_get_contents((string) $file), (string) $file);
        }
    }

    private const PAGE = '/admin/titelbilder';

    private function jpeg(int $width = 1000, int $height = 230, int $red = 200): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 30, 60));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** @param list<string> $pages */
    private function upload(array $pages, string $bytes, string $name = 'Pausenplatz', bool $animated = true): TestResponse
    {
        return $this->from(self::PAGE)->post(self::PAGE.'/bilder', ['pages' => $pages, 'name' => $name, 'animated' => $animated, 'image' => UploadedFile::fake()->createWithContent('bild.jpg', $bytes)]);
    }

    public function test_jede_seite_hat_eine_vorgabe_und_jede_verwendete_seite_steht_in_der_liste(): void
    {
        $catalog = File::json(resource_path('title-pages.json'));
        foreach ($catalog['pages'] as $key => $page) {
            $this->assertContains($page['motif'], TitlePictures::motifs(), $key);
            $this->assertLessThanOrEqual(40, strlen($key));
        }

        // jede Seite der Liste kommt in der Oberfläche vor, sonst steht dort eine Seite ohne Titelbild
        $code = '';
        foreach (File::allFiles(resource_path('js')) as $file) {
            $code .= $file->getExtension() === 'tsx' ? $file->getContents() : '';
        }
        foreach (TitlePictures::pages() as $key) {
            $this->assertMatchesRegularExpression('/[\'"]'.$key.'[\'"]/', $code, $key);
        }
    }

    public function test_austauschen_nur_mit_einstellungen_und_frischem_zweitem_faktor(): void
    {
        $change = ['pages' => ['dashboard'], 'motif' => 'bridge'];
        $image = TitleImage::add('Pausenplatz', $this->jpeg());
        $this->put(self::PAGE, $change)->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            $this->put(self::PAGE, $change)->assertForbidden();
            $this->upload(['dashboard'], $this->jpeg())->assertForbidden();
            $this->delete(self::PAGE.'/bilder/'.$image->id)->assertForbidden();
        }
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->put(self::PAGE, $change)->assertRedirect('/admin/bestaetigen');
        $this->assertSame([], TitlePictures::chosen());
    }

    public function test_zeichnung_austauschen_und_zurueck_zur_vorgabe(): void
    {
        $this->signIn('admin');
        $this->from(self::PAGE)->put(self::PAGE, ['pages' => ['dashboard', 'statistics'], 'motif' => 'bridge'])->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('editable', true)
            ->where('titlePictures.dashboard.motif', 'bridge')->where('titlePictures.statistics.motif', 'bridge')->missing('titlePictures.workflow'));

        // Zeichnung der Vorgabe: keine Abweichung mehr
        $this->put(self::PAGE, ['pages' => ['dashboard'], 'motif' => 'pupils'])->assertSessionHasNoErrors();
        $this->put(self::PAGE, ['pages' => ['statistics']])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('settings', ['key' => 'title_pictures.dashboard']);
        $this->assertDatabaseMissing('settings', ['key' => 'title_pictures.statistics']);

        foreach ([['pages' => [], 'motif' => 'bridge'], ['pages' => ['gibt-es-nicht'], 'motif' => 'bridge'], ['pages' => ['dashboard'], 'motif' => '../x'],
            ['pages' => ['dashboard'], 'image_id' => (string) Str::uuid()]] as $wrong) {
            $this->put(self::PAGE, $wrong)->assertSessionHasErrors();
        }
        $this->assertSame([], TitlePictures::chosen());
    }

    public function test_eigenes_bild_hochladen_verwenden_und_loeschen(): void
    {
        $this->signIn('admin');
        $this->upload(['parent_portal', 'dashboard'], $this->jpeg())->assertSessionHasNoErrors();
        $image = TitleImage::query()->firstOrFail();
        $url = TitlePictures::chosen()['parent_portal']['image'] ?? '';
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->has('images', 1)
            ->where('images.0', ['id' => $image->id, 'name' => 'Pausenplatz', 'url' => $url, 'animated' => true]));

        // ohne Anmeldung nur, solange eine Seite das Bild zeigt
        auth()->logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('titlePictures.parent_portal.image', $url));
        $this->signIn('admin');
        $this->put(self::PAGE, ['pages' => ['parent_portal', 'dashboard'], 'motif' => 'talk'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk();
        auth()->logout();
        $this->get($url)->assertNotFound();

        // interne Seite: nur mit Konto, auch die Adresse
        $this->signIn('admin');
        $this->put(self::PAGE, ['pages' => ['class'], 'image_id' => $image->id])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($url)->assertNotFound();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->missing('titlePictures.class'));
        $this->signIn('reader');
        $this->get($url)->assertOk();
        $this->signIn('admin');
        $this->delete(self::PAGE.'/bilder/'.$image->id)->assertSessionHasNoErrors();
        $this->assertSame(0, TitleImage::query()->count());
        $this->assertArrayNotHasKey('class', TitlePictures::chosen());
        $this->get($url)->assertNotFound();

        // Protokoll und Historie ohne Bildinhalt
        $events = DB::table('security_events')->where('action', 'settings.updated')->get();
        $this->assertCount(4, $events);
        $this->assertStringContainsString('"pages":["class"]', (string) json_encode($events->pluck('details')->map(fn ($c) => json_decode((string) $c))));
        $history = DB::table(DataChanges::table())->whereIn('subject_type', ['title_images', 'settings'])->get();
        $this->assertNotEmpty($history);
        foreach ([$events, $history] as $rows) {
            $this->assertStringNotContainsString('\/9j\/', (string) json_encode($rows));
        }
    }

    public function test_hochladen_ohne_bewegung(): void
    {
        $this->signIn('admin');
        $this->upload(['dashboard'], $this->jpeg(), animated: false)->assertSessionHasNoErrors();
        $this->assertFalse(TitlePictures::chosen()['dashboard']['animated'] ?? null);
    }

    public function test_bewegung_je_bild_ein_und_ausschalten(): void
    {
        $image = TitleImage::add('Pausenplatz', $this->jpeg());
        TitlePictures::choose(['dashboard'], null, $image);
        $url = self::PAGE.'/bilder/'.$image->id;
        $this->signIn('secretariat');
        $this->put($url, ['animated' => false])->assertForbidden();

        $this->signIn('admin');
        $this->assertTrue(TitlePictures::chosen()['dashboard']['animated'] ?? null);
        $this->put($url, ['animated' => false])->assertSessionHasNoErrors();
        $this->assertFalse(TitlePictures::chosen()['dashboard']['animated'] ?? null);
        $this->put($url, ['animated' => false])->assertSessionHasNoErrors();
        $this->put($url, ['animated' => 'vielleicht'])->assertSessionHasErrors('animated');
        $logged = DB::table('security_events')->where('action', 'settings.updated')->pluck('details')->map(fn ($d) => (string) $d)
            ->filter(fn (string $d): bool => str_contains($d, 'image_changed'));
        $this->assertCount(1, $logged, 'Nur die Änderung steht im Protokoll.');

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->putJson($url, ['animated' => true])->assertStatus(423);
        $this->assertFalse($image->refresh()->animated);
    }

    public function test_falsche_dateien_und_falsches_format_werden_abgelehnt(): void
    {
        $this->signIn('admin');
        foreach (['%PDF-1.4 kein Bild', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', $this->jpeg(400, 400), $this->jpeg(2001, 460)] as $bytes) {
            $this->upload(['dashboard'], $bytes)->assertSessionHasErrors('image');
        }
        $this->upload(['dashboard'], $this->jpeg(), '')->assertSessionHasErrors('name');
        $this->assertSame(0, TitleImage::query()->count());

        $comment = 'GEHEIMERORT';
        $jpeg = $this->jpeg(2000, 460);
        $this->upload(['dashboard'], substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($comment, TitleImage::query()->firstOrFail()->bytes());
    }

    public function test_hoechstzahl_eigener_bilder(): void
    {
        $this->signIn('admin');
        for ($i = 0; $i < TitleImage::MAX_IMAGES; $i++) {
            TitleImage::add("Bild {$i}", $this->jpeg(red: $i));
        }
        $this->upload(['dashboard'], $this->jpeg())->assertSessionHasErrors('image');
        $this->assertSame(TitleImage::MAX_IMAGES, TitleImage::query()->count());
    }

    public function test_bild_einer_anderen_organisation_bleibt_unerreichbar(): void
    {
        $other = (string) Str::uuid();
        $foreign = Organization::run($other, function (): TitleImage {
            $image = TitleImage::add('Fremd', $this->jpeg());
            TitlePictures::choose(['dashboard'], null, $image);

            return $image;
        });
        $this->signIn('admin');

        $this->assertSame([], TitlePictures::chosen());
        $this->get('/titelbild/'.$foreign->id)->assertNotFound();
        $this->put(self::PAGE, ['pages' => ['dashboard'], 'image_id' => $foreign->id])->assertSessionHasErrors('image_id');
        $this->delete(self::PAGE.'/bilder/'.$foreign->id)->assertNotFound();
        $this->put(self::PAGE.'/bilder/'.$foreign->id, ['animated' => false])->assertNotFound();
        $this->assertSame(1, DB::table('title_images')->where('organization_id', $other)->count());
    }
}
