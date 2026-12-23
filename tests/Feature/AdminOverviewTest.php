<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\TransitionClass;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Administration /admin (#39, Stories A1, A2, KONZEPT-ADMIN): nur mit zweitem Faktor und Recht «Administration
 * öffnen»; Übersicht nur mit Zahlen, ohne Namen und ohne K2–K4 (Auflage 89, U15). Nur erfundene Daten.
 */
final class AdminOverviewTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    public function test_gast_wird_zur_anmeldung_geleitet(): void
    {
        $this->get('/admin')->assertRedirect('/anmelden');
    }

    public function test_ohne_zweiten_faktor_kein_zugang(): void
    {
        $user = User::factory()->role('admin')->withTwoFactor()->create();

        // angemeldet, aber zweiter Faktor in dieser Sitzung nicht bestätigt
        $this->actingAs($user)->get('/admin')->assertRedirect('/anmelden');
    }

    public function test_ohne_recht_kein_zugriff(): void
    {
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/admin')->assertForbidden();
        }
    }

    public function test_reader_sieht_keinen_link_zur_administration(): void
    {
        $this->signIn('reader');

        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['administration.access'] ?? null) === false));
    }

    public function test_admin_sieht_uebersicht_nur_mit_zahlen(): void
    {
        $this->createClassWithStudents();
        // K4 vorhanden: darf in der Übersicht weder erscheinen noch gezählt werden
        TransitionMeasure::factory()->create(['transition_student_id' => $this->student->id]);
        AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'locked_at' => now()]);
        AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'locked_at' => now(), 'revoked_at' => now()]);
        EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'status' => 'failed']);
        EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'status' => 'sent']);
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'status' => 'preview']);
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'status' => 'applied']);
        // Gesperrter Zugang, fehlgeschlagene Mail und offener Import einer anderen Einschulung zählen nicht (R4)
        $other = TransitionRound::factory()->create(['school_year_start' => $this->round->school_year_start + 1]);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $other->id]);
        AccessLink::factory()->create(['transition_class_id' => $otherClass->id, 'locked_at' => now()]);
        EmailDispatch::factory()->create(['transition_round_id' => $other->id, 'status' => 'failed']);
        ImportRun::factory()->create(['transition_round_id' => $other->id, 'status' => 'mapping']);
        $this->signIn('admin');

        $response = $this->get('/admin')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/uebersicht')
            ->where('round.name', $this->round->name)
            ->where('round.status', 'open')
            ->has('round.deadlines', 4)
            ->where('counts.open_imports', 1)
            ->where('counts.locked_access_links', 1)
            ->where('counts.failed_mails', 1)
            // Kleinzahlregel (#55): 2 und 1 Kinder → «< 5», Total 3 → «< 5»; Klassen sind keine Personen
            ->where('municipalities', fn ($list): bool => collect($list)->sum('classes_count') === 2)
            ->where('totals.classes', 2)
            ->where('totals.students', ['suppressed' => 'small'])
            ->has('system.checks')
            ->has('system.version'));

        // Keine Namen von Kindern oder Lehrpersonen, keine Kontakte, keine K3/K4 (Rechte unter «auth» ausgenommen)
        $props = [];
        $response->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = (array) $page->toArray()['props'];
        });
        unset($props['auth']);
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        foreach (['Bärtschi', 'Zoë', 'Testerin', 'Léa', 'Fremdklasse', 'klp.6a@example.org', 'Erfundene Angabe', 'Erfundene Fachperson'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, $secret);
        }
        foreach (['social_security', 'ahv', 'special_needs', 'measure', 'born_on', 'guardian', 'division', 'email'] as $key) {
            $this->assertStringNotContainsString($key, $json, $key);
        }
    }

    public function test_schulleitung_sieht_uebersicht_ohne_systemzustand(): void
    {
        $this->signIn('school_head');

        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/uebersicht')
            ->where('round', null)
            ->where('counts', null)
            ->where('system', null)
            ->where('auth.can', fn ($can): bool => ($can['administration.access'] ?? null) === true
                && ($can['statistics.read'] ?? null) === true
                && ($can['users.manage'] ?? null) === false
                && ($can['system.read'] ?? null) === false));
    }

    public function test_admin_hat_keine_rechte_auf_k3_und_k4(): void
    {
        $this->signIn('admin');

        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['administration.access'] ?? null) === true
                && ($can['users.manage'] ?? null) === true
                && ($can['transition_students.read_ahv_sensitive'] ?? null) === false
                && ($can['transition_students.read_special_needs'] ?? null) === false));
    }

    public function test_aktuelle_runde_und_zahlen_je_gemeinde(): void
    {
        $this->createClassWithStudents();
        $year = $this->round->school_year_start;
        // vorbereitete Einschulung eines späteren Schuljahrs in einer zweiten Gemeinde und eine abgeschlossene Einschulung
        $draft = TransitionRound::factory()->create(['school_year_start' => $year + 1, 'status' => 'draft']);
        $draftClass = TransitionClass::factory()->create(['transition_round_id' => $draft->id]);
        TransitionStudent::factory()->count(4)->create(['transition_class_id' => $draftClass->id]);
        TransitionRound::factory()->create(['school_year_start' => $year - 1, 'status' => 'closed']);
        $this->signIn('admin');

        $own = $this->class->school->municipality->name;
        $second = TransitionClass::query()->where('name', '6b')->firstOrFail()->school->municipality->name;
        $draftMunicipality = $draftClass->school->municipality->name;

        // offen geht vor vorbereitet, auch wenn das Schuljahr der vorbereiteten Einschulung jünger ist
        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.name', $this->round->name)
            ->where('municipalities', function ($list) use ($own, $second, $draftMunicipality): bool {
                $byName = collect($list)->keyBy('name');

                return $byName[$own]['classes_count'] === 1 && $byName[$own]['students_count'] === ['suppressed' => 'small']
                    && $byName[$second]['classes_count'] === 1 && $byName[$second]['students_count'] === ['suppressed' => 'small']
                    // Gemeinde nur mit Klassen einer anderen Einschulung: 0, nicht 4
                    && $byName[$draftMunicipality]['classes_count'] === 0
                    && $byName[$draftMunicipality]['students_count'] === 0;
            }));

        // ohne offene Einschulung gilt die vorbereitete
        $this->round->forceFill(['status' => 'closed'])->save();
        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.name', $draft->name)
            ->where('round.status', 'draft')
            ->where('municipalities', fn ($list): bool => collect($list)->keyBy('name')[$draftMunicipality]['students_count'] === ['suppressed' => 'small']
                && collect($list)->keyBy('name')[$own]['students_count'] === 0));
    }

    public function test_leerlauf_von_30_minuten_beendet_die_sitzung(): void
    {
        foreach (['/admin', '/verwaltung/einschulungen'] as $path) {
            $this->signIn('admin');
            $this->get($path)->assertOk();
            $this->travel(29)->minutes();
            $this->get($path)->assertOk();
            $this->travel(31)->minutes();
            $this->get($path)->assertRedirect('/anmelden');
            $this->assertGuest();
        }
    }
}
