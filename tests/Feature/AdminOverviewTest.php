<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\TransitionMeasure;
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
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/admin')->assertForbidden();
        }
    }

    public function test_reader_sieht_keinen_link_zur_administration(): void
    {
        $this->signIn('reader');

        $this->get('/verwaltung/runden')->assertInertia(fn (AssertableInertia $page) => $page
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
            ->where('municipalities', fn ($list): bool => collect($list)->sum('students_count') === 3
                && collect($list)->sum('classes_count') === 2)
            ->has('system.checks'));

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

    public function test_schulleitung_sieht_uebersicht(): void
    {
        $this->signIn('school_head');

        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/uebersicht')
            ->where('round', null)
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
                && ($can['transition_students.read_ahv'] ?? null) === false
                && ($can['transition_students.read_special_needs'] ?? null) === false));
    }
}
