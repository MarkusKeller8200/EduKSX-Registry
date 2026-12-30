<?php

namespace Tests\Feature;

use App\Approvals\SchoolApprovals;
use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Documents\TemplateStore;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Models\DocumentTemplateVersion;
use App\Models\StandardBase;
use App\Standards\StandardCatalog;
use App\Standards\Standards;
use App\Standards\StandardSettings;
use App\Support\Organization;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Standardwerte: Übersicht, Zurückstellen (#960) und Vergleich (#961). */
final class StandardsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/standardwerte';

    private const RESET = '/admin/standardwerte/zuruecksetzen';

    /** @return array<string, mixed> */
    private function item(string $id): array
    {
        foreach (app(Standards::class)->overview() as $section) {
            foreach ($section['items'] as $item) {
                if ($item['id'] === $id) {
                    return $item;
                }
            }
        }
        $this->fail("Kein Standardwert «{$id}».");
    }

    public function test_jede_einstellung_ist_eingeordnet(): void
    {
        $keys = StandardCatalog::keys();
        $this->assertSame($keys, array_values(array_unique($keys)));
        $settings = app(Settings::class);
        foreach ($settings->definitions() as $key => $definition) {
            $this->assertNotSame(in_array($key, $keys, true), StandardCatalog::excluded($key), "«{$key}» in StandardCatalog als Standard aufnehmen oder in EXCLUDED begründen.");
        }
        foreach ($keys as $key) {
            // sonst speichert Zurückstellen eine Abweichung, statt die Zeile zu löschen
            $definition = $settings->definition($key);
            $this->assertSame($definition->defaultValue(), $definition->validate($definition->defaultValue()), $key);
            $this->assertLessThanOrEqual(120, strlen($key));
        }
    }

    public function test_jeder_weg_haelt_die_grundlage_fest(): void
    {
        // ohne Standard von EduKSX: Absender und Versandweg
        $allowed = ['Standards/StandardSettings.php', 'Support/MailRoutes.php', 'Http/Controllers/Admin/MailCommunicationController.php'];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (preg_match('/(\$settings|->settings|app\(Settings::class\))->set\(/', $file->getContents()) === 1) {
                $this->assertContains($file->getRelativePathname(), $allowed, 'Über StandardSettings::set() speichern.');
            }
        }
    }

    public function test_rechte_und_zweiter_faktor(): void
    {
        $this->get(self::URL)->assertRedirect('/anmelden');
        $this->signIn('secretariat');
        $this->get(self::URL)->assertForbidden();
        $this->post(self::RESET, ['items' => ['rounds.info_event']])->assertForbidden();
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/standardwerte')->has('sections', 8)
            ->where('sections.0.items', fn ($items) => collect($items)->every(fn (array $item): bool => $item['state'] === 'standard')));
        app(StandardSettings::class)->set(['rounds.info_event' => '01-30']);
        $this->post(self::RESET, ['items' => ['rounds.info_event']])->assertRedirect();
        $this->assertSame('01-30', app(Settings::class)->get('rounds.info_event'));
    }

    public function test_mailvorlage_aendern_und_zurueckstellen(): void
    {
        $this->signIn('admin');
        $default = MailTemplateCatalog::all()['liste-geliefert']['variants'][MailTemplateCatalog::STANDARD];
        [$subject, $body] = MailTemplates::keys('liste-geliefert', MailTemplateCatalog::STANDARD);
        $id = 'mail:liste-geliefert:'.MailTemplateCatalog::STANDARD;
        $this->assertSame(Standards::STANDARD, $this->item($id)['state']);

        $this->put('/admin/mail/vorlagen/liste-geliefert/'.MailTemplateCatalog::STANDARD, ['subject' => $default['subject'], 'body' => $default['body']."\n\nEigener Satz."])->assertSessionHasNoErrors();
        $this->assertSame(Standards::CUSTOMIZED, $this->item($id)['state']);
        $base = StandardBase::query()->sole();
        $this->assertSame($body, $base->item_key);
        $this->assertSame(StandardSettings::hash($default['body']), $base->base_sha256);
        $this->assertSame($default['body'], json_decode((string) $base->base_value));
        $this->assertSame($base->base_sha256, $base->seen_sha256);

        $this->post(self::RESET, ['items' => [$id]])->assertRedirect(self::URL)->assertSessionHas('status', 'Auf den Standard zurückgestellt.');
        $this->assertSame(Standards::STANDARD, $this->item($id)['state']);
        $this->assertSame($default['body'], MailTemplates::texts('liste-geliefert', MailTemplateCatalog::STANDARD)['body']);
        $this->assertSame(0, StandardBase::query()->count());
        $this->assertSame(0, DB::table('settings')->whereIn('key', [$subject, $body])->count());
        $log = DB::table('security_events')->orderByDesc('event_id')->first();
        $this->assertStringContainsString('standard_restored', json_encode($log, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Eigener Satz', DB::table('security_events')->get()->toJson());
        // beim Zurückstellen steht der eigene Text nicht nochmals in der Historie
        $this->assertStringNotContainsString('Eigener Satz', (string) DB::table(DataChanges::table())->orderByDesc('event_id')->value('changes'));

        $this->post(self::RESET, ['items' => [$id]])->assertSessionHas('status', 'Keine Änderung.');
    }

    public function test_mehrere_werte_zusammen_zurueckstellen(): void
    {
        $this->signIn('admin');
        app(StandardSettings::class)->set([
            'rounds.info_event' => '01-30', 'rounds.effective' => '', 'school_model.divisions' => 'A,B', 'reminders.default_days_before' => 9,
            Letterhead::margin('left') => 30, 'school.name' => 'Schule Musterhausen',
        ]);
        app(TemplateStore::class)->save('terminplan', 'Eigener Terminplan', null, null);
        $this->assertSame(6, StandardBase::query()->count());
        $this->assertSame(['21.01.', '30.01.'], [$this->item('rounds.info_event')['standard'], $this->item('rounds.info_event')['own']]);
        $this->assertSame('kein Vorschlag', $this->item('rounds.effective')['own']);
        $this->assertSame('9 Tage', $this->item('reminders.default_days_before')['own']);

        $this->post(self::RESET, ['items' => ['rounds.info_event', 'rounds.effective', 'document:terminplan', Letterhead::margin('left'), 'rounds.board_meeting']])->assertSessionHasNoErrors();
        $settings = app(Settings::class);
        $this->assertSame('01-21', $settings->get('rounds.info_event'));
        $this->assertSame('08-23', $settings->get('rounds.effective'));
        $this->assertSame(25, $settings->int(Letterhead::margin('left')));
        $this->assertFalse(DocumentTemplates::customized('terminplan'));
        // der eigene Text bleibt als frühere Fassung, nicht in der Historie
        $this->assertSame(['Eigener Terminplan'], app(TemplateStore::class)->versions('terminplan')->skip(1)->take(1)->pluck('body')->all());
        $this->assertStringNotContainsString('Eigener Terminplan', DB::table(DataChanges::table())->pluck('changes')->implode(' '));
        // nicht gewählt: bleibt angepasst
        $this->assertSame('A,B', $settings->get('school_model.divisions'));
        $this->assertSame('Schule Musterhausen', $settings->get('school.name'));
        $this->assertEqualsCanonicalizing(['school_model.divisions', 'reminders.default_days_before'], StandardBase::query()->pluck('item_key')->all());
    }

    public function test_nur_werte_aus_dem_katalog(): void
    {
        $this->signIn('admin');
        app(StandardSettings::class)->set(['school.name' => 'Schule Musterhausen']);
        $this->assertSame(0, StandardBase::query()->count());
        $this->post(self::RESET, ['items' => ['school.name']])->assertSessionHasErrors('items.0');
        $this->post(self::RESET, ['items' => []])->assertSessionHasErrors('items');
        $this->assertSame('Schule Musterhausen', app(Settings::class)->get('school.name'));
        $this->assertArrayNotHasKey('mail:rollenmodell:umgeschaltet', StandardCatalog::items());
    }

    public function test_grundlage_bleibt_bei_weiterer_anpassung(): void
    {
        $standards = app(StandardSettings::class);
        $standards->set(['rounds.info_event' => '01-30']);
        // inzwischen liefert EduKSX einen neuen Standard
        $this->newStandard('01-25');
        $standards->set(['rounds.info_event' => '01-31']);
        $base = StandardBase::query()->sole();
        $this->assertSame('"01-21"', $base->base_value);
        $this->assertSame(StandardSettings::hash('01-21'), $base->seen_sha256);
        // auf den neuen Standard gesetzt: keine Anpassung mehr; danach neu angepasst: neue Grundlage
        $standards->set(['rounds.info_event' => '01-25']);
        $this->assertSame(0, StandardBase::query()->count());
        $standards->set(['rounds.info_event' => '01-30']);
        $this->assertSame('"01-25"', StandardBase::query()->sole()->base_value);
    }

    public function test_bestehende_anpassungen_vormerken(): void
    {
        app(Settings::class)->set(['rounds.info_event' => '01-30', 'school.name' => 'Schule Musterhausen']);   // wie vor #960
        $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('1 Anpassungen')->assertSuccessful();
        $base = StandardBase::query()->where('item_key', 'rounds.info_event')->sole();
        $this->assertNull($base->base_sha256);
        $this->assertNull($base->base_value);
        $this->assertSame(StandardSettings::hash('01-21'), $base->seen_sha256);
        $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('0 Anpassungen')->assertSuccessful();
        // eine weitere Änderung erfindet keine Grundlage
        app(StandardSettings::class)->set(['rounds.info_event' => '01-31']);
        $this->assertNull(StandardBase::query()->where('item_key', 'rounds.info_event')->sole()->base_sha256);
    }

    public function test_vom_standard_eingeholt_folgt_wieder_den_updates(): void
    {
        $standards = app(StandardSettings::class);
        $standards->set(['rounds.info_event' => '01-25']);
        $this->newStandard('01-25');
        $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('0 Anpassungen')->assertSuccessful();
        $this->assertSame(0, StandardBase::query()->where('item_key', 'rounds.info_event')->count());
        $this->newStandard('01-26');
        $this->assertSame('01-26', app(Settings::class)->get('rounds.info_event'));
    }

    public function test_teilweise_zurueckgestellt_steht_im_protokoll(): void
    {
        app(StandardSettings::class)->set(['rounds.info_event' => '01-30']);
        foreach (['terminplan', 'vereinbarung-primar'] as $key) {
            app(TemplateStore::class)->save($key, 'Eigener Text', null, null);
        }
        $default = DocumentTemplateCatalog::all()['terminplan']['body'];
        DocumentTemplateVersion::creating(fn (DocumentTemplateVersion $version) => $version->body === $default ? throw new RuntimeException('Fehler') : null);
        try {
            app(Standards::class)->reset(['rounds.info_event', 'document:vereinbarung-primar', 'document:terminplan'], null);
            $this->fail('Ausnahme erwartet.');
        } catch (RuntimeException) {
            $this->assertTrue(DocumentTemplates::customized('terminplan'));
            $log = DB::table('security_events')->where('action', 'settings.updated')->get()->toJson();
            $this->assertStringContainsString('rounds.info_event', $log);
            $this->assertStringContainsString('vereinbarung_primar', $log);
            $this->assertStringNotContainsString('terminplan', $log);
        } finally {
            DocumentTemplateVersion::flushEventListeners();
            DocumentTemplateVersion::clearBootedModels();
        }
    }

    public function test_fehler_laesst_wert_und_grundlage_unveraendert(): void
    {
        StandardBase::creating(fn () => throw new RuntimeException('Fehler'));
        try {
            app(StandardSettings::class)->set(['rounds.info_event' => '01-30']);
            $this->fail('Ausnahme erwartet.');
        } catch (RuntimeException) {
            $this->assertSame('01-21', app(Settings::class)->get('rounds.info_event'));
            $this->assertSame(0, StandardBase::query()->count());
        } finally {
            StandardBase::flushEventListeners();
            StandardBase::clearBootedModels();
        }
    }

    public function test_brief_mit_bestaetigung_ist_gekennzeichnet(): void
    {
        $this->assertTrue($this->item('document:'.DocumentTemplateCatalog::BOARD_DECISION)['approval']);
        $this->assertFalse($this->item('document:terminplan')['approval']);
        $this->assertTrue(SchoolApprovals::needsApproval(DocumentTemplateCatalog::CLASS_ASSIGNMENT));
    }

    /** Neuer Standard einer Mail- oder Dokumentvorlage, wie nach einem Update */
    private function newText(string $key, string $text): void
    {
        $definition = app(Settings::class)->definition($key);
        app(Settings::class)->define($key, ['type' => 'text', 'label' => $definition->label, 'default' => $text, 'max' => $definition->max]);
    }

    /** @return array{0: string, 1: string, 2: list<string>} ID, Schlüssel des Texts und Absätze des Standards */
    private function customizedMail(): array
    {
        $body = MailTemplates::keys('liste-geliefert', MailTemplateCatalog::STANDARD)[1];
        $default = (string) app(Settings::class)->definition($body)->defaultValue();
        $paragraphs = explode("\n\n", $default);
        $this->assertGreaterThan(2, count($paragraphs));
        app(StandardSettings::class)->set([$body => $default."\n\nEigener Satz."]);
        $this->newText($body, implode("\n\n", ['Neuer Gruss', ...array_slice($paragraphs, 1)]));

        return ['mail:liste-geliefert:'.MailTemplateCatalog::STANDARD, $body, $paragraphs];
    }

    public function test_neuer_standard_absatzweise_uebernehmen(): void
    {
        $this->signIn('admin');
        [$id, $body, $paragraphs] = $this->customizedMail();
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->assertTrue($this->item($id)['news']);
        $this->assertStringContainsString('Eigener Satz', app(Settings::class)->string($body));
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('standard_news', 1));

        $url = '/admin/standardwerte/vergleich/'.$id;
        $stamp = '';
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$stamp): void {
            $page->component('admin/standardwert')->where('comparison.news', true)->where('comparison.fields.0.label', 'Betreff')->where('comparison.fields.1.label', 'Text')
                ->where('comparison.fields.1.base_known', true)->where('comparison.fields.1.chunks.0.kind', 'standard')->where('comparison.fields.1.chunks.0.standard', ['Neuer Gruss']);
            $stamp = $page->toArray()['props']['comparison']['stamp'];
        });
        $this->post($url, ['stamp' => str_repeat('0', 64), 'take' => [['key' => $body, 'places' => [0]]]])->assertSessionHasErrors('stamp');
        $this->post($url, ['stamp' => $stamp, 'take' => [['key' => 'school.name', 'places' => [0]]]])->assertSessionHasErrors('take.0.key');
        $this->post($url, ['stamp' => $stamp, 'take' => [['key' => $body, 'places' => [0]]]])->assertRedirect(self::URL.'?reiter=mails')->assertSessionHas('status', 'Standard übernommen.');

        $this->assertSame(implode("\n\n", ['Neuer Gruss', ...array_slice($paragraphs, 1), 'Eigener Satz.']), app(Settings::class)->string($body));
        $this->assertSame([Standards::CUSTOMIZED, false], [$this->item($id)['state'], $this->item($id)['news']]);
        $this->assertSame(0, app(Standards::class)->countNews());
        $log = DB::table('security_events')->get()->toJson();
        $this->assertStringContainsString('standard_merged', $log);
        $this->assertStringNotContainsString('Neuer Gruss', $log);
        $this->assertStringNotContainsString('Eigener Satz', (string) DB::table(DataChanges::table())->orderByDesc('event_id')->value('changes'));
    }

    public function test_alles_uebernehmen_folgt_wieder_dem_standard(): void
    {
        [$id, $body] = $this->customizedMail();
        $standards = app(Standards::class);
        $comparison = $standards->compare(StandardCatalog::items()[$id]);
        $this->assertSame([$body], $standards->take(StandardCatalog::items()[$id], [$body => array_keys(array_filter($comparison['fields'][1]['chunks'], fn (array $chunk): bool => $chunk['kind'] !== 'same'))], $comparison['stamp'], null));
        $this->assertSame(Standards::STANDARD, $this->item($id)['state']);
        $this->assertSame(0, StandardBase::query()->count());
    }

    public function test_eigene_fassung_behalten_bis_zur_naechsten_aenderung(): void
    {
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        app(StandardSettings::class)->set(['rounds.info_event' => '01-30']);
        $keep = '/admin/standardwerte/behalten';
        $items = fn (string $stamp): array => ['items' => [['id' => 'rounds.info_event', 'stamp' => $stamp]]];
        $this->post($keep, $items(str_repeat('0', 64)))->assertSessionHas('status', 'Keine Änderung.');
        $this->newStandard('01-25');
        $this->assertTrue($this->item('rounds.info_event')['news']);
        $chunk = app(Standards::class)->compare(StandardCatalog::items()['rounds.info_event'])['fields'][0]['chunks'][0];
        $this->assertSame(['both', ['21.01.'], ['25.01.'], ['30.01.']], [$chunk['kind'], $chunk['base'], $chunk['standard'], $chunk['own']]);

        $this->post($keep, $items(str_repeat('0', 64)))->assertSessionHasErrors('stamp');
        $this->assertTrue($this->item('rounds.info_event')['news']);
        $this->post($keep, $items($this->item('rounds.info_event')['stamp']))->assertRedirect(self::URL.'?reiter=dates');
        $this->assertSame('01-30', app(Settings::class)->get('rounds.info_event'));
        $this->assertFalse($this->item('rounds.info_event')['news']);
        $this->assertSame('"01-25"', StandardBase::query()->sole()->base_value);
        $this->newStandard('01-26');
        $this->assertTrue($this->item('rounds.info_event')['news']);
    }

    public function test_grundlage_unbekannt(): void
    {
        app(Settings::class)->set(['rounds.info_event' => '01-30']);
        app(StandardSettings::class)->adopt();
        $this->assertFalse($this->item('rounds.info_event')['news']);
        $this->newStandard('01-25');
        $this->assertTrue($this->item('rounds.info_event')['news']);
        $field = app(Standards::class)->compare(StandardCatalog::items()['rounds.info_event'])['fields'][0];
        $this->assertFalse($field['base_known']);
        $this->assertSame(['unknown'], array_column($field['chunks'], 'kind'));
    }

    public function test_brief_mit_rechtsmitteln_behaelt_den_bisherigen_standard(): void
    {
        $key = DocumentTemplates::key(DocumentTemplateCatalog::BOARD_DECISION);
        $other = DocumentTemplates::key('terminplan');
        $before = DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION);
        $adopt = fn () => $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('0 Anpassungen')->assertSuccessful();
        $adopt();
        $this->assertSame(count(StandardCatalog::HELD), StandardBase::query()->count());
        $this->newText($key, 'Neuer Entscheid');
        $this->newText($other, 'Neuer Terminplan');
        $adopt();
        $adopt();
        $this->assertSame($before, DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION));
        $this->assertSame('Neuer Terminplan', DocumentTemplates::text('terminplan'));
        $item = $this->item('document:'.DocumentTemplateCatalog::BOARD_DECISION);
        $this->assertSame([true, true], [$item['news'], $item['held']]);
        $this->assertStringContainsString('standard_held', DB::table('security_events')->get()->toJson());
        $this->assertStringNotContainsString('Rechtsmittelbelehrung', DB::table(DataChanges::table())->pluck('changes')->implode(' '));

        app(Standards::class)->reset(['document:'.DocumentTemplateCatalog::BOARD_DECISION], null);
        $this->assertSame('Neuer Entscheid', DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION));
        $this->assertSame(json_encode('Neuer Entscheid'), StandardBase::query()->where('item_key', $key)->value('base_value'));
        // auch danach gilt der nächste Standard erst nach der Übernahme
        $this->newText($key, 'Noch neuer');
        $adopt();
        $this->assertSame('Neuer Entscheid', DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION));
    }

    public function test_eigener_brieftext_vom_standard_eingeholt(): void
    {
        $key = DocumentTemplates::key(DocumentTemplateCatalog::CLASS_ASSIGNMENT);
        app(StandardSettings::class)->adopt();
        app(TemplateStore::class)->save(DocumentTemplateCatalog::CLASS_ASSIGNMENT, 'Gleicher Text', null, null);
        $this->newText($key, 'Gleicher Text');
        app(StandardSettings::class)->adopt();
        $this->assertSame('Gleicher Text', DocumentTemplates::text(DocumentTemplateCatalog::CLASS_ASSIGNMENT));
        $this->assertSame(Standards::STANDARD, $this->item('document:'.DocumentTemplateCatalog::CLASS_ASSIGNMENT)['state']);
    }

    public function test_jedes_dokument_ist_als_gehalten_oder_folgend_eingeordnet(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(DocumentTemplateCatalog::all()), [...StandardCatalog::HELD, ...StandardCatalog::FOLLOWING]);
        foreach (StandardCatalog::FOLLOWING as $key) {
            $this->assertFalse(SchoolApprovals::needsApproval($key), $key);
            $this->assertDoesNotMatchRegularExpression('/Rekurs|Rechtsmittel|Einsprache|Datenschutz|IDG/u', DocumentTemplateCatalog::all()[$key]['body'], $key);
        }
    }

    public function test_gehalten_auch_wenn_das_nachtragen_scheitert(): void
    {
        $agreement = DocumentTemplateCatalog::AGREEMENT;
        $before = DocumentTemplates::text($agreement);
        app(StandardSettings::class)->adopt();
        $this->newText(DocumentTemplates::key($agreement), 'Neue Vereinbarung');
        $this->assertSame($before, DocumentTemplates::text($agreement));
    }

    public function test_uebernahme_gilt_fuer_alle_schulen_der_installation(): void
    {
        config(['registry.tenants' => ['a.example' => Organization::instanceId(), 'b.example' => '01937a00-0000-7000-8000-0000000000bb']]);
        $key = DocumentTemplates::key(DocumentTemplateCatalog::BOARD_DECISION);
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->newText($key, 'Neuer Entscheid');
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        app(Standards::class)->reset(['document:'.DocumentTemplateCatalog::BOARD_DECISION], null);
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->assertSame('Neuer Entscheid', DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION));
    }

    public function test_inzwischen_geaendert_speichert_nichts(): void
    {
        [$id, $body] = $this->customizedMail();
        $item = StandardCatalog::items()[$id];
        $standards = app(Standards::class);
        $stamp = $standards->compare($item)['stamp'];
        foreach ([99, 1] as $place) {   // gibt es nicht bzw. ist gleich
            try {
                $standards->take($item, [$body => [$place]], $stamp, null);
                $this->fail('Ausnahme erwartet.');
            } catch (ValidationException) {
                $this->assertTrue($this->item($id)['news']);
            }
        }
        // jemand speichert zwischen Vergleich und Sperre, hier beim Beginn der Transaktion
        $done = false;
        Event::listen(TransactionBeginning::class, function () use (&$done, $body): void {
            if (! $done) {
                $done = true;
                DB::table('settings')->where('key', $body)->update(['value' => json_encode('Andere Person')]);
            }
        });
        try {
            $standards->take($item, [$body => [0]], $stamp, null);
            $this->fail('Ausnahme erwartet.');
        } catch (ValidationException) {
            app(Settings::class)->flush();
            $this->assertStringNotContainsString('Neuer Gruss', app(Settings::class)->string($body));
        }
    }

    public function test_brief_uebernehmen_verlangt_neue_bestaetigung_und_gueltigen_text(): void
    {
        $document = DocumentTemplateCatalog::CLASS_ASSIGNMENT;
        $item = StandardCatalog::items()['document:'.$document];
        $key = $item['keys'][0];
        app(TemplateStore::class)->save($document, "Erster\n\nEigener", null, null);
        $hash = array_column(SchoolApprovals::overview(), 'text_hash', 'subject')[SchoolApprovals::CLASS_LETTER];
        SchoolApprovals::record(SchoolApprovals::CLASS_LETTER, SchoolApprovals::SCHOOL_HEAD, now(), 'Beschluss 1', null, $hash, null);
        $this->assertTrue(SchoolApprovals::templateApproved($document));
        $standards = app(Standards::class);
        $places = fn (): array => array_keys(array_filter($standards->compare($item)['fields'][0]['chunks'], fn (array $chunk): bool => $chunk['kind'] !== 'same'));

        $this->newText($key, "Erster {unbekannt}\n\nZweiter");
        try {
            $standards->take($item, [$key => $places()], $standards->compare($item)['stamp'], null);
            $this->fail('Ausnahme erwartet.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('take', $e->errors());
        }
        $this->newText($key, "Erster\n\nZweiter");
        $this->assertTrue(SchoolApprovals::templateApproved($document));
        $standards->take($item, [$key => $places()], $standards->compare($item)['stamp'], null);
        $this->assertSame("Erster\n\nZweiter", DocumentTemplates::text($document));
        $this->assertFalse(SchoolApprovals::templateApproved($document));
    }

    public function test_uebernehmen_nur_mit_recht_und_zweitem_faktor(): void
    {
        app(StandardSettings::class)->set(['rounds.info_event' => '01-30']);
        $url = '/admin/standardwerte/vergleich/rounds.info_event';
        $this->signIn('secretariat');
        $this->get($url)->assertForbidden();
        $this->post($url)->assertForbidden();
        $this->post('/admin/standardwerte/behalten', ['items' => ['rounds.info_event']])->assertForbidden();
        $this->signIn('admin');
        $this->get('/admin/standardwerte/vergleich/school.name')->assertNotFound();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $stamp = app(Standards::class)->compare(StandardCatalog::items()['rounds.info_event'])['stamp'];
        $this->post($url, ['stamp' => $stamp, 'take' => [['key' => 'rounds.info_event', 'places' => [0]]]])->assertRedirect();
        $this->assertSame('01-30', app(Settings::class)->get('rounds.info_event'));
    }

    private function newStandard(string $day): void
    {
        $definition = app(Settings::class)->definition('rounds.info_event');
        app(Settings::class)->define('rounds.info_event', ['type' => 'text', 'label' => $definition->label, 'default' => $day, 'max' => 5, 'pattern' => $definition->pattern]);
    }
}
