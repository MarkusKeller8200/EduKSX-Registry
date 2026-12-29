<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Eltern\BookingController;
use App\Http\Controllers\Eltern\DetailsController;
use App\Http\Controllers\Eltern\OverviewController;
use App\Http\Controllers\Eltern\ResponseController;
use App\Http\Controllers\Eltern\WishController;
use App\Http\Controllers\Verwaltung\ParentPreviewController;
use App\Models\ParentAccess;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Preview\ExampleFamily;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Ansicht der Eltern (#913, U141, Auflagen 2300–2302): erfundene Familie, nur lesen. Nur erfundene Daten. */
final class ParentPreviewTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const PROPS = [
        'uebersicht' => OverviewController::PROPS, 'angaben' => DetailsController::PROPS, 'termin' => BookingController::PROPS,
        'rueckmeldung' => ResponseController::PROPS, 'gesuch' => WishController::PROPS, 'datenschutz' => ['school', 'contact', 'schoolUrl'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => true]);
    }

    /** @return array<string, mixed> */
    private function props(string $page): array
    {
        $response = $this->get('/verwaltung/elternansicht/'.$page)->assertOk();
        $this->assertSame('eltern/'.$page, $response->viewData('page')['component']);

        return $response->viewData('page')['props'];
    }

    public function test_zeigt_alle_seiten_mit_denselben_angaben_wie_der_elternzugang(): void
    {
        foreach (['admin', 'secretariat'] as $role) {
            $this->signIn($role);
            foreach (ParentPreviewController::PAGES as $page) {
                $props = $this->props($page);
                $this->assertTrue($props['parentPreview']);
                $this->assertSame([], array_values(array_diff(self::PROPS[$page], array_keys($props))), $page);
            }
        }
    }

    public function test_gleich_aufgebaut_wie_die_echten_seiten(): void
    {
        // gleiche Ausgangslage wie bei der Beispielfamilie: gemeinsame Adresse, AHV-Nummer erfasst
        $address = ['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen'];
        $this->student->update([...$address, 'social_security_number' => '756.0000.0000.02']);
        $this->mother->update(['details' => $address]);
        $this->signInParent();
        $real = [];
        foreach (['uebersicht', 'angaben', 'termin', 'rueckmeldung'] as $page) {
            $real[$page] = $this->get('/eltern/'.$page)->assertOk()->viewData('page')['props'];
        }
        $this->flushSession();
        $this->signIn('secretariat');
        foreach ($real as $page => $props) {
            $example = $this->props($page);
            foreach (self::PROPS[$page] as $key) {
                if (is_array($props[$key]) && is_array($example[$key]) && ! array_is_list($props[$key])) {
                    $this->assertSame(array_keys($props[$key]), array_keys($example[$key]), $page.': '.$key);
                }
            }
        }
        $areas = array_column($this->props('angaben')['areas'], null, 'key');
        foreach ($real['angaben']['areas'] as $area) {
            $this->assertSame(array_keys($area), array_keys($areas[$area['key']]));
            $rows = fn (array $rows): array => array_map(fn (array $row): array => array_diff_key($row, ['value' => 1]), $rows);
            $this->assertSame($rows($area['rows']), $rows($areas[$area['key']]['rows']), $area['key']);
        }
    }

    public function test_termine_an_jedem_wochentag_verschieden_und_geordnet(): void
    {
        foreach (range(0, 6) as $day) {
            $this->travelTo(now()->startOfDay()->addDays($day)->addHours(9));
            $slots = array_map(fn (array $slot): string => $slot['date'].' '.$slot['time'], ExampleFamily::booking()['slots']);
            $sorted = array_values(array_unique($slots));
            sort($sorted);
            $this->assertSame($sorted, $slots);
            $this->assertCount(5, $slots);
            $this->travelBack();
        }
    }

    public function test_enthaelt_nie_angaben_erfasster_kinder_und_personen(): void
    {
        $this->signIn('admin');
        foreach (ParentPreviewController::PAGES as $page) {
            $this->assertInvented($page);
        }
        $this->assertSame(0, ParentAccess::query()->count());
        Mail::assertNothingOutgoing();
    }

    private function assertInvented(string $page): void
    {
        $props = array_intersect_key($this->props($page), array_flip(self::PROPS[$page]));
        // ohne die gemeinsamen Angaben: Die Zähler im Menü der Verwaltung zählen auf jeder Seite
        DB::enableQueryLog();
        DB::flushQueryLog();
        app(ParentPreviewController::class)($page);
        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();
        foreach (['transition_students', 'transition_guardians', 'parent_accesses', 'transition_teachers', 'conversation_slots'] as $table) {
            $this->assertStringNotContainsString('"'.$table.'"', $queries, $page);
        }
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        foreach ([$this->student->family_name, $this->student->id, (string) $this->mother->email, $this->mother->id] as $value) {
            $this->assertStringNotContainsString($value, $json, $page);
        }
        // Adressen nur unter .example, abgesehen von den Angaben der Schule
        preg_match_all('/[\w.]+@[\w.-]+/', (string) json_encode(array_diff_key($props, ['school' => 1, 'contact' => 1, 'office' => 1])), $emails);
        foreach ($emails[0] as $email) {
            $this->assertStringEndsWith('.example', $email);
        }
    }

    public function test_nur_mit_recht_mit_elternzugang_und_mit_schalter(): void
    {
        $this->get('/verwaltung/elternansicht/uebersicht')->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/elternansicht/uebersicht')->assertForbidden();
        }
        $this->signIn('secretariat');
        $this->get('/verwaltung/elternansicht/klasse')->assertNotFound();
        $this->post('/verwaltung/elternansicht/uebersicht')->assertNotFound();   // nur lesen
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => false]);
        $this->get('/verwaltung/elternansicht/gesuch')->assertNotFound();
        $this->assertNull($this->props('uebersicht')['sections']['wishes']);
        config(['registry.parents.enabled' => false]);
        $this->get('/verwaltung/elternansicht/uebersicht')->assertNotFound();
    }

    /** Im Testmodus kann im gleichen Browser eine Elternsitzung laufen (Auflage 2301). */
    public function test_laufende_elternsitzung_bleibt_unveraendert(): void
    {
        $this->signInParent();
        $session = session(ParentSession::KEY);
        $this->assertNotNull($session);
        $user = User::factory()->role('admin')->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->travel(1)->minutes();
        foreach (ParentPreviewController::PAGES as $page) {
            $this->props($page);
        }
        $this->assertSame($session, session(ParentSession::KEY));
    }
}
