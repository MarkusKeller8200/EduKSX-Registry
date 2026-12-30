<?php

namespace Tests\Feature;

use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Mail\MailSettingsChangedMail;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Models\StandardPackage;
use App\Models\StandardPackageItem;
use App\Standards\PackageFile;
use App\Standards\SigningKey;
use App\Standards\StandardFile;
use App\Standards\StandardPackages;
use App\Standards\Standards;
use App\Standards\StandardSettings;
use App\Standards\StandardVersion;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Form\Templates\StandardForms;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Signierte Eildatei von EduKSX (#969, Auflagen 2362–2365). */
final class StandardPackageTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    private const URL = '/admin/standardwerte/eildatei';

    private const MAIL = 'mail:eltern-zugang:'.MailTemplateCatalog::STANDARD;

    private const DUE = 'rounds.submission_due';

    private const EVENT = 'rounds.info_event';

    private string $folder;

    /** @var non-empty-string */
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->folder = sys_get_temp_dir().'/eildatei-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->keys(['test-1' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $this->signIn('admin');
        app(StandardSettings::class)->adopt();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    /** @param array<string, string> $keys */
    private function keys(array $keys): void
    {
        file_put_contents($this->folder.'/keys.json', json_encode((object) $keys, JSON_THROW_ON_ERROR));
        config(['registry.standard_keys_path' => $this->folder.'/keys.json']);
    }

    /** @param array<string, array<string, mixed>> $items */
    private function file(array $items, int $ahead = 1): string
    {
        return PackageFile::encode($items, StandardVersion::current() + $ahead, 'test-1', $this->secret);
    }

    /** @return array<string, array<string, mixed>> */
    private static function item(string $key, mixed $value): array
    {
        return [$key => ['values' => [$key => $value]]];
    }

    /** @return array<string, array<string, mixed>> */
    private static function mail(string $body): array
    {
        [$subject, $text] = MailTemplates::keys('eltern-zugang', MailTemplateCatalog::STANDARD);

        return [self::MAIL => ['values' => [$subject => 'Neuer Betreff', $text => $body]]];
    }

    /** @return array<string, array<string, mixed>> */
    private static function letter(string $text): array
    {
        $document = DocumentTemplateCatalog::CLASS_ASSIGNMENT;

        return ['document:'.$document => ['values' => [DocumentTemplates::key($document) => $text]]];
    }

    /** @return array<string, mixed> */
    private static function form(): array
    {
        $layouts = FormsV8::layouts(DocumentCodes::FIRST_DECISION);

        return [
            'edition' => 2, 'background' => base64_encode(FormBackground::normalize((string) file_get_contents(base_path($layouts[0]['template'])))),
            'layout' => json_encode(FormLayout::standard(DocumentCodes::FIRST_DECISION), JSON_THROW_ON_ERROR),
        ];
    }

    private function store(string $content): void
    {
        $this->post(self::URL, ['content' => $content])->assertSessionHasNoErrors()->assertRedirect('/admin/standardwerte');
        $this->fresh();
    }

    private function refuse(string $content, string $message): void
    {
        $before = StandardPackage::query()->count();
        $this->assertStringContainsString($message, (string) $this->postJson(self::URL.'/pruefen', ['content' => $content])->assertUnprocessable()->json('errors.content.0'));
        $this->post(self::URL, ['content' => $content])->assertSessionHasErrors('content')->assertSessionMissing('_old_input.content');
        $this->assertSame($before, StandardPackage::query()->count());
    }

    private function fresh(): void
    {
        app(Settings::class)->flush();
        app(StandardPackages::class)->flush();
    }

    /** @return array<string, string> */
    private function statuses(string $content): array
    {
        return array_column($this->postJson(self::URL.'/pruefen', ['content' => $content])->assertOk()->json('items'), 'status', 'id');
    }

    public function test_fassung_steigt_mit_jeder_aenderung_am_standard(): void
    {
        $this->assertSame(StandardVersion::checksum(), StandardVersion::computed(), 'Der Standard hat sich geändert: «php artisan registry:standard-fassung» ausführen und resources/standard.json mitliefern.');
    }

    public function test_nicht_angepasstes_folgt_und_angepasstes_bleibt(): void
    {
        app(StandardSettings::class)->set([self::EVENT => '02-02']);
        $file = $this->file(self::item(self::DUE, '03-09') + self::item(self::EVENT, '01-31') + self::mail("{anrede}\n\nNeuer Text\n{link}\n\n{signatur}"));
        $this->assertSame([self::DUE => 'follows', self::EVENT => 'customized', self::MAIL => 'follows'], $this->statuses($file));
        $this->assertSame(0, StandardPackage::query()->count());
        $this->store($file);

        $settings = app(Settings::class);
        $this->assertSame('03-09', $settings->get(self::DUE));
        $this->assertSame(SettingSource::Default, $settings->source(self::DUE));
        $this->assertSame('02-02', $settings->get(self::EVENT));
        $this->assertSame('Neuer Betreff', MailTemplates::texts('eltern-zugang', MailTemplateCatalog::STANDARD)['subject']);
        // der Vergleich meldet den neuen Standard, Zurückstellen führt dorthin
        $this->assertSame(1, app(Standards::class)->countNews());
        app(Standards::class)->reset([self::EVENT], null);
        $this->fresh();
        $this->assertSame('01-31', $settings->get(self::EVENT));

        $this->get('/admin/standardwerte')->assertInertia(fn (AssertableInertia $page) => $page->where('urgent', StandardVersion::label(StandardVersion::current() + 1)));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('current.count', 3)->where('ready', true));
        $log = (string) DB::table('security_events')->where('action', 'standards.package_imported')->get()->toJson();
        $this->assertStringContainsString(self::MAIL, $log);
        $this->assertStringNotContainsString('Neuer', $log);
    }

    public function test_schreiben_mit_rechtsmitteln_gilt_erst_nach_der_uebernahme(): void
    {
        $document = DocumentTemplateCatalog::CLASS_ASSIGNMENT;
        $before = DocumentTemplates::text($document);
        $file = $this->file(self::letter($before."\n\nNeuer Absatz."));
        $this->assertSame(['document:'.$document => 'held'], $this->statuses($file));
        $this->store($file);
        $this->assertSame($before, DocumentTemplates::text($document));
        app(Standards::class)->reset(['document:'.$document], null);
        $this->fresh();
        $this->assertStringContainsString('Neuer Absatz.', DocumentTemplates::text($document));
    }

    public function test_geaenderte_vorlagen_melden_sich_bei_der_schulleitung(): void
    {
        app(Settings::class)->set([RegistrySettings::SCHOOL_HEAD_EMAIL => 'schulleitung@schule.example']);
        $this->switchOn();
        $this->login($this->account('ict.system_admin'));
        $this->store($this->file(self::item(self::DUE, '03-09')));
        Mail::assertNotQueued(MailSettingsChangedMail::class);
        $this->store($this->file(self::item(self::DUE, '03-09') + self::mail("{link}\n{signatur}"), 2));
        Mail::assertQueued(MailSettingsChangedMail::class, 1);
    }

    public function test_formular_gilt_erst_als_entwurf_mit_freigabe(): void
    {
        $form = self::form();
        $file = $this->file(['form:ze1' => $form]);
        $this->assertSame(['form:ze1' => 'form'], $this->statuses($file));
        $this->store($file);
        $this->assertNull(FormTemplates::current(DocumentCodes::FIRST_DECISION));
        $this->assertSame(2, StandardForms::news(DocumentCodes::FIRST_DECISION));
        $this->assertSame(2, app(FormTemplates::class)->take(DocumentCodes::FIRST_DECISION, 2)->edition);

        $this->refuse($this->file(['form:ze1' => ['edition' => 1] + $form], 2), 'passt nicht zu dieser Version');
        $this->refuse($this->file(['form:ze1' => ['background' => base64_encode('%PDF kaputt')] + $form], 2), 'passt nicht zu dieser Version');
    }

    public function test_veraenderte_oder_fremde_datei_wird_abgelehnt(): void
    {
        $file = $this->file(self::item(self::DUE, '03-09'));
        $data = json_decode($file, true, flags: JSON_THROW_ON_ERROR);
        $edit = fn (array $changes): string => json_encode(array_replace_recursive($data, $changes), JSON_THROW_ON_ERROR);

        $this->refuse(str_replace('03-09', '03-08', $file), PackageFile::NOT_SIGNED);
        $this->refuse($edit(['manifest' => str_replace((string) (StandardVersion::current() + 1), (string) (StandardVersion::current() + 2), $data['manifest'])]), PackageFile::NOT_SIGNED);
        $this->refuse($edit(['items' => ['rounds.info_event' => '{}']]), PackageFile::NOT_SIGNED);
        $this->refuse($edit(['key' => 'fremd']), PackageFile::NOT_SIGNED);
        $this->refuse($edit(['signature' => base64_encode(random_bytes(64))]), PackageFile::NOT_SIGNED);
        $this->refuse($edit(['signature' => 'x']), PackageFile::NOT_SIGNED);
        $other = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
        $this->refuse(PackageFile::encode(self::item(self::DUE, '03-09'), StandardVersion::current() + 1, 'test-1', $other), PackageFile::NOT_SIGNED);
        $this->refuse('kein JSON', 'keine Eildatei');
        $this->refuse(StandardFile::encode(['x' => ['standard' => true]]), 'Datei einlesen');
    }

    /** @return array<string, array{0: array<string, array<string, mixed>>}> */
    public static function invalid(): array
    {
        return [
            'unbekannter Eintrag' => [['gibt-es-nicht' => ['values' => ['x' => 1]]]],
            'Angabe der Schule' => [self::item('school.name', 'Musterschule')],
            'Schalter des Elternzugangs' => [self::item('parents.access', true)],
            'fremder Schlüssel im Eintrag' => [[self::DUE => ['values' => ['school.name' => 'Musterschule']]]],
            'kein Kalendertag' => [self::item(self::DUE, '02-31')],
            'Link in der Mail' => [self::mail("{link}\nhttps://boese.example\n{signatur}")],
            'eigener Brief' => [['letter:0123456789abcdef' => ['label' => 'x']]],
        ];
    }

    /** @param array<string, array<string, mixed>> $items */
    #[DataProvider('invalid')]
    public function test_ein_ungueltiger_eintrag_lehnt_die_ganze_datei_ab(array $items): void
    {
        $shipped = app(Settings::class)->get(self::EVENT);
        $this->refuse($this->file(self::item(self::EVENT, '01-31') + $items), 'passt nicht zu dieser Version');
        $this->assertSame($shipped, app(Settings::class)->get(self::EVENT));
    }

    public function test_aeltere_fassung_wird_abgelehnt(): void
    {
        $this->refuse($this->file(self::item(self::DUE, '03-09'), 0), 'neueren Standard');
        $this->store($this->file(self::item(self::DUE, '03-09'), 2));
        $this->refuse($this->file(self::item(self::DUE, '03-10'), 2), 'neuere Eildatei');
        $this->refuse($this->file(self::item(self::DUE, '03-10'), 1), 'neuere Eildatei');

        // eine neuere ersetzt die bisherige ganz und sagt es vorher
        $next = $this->file(self::item(self::EVENT, '01-31'), 3);
        $this->assertSame([self::EVENT => 'follows', self::DUE => 'removed'], $this->statuses($next));
        $this->store($next);
        $this->assertSame(1, StandardPackage::query()->count());
        $this->assertSame(1, StandardPackageItem::query()->count());
        $this->assertNotSame('03-09', app(Settings::class)->get(self::DUE));
    }

    public function test_update_loest_die_datei_ab_und_gesperrter_schluessel_macht_sie_unwirksam(): void
    {
        $shipped = app(Settings::class)->get(self::DUE);
        $this->store($this->file(self::item(self::DUE, '03-09')));
        $keys = (string) file_get_contents($this->folder.'/keys.json');
        $this->keys([]);
        $this->fresh();
        $this->assertSame($shipped, app(Settings::class)->get(self::DUE));
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('ready', false)->where('current', null));
        file_put_contents($this->folder.'/keys.json', $keys);

        // in der Datenbank verändert
        StandardPackageItem::query()->update(['content' => json_encode(['values' => [self::DUE => '03-11']])]);
        $this->fresh();
        $this->assertSame($shipped, app(Settings::class)->get(self::DUE));

        // Fassung des Images erreicht
        StandardPackage::query()->update(['version' => StandardVersion::current()]);
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->assertSame(0, StandardPackage::query()->count());
        $this->assertSame(0, StandardPackageItem::query()->count());
    }

    public function test_gesperrte_datei_blockiert_spaetere_nicht(): void
    {
        $this->store($this->file(self::item(self::DUE, '03-09'), 2099010101 - StandardVersion::current()));
        $pair = sodium_crypto_sign_keypair();
        $this->keys(['neu' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $this->fresh();
        $this->store(PackageFile::encode(self::item(self::DUE, '03-10'), StandardVersion::current() + 1, 'neu', sodium_crypto_sign_secretkey($pair)));
        $this->assertSame('03-10', app(Settings::class)->get(self::DUE));
        $this->assertSame(1, StandardPackage::query()->count());
        $this->keys([]);
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->assertSame(0, StandardPackage::query()->count());
    }

    public function test_eigener_wert_ueberlebt_eine_eildatei_mit_gleichem_wert(): void
    {
        app(StandardSettings::class)->set([self::DUE => '03-09']);
        $this->store($this->file(self::item(self::DUE, '03-09')));
        $this->artisan('registry:standardwerte-nachtragen')->assertSuccessful();
        $this->store($this->file(self::item(self::EVENT, '01-31'), 2));
        $this->assertSame('03-09', app(Settings::class)->get(self::DUE));
        $this->assertTrue(app(StandardSettings::class)->customized(self::DUE));
    }

    public function test_vorschau_nennt_wegfallende_schreiben_und_formulare_richtig(): void
    {
        $document = DocumentTemplateCatalog::CLASS_ASSIGNMENT;
        $id = 'document:'.$document;
        $text = DocumentTemplates::text($document)."\n\nNeuer Absatz.";
        $this->store($this->file(self::letter($text) + ['form:ze1' => self::form()]));
        app(Standards::class)->reset([$id], null);
        $this->fresh();
        $next = $this->file(self::item(self::DUE, '03-09'), 2);
        $this->assertSame([self::DUE => 'follows', $id => 'held', 'form:ze1' => 'removed'], $this->statuses($next));
        $this->store($next);
        $this->assertSame($text, DocumentTemplates::text($document));
        $this->assertSame(1, app(Standards::class)->countNews());
    }

    public function test_nur_mit_recht(): void
    {
        $this->signIn('secretariat');
        $this->get(self::URL)->assertForbidden();
        $this->post(self::URL, ['content' => $this->file(self::item(self::DUE, '03-09'))])->assertForbidden();
        $this->postJson(self::URL.'/pruefen', ['content' => 'x'])->assertForbidden();
    }

    public function test_schluessel_erzeugen_und_signieren(): void
    {
        $password = 'langes-Passwort-fuer-den-Test';
        $key = $this->folder.'/schluessel.json';
        $this->artisan('registry:standard-schluessel', ['bezeichnung' => '2027-1', 'datei' => $key])
            ->expectsQuestion('Passwort für die Schlüsseldatei (mindestens '.SigningKey::MIN_PASSWORD.' Zeichen)', $password)
            ->expectsQuestion('Passwort wiederholen', $password)->assertSuccessful();
        $this->assertSame('0600', substr(sprintf('%o', fileperms($key)), -4));
        $this->artisan('registry:standard-schluessel', ['bezeichnung' => '2027-1', 'datei' => $key])->assertFailed();
        $data = json_decode((string) file_get_contents($key), true, flags: JSON_THROW_ON_ERROR);
        $sign = fn (string $given) => $this->artisan('registry:standard-signieren', ['datei' => $this->folder.'/eil.json', '--schluessel' => $key, '--eintrag' => [self::MAIL]])
            ->expectsConfirmation('Diese Eildatei signieren?', 'yes')->expectsQuestion('Passwort der Schlüsseldatei', $given);
        $sign($password)->expectsOutputToContain('Signatur ist ungültig')->assertFailed();   // öffentlicher Schlüssel fehlt noch
        $this->keys(['2027-1' => $data['public']]);
        $sign('falsches-Passwort')->expectsOutputToContain('Passwort ist falsch')->assertFailed();
        $this->assertFileDoesNotExist($this->folder.'/eil.json');
        $sign($password)->assertSuccessful();
        $package = PackageFile::decode((string) file_get_contents($this->folder.'/eil.json'));
        $this->assertSame(StandardVersion::current(), $package['manifest']['version']);
        $this->assertSame([self::MAIL], array_keys($package['items']));
        $this->refuse((string) file_get_contents($this->folder.'/eil.json'), 'neueren Standard');
        $this->artisan('registry:standard-signieren', ['datei' => $this->folder.'/x.json', '--schluessel' => $key, '--eintrag' => ['school.name']])->assertFailed();
    }

    public function test_signiert_wird_nur_der_mitgelieferte_standard(): void
    {
        $shipped = app(Settings::class)->get(self::DUE);
        $this->store($this->file(self::item(self::DUE, '03-09')));
        app(StandardSettings::class)->set([self::DUE => '03-20']);
        $this->assertSame([self::DUE => ['values' => [self::DUE => $shipped]]], app(StandardPackages::class)->shippedItems([self::DUE]));
        $this->assertSame(StandardVersion::checksum(), StandardVersion::computed());
        $this->expectException(InvalidArgumentException::class);
        app(StandardPackages::class)->shippedItems(['form:ze1']);
    }
}
