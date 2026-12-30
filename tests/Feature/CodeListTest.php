<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Standards\StandardCatalog;
use App\Standards\StandardRules;
use App\Standards\StandardSettings;
use App\Standards\ThreeWay;
use App\Support\CodeList;
use App\Support\CodeNames;
use App\Transition\Import\CodeLists;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Länder und Sprachen (#965): eine Liste für Import, Eingabe und Druck. */
final class CodeListTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/listen';

    /** @param  array<string, mixed>  $with
     * @return array<string, mixed> */
    private static function entry(array $with = []): array
    {
        return $with + ['code' => 'IS', 'name' => 'Island', 'also' => ['Isländisch'], 'hidden' => false, 'new' => false];
    }

    public function test_mitgelieferte_listen_sind_gueltig_und_erkennen_die_bisherigen_angaben(): void
    {
        foreach (array_keys(CodeList::LISTS) as $key) {
            $standard = (string) app(Settings::class)->definition($key)->defaultValue();
            $this->assertNull(CodeList::problem($key, $standard));
            $this->assertSame($standard, CodeList::render(CodeList::parse($standard)));
        }
        $this->assertSame('CH', CodeLists::country('Schweizerin'));
        $this->assertSame('CH', CodeLists::country('ch'));
        $this->assertSame('AT', CodeLists::country('österreichisch'));
        $this->assertSame('GB', CodeLists::country('Vereinigtes Königreich'));
        $this->assertSame('AO', CodeLists::country('Angola'));
        $this->assertNull(CodeLists::country('Atlantis'));
        $this->assertSame('de', CodeLists::language('Schweizerdeutsch'));
        $this->assertSame('sh', CodeLists::language('BKS'));
        $this->assertSame('rm', CodeLists::language('Rumantsch'));
        $this->assertSame('Angola', CodeNames::country('ao'));
        $this->assertSame('XX', CodeNames::country('XX'));
        $this->assertNull(CodeNames::language(null));
        $this->assertContains('Schweiz', CodeNames::countries());
    }

    public function test_nur_mit_recht_und_frischem_zweitem_faktor(): void
    {
        $this->signIn('secretariat');
        $this->get(self::URL)->assertForbidden();
        $this->post(self::URL.'/laender', self::entry())->assertForbidden();

        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->get(self::URL)->assertOk();
        $this->post(self::URL.'/laender', self::entry(['name' => 'Eisland']));
        $this->post(self::URL.'/laender/CH/standard');
        $this->assertSame('Island', CodeNames::country('IS'));
    }

    public function test_neue_schreibweise_erkennt_der_import(): void
    {
        $this->signIn('admin');
        $this->assertNull(CodeLists::country('Eisland'));
        $this->post(self::URL.'/laender', self::entry(['also' => ['Eisland', 'Iceland']]))->assertSessionHasNoErrors()->assertSessionHas('status', 'Eintrag gespeichert.');
        $this->assertSame('IS', CodeLists::country(' eisland '));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->component('admin/listen')->has('lists', 2)
            ->where('lists.0.entries', fn ($entries): bool => collect($entries)->firstWhere('code', 'IS')['state'] === 'changed'));

        $this->post(self::URL.'/laender/IS/standard')->assertSessionHas('status', 'Auf den Standard zurückgestellt.');
        $this->assertNull(CodeLists::country('Eisland'));
        $this->assertDatabaseMissing('settings', ['key' => CodeList::COUNTRIES]);
        $this->post(self::URL.'/laender/QQ/standard')->assertNotFound();
        $this->post(self::URL.'/orte', self::entry())->assertNotFound();
    }

    public function test_eigener_eintrag_und_ausblenden(): void
    {
        $this->signIn('admin');
        $this->post(self::URL.'/sprachen', self::entry(['code' => 'fo', 'name' => 'Färöisch', 'also' => [], 'new' => true]))->assertSessionHasNoErrors();
        $this->assertSame('fo', CodeLists::language('Färöisch'));
        $this->post(self::URL.'/sprachen', self::entry(['code' => 'fo', 'name' => 'Färöisch', 'also' => [], 'hidden' => true]))->assertSessionHasNoErrors();
        $this->assertNull(CodeLists::language('Färöisch'));
        $this->assertNotContains('Färöisch', CodeNames::languages());
        $this->assertSame('Färöisch', CodeNames::language('fo'));   // bei Lernenden bleibt der Name

        // ganze Liste zurückstellen, z. B. über «Standardwerte»
        $this->post('/admin/standardwerte/zuruecksetzen', ['items' => [CodeList::LANGUAGES]])->assertSessionHasNoErrors();
        $this->assertSame('fo', CodeNames::language('fo'));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalid(): array
    {
        return [
            'Kürzel' => [['code' => 'isl', 'new' => true], 'code'],
            'Kürzel gibt es schon' => [['new' => true], 'code'],
            'Kürzel gibt es nicht' => [['code' => 'QQ'], 'code'],
            'Name leer' => [['name' => ''], 'name'],
            'Name mit Zeilenumbruch' => [['name' => "Island\n\nXX Neu"], 'name'],
            'Name gehört einem anderen Land' => [['name' => 'Schweiz'], 'name'],
            'Name mit Auszeichnung' => [['name' => '<b>Island</b>'], 'name'],
            'Name mit dem Zusatz' => [['name' => 'Island (ausgeblendet)'], 'name'],
            'Schreibweise eines anderen Landes' => [['also' => ['Swiss']], 'also'],
            'Schreibweise mit Komma' => [['also' => ['a,b']], 'also.0'],
        ];
    }

    /** @param  array<string, mixed>  $with */
    #[DataProvider('invalid')]
    public function test_fehlerhafte_eingaben(array $with, string $field): void
    {
        $this->signIn('admin');
        $this->post(self::URL.'/laender', self::entry($with))->assertSessionHasErrors($field);
        $this->assertDatabaseMissing('settings', ['key' => CodeList::COUNTRIES]);
    }

    public function test_datei_wird_streng_geprueft_und_die_reihenfolge_vereinheitlicht(): void
    {
        $item = StandardCatalog::items()[CodeList::COUNTRIES];
        foreach (["CH Schweiz\nCH Doppelt", "CH Schweiz\n\nCH Schweiz", "CH Schweiz\nund: Swiss", '', 'Schweiz'] as $text) {
            try {
                StandardRules::check($item, CodeList::COUNTRIES, $text);
                $this->fail($text);
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $text = "CH Schweiz\n\nDE Deutschland";
        $this->assertSame("DE Deutschland\n\nCH Schweiz", StandardRules::check($item, CodeList::COUNTRIES, $text));
        $this->assertNotNull(CodeList::problem(CodeList::COUNTRIES, str_repeat('x', 60_001)));
        app(StandardSettings::class)->set([CodeList::COUNTRIES => $text]);
        $this->assertSame("DE Deutschland\n\nCH Schweiz", app(Settings::class)->string(CodeList::COUNTRIES));
    }

    public function test_neuer_eintrag_im_standard_laesst_eigene_aenderungen(): void
    {
        $key = fn (string $entry): string => explode(' ', $entry, 2)[0];
        $chunks = ThreeWay::compareEntries("DE Deutschland\n\nCH Schweiz", "AT Österreich\n\nDE Deutschland\n\nCH Schweiz\nauch: Swiss", "DE Deutschland (ausgeblendet)\n\nCH Schweiz", $key);
        $this->assertSame([ThreeWay::STANDARD, ThreeWay::OWN, ThreeWay::STANDARD], array_column($chunks, 'kind'));
        $this->assertSame("AT Österreich\n\nDE Deutschland (ausgeblendet)\n\nCH Schweiz", ThreeWay::merge($chunks, [0]));
    }
}
