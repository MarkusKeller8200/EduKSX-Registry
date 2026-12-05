<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Organisationen = Kreisgemeinden (#44, KONZEPT-ADMIN AD14, AD15, Auflage 97). Nur erfundene Daten.
 */
final class AdminOrganizationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_gast_und_ohne_recht_kein_zugriff(): void
    {
        $this->get('/admin/organisationen')->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/admin/organisationen')->assertForbidden();
        }
    }

    public function test_befehl_legt_die_fuenf_kreisgemeinden_einmal_an(): void
    {
        $this->assertSame(0, Artisan::call('registry:gemeinden-anlegen'));
        $this->assertSame(0, Artisan::call('registry:gemeinden-anlegen'));

        $this->assertSame(
            ['Bachenbülach', 'Bülach', 'Hochfelden', 'Höri', 'Winkel'],
            SendingMunicipality::query()->orderBy('sort_order')->pluck('name')->all(),
        );
    }

    public function test_liste_mit_zahlen_der_aktuellen_runde_ohne_namen(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $other = TransitionRound::factory()->create(['school_year_start' => 2032]);
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde A']);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
        TransitionStudent::factory()->count(3)->create(['transition_class_id' => $class->id, 'family_name' => 'Erfundenname']);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $other->id, 'sending_school_id' => $school->id]);
        TransitionStudent::factory()->count(2)->create(['transition_class_id' => $otherClass->id]);
        ImportRun::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id]);
        SendingMunicipality::factory()->create(['name' => 'Testgemeinde B']);
        $this->signIn('admin');

        $response = $this->get('/admin/organisationen')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/organisationen/index')
            ->where('roundName', $round->name)
            ->where('municipalities', function ($rows): bool {
                $byName = collect($rows)->keyBy('name');

                return $byName['Testgemeinde A']['schools_count'] === 1
                    && $byName['Testgemeinde A']['classes_count'] === 1
                    && $byName['Testgemeinde A']['students_count'] === 3
                    && $byName['Testgemeinde A']['last_import_on'] !== null
                    && $byName['Testgemeinde B']['students_count'] === 0
                    && $byName['Testgemeinde B']['last_import_on'] === null;
            }));
        $this->assertStringNotContainsString('Erfundenname', (string) $response->getContent());
    }

    public function test_bearbeiten_mit_vereinbarung_und_historie(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde C']);
        $this->signIn('admin');
        $data = [
            'name' => 'Testgemeinde C',
            'contact_email' => 'schulverwaltung@example.org',
            'contact_phone' => '044 000 00 00',
            'has_agreement' => true,
            'agreement_signed_on' => '',
            'agreement_location' => 'Ablage Schulverwaltung, Ordner Verträge',
            'platform_id' => '',
            'archived' => false,
            'sort_order' => 15,
            'lock_version' => $municipality->lock_version,
        ];

        $this->put('/admin/organisationen/'.$municipality->id, $data)->assertSessionHasErrors('agreement_signed_on');
        $this->put('/admin/organisationen/'.$municipality->id, ['contact_phone' => 'Frau Muster'] + $data)->assertSessionHasErrors('contact_phone');
        $this->put('/admin/organisationen/'.$municipality->id, ['agreement_signed_on' => '2026-11-30'] + $data)->assertRedirect();

        $municipality->refresh();
        $this->assertTrue($municipality->has_agreement);
        $this->assertSame('2026-11-30', $municipality->agreement_signed_on?->toDateString());
        $this->assertSame('schulverwaltung@example.org', $municipality->contact_email);
        $this->assertSame(15, $municipality->sort_order);
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'sending_municipalities')->where('action', 'updated')->exists());

        // veralteter Stand wird abgewiesen
        $this->put('/admin/organisationen/'.$municipality->id, ['agreement_signed_on' => '2026-11-30', 'lock_version' => 0] + $data)
            ->assertSessionHasErrors('lock_version');

        // ohne Vereinbarung werden Datum und Ablageort geleert; archivieren
        $this->put('/admin/organisationen/'.$municipality->id, ['has_agreement' => false, 'archived' => true, 'lock_version' => $municipality->lock_version] + $data)
            ->assertRedirect();
        $municipality->refresh();
        $this->assertNull($municipality->agreement_signed_on);
        $this->assertNull($municipality->agreement_location);
        $this->assertNotNull($municipality->archived_at);
    }

    public function test_import_profil_nur_bekannte_felder(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $this->signIn('admin');

        $this->put('/admin/organisationen/'.$municipality->id.'/import-profil', [
            'columns' => ['family_name' => 'Nachname', 'given_name' => ' Vorname ', 'school' => '', 'religion' => 'Konfession'],
            'lock_version' => $municipality->lock_version,
        ])->assertRedirect();

        $this->assertSame(['family_name' => 'Nachname', 'given_name' => 'Vorname'], $municipality->refresh()->import_column_map);
    }

    public function test_loeschen_nur_ohne_schulen_und_importe(): void
    {
        $withSchool = SendingMunicipality::factory()->create();
        SendingSchool::factory()->create(['sending_municipality_id' => $withSchool->id]);
        $withImport = SendingMunicipality::factory()->create();
        ImportRun::factory()->create(['sending_municipality_id' => $withImport->id]);
        $empty = SendingMunicipality::factory()->create();
        $this->signIn('admin');

        $this->delete('/admin/organisationen/'.$withSchool->id)->assertSessionHasErrors('municipality');
        $this->delete('/admin/organisationen/'.$withImport->id)->assertSessionHasErrors('municipality');
        $this->delete('/admin/organisationen/'.$empty->id)->assertRedirect('/admin/organisationen');

        $this->assertNotNull(SendingMunicipality::query()->find($withSchool->id));
        $this->assertNull(SendingMunicipality::query()->find($empty->id));
    }

    public function test_archivierte_gemeinde_nicht_beim_import(): void
    {
        $round = TransitionRound::factory()->create();
        SendingMunicipality::factory()->create(['name' => 'Aktiv', 'archived_at' => null]);
        SendingMunicipality::factory()->create(['name' => 'Archiv', 'archived_at' => now()]);
        $this->signIn('editor');

        $this->get('/verwaltung/runden/'.$round->id.'/import')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities', fn ($list): bool => collect($list)->pluck('name')->all() === ['Aktiv']));
    }

    public function test_gemeinde_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $foreign = SendingMunicipality::factory()->create();
        DB::table('sending_municipalities')->where('id', $foreign->id)->update(['organization_id' => '01937a00-0000-7000-8000-0000000000ff']);
        $this->signIn('admin');

        $this->get('/admin/organisationen/'.$foreign->id)->assertNotFound();
        $this->delete('/admin/organisationen/'.$foreign->id)->assertNotFound();
    }
}
