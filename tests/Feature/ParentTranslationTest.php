<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Standards\StandardCatalog;
use App\Standards\Standards;
use App\Standards\StandardTransfer;
use App\Standards\ThreeWay;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Parents\ParentTranslations;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Eigene Übersetzungen des Elternzugangs (#968, Auflagen 2370, 2371). */
final class ParentTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/uebersetzungen/sq';

    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.parents.enabled' => true]);
    }

    private function own(string $german, string $own, string $code = 'sq', ?string $standard = null): void
    {
        $entries = ParentTranslations::entries($code) + [$german => ['german' => $german, 'standard' => $standard ?? ParentTranslations::standard($code)[$german] ?? 'x', 'own' => $own]];
        app(Settings::class)->set([ParentTranslations::key($code) => ParentTranslations::render($entries)]);
    }

    /** @return array<string, mixed> */
    private function text(string $german): array
    {
        /** @var list<array<string, mixed>> $texts */
        $texts = $this->get(self::URL)->assertOk()->viewData('page')['props']['texts'];

        return $texts[array_search($german, array_column($texts, 'german'), true)];
    }

    public function test_standard_ist_leer_und_jede_mitgelieferte_uebersetzung_waere_gueltig(): void
    {
        foreach (array_keys(ParentLanguages::NAMES) as $code) {
            $this->assertSame('', app(Settings::class)->string(ParentTranslations::key($code)));
            foreach (ParentTranslations::standard($code) as $german => $standard) {
                if (! ParentTranslations::isProtected($german)) {
                    $this->assertNull(ParentTranslations::ownProblem($german, $standard), "{$code}: {$german}");
                }
            }
        }
    }

    public function test_nur_mit_recht_und_frischem_zweitem_faktor(): void
    {
        $this->signIn('secretariat');
        $this->get(self::URL)->assertForbidden();
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => 'Ndal'])->assertForbidden();
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->get('/admin/uebersetzungen')->assertOk();
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => 'Ndal']);
        $this->assertSame([], ParentTranslations::entries('sq'));
        $this->get('/admin/uebersetzungen/xx')->assertNotFound();
    }

    public function test_aendern_zeigen_und_zurueckstellen(): void
    {
        $this->signIn('admin');
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => ' Ndal '])->assertSessionHasNoErrors()->assertSessionHas('status', 'Übersetzung gespeichert.');
        $this->assertSame(['Ndal', 'changed'], [$this->text('Abbrechen')['own'], $this->text('Abbrechen')['state']]);

        // nur im Elternzugang
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->missing('parentTranslations'));
        // Eltern: alle Sprachen in jeder Antwort gleich, ohne Angabe, welche jemand liest
        $this->own('Abbrechen', 'Annulla', 'it');
        foreach (['/eltern', '/eltern?sprache=it', '/eltern/datenschutz'] as $url) {
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('parentTranslations', ['sq' => ['Abbrechen' => 'Ndal'], 'it' => ['Abbrechen' => 'Annulla']]));
        }
        app(Settings::class)->set([ParentLanguages::key('it') => false]);
        $this->get('/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('parentTranslations', ['sq' => ['Abbrechen' => 'Ndal']]));

        $changes = DB::table(DataChanges::table())->where('subject_id', ParentTranslations::key('sq'))->pluck('changes')->implode('');
        $this->assertStringContainsString('changed', $changes);
        $this->assertStringNotContainsString('Ndal', $changes.DB::table('security_events')->pluck('details')->implode(''));

        $this->post(self::URL.'/standard', ['german' => 'Abbrechen'])->assertSessionHasNoErrors();
        $this->assertSame('standard', $this->text('Abbrechen')['state']);
        $this->assertDatabaseMissing('settings', ['key' => ParentTranslations::key('sq')]);
        // gleich wie der Standard: keine Anpassung
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => ParentTranslations::standard('sq')['Abbrechen']])->assertSessionHas('status', 'Keine Änderung.');
    }

    public function test_fehlerhafte_eingaben_und_feste_texte(): void
    {
        $this->signIn('admin');
        $protected = 'Datenschutz in Kürze';
        $this->assertSame('protected', $this->text($protected)['state']);
        foreach ([
            [$protected, 'Mbrojtja'], ['Abbrechen', ''], ['Abbrechen', "a\nb"], ['Abbrechen', '<b>Ndal</b>'], ['Abbrechen', 'Ndal {0}'], ['bis {0}', 'deri'],
            ['Abbrechen', 'www.boese.example'], ['Abbrechen', 'boese.xyz/a'], ['Abbrechen', 'schule-zh.ru'], ['Abbrechen', 'Ndal: a@boese.example'], ['Abbrechen', "Ndal\u{202E}"], ['Abbrechen', str_repeat('x', ParentTranslations::MAX_TEXT + 1)], ['Gibt es nicht', 'x'],
        ] as [$german, $own]) {
            $this->post(self::URL, ['german' => $german, 'own' => $own])->assertSessionHasErrors('own');
        }
        $this->assertSame([], ParentTranslations::entries('sq'));
        // auch nicht über eine Datei
        $this->assertNotNull(ParentTranslations::problem("Deutsch: {$protected}\nStandard: x\nEigen: y"));
        $this->assertNotNull(ParentTranslations::problem("Deutsch: Abbrechen\nEigen: y"));
        $this->assertNotNull(ParentTranslations::problem(implode("\n\n", array_fill(0, 2, "Deutsch: Abbrechen\nStandard: x\nEigen: y"))));
    }

    public function test_geaenderter_deutscher_text_und_neuer_standard(): void
    {
        $this->signIn('admin');
        $this->own('Früherer Text', 'I vjetër', standard: 'Standard');
        $this->own('Abbrechen', 'Ndal', standard: 'Frühere Übersetzung');
        $this->assertSame('outdated', $this->text('Früherer Text')['state']);
        $this->assertSame('news', $this->text('Abbrechen')['state']);
        $this->assertSame(['sq' => ['Abbrechen' => 'Ndal']], ParentTranslations::shared(['sq']));

        // speichern hält den heutigen Standard fest, der veraltete lässt sich entfernen
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => 'Ndal'])->assertSessionHasNoErrors();
        $this->assertSame('changed', $this->text('Abbrechen')['state']);
        $this->post(self::URL, ['german' => 'Früherer Text', 'own' => 'x'])->assertSessionHasErrors('own');
        $this->post(self::URL.'/standard', ['german' => 'Früherer Text'])->assertSessionHasNoErrors();
        $this->assertSame(['Abbrechen'], array_keys(ParentTranslations::entries('sq')));
    }

    public function test_inzwischen_fester_text_haelt_die_uebrigen_nicht_auf(): void
    {
        $this->signIn('admin');
        app(Settings::class)->set([ParentTranslations::key('sq') => "Deutsch: Datenschutz in Kürze\nStandard: x\nEigen: y"]);
        $this->assertSame(['protected', null], [$this->text('Datenschutz in Kürze')['state'], $this->text('Datenschutz in Kürze')['own']]);
        $this->assertSame([], ParentTranslations::shared(['sq']));
        $this->post(self::URL, ['german' => 'Abbrechen', 'own' => 'Ndal'])->assertSessionHasNoErrors();
        $this->assertSame(['Abbrechen'], array_keys(ParentTranslations::entries('sq')));
    }

    public function test_teil_der_standardwerte(): void
    {
        $this->signIn('admin');
        $this->own('Abbrechen', 'Ndal');
        $this->own('Vorschau', 'Shikim');
        $key = ParentTranslations::key('sq');
        $item = StandardCatalog::items()[$key];
        $comparison = app(Standards::class)->compare($item);
        $chunks = $comparison['fields'][0]['chunks'];
        $this->assertCount(2, $chunks);
        $this->assertStringNotContainsString('Abbrechen', ThreeWay::merge($chunks, [0]));
        app(Standards::class)->take($item, [$key => [0]], $comparison['stamp'], null);
        $this->assertSame(['Vorschau'], array_keys(ParentTranslations::entries('sq')));

        $transfer = app(StandardTransfer::class);
        $entry = array_column($transfer->exportable(false), null, 'id')[$key];
        $file = $transfer->export([$key => $entry['stamp']], false, true);
        $this->post('/admin/standardwerte/zuruecksetzen', ['items' => [$key]])->assertSessionHasNoErrors();
        $this->assertSame([], ParentTranslations::entries('sq'));
        $import = $transfer->preview($file, false)['items'][0];
        $this->post('/admin/standardwerte/einlesen', ['content' => $file, 'take' => [['id' => $key, 'stamp' => $import['stamp']]]])->assertSessionHasNoErrors();
        $this->assertSame(['Vorschau'], array_keys(ParentTranslations::entries('sq')));
    }

    public function test_unlesbare_einstellung_zeigt_den_standard(): void
    {
        app(Settings::class)->set([ParentTranslations::key('sq') => 'Unsinn']);
        $this->assertSame([], ParentTranslations::shared(['sq']));
        $this->get('/eltern')->assertOk();
    }
}
