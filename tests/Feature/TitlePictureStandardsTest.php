<?php

namespace Tests\Feature;

use App\Models\StandardBase;
use App\Models\TitleImage;
use App\Standards\StandardFile;
use App\Standards\Standards;
use App\Standards\StandardTransfer;
use App\Support\TitlePictures;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Titelbilder als Standardwerte (#964): zurückstellen, vergleichen, eigene Bilder als Datei. */
final class TitlePictureStandardsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'title_pictures.dashboard';

    private static function jpeg(int $red = 200): string
    {
        $image = imagecreatetruecolor(1000, 230);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 30, 60));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** @return array<string, mixed> */
    private function item(string $id): array
    {
        $items = array_merge(...array_column(app(Standards::class)->overview(), 'items'));

        return $items[array_search($id, array_column($items, 'id'), true)];
    }

    public function test_zurueckstellen_je_seite_und_fuer_alle(): void
    {
        $this->signIn('admin');
        $image = TitleImage::add('Pausenplatz', self::jpeg());
        TitlePictures::choose(['dashboard'], 'bridge', null);
        TitlePictures::choose(['statistics', 'parent_portal'], null, $image);
        $this->assertSame(['customized', 'Zwei Kinder auf dem Schulweg', 'Brücke zwischen den Schulhäusern'], array_values(array_intersect_key($this->item(self::KEY), ['state' => 1, 'standard' => 1, 'own' => 1])));
        $this->assertSame('Eigenes Bild «Pausenplatz»', $this->item('title_pictures.statistics')['own']);

        $this->post('/admin/standardwerte/zuruecksetzen', ['items' => [self::KEY]])->assertSessionHasNoErrors();
        $this->assertSame(['statistics', 'parent_portal'], array_keys(TitlePictures::chosen()));
        $this->post('/admin/standardwerte/zuruecksetzen', ['items' => array_keys(TitlePictures::items())])->assertSessionHasNoErrors();
        $this->assertSame([], TitlePictures::chosen());
        $this->assertSame(1, TitleImage::query()->count());   // das Bild bleibt wählbar
    }

    public function test_geaenderte_vorgabe_erscheint_im_vergleich(): void
    {
        $this->signIn('admin');
        TitlePictures::choose(['dashboard'], 'bridge', null);
        $this->assertFalse($this->item(self::KEY)['news']);
        // als hätte die Schule eine frühere Vorgabe gesehen
        StandardBase::query()->where('item_key', self::KEY)->update(['seen_sha256' => str_repeat('0', 64)]);
        $this->assertTrue($this->item(self::KEY)['news']);
        $this->get('/admin/standardwerte/vergleich/'.self::KEY)->assertOk();
    }

    public function test_eigenes_bild_ausgeben_und_in_einer_zweiten_installation_einlesen(): void
    {
        $this->signIn('admin');
        $transfer = app(StandardTransfer::class);
        $image = TitleImage::add('Pausenplatz', self::jpeg(), false);
        TitlePictures::choose(['dashboard', 'statistics'], null, $image);
        TitlePictures::choose(['workflow'], 'bridge', null);
        $entries = array_column($transfer->exportable(false), null, 'id');
        $this->assertArrayNotHasKey(self::KEY, $entries);   // geht nur mit dem Bild
        $this->assertSame('customized', $entries['title_pictures.workflow']['state']);
        $id = (string) array_find_key($entries, fn (array $entry): bool => $entry['section'] === StandardTransfer::IMAGES);
        $this->assertTrue($entries[$id]['review']);
        $stamps = [$id => $entries[$id]['stamp']];
        foreach ([[false, false], [true, false]] as [$confirmed, $pictures]) {
            try {
                $transfer->export($stamps, false, $confirmed, $pictures);
                $this->fail('Bestätigung fehlt.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($confirmed ? 'pictures' : 'confirmed', $e->errors());
            }
        }
        $this->post('/admin/standardwerte/ausgeben', ['items' => [['id' => $id, 'stamp' => $stamps[$id]]], 'confirmed' => true])->assertSessionHasErrors('pictures');
        $file = (string) $this->post('/admin/standardwerte/ausgeben', ['items' => [['id' => $id, 'stamp' => $stamps[$id]]], 'confirmed' => true, 'pictures_confirmed' => true])->assertOk()->getContent();

        // gleiche Bezeichnung: abgelehnt
        $this->assertSame(StandardTransfer::REJECTED, $transfer->preview($file, false)['items'][0]['status']);

        // zweite Installation: eine Seite hat die Schule schon selbst gewählt
        $this->delete('/admin/titelbilder/bilder/'.$image->id)->assertSessionHasNoErrors();
        TitlePictures::choose(['statistics'], 'letters', null);
        $entry = $transfer->preview($file, false)['items'][0];
        $this->assertSame([StandardTransfer::NEW, 'Überblick: Dashboard', 'Überblick: Statistik'], [$entry['status'], ...array_column($entry['fields'], 'file')]);
        $take = ['content' => $file, 'take' => [['id' => $id, 'stamp' => $entry['stamp']]]];
        $this->post('/admin/standardwerte/einlesen', $take)->assertSessionHasErrors('pictures');
        $this->assertSame(0, TitleImage::query()->count());
        $this->post('/admin/standardwerte/einlesen', $take + ['pictures_confirmed' => true])->assertSessionHasNoErrors();
        $chosen = TitlePictures::chosen();
        $this->assertFalse($chosen['dashboard']['animated'] ?? null);
        $this->assertSame('letters', $chosen['statistics']['motif'] ?? null);
        $new = TitleImage::query()->firstOrFail();
        $this->assertNotSame($image->id, $new->id);
        $logged = DB::table('security_events')->whereIn('action', ['settings.updated', 'standards.imported', 'standards.exported'])->pluck('details')->implode('');
        $this->assertStringContainsString('image_imported', $logged);
        $this->assertStringNotContainsString('Pausenplatz', $logged);
    }

    public function test_fehlerhafte_bilder_in_der_datei(): void
    {
        $good = ['name' => 'Bild', 'animated' => true, 'pages' => ['dashboard', 'gibt-es-nicht', ['x']], 'image' => base64_encode(self::jpeg())];
        $id = 'picture:0123456789abcdef';
        $status = fn (array $items): array => array_column(app(StandardTransfer::class)->preview(StandardFile::encode($items), false)['items'], 'status');
        $this->assertSame([StandardTransfer::NEW], $status([$id => $good]));
        foreach ([['name' => ''], ['name' => str_repeat('x', 81)], ['name' => "a\nb"], ['animated' => 'ja'], ['image' => base64_encode('<svg/>')], ['image' => null], ['image' => base64_encode(self::jpeg().str_repeat('x', 2048 * 1024))], ['pages' => 'dashboard']] as $wrong) {
            $this->assertSame([StandardTransfer::REJECTED], $status([$id => $wrong + $good]), (string) json_encode(array_keys($wrong)));
        }
        $this->assertSame([StandardTransfer::REJECTED], $status(['picture:Anna Muster' => $good]));
        // Bild einer anderen Installation als Wert einer Seite
        $this->assertSame([StandardTransfer::REJECTED], $status([self::KEY => ['values' => [self::KEY => 'image:00000000-0000-0000-0000-000000000000']]]));
        $many = [];
        for ($i = 0; $i <= TitleImage::MAX_IMAGES; $i++) {
            $many[sprintf('picture:%016x', $i)] = ['name' => "Bild {$i}"] + $good;
        }
        $this->expectException(ValidationException::class);
        $status($many);
    }

    public function test_bisherige_wahl_wird_uebernommen(): void
    {
        // Tabelle seit #978 entfernt: Stand vor der Übernahme herstellen
        $drop = require database_path('migrations/2026_12_30_140000_drop_title_picture_choices.php');
        $drop->down();
        $image = TitleImage::add('Pausenplatz', self::jpeg());
        foreach ([['dashboard', 'bridge', null], ['statistics', null, $image->id]] as $i => [$page, $motif, $imageId]) {
            DB::table('title_picture_choices')->insert(['id' => "00000000-0000-0000-0000-00000000000{$i}", 'organization_id' => $image->organization_id, 'page' => $page, 'motif' => $motif, 'title_image_id' => $imageId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $migration = require database_path('migrations/2026_12_30_100300_move_title_picture_choices_to_settings.php');
        $migration->up();
        $migration->up();
        $drop->up();
        $this->assertFalse(Schema::hasTable('title_picture_choices'));
        app(Settings::class)->flush();
        $chosen = TitlePictures::chosen();
        $this->assertSame('bridge', $chosen['dashboard']['motif'] ?? null);
        $this->assertStringContainsString($image->id, $chosen['statistics']['image'] ?? '');
    }
}
