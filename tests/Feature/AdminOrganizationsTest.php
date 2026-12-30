<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportProfileAreas;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Primarschulgemeinden (#44, KONZEPT-ADMIN AD14, AD15, Auflage 97). Nur erfundene Daten.
 */
final class AdminOrganizationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_gast_und_ohne_recht_kein_zugriff(): void
    {
        $this->get('/verwaltung/schulen')->assertRedirect('/anmelden');
        foreach (['reader', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/schulen')->assertForbidden();
        }
        // Schulgemeinde (#158): auch die Schulverwaltung Sek
        foreach (['editor', 'secretariat', 'admin'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/schulen')->assertOk();
        }
    }

    /** Auflage 1404: Die Plattform-ID ist je Schule eindeutig, jede Änderung steht im Sicherheitsprotokoll. */
    public function test_plattform_id_ist_eindeutig_und_wird_protokolliert(): void
    {
        $id = '019a0000-0000-7000-8000-00000000000a';
        app(Settings::class)->set([RegistrySettings::MUNICIPALITY_DETAILS => 'true'], null);
        SendingMunicipality::factory()->create(['platform_id' => $id]);
        $municipality = SendingMunicipality::factory()->create();
        $this->signIn('editor');
        $data = ['name' => 'Testgemeinde E', 'has_agreement' => false, 'archived' => false, 'sort_order' => 0, 'lock_version' => $municipality->lock_version];

        $this->put('/verwaltung/schulen/'.$municipality->id, ['platform_id' => strtoupper($id)] + $data)->assertSessionHasErrors('platform_id');
        $this->put('/verwaltung/schulen/'.$municipality->id, ['platform_id' => '019A0000-0000-7000-8000-00000000000B'] + $data)->assertSessionHasNoErrors();

        $this->assertSame('019a0000-0000-7000-8000-00000000000b', $municipality->fresh()?->platform_id);
        $log = DB::table('security_events')->where('action', 'municipality.platform_id_changed')->pluck('details');
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('019a0000-0000-7000-8000-0000', (string) $log[0]);
    }

    public function test_domain_bestimmt_die_adressen_der_konten(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde D', 'contact_email' => 'info@gemeinde-d.example']);
        $this->signIn('editor');
        $data = [
            'name' => 'Testgemeinde D', 'contact_email' => 'info@gemeinde-d.example', 'contact_phone' => '',
            'has_agreement' => false, 'agreement_signed_on' => '', 'agreement_location' => '', 'platform_id' => '',
            'archived' => false, 'sort_order' => 0, 'lock_version' => $municipality->lock_version,
        ];

        $this->put('/verwaltung/schulen/'.$municipality->id, ['domain' => 'gmail.com'] + $data)->assertSessionHasErrors('domain');
        $this->put('/verwaltung/schulen/'.$municipality->id, ['domain' => 'p@schule-d.example'] + $data)->assertSessionHasErrors('domain');
        $this->put('/verwaltung/schulen/'.$municipality->id, ['domain' => 'Schule-D.example'] + $data)->assertSessionHasNoErrors();

        $municipality->refresh();
        $this->assertSame('schule-d.example', $municipality->domain);
        $this->assertSame('schule-d.example', AccountAdministration::primaryDomain($municipality));
        $this->assertTrue(AccountAdministration::isAllowedPrimaryEmail($municipality, 'p.muster@schule-d.example'));
        $this->assertFalse(AccountAdministration::isAllowedPrimaryEmail($municipality, 'p.muster@gemeinde-d.example'));
        $this->assertTrue(DB::table('security_events')->where('action', 'municipality.domain_changed')->exists());
        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schulen/index')
            ->where('municipalities.0.domain', 'schule-d.example')
            ->where('municipalities.0.contact_email', 'info@gemeinde-d.example'));
        $this->get('/verwaltung/schulen/'.$municipality->id.'/importprofil')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/schulen/importprofil')->has('areas', 7));
    }

    public function test_bearbeiten_mit_vereinbarung_und_historie(): void
    {
        app(Settings::class)->set([RegistrySettings::MUNICIPALITY_DETAILS => 'true'], null);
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

        $this->put('/verwaltung/schulen/'.$municipality->id, $data)->assertSessionHasErrors('agreement_signed_on');
        $this->put('/verwaltung/schulen/'.$municipality->id, ['contact_phone' => 'Frau Muster'] + $data)->assertSessionHasErrors('contact_phone');
        $this->put('/verwaltung/schulen/'.$municipality->id, ['agreement_signed_on' => '2026-11-30'] + $data)->assertRedirect();

        $municipality->refresh();
        $this->assertTrue($municipality->has_agreement);
        $this->assertSame('2026-11-30', $municipality->agreement_signed_on?->toDateString());
        $this->assertSame('schulverwaltung@example.org', $municipality->contact_email);
        $this->assertSame(15, $municipality->sort_order);
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'sending_municipalities')->where('action', 'updated')->exists());

        // veralteter Stand wird abgewiesen
        $this->put('/verwaltung/schulen/'.$municipality->id, ['agreement_signed_on' => '2026-11-30', 'lock_version' => 0] + $data)
            ->assertSessionHasErrors('lock_version');

        // ohne Vereinbarung werden Datum und Ablageort geleert; archivieren
        $this->put('/verwaltung/schulen/'.$municipality->id, ['has_agreement' => false, 'archived' => true, 'lock_version' => $municipality->lock_version] + $data)
            ->assertRedirect();
        $municipality->refresh();
        $this->assertNull($municipality->agreement_signed_on);
        $this->assertNull($municipality->agreement_location);
        $this->assertNotNull($municipality->archived_at);
    }

    /** #581: Anschrift für Briefe und Adressen der Schulleitungen, nur Funktionsadressen (Auflagen 1590, 1591). */
    public function test_anschrift_und_adressen_der_schulleitungen(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde F']);
        $this->signIn('editor');
        $data = [
            'name' => 'Testgemeinde F', 'has_agreement' => false, 'archived' => false, 'lock_version' => $municipality->lock_version,
            'postal_name' => 'Primarschulverwaltung Testgemeinde F', 'postal_street' => 'Schulweg 1', 'postal_locality' => '8000 Testort',
        ];
        $url = '/verwaltung/schulen/'.$municipality->id;

        $this->put($url, ['school_head_emails' => 'schulleitung@gmail.com'] + $data)->assertSessionHasErrors('school_head_emails');
        $this->put($url, ['school_head_emails' => 'schulleitung@schule-f.example, keine-adresse'] + $data)->assertSessionHasErrors('school_head_emails');
        $this->put($url, ['postal_street' => "Schulweg 1\nZeile 2"] + $data)->assertSessionHasErrors('postal_street');
        $this->put($url, ['school_head_emails' => 'Schulleitung-Nord@schule-f.example; schulleitung-sued@schule-f.example, schulleitung-nord@schule-f.example'] + $data)
            ->assertSessionHasNoErrors();

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipality.postal_name', 'Primarschulverwaltung Testgemeinde F')
            ->where('municipality.postal_street', 'Schulweg 1')
            ->where('municipality.postal_locality', '8000 Testort')
            ->where('municipality.school_head_emails', 'schulleitung-nord@schule-f.example, schulleitung-sued@schule-f.example'));

        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'sending_municipalities')->where('action', 'updated')
            ->where('changes', 'like', '%postal_street%')->where('changes', 'like', '%school_head_emails%')->exists());

        // leer = ohne Angabe
        $this->put($url, ['postal_name' => '', 'postal_street' => '', 'postal_locality' => '', 'school_head_emails' => '', 'lock_version' => $municipality->fresh()?->lock_version] + $data)
            ->assertSessionHasNoErrors();
        $municipality->refresh();
        $this->assertNull($municipality->postal_name);
        $this->assertNull($municipality->school_head_emails);
    }

    /** #581: ausgeschaltet bleiben Plattform-ID und Reihenfolge unverändert, archivieren geht weiter. */
    public function test_weitere_angaben_sind_ab_werk_aus(): void
    {
        $id = '019a0000-0000-7000-8000-00000000000c';
        $municipality = SendingMunicipality::factory()->create(['platform_id' => $id]);
        $municipality->forceFill(['sort_order' => 7])->save();
        $this->signIn('admin');
        $url = '/verwaltung/schulen/'.$municipality->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('show_details', false));

        $this->put($url, ['name' => 'Testgemeinde G', 'has_agreement' => false, 'archived' => true, 'platform_id' => 'ungültig', 'sort_order' => 99, 'lock_version' => $municipality->lock_version])
            ->assertSessionHasNoErrors();
        $municipality->refresh();
        $this->assertSame($id, $municipality->platform_id);
        $this->assertSame(7, $municipality->sort_order);
        $this->assertNotNull($municipality->archived_at);
        $this->assertFalse(DB::table('security_events')->where('action', 'municipality.platform_id_changed')->exists());

        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn (Collection $groups): bool => $groups->pluck('label')->contains(RegistrySettings::GROUP_MUNICIPALITIES)));
        app(Settings::class)->set([RegistrySettings::MUNICIPALITY_DETAILS => 'true'], null);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('show_details', true));
    }

    public function test_import_profil_nur_bekannte_felder(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $this->signIn('admin');

        $this->put('/verwaltung/schulen/'.$municipality->id.'/import-profil', [
            'columns' => ['family_name' => 'Nachname', 'given_name' => ' Vorname ', 'school' => '', 'hobby' => 'Lieblingsfarbe'],
            'lock_version' => $municipality->lock_version,
        ])->assertRedirect();

        $this->assertSame(['family_name' => 'Nachname', 'given_name' => 'Vorname'], $municipality->refresh()->import_column_map);
    }

    /** #1010, Auflage 2500 */
    public function test_importprofil_lehnt_ahv_nummer_als_spaltennamen_ab(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $this->signIn('admin');
        $url = '/verwaltung/schulen/'.$municipality->id.'/import-profil';
        foreach (['756.0000.0000.34', '7560000000034', 'AHV 756 0000 0000 34'] as $number) {
            $this->put($url, ['columns' => ['family_name' => $number], 'lock_version' => $municipality->lock_version])->assertSessionHasErrors('columns.family_name');
            $this->assertStringNotContainsString('0000', (string) json_encode(session()->getOldInput()));
        }
        $this->put($url, ['columns' => ['family_name' => ['x']], 'lock_version' => $municipality->lock_version])->assertSessionHasErrors('columns.family_name');
        $this->assertNull($municipality->refresh()->import_column_map);
        $this->put($url, ['columns' => ['family_name' => 'Nachname', 'social_security_number' => 'AHV-Nummer'], 'lock_version' => $municipality->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('AHV-Nummer', $municipality->refresh()->import_column_map['social_security_number']);
    }

    /** #998: sieben Bereiche, jedes Feld genau einmal, Kennzeichen nur für sicher erkannte Spaltennamen; gespeichert bleiben nur Namen. */
    public function test_importprofil_in_sieben_bereichen(): void
    {
        $areas = ImportProfileAreas::build([
            'family_name' => 'Nachname', 'given_name' => 'Rufname', 'phone' => 'Festnetz Kind',
            'mobile_phone' => 'Mobil', 'guardian1_mobile_phone' => 'Mobil', 'guardian1_last_name' => 'A_Name',
        ]);

        $this->assertSame(['Lernende', 'Schule und Klasse', 'Notfallkontakte', 'Besondere Angaben', 'Erziehungsberechtigte Person 1',
            'Erziehungsberechtigte Person 2', 'Klassenlehrperson'], array_column($areas, 'label'));
        $this->assertSame(['special'], array_column(array_filter($areas, fn (array $area): bool => $area['restricted']), 'key'));

        $groups = array_merge(...array_column($areas, 'groups'));
        $this->assertNotContains('Weitere Angaben', array_column($groups, 'label'), 'Neues Feld in ImportProfileAreas einer Untergruppe zuteilen');
        $fields = array_merge(...array_column($groups, 'fields'));
        $this->assertEqualsCanonicalizing(ImportFields::keys(), array_column($fields, 'key'));

        // «Rufname» passt nur unsicher auf den Vornamen, «Festnetz Kind» kennt der Import nicht, «Mobil» gilt nur für ein Feld
        $this->assertEqualsCanonicalizing(['family_name', 'mobile_phone', 'guardian1_last_name'],
            array_column(array_filter($fields, fn (array $field): bool => $field['recognized']), 'key'));
        $this->assertSame('Festnetz Kind', array_column($fields, 'column', 'key')['phone']);
    }

    public function test_loeschen_nur_ohne_schulen_und_importe(): void
    {
        $withSchool = SendingMunicipality::factory()->create();
        SendingSchool::factory()->create(['sending_municipality_id' => $withSchool->id]);
        $withImport = SendingMunicipality::factory()->create();
        ImportRun::factory()->create(['sending_municipality_id' => $withImport->id]);
        $empty = SendingMunicipality::factory()->create();
        $this->signIn('admin');

        $this->delete('/verwaltung/schulen/'.$withSchool->id)->assertSessionHasErrors('municipality');
        $this->delete('/verwaltung/schulen/'.$withImport->id)->assertSessionHasErrors('municipality');
        $this->delete('/verwaltung/schulen/'.$empty->id)->assertRedirect('/verwaltung/schulen');

        $this->assertNotNull(SendingMunicipality::query()->find($withSchool->id));
        $this->assertNull(SendingMunicipality::query()->find($empty->id));
    }

    public function test_archivierte_gemeinde_nicht_beim_import(): void
    {
        $round = TransitionRound::factory()->create();
        SendingMunicipality::factory()->create(['name' => 'Aktiv', 'archived_at' => null]);
        SendingMunicipality::factory()->create(['name' => 'Archiv', 'archived_at' => now()]);
        $this->signIn('editor');

        $this->get('/verwaltung/einschulungen/'.$round->id.'/import')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities', fn ($list): bool => collect($list)->pluck('name')->all() === ['Aktiv']));
    }

    public function test_archivierte_gemeinde_auch_nicht_per_namen_oder_id_beim_import(): void
    {
        $round = TransitionRound::factory()->create();
        $archived = SendingMunicipality::factory()->create(['name' => 'Archivhausen', 'archived_at' => now()]);
        $this->signIn('editor');
        $file = fn () => UploadedFile::fake()->createWithContent('liste.csv', "Name;Vorname\r\nMuster;Erfunden\r\n");

        $this->post('/verwaltung/einschulungen/'.$round->id.'/import', ['file' => $file(), 'new_municipality_name' => 'archivhausen'])
            ->assertSessionHasErrors('new_municipality_name');
        $this->post('/verwaltung/einschulungen/'.$round->id.'/import', ['file' => $file(), 'sending_municipality_id' => $archived->id])
            ->assertSessionHasErrors('sending_municipality_id');

        $this->assertSame(0, ImportRun::query()->count());
        $this->assertSame(1, SendingMunicipality::query()->count());
    }

    public function test_alter_pfad_leitet_weiter(): void
    {
        $this->signIn('admin');
        $municipality = SendingMunicipality::factory()->create();

        $this->get('/admin/organisationen')->assertRedirect('/verwaltung/schulen');
        $this->get('/admin/organisationen/'.$municipality->id)->assertRedirect('/verwaltung/schulen/'.$municipality->id);
    }

    public function test_ohne_vereinbarung_kein_datum_und_kein_ablageort_in_der_datenbank(): void
    {
        $municipality = SendingMunicipality::factory()->create(['has_agreement' => false]);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('sending_municipalities')->where('id', $municipality->id)->update(['agreement_location' => 'Ablage/2026-11']));
    }

    public function test_gemeinde_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $foreign = SendingMunicipality::factory()->create();
        DB::table('sending_municipalities')->where('id', $foreign->id)->update(['organization_id' => '01937a00-0000-7000-8000-0000000000ff']);
        $this->signIn('admin');

        $this->get('/verwaltung/schulen/'.$foreign->id)->assertNotFound();
        $this->delete('/verwaltung/schulen/'.$foreign->id)->assertNotFound();
    }
}
