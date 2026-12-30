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
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Standardwerte: Übersicht und Zurückstellen (#960). */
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
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/standardwerte')->has('sections', 4)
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
        $base = StandardBase::query()->sole();
        $this->assertNull($base->base_sha256);
        $this->assertNull($base->base_value);
        $this->assertSame(StandardSettings::hash('01-21'), $base->seen_sha256);
        $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('0 Anpassungen')->assertSuccessful();
        // eine weitere Änderung erfindet keine Grundlage
        app(StandardSettings::class)->set(['rounds.info_event' => '01-31']);
        $this->assertNull(StandardBase::query()->sole()->base_sha256);
    }

    public function test_vom_standard_eingeholt_folgt_wieder_den_updates(): void
    {
        $standards = app(StandardSettings::class);
        $standards->set(['rounds.info_event' => '01-25']);
        $this->newStandard('01-25');
        $this->artisan('registry:standardwerte-nachtragen')->expectsOutputToContain('0 Anpassungen')->assertSuccessful();
        $this->assertSame(0, StandardBase::query()->count());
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

    private function newStandard(string $day): void
    {
        $definition = app(Settings::class)->definition('rounds.info_event');
        app(Settings::class)->define('rounds.info_event', ['type' => 'text', 'label' => $definition->label, 'default' => $day, 'max' => 5, 'pattern' => $definition->pattern]);
    }
}
