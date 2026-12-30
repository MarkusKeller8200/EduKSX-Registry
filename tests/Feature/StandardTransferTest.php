<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\TemplateStore;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Models\FormTemplate;
use App\Models\LetterTemplate;
use App\Models\StandardBase;
use App\Standards\StandardCatalog;
use App\Standards\StandardFile;
use App\Standards\StandardSettings;
use App\Standards\StandardTransfer;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

/** Standardwerte als Datei ausgeben und einlesen (#963, Auflagen 2358–2361). */
final class StandardTransferTest extends TestCase
{
    use RefreshDatabase;

    private const EXPORT = '/admin/standardwerte/ausgeben';

    private const IMPORT = '/admin/standardwerte/einlesen';

    private const MAIL = 'mail:eltern-zugang:'.MailTemplateCatalog::STANDARD;

    private const DUE = 'rounds.submission_due';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->signIn('admin');
    }

    /** @return array<string, array<string, mixed>> */
    private function exportable(): array
    {
        return array_column(app(StandardTransfer::class)->exportable(true), null, 'id');
    }

    /** @param list<string> $ids */
    private function download(array $ids, bool $confirmed = true): string
    {
        $entries = $this->exportable();

        return (string) $this->postJson(self::EXPORT, ['items' => array_map(fn (string $id): array => ['id' => $id, 'stamp' => $entries[$id]['stamp']], $ids), 'confirmed' => $confirmed])->assertOk()->getContent();
    }

    /** @return array<string, array<string, mixed>> */
    private function check(string $content): array
    {
        return array_column($this->postJson(self::IMPORT.'/pruefen', ['content' => $content])->assertOk()->json('items'), null, 'id');
    }

    /** @param array<string, array<string, mixed>> $entries */
    private function take(string $content, array $entries): void
    {
        $this->post(self::IMPORT, ['content' => $content, 'take' => array_values(array_map(fn (array $entry): array => ['id' => $entry['id'], 'stamp' => $entry['stamp']], $entries))])->assertSessionHasNoErrors()->assertRedirect('/admin/standardwerte');
        app(Settings::class)->flush();
    }

    /** @param array<string, mixed> $values */
    private function customize(array $values): void
    {
        app(StandardSettings::class)->set($values);
    }

    private function reset(): void
    {
        DB::table('settings')->delete();
        DB::table('data_changes')->delete();
        StandardBase::query()->delete();
        LetterTemplate::query()->delete();
        FormTemplate::query()->delete();
        app(Settings::class)->flush();
    }

    /** @return array{0: string, 1: string} */
    private static function mailKeys(): array
    {
        $keys = StandardCatalog::items()[self::MAIL]['keys'];

        return [$keys[0], $keys[1]];
    }

    public function test_ausgeben_und_in_einer_leeren_installation_einlesen(): void
    {
        [$subject, $body] = self::mailKeys();
        $settings = app(Settings::class);
        $text = $settings->get($body)."\n\nEigener Absatz «ä/€».";
        $document = 'terminplan';
        $letter = DocumentTemplates::text($document)."\n\nEigener Schluss.";
        $this->customize([$body => $text, self::DUE => '03-15', 'school_model.divisions' => 'A,B', DocumentTemplates::key($document) => $letter]);
        app(TemplateStore::class)->create('Dankesbrief', 'Eltern', 'Guten Tag');
        $forms = new FormTemplates;
        $layout = FormLayout::standard(DocumentCodes::FIRST_DECISION);
        $layout['fields']['1.family_name']['x'] = 21.0;
        $draft = $forms->save(DocumentCodes::FIRST_DECISION, $layout, null);
        $forms->release(DocumentCodes::FIRST_DECISION, $draft->lock_version, $draft->id);

        $entries = $this->exportable();
        $this->assertTrue($entries[self::MAIL]['review']);
        $this->assertFalse($entries[self::DUE]['review']);
        $this->assertSame([['label' => 'Wert', 'value' => '15.03.']], $entries[self::DUE]['fields']);
        $own = array_keys(array_filter($entries, fn (array $entry): bool => $entry['state'] !== 'standard'));
        $this->assertCount(6, $own);
        $content = $this->download($own);
        $this->reset();

        $preview = $this->check($content);
        $this->assertSame(['changed' => 5, 'new' => 1], collect($preview)->countBy('status')->sortKeys()->all());
        $this->assertSame(0, DB::table('settings')->count());
        $this->take($content, $preview);

        $this->assertSame($text, $settings->get($body));
        $this->assertSame('03-15', $settings->get(self::DUE));
        $this->assertSame('A,B', $settings->get('school_model.divisions'));
        $this->assertSame($letter, DocumentTemplates::text($document));
        $this->assertSame(['Dankesbrief', 'Eltern', 'Guten Tag'], array_values(LetterTemplate::query()->sole()->only('label', 'recipients', 'body')));
        // Formular nur als Entwurf
        $this->assertNull(FormTemplates::current(DocumentCodes::FIRST_DECISION));
        $this->assertEquals($layout, FormTemplates::draft(DocumentCodes::FIRST_DECISION)?->layout);
        // zählt als Anpassung, Grundlage ist der hiesige Standard
        $this->assertTrue(app(StandardSettings::class)->customized($body));
        $this->assertSame($settings->definition($body)->defaultValue(), StandardSettings::baseValue(StandardSettings::bases()[$body]));

        // nochmals: nichts mehr zu tun, das Formular hat schon einen Entwurf
        $this->assertSame(['rejected' => 1, 'unchanged' => 5], collect($this->check($content))->countBy('status')->sortKeys()->all());

        // Nachweis ohne Inhalte (Auflage 2361)
        $log = DB::table('security_events')->get()->toJson();
        $this->assertStringContainsString('standards.exported', $log);
        $this->assertStringContainsString('standards.imported', $log);
        $this->assertStringNotContainsString('Eigener Absatz', $log);
        $this->assertStringNotContainsString('Dankesbrief', $log);
        $this->assertStringNotContainsString('Eigener Absatz', DB::table('data_changes')->get()->toJson());
    }

    public function test_angepasstes_bleibt_ausser_einzeln_gewaehlt(): void
    {
        $this->customize([self::DUE => '03-15', 'school_model.divisions' => 'A,B']);
        $content = $this->download([self::DUE, 'school_model.divisions'], false);
        $this->reset();
        $this->customize([self::DUE => '02-01']);
        $preview = $this->check($content);
        $this->assertSame('customized', $preview[self::DUE]['status']);
        $this->assertSame('changed', $preview['school_model.divisions']['status']);
        $this->take($content, [$preview['school_model.divisions']]);
        $this->assertSame('02-01', app(Settings::class)->get(self::DUE));

        // geänderter Stand seit der Vorschau
        $this->customize([self::DUE => '02-02']);
        $this->post(self::IMPORT, ['content' => $content, 'take' => [['id' => self::DUE, 'stamp' => $preview[self::DUE]['stamp']]]])->assertSessionHasErrors('take');
        $this->assertSame('02-02', app(Settings::class)->get(self::DUE));
        $this->take($content, [$this->check($content)[self::DUE]]);
        $this->assertSame('03-15', app(Settings::class)->get(self::DUE));
    }

    public function test_standard_in_der_datei_stellt_nur_auf_wunsch_zurueck(): void
    {
        $content = $this->download([self::DUE], false);
        $this->assertSame('unchanged', $this->check($content)[self::DUE]['status']);
        $this->customize([self::DUE => '02-01']);
        $entry = $this->check($content)[self::DUE];
        $this->assertSame('customized', $entry['status']);
        $this->take($content, [$entry]);
        $this->assertFalse(app(StandardSettings::class)->customized(self::DUE));
    }

    public function test_eigene_texte_nur_angesehen_und_bestaetigt(): void
    {
        [, $body] = self::mailKeys();
        $this->customize([$body => app(Settings::class)->get($body).' Neu.']);
        $stamp = $this->exportable()[self::MAIL]['stamp'];
        $this->postJson(self::EXPORT, ['items' => [['id' => self::MAIL, 'stamp' => $stamp]]])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->customize([$body => app(Settings::class)->get($body).' Anders.']);
        $this->postJson(self::EXPORT, ['items' => [['id' => self::MAIL, 'stamp' => $stamp]], 'confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_nie_angaben_der_schule_oder_zugaenge(): void
    {
        $this->customize(['school.name' => 'Sekundarschule Beispiel', 'school.email' => 'schule@beispiel.example']);
        $content = $this->download(array_keys($this->exportable()));
        $this->assertStringNotContainsString('beispiel', mb_strtolower($content));
        $ids = array_keys(StandardFile::decode($content)['items']);
        $this->assertSame([], array_values(array_diff($ids, array_keys(StandardCatalog::items()))));
        foreach (array_keys(StandardCatalog::EXCLUDED) as $key) {
            $this->assertStringNotContainsString('"'.$key, $content);
        }
    }

    private static function letterId(string $label): string
    {
        return 'letter:'.substr(hash('sha256', mb_strtolower($label)), 0, 16);
    }

    public function test_nach_einem_fehler_bleibt_nichts_in_der_sitzung_und_nichts_halb_gespeichert(): void
    {
        for ($i = 1; $i < TemplateStore::MAX_OWN; $i++) {
            LetterTemplate::query()->create(['label' => "Brief {$i}", 'recipients' => '', 'body' => 'Text']);
        }
        $items = [self::DUE => ['values' => [self::DUE => '03-15']]];
        foreach (['Neu A', 'Neu B'] as $label) {
            $items[self::letterId($label)] = ['label' => $label, 'recipients' => '', 'body' => 'Text'];
        }
        $content = StandardFile::encode($items);
        $take = array_values(array_map(fn (array $entry): array => ['id' => $entry['id'], 'stamp' => $entry['stamp']], $this->check($content)));
        $this->post(self::IMPORT, ['content' => $content, 'take' => $take])->assertSessionHasErrors('take')->assertSessionMissing('_old_input.content');
        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame(TemplateStore::MAX_OWN - 1, LetterTemplate::query()->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'standards.imported')->count());
    }

    public function test_eigenes_pdf_ist_beim_wiedereinlesen_unveraendert(): void
    {
        $forms = new FormTemplates;
        $pdf = FormBackground::normalize((string) file_get_contents(base_path(FormsV8::layouts('ze1')[0]['template'])));
        $draft = $forms->upload('ze1', $pdf, FormLayout::standard('ze1'), null);
        $forms->release('ze1', $draft->lock_version, $draft->id);
        $content = $this->download(['form:ze1']);
        $this->assertSame('unchanged', $this->check($content)['form:ze1']['status']);
        $this->reset();
        $entry = $this->check($content)['form:ze1'];
        $this->assertSame('changed', $entry['status']);
        $this->take($content, [$entry]);
        $this->assertTrue(FormTemplates::draft('ze1')?->ownBackground());
    }

    public function test_unzulaessige_eintraege_werden_einzeln_abgelehnt(): void
    {
        [$subject, $body] = self::mailKeys();
        $settings = app(Settings::class);
        $items = [
            'school.name' => ['values' => ['school.name' => 'Fremd']],
            'auth.session' => ['values' => ['auth.session' => 1]],
            self::MAIL => ['values' => [$subject => $settings->get($subject), $body => 'Bitte https://boese.example öffnen']],
            self::DUE => ['values' => [self::DUE => '02-31']],
            'school_model.divisions' => ['values' => ['school_model.divisions' => ['A']]],
            'document:terminplan' => ['values' => [DocumentTemplates::key('terminplan') => 'Text {unbekannt}']],
            self::letterId('Terminplan') => ['label' => 'Terminplan', 'recipients' => '', 'body' => 'Text'],
            self::letterId('Gut') => ['label' => 'Gut', 'recipients' => [], 'body' => '{boese}'],
            'letter:Anna Muster' => ['label' => 'Gut', 'recipients' => '', 'body' => 'Text'],
            'form:ze1' => ['background' => base64_encode('kein PDF'), 'layout' => FormLayout::standard('ze1')],
            'form:../../x' => ['background' => null, 'layout' => []],
            'appearance' => ['standard' => true],
        ];
        $content = StandardFile::encode($items);
        $preview = $this->check($content);
        $this->assertCount(count($items), $preview);
        foreach ($preview as $id => $entry) {
            $this->assertSame('rejected', $entry['status'], $id);
            $this->assertNotSame('', $entry['reason']);
        }
        $this->post(self::IMPORT, ['content' => $content, 'take' => [['id' => self::DUE, 'stamp' => str_repeat('0', 64)]]])->assertSessionHasErrors('take');
        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame(0, LetterTemplate::query()->count());
    }

    public function test_feste_mails_sind_nie_dabei(): void
    {
        foreach (StandardCatalog::FIXED_MAILS as $mail) {
            $keys = MailTemplates::keys($mail, MailTemplateCatalog::STANDARD);
            $content = StandardFile::encode(["mail:{$mail}:".MailTemplateCatalog::STANDARD => ['values' => [$keys[0] => 'x', $keys[1] => 'y']]]);
            $this->assertSame('rejected', array_values($this->check($content))[0]['status']);
        }
        $this->assertArrayHasKey('terminplan', DocumentTemplateCatalog::all());
    }

    public function test_veraenderte_und_fremde_datei_wird_ganz_abgelehnt(): void
    {
        $this->customize([self::DUE => '03-15']);
        $content = $this->download([self::DUE], false);
        $this->postJson(self::IMPORT.'/pruefen', ['content' => str_replace('03-15', '03-16', $content)])->assertUnprocessable()->assertJsonValidationErrors('content');
        foreach (['{}', '[]', 'x', '"x"', '{"format":"'.StandardFile::FORMAT.'","schema":1,"items":{"a":{"b":1e999}},"sha256":"x"}', str_repeat('[', 100), json_encode(['format' => StandardFile::FORMAT, 'schema' => 99])] as $foreign) {
            $this->postJson(self::IMPORT.'/pruefen', ['content' => $foreign])->assertUnprocessable()->assertJsonValidationErrors('content');
        }
        $this->expectException(InvalidArgumentException::class);
        StandardFile::decode(str_repeat(' ', StandardFile::MAX_BYTES + 1));
    }

    public function test_hoechstens_drei_niveaufaecher(): void
    {
        $keys = array_values(array_filter(StandardCatalog::keys(), fn (string $key): bool => str_starts_with($key, RegistrySettings::LEVEL_SUBJECT_PREFIX)));
        $items = [];
        foreach ($keys as $key) {
            $items[$key] = ['values' => [$key => true]];
        }
        $content = StandardFile::encode($items);
        $open = array_filter($this->check($content), fn (array $entry): bool => $entry['status'] === 'changed');
        $this->assertNotSame([], $open);
        $this->post(self::IMPORT, ['content' => $content, 'take' => array_values(array_map(fn (array $entry): array => ['id' => $entry['id'], 'stamp' => $entry['stamp']], $open))])->assertSessionHasErrors('take');
    }

    public function test_vorschau_eines_formulars_aus_der_datei(): void
    {
        $content = StandardFile::encode(['form:ze1' => ['background' => null, 'layout' => FormLayout::standard('ze1')], self::DUE => ['standard' => true]]);
        $this->postJson(self::IMPORT.'/vorschau', ['content' => $content, 'item' => 'form:ze1'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson(self::IMPORT.'/vorschau', ['content' => $content, 'item' => self::DUE])->assertNotFound();
        $this->assertSame(0, FormTemplate::query()->count());
    }

    public function test_rechte_und_frischer_zweiter_faktor(): void
    {
        $entry = $this->exportable()[self::DUE];
        $content = $this->download([self::DUE], false);
        $this->get(self::EXPORT)->assertOk();
        $this->get(self::IMPORT)->assertOk();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->assertNotSame(200, $this->postJson(self::EXPORT, ['items' => [['id' => self::DUE, 'stamp' => $entry['stamp']]]])->status());
        $this->customize([self::DUE => '02-01']);
        $this->postJson(self::IMPORT, ['content' => $content, 'take' => [['id' => self::DUE, 'stamp' => $this->check($content)[self::DUE]['stamp']]]]);
        $this->assertSame('02-01', app(Settings::class)->get(self::DUE));
        $this->signIn('secretariat');
        foreach ([$this->get(self::EXPORT), $this->get(self::IMPORT), $this->postJson(self::EXPORT), $this->postJson(self::IMPORT), $this->postJson(self::IMPORT.'/pruefen'), $this->postJson(self::IMPORT.'/vorschau')] as $response) {
            $response->assertForbidden();
        }
    }
}
