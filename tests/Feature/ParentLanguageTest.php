<?php

namespace Tests\Feature;

use App\Models\TransitionRound;
use App\Support\PrivacyNotice;
use App\Support\RegistrySettings;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\ParentDates;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Process\WishReason;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/** Sprachen des Elternzugangs (#842, U123, Auflagen 2223–2225) */
class ParentLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.parents.enabled' => true]);
    }

    /** @param list<string> $codes nur diese Sprachen einschalten */
    private function release(array $codes): void
    {
        $values = [];
        foreach (array_keys(ParentLanguages::NAMES) as $code) {
            $values[ParentLanguages::key($code)] = in_array($code, $codes, true);
        }
        app(Settings::class)->set($values, null);
    }

    public function test_ab_werk_sind_alle_sprachen_freigegeben(): void
    {
        $this->assertSame(array_keys(ParentLanguages::NAMES), ParentLanguages::released());
        foreach (array_keys(ParentLanguages::NAMES) as $code) {
            $definition = app(Settings::class)->definition(ParentLanguages::key($code));
            $this->assertTrue($definition->default);
            $this->assertSame(RegistrySettings::GROUP_PARENT_LANGUAGES, $definition->group);
        }
        $this->get('/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('parentLanguages', array_keys(ParentLanguages::NAMES)));
    }

    public function test_ohne_freigegebene_sprache_fehlt_die_auswahl(): void
    {
        $this->release([]);

        $this->assertSame([], ParentLanguages::released());
        $this->get('/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('parentLanguages'));
    }

    public function test_unlesbare_einstellungen_geben_keine_sprache_frei(): void
    {
        $this->app->bind(Settings::class, fn () => throw new RuntimeException('nicht lesbar'));
        $this->app->forgetInstance(Settings::class);

        $this->assertSame([], ParentLanguages::released());
    }

    public function test_ohne_lesbare_tabelle_gilt_die_vorgabe_an_nicht(): void
    {
        $settings = new Settings('settings_fehlt');
        ParentLanguages::define($settings);
        $this->app->instance(Settings::class, $settings);

        // Rücksetzpunkt: PostgreSQL bricht nach der fehlerhaften Abfrage sonst die ganze Transaktion des Tests ab
        DB::beginTransaction();
        $released = ParentLanguages::released();
        DB::rollBack();

        $this->assertSame([], $released);
    }

    public function test_datenschutz_in_kuerze_ohne_anmeldung_und_ohne_personendaten(): void
    {
        app(Settings::class)->set([RegistrySettings::PRIVACY_CONTACT => 'datenschutz@schule.example'], null);
        $this->get('/eltern/datenschutz')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('eltern/datenschutz')
            ->where('contact', 'datenschutz@schule.example')->has('school.name')->missing('school.requests_address')
            ->where('notice', ['version' => PrivacyNotice::VERSION, 'updated' => PrivacyNotice::UPDATED])
            ->where('parentLanguages', array_keys(ParentLanguages::NAMES)));

        config(['registry.parents.enabled' => false]);
        $this->get('/eltern/datenschutz')->assertNotFound();
    }

    public function test_nur_freigegebene_sprachen_und_nur_im_elternzugang(): void
    {
        $this->release(['uk', 'sq']);

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->missing('parentLanguages'));
        $this->get('/hilfe')->assertInertia(fn (AssertableInertia $page) => $page->missing('parentLanguages'));
        // schon vor der Anmeldung
        $this->get('/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('parentLanguages', ['sq', 'uk']));
        $this->get('/eltern/abgemeldet')->assertInertia(fn (AssertableInertia $page) => $page->where('parentLanguages', ['sq', 'uk']));
    }

    public function test_dateien_kennen_dieselben_sprachen(): void
    {
        $files = array_map(fn (string $file): string => basename($file, '.json'), array_filter(glob(resource_path('js/locales/parents/*.json')) ?: [], fn (string $f): bool => ! str_ends_with($f, 'texts.json')));
        $codes = array_keys(ParentLanguages::NAMES);
        sort($files);
        sort($codes);
        $this->assertSame($codes, $files);
    }

    /** Neue Meldungen an Eltern brauchen einen Eintrag in texts.json, sonst erscheinen sie in jeder Sprache deutsch. */
    public function test_meldungen_an_eltern_stehen_in_der_liste_der_texte(): void
    {
        $known = $this->known();
        $sources = [
            ...(glob(app_path('Http/Controllers/Eltern/*.php')) ?: []),
            app_path('Http/Middleware/EnsureParentSession.php'),
            app_path('Transition/Parents/Second/PersonInvitations.php'),
            app_path('Transition/Parents/Details/DetailFields.php'),
            app_path('Transition/Parents/Wishes/ParentWishes.php'),
            app_path('Transition/Parents/Slots/ConversationWaivers.php'),
            app_path('Transition/Parents/Preinfo/ParentPreinformation.php'),
        ];
        // Antwort 401 für Anfragen im Hintergrund, sie erscheint nirgends
        $known[] = 'Bitte neu anmelden.';
        $found = 0;
        $missing = [];
        foreach ($sources as $file) {
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $text = stripslashes(substr($token[1], 1, -1));
                if (preg_match('/^[«A-ZÄÖÜ].* .*[.?!)]$/u', $text) === 1) {
                    $found++;
                    if (! in_array($text, $known, true)) {
                        $missing[] = basename($file).': '.$text;
                    }
                }
            }
        }
        $this->assertGreaterThan(50, $found);
        $this->assertSame([], $missing);
    }

    public function test_bezeichnungen_an_eltern_stehen_in_der_liste_der_texte(): void
    {
        $labels = [...array_values(DetailFields::AREAS), ...array_map(fn (WishReason $reason): string => $reason->label(), WishReason::cases())];
        foreach ([DetailFields::STUDENT, DetailFields::GUARDIAN] as $target) {
            $labels = [...$labels, ...array_values(DetailFields::labels($target))];
        }
        $round = TransitionRound::factory()->open()->create(['info_event_on' => '2027-01-10', 'placement_requests_due_on' => '2027-02-10', 'transfer_talks_from_on' => '2027-03-01', 'transfer_talks_to_on' => '2027-03-12', 'signatures_due_on' => '2027-03-20']);
        $labels = [...$labels, ...array_column(ParentDates::of($round), 'label')];

        // «c/o» ist in jeder Sprache gleich
        $this->assertSame([], array_values(array_diff($labels, $this->known(), ['c/o'])));
    }

    /** @return list<string> Texte vom Server und jene, die auch in den Seiten stehen */
    private function known(): array
    {
        $catalog = json_decode((string) file_get_contents(resource_path('js/locales/parents/en.json')), true);

        return [...array_keys($catalog['server']), ...array_keys($catalog['pages'])];
    }
}
