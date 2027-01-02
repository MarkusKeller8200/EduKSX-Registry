<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Demo\DemoMode;
use App\Models\CareerEvent;
use App\Models\SecondaryClassAssignment;
use App\Models\User;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Ruhende Bereiche der Januar-Fassung (Inventar Dezember 2026, Abschnitt 6; App\Support\Features): Mit dem Schalter aus
 * (Vorgabe im Betrieb) ist der Bereich für niemanden erreichbar; Daten bleiben. Die übrigen Tests laufen mit
 * eingeschalteten Bereichen (phpunit.xml). Alle Namen sind erfunden.
 */
final class FeatureSwitchTest extends TestCase
{
    use ClassAssignmentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    public function test_vorgabe_im_betrieb_ist_aus_und_die_demo_schaltet_ein(): void
    {
        $config = (string) file_get_contents(config_path('registry.php'));
        foreach (['class_assignment' => 'REGISTRY_CLASS_ASSIGNMENT', 'career' => 'REGISTRY_CAREER', 'escola_transfer' => 'REGISTRY_ESCOLA_TRANSFER', 'escola_lists' => 'REGISTRY_ESCOLA_LISTS', 'delivery_lists' => 'REGISTRY_DELIVERY_LISTS', 'delivery_lists_protected' => 'REGISTRY_DELIVERY_LISTS_PROTECTED', 'deepsign' => 'REGISTRY_SIGNATURE_DEEPSIGN', 'onsite_signature' => 'REGISTRY_SIGNATURE_ONSITE'] as $feature => $variable) {
            $this->assertStringContainsString("'".$feature."' => \$switch(env('".$variable."', false), false)", $config);
            config(['registry.features.'.$feature => false]);
            $this->assertFalse(Features::enabled($feature));
        }
        $this->assertSame(['class_assignment' => false, 'career' => false, 'escola_transfer' => false, 'escola_lists' => false, 'delivery_lists' => false, 'delivery_lists_protected' => false, 'deepsign' => false, 'onsite_signature' => false], Features::all());
        config(['registry.features.escola_lists' => true, 'registry.features.delivery_lists' => true]);
        DemoMode::applyConfig();
        // Escola-Passwörter gehören nie in die Demo (#896)
        $this->assertSame(['class_assignment' => true, 'career' => true, 'escola_transfer' => true, 'escola_lists' => false, 'delivery_lists' => false, 'delivery_lists_protected' => false, 'deepsign' => true, 'onsite_signature' => true], Features::all());
        // unbekannter Bereich gilt als aus
        $this->assertFalse(Features::enabled('gibt_es_nicht'));
    }

    /** #344: Klasseneinteilung aus – Adressen 404, kein Schritt im Ablauf, nichts gelöscht. */
    public function test_klasseneinteilung_aus_ist_fuer_niemanden_erreichbar(): void
    {
        $anna = $this->kids['Anna'];
        $this->signIn('admin');
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$anna]), 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SecondaryClassAssignment::query()->count());
        config(['registry.features.class_assignment' => false]);

        // mit allen Rechten: 404, als gäbe es die Adressen nicht
        $this->get($this->assignmentUrl())->assertNotFound();
        $this->get($this->assignmentUrl('/uebersicht'))->assertNotFound();
        $this->get('/verwaltung/sek-klassen/'.$this->class1a->id.'/liste')->assertNotFound();
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$this->kids['Ben']]), 'house_id' => $this->houseB->id, 'class_id' => null])->assertNotFound();
        $this->post($this->assignmentUrl('/entfernen'), ['versions' => $this->versionsOf([$anna])])->assertNotFound();
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => 0])->assertNotFound();
        $this->get('/verwaltung/einschulung/klasseneinteilung')->assertNotFound();
        $this->get('/verwaltung/einschulung/klassenplaner')->assertNotFound();
        $this->get('/verwaltung/einschulung/einteilung-stand')->assertNotFound();
        // die Übersicht genügte sonst dem Leserecht
        $this->flushSession();
        $this->signIn('reader');
        $this->get($this->assignmentUrl('/uebersicht'))->assertNotFound();
        $this->get('/verwaltung/einschulung/einteilung-stand')->assertNotFound();
        $this->flushSession();
        // nichts gelöscht, nichts abgeschlossen
        $this->assertSame(1, SecondaryClassAssignment::query()->count());
        $this->assertNull($this->round->refresh()->placement_completed_at);

        // Schulhäuser, Klassen und Regel bleiben (Zweitgespräche und Wünsche brauchen sie); Menü ohne Einteilung
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('features.class_assignment', false));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulhaus-regeln')->assertOk();

        // Ablauf ohne den Schritt (er bliebe sonst für immer «läuft»)
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $labels = array_column((array) $page->toArray()['props']['steps'], 'label');
                $this->assertNotContains('Lernende einteilen', $labels);
                $this->assertCount(11, $labels);
            });
    }

    /** #344/#346, Entscheid Markus 17.12.2026: ohne Klasseneinteilung stehen die CSV-Dateien sofort bereit. */
    public function test_importdateien_ohne_klasseneinteilung_sofort_mit_leeren_klassenspalten(): void
    {
        $this->signIn('admin');
        $url = '/verwaltung/einschulungen/'.$this->round->id;
        $page = '/verwaltung/abschluss?einschulung='.$this->round->id;
        $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', ['available' => false])->where('features.class_assignment', true));
        $this->get($url.'/export/escola-import.csv')->assertStatus(409);

        // eine frühere Einteilung bleibt in der Datenbank, erscheint aber nicht mehr in der Datei
        DB::table('secondary_class_assignments')->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => $this->kids['Anna']->organization_id,
            'transition_round_id' => $this->round->id,
            'transition_student_id' => $this->kids['Anna']->id,
            'secondary_school_house_id' => $this->houseA->id,
            'secondary_class_id' => $this->class1a->id,
            'assigned_at' => now(),
            'lock_version' => 0,
        ]);

        // eindeutiger Name: Primarschulen der Testdaten können zufällig «Schulhaus Ahorn …» heissen
        $this->houseA->forceFill(['name' => 'Sekhaus Pruefwert'])->save();

        config(['registry.features.class_assignment' => false]);
        $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', ['available' => true])->where('features.class_assignment', false));
        foreach (['escola', 'cmi'] as $format) {
            $content = (string) $this->get($url.'/export/'.$format.'-import.csv')->assertOk()->streamedContent();
            $this->assertStringContainsString('Erfundenkind', $content);
            $this->assertStringNotContainsString('Sekhaus Pruefwert', $content);
        }
    }

    /** #345: Schullaufbahn aus – Adressen 404, kein Menüpunkt; die Auskunft bleibt erreichbar und vollständig. */
    public function test_schullaufbahn_aus_ist_nicht_erreichbar_die_auskunft_bleibt(): void
    {
        $learner = CareerEvent::factory()->create(['division' => 'B'])->learner;
        config(['registry.features.career' => false]);

        $user = $this->signIn('admin');
        $this->get('/verwaltung/schullaufbahn')->assertNotFound();
        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertNotFound();
        $this->get('/verwaltung/schullaufbahn/uebernahme')->assertNotFound();
        $this->get('/verwaltung/schullaufbahn/loeschvorschlag')->assertNotFound();
        $this->post('/verwaltung/schullaufbahn', [])->assertNotFound();
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertNotFound();
        $this->post('/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse', [])->assertNotFound();
        $this->post('/verwaltung/schullaufbahn/'.$learner->id.'/massnahmen', [])->assertNotFound();
        $this->delete('/verwaltung/schullaufbahn/'.$learner->id)->assertNotFound();
        $this->assertSame(1, CareerEvent::query()->count());

        // kein Menüpunkt: die Oberfläche erhält die Rechte als «nein», das Gate bleibt für die Auskunft
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => collect($can)->only(Features::HIDDEN_ABILITIES[Features::CAREER])->every(fn ($allowed): bool => $allowed === false))
            ->where('features.career', false));
        $this->assertTrue(Gate::forUser($user)->allows('career_events.read'));

        // Auskunft über eine Person der Schullaufbahn weiterhin möglich und gleich vollständig wie mit dem Bereich; mit einem
        // einzigen Schulhaus gilt keine Beschränkung (#439)
        $this->flushSession();
        $this->class2a->delete();
        $this->houseB->delete();
        $this->actingAs(User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create())
            ->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $omitted = [];
        foreach ([false, true] as $enabled) {
            config(['registry.features.career' => $enabled]);
            $this->get('/verwaltung/schullaufbahn/'.$learner->id.'/auskunft')->assertOk()
                ->assertInertia(function (AssertableInertia $page) use (&$omitted): void {
                    $page->component('verwaltung/schullaufbahn/auskunft');
                    $omitted[] = $page->toArray()['props']['omitted'];
                });
        }
        $this->assertSame($omitted[1], $omitted[0]);
    }

    /** #346: direkte Übertragung an Escola aus – Adressen 404, kein Menüpunkt; der Ablauf führt zu den CSV-Dateien. */
    public function test_escola_uebertragung_aus_csv_bleibt(): void
    {
        config(['registry.features.escola_transfer' => false]);
        $user = $this->signIn('admin');
        $this->get('/verwaltung/escola')->assertNotFound();
        $this->get('/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf')->assertNotFound();
        $this->post('/verwaltung/escola/anmelden', [])->assertNotFound();
        $this->post('/verwaltung/escola/abmelden')->assertNotFound();
        $this->post('/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf')->assertNotFound();
        $this->get('/verwaltung/einschulung/escola-sammellauf')->assertNotFound();
        $this->assertTrue(Gate::forUser($user)->allows('escola_transfers.write'));

        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $props = $page->toArray()['props'];
                $this->assertFalse($props['auth']['can']['escola_transfers.write']);
                $step = collect($props['steps'])->firstWhere('label', 'Daten an die Schulverwaltung übergeben');
                $this->assertSame('open', $step['state']);
                $this->assertSame('/verwaltung/abschluss?einschulung='.$this->round->id, $step['link']['href']);
                $this->assertStringNotContainsString('Sammellauf', json_encode($step, JSON_UNESCAPED_UNICODE));
            });

        // die CSV-Dateien hängen nicht an diesem Schalter
        $this->round->forceFill(['placement_completed_at' => now()])->save();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/escola-import.csv')->assertOk();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/cmi-import.csv')->assertOk();
    }
}
