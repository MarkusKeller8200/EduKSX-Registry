<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Support\MunicipalityDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gemeindeverzeichnis (#967): auswählen statt abtippen. */
final class MunicipalityDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/verwaltung/schulen/verzeichnis';

    public function test_verzeichnis_nur_mit_oeffentlichen_angaben(): void
    {
        $all = MunicipalityDirectory::all();
        $this->assertCount(160, $all);
        $this->assertSame(['number' => 53, 'name' => 'Bülach', 'district' => 'Bülach'], $all[53]);
        $this->assertSame('Gossau', $all[115]['name']);
        $this->assertCount(160, array_unique(array_column($all, 'name')));
    }

    public function test_nur_gewaehlte_anlegen_ohne_domain_und_nie_doppelt(): void
    {
        $this->signIn('reader');
        $this->post(self::URL, ['numbers' => [53]])->assertForbidden();

        $this->signIn('admin');
        SendingMunicipality::query()->create(['name' => 'Primarschulgemeinde Gossau ZH']);
        $this->get('/verwaltung/schulen')->assertInertia(fn ($page) => $page->missing('directory'));
        $this->post(self::URL, ['numbers' => [53, 115, 1]])->assertSessionHasNoErrors()->assertSessionHas('status', '2 Schulgemeinden angelegt.');
        $this->assertSame(['Aeugst am Albis', 'Bülach', 'Primarschulgemeinde Gossau ZH'], SendingMunicipality::query()->orderBy('name')->pluck('name')->all());
        $new = SendingMunicipality::query()->where('name', 'Bülach')->firstOrFail();
        $this->assertSame([null, null, null, false], [$new->domain, $new->teacher_email_domains, $new->contact_email, $new->has_agreement]);
        $this->post(self::URL, ['numbers' => [53]])->assertSessionHas('status', 'Diese Schulgemeinden sind schon erfasst.');

        foreach ([[], [9999], ['x'], null] as $numbers) {
            $this->post(self::URL, ['numbers' => $numbers])->assertSessionHasErrors();
        }
        $this->assertSame(3, SendingMunicipality::query()->count());
    }

    public function test_abgleich_zeigt_andere_schreibweisen_und_aendert_nichts(): void
    {
        $this->signIn('admin');
        foreach (['Buelach', 'Primarschule Affoltern a.A.', 'Dietikon', 'Dietlikon', 'Embrah', 'Unteres Furttal', 'Schule Zell (ZH)'] as $name) {
            SendingMunicipality::query()->create(['name' => $name]);
        }
        $result = MunicipalityDirectory::compare();
        $this->assertSame(['Buelach' => 'Bülach', 'Embrah' => 'Embrach', 'Primarschule Affoltern a.A.' => 'Affoltern am Albis'], array_column($result['differences'], 'directory', 'name'));
        $known = array_column(array_filter($result['entries'], fn (array $entry): bool => $entry['known'] !== null), 'known', 'name');
        $this->assertSame(['Affoltern am Albis' => 'Primarschule Affoltern a.A.', 'Bülach' => 'Buelach', 'Dietikon' => 'Dietikon', 'Dietlikon' => 'Dietlikon', 'Zell' => 'Schule Zell (ZH)'], $known);
        $this->assertSame(1, SendingMunicipality::query()->where('name', 'Buelach')->count());
        SendingMunicipality::query()->delete();
        foreach (['Oetwil a.d.L.' => 'Oetwil an der Limmat', 'Oetwil a.S.' => 'Oetwil am See', 'Hausen a/A' => 'Hausen am Albis', 'PS Bülach' => 'Bülach', 'Thalheim a. d. Th.' => 'Thalheim an der Thur'] as $name => $expected) {
            SendingMunicipality::query()->create(['name' => $name]);
            $entries = array_column(MunicipalityDirectory::compare()['entries'], 'known', 'name');
            $this->assertSame($name, $entries[$expected]);
        }
    }
}
