<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\Learner;
use App\Models\SecondTalkTeacher;
use App\Models\SendingSchoolHead;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\SubjectAccess\ContactDisclosure;
use App\Transition\SubjectAccess\PersonDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Liste aller Personen und Auskunft ohne Konto (#1024, #1025, Auflagen 2620–2629). Nur erfundene Daten. */
final class PersonDirectoryTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private TransitionGuardian $guardian;

    private SecondTalkTeacher $second;

    private SendingSchoolHead $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassWithStudents();
        $this->guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'last_name' => 'Elternteil', 'first_name' => 'Erika']);
        Learner::query()->create(['family_name' => 'Laufbahn', 'given_name' => 'Lia', 'born_on' => '2012-05-01']);
        $this->teacher->forceFill(['note' => 'ERFUNDENE-NOTIZ', 'phone' => '000 000 00 03', 'calendar_feed_url' => 'https://kalender.example/geheim'])->save();
        $this->second = new SecondTalkTeacher;
        $this->second->forceFill(['transition_round_id' => $this->round->id, 'name' => 'Sven Zweitgespräch', 'email' => 'sven@schule.example', 'email_hash' => SecondTalkTeacher::emailHash('sven@schule.example'), 'availability' => 'Montag'])->save();
        $this->head = new SendingSchoolHead;
        $this->head->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'given_name' => 'Hanna', 'family_name' => 'Hausleitung', 'email' => 'hanna@gemeinde.example', 'email_normalized' => 'hanna@gemeinde.example'])->save();
    }

    private function officer(string $role, bool $extra = true): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create(['name' => 'Aus Kunft']);
        $user->forceFill(['subject_access_at' => $extra ? now() : null])->save();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $search
     * @return array<string, array<string, mixed>> Name → Zeile
     */
    private function people(array $search = []): array
    {
        return array_column(($search === [] ? $this->get('/admin/personen') : $this->post('/admin/personen', $search))->assertOk()->viewData('page')['props']['people'], null, 'name');
    }

    public function test_nur_mit_zusatzrolle_und_frischem_faktor(): void
    {
        $this->officer('admin', false);
        $this->get('/admin/personen')->assertForbidden();
        $this->get("/admin/personen/lehrperson/{$this->teacher->id}/auskunft")->assertForbidden();
        $this->officer('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()])->get('/admin/personen')->assertRedirect();
        $this->assertDatabaseMissing('security_events', ['action' => 'subject_access.directory_viewed']);
    }

    public function test_administration_sieht_alle_arten_nur_mit_name_und_art(): void
    {
        $admin = $this->officer('admin');
        $staff = User::factory()->role('editor')->withTwoFactor()->create(['name' => 'Mia Von Muster', 'disabled_at' => now()]);
        User::factory()->role('reader')->withTwoFactor()->create(['name' => 'Test Person', 'email' => 'leserin@testpersonen.registry.example', 'is_test_persona' => true]);
        $people = $this->people();
        $expected = [
            'Zoë Bärtschi' => ['Lernende im Übertritt', "/verwaltung/kinder/{$this->student->id}/auskunft"],
            'Erika Elternteil' => ['Erziehungsberechtigte', "/verwaltung/kinder/{$this->student->id}/auskunft?person=guardian_2"],
            'Lia Laufbahn' => ['Lernende der Schullaufbahn', '/verwaltung/schullaufbahn/'.Learner::query()->sole()->id.'/auskunft'],
            'Klara Lehrperson' => ['Lehrpersonen der Primarschule', "/admin/personen/lehrperson/{$this->teacher->id}/auskunft"],
            'Sven Zweitgespräch' => ['Lehrpersonen für Zweitgespräche', "/admin/personen/zweitgespraech/{$this->second->id}/auskunft"],
            'Hanna Hausleitung' => ['Schulleitungen der Primarschule', "/admin/personen/schulleitung/{$this->head->id}/auskunft"],
            'Mia Von Muster' => ['Mitarbeitende mit Konto', "/admin/benutzer/{$staff->id}#auskunft-konto"],
        ];
        foreach ($expected as $name => [$kind, $href]) {
            $this->assertSame([$kind, $href, null], [$people[$name]['kind'], $people[$name]['href'], $people[$name]['blocked']], $name);
            $this->assertSame(['id', 'name', 'kind', 'href', 'blocked'], array_keys($people[$name]));
        }
        $this->assertArrayNotHasKey('Test Person', $people);
        $this->assertNotNull($people[$admin->name]['blocked']);
        // geordnet nach Nachname
        $this->assertLessThan(array_search('Mia Von Muster', array_keys($people), true), array_search('Zoë Bärtschi', array_keys($people), true));

        // jede verlinkte Seite öffnet sich
        foreach ($expected as [, $href]) {
            $this->get(strtok($href, '#'))->assertOk();
        }
        $details = (string) DB::table('security_events')->where('action', 'subject_access.directory_viewed')->value('details');
        $this->assertStringNotContainsString('Bärtschi', $details);
    }

    public function test_suche_filter_und_seiten(): void
    {
        $this->officer('admin');
        $this->assertSame(['Zoë Bärtschi'], array_keys($this->people(['q' => 'baertschi - ZOE'])));
        $this->assertSame(['Erika Elternteil'], array_keys($this->people(['art' => 'guardian'])));
        $this->assertSame([], $this->people(['q' => 'niemand']));
        // ein Name in der Adresse wirkt nicht: Die Suche geht nur per POST (Auflage 2622)
        $this->get('/admin/personen?q=niemand')->assertInertia(fn (AssertableInertia $page) => $page->where('filters.q', '')->where('limited', false));
        $this->assertStringNotContainsString('baertschi', (string) DB::table('security_events')->where('action', 'subject_access.directory_viewed')->pluck('details')->implode(' '));
        TransitionStudent::factory()->count(PersonDirectory::PER_PAGE)->create(['transition_class_id' => $this->class->id, 'family_name' => 'Viele', 'given_name' => 'Kind']);
        $this->post('/admin/personen', ['art' => 'student', 'page' => 99])->assertInertia(fn (AssertableInertia $page) => $page->where('pagination', ['current_page' => 2, 'last_page' => 2, 'total' => PersonDirectory::PER_PAGE + 3])->has('people', 3));
    }

    public function test_arten_nach_leserechten(): void
    {
        $this->officer('secretariat');
        $this->get('/admin/personen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('missing', ['Lehrpersonen für Zweitgespräche', 'Personen im Betriebsvertrag', 'Mitarbeitende mit Konto'])
            ->where('auth.can', fn ($can): bool => $can['administration.access'] === false && $can['subject_access.export'] === true));
        $this->assertArrayNotHasKey('Sven Zweitgespräch', $this->people(['art' => 'zweitgespraech']));
        $this->get("/admin/personen/zweitgespraech/{$this->second->id}/auskunft")->assertForbidden();

        $this->officer('reader');
        $people = $this->people();
        $this->assertArrayHasKey('Zoë Bärtschi', $people);
        foreach (['Erika Elternteil', 'Klara Lehrperson', 'Hanna Hausleitung'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $people);
        }
    }

    public function test_geschuetzte_kontaktangaben(): void
    {
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $this->officer('school_head');
        $people = $this->people();
        $this->assertSame('Die Auskunft erstellt die Schulverwaltung.', $people['Zoë Bärtschi']['blocked']);
        $this->assertArrayNotHasKey('Erika Elternteil', $people);
        $this->officer('secretariat');
        $this->assertNull($this->people()['Zoë Bärtschi']['blocked']);
        $this->assertArrayHasKey('Erika Elternteil', $this->people());
    }

    public function test_auskunft_zur_lehrperson_fasst_ihre_eintraege_zusammen(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 3]);
        $same = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'email' => 'KLP.6a@example.org', 'family_name' => 'Lehrperson', 'given_name' => 'Klara']);
        // gleiche Adresse, anderer Name: eine Stelle, nicht dieselbe Person
        $other = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 4]);
        TransitionTeacher::factory()->create(['transition_round_id' => $other->id, 'email' => 'klp.6a@example.org', 'family_name' => 'Andere', 'given_name' => 'Anna']);
        $this->officer('secretariat');
        $this->assertCount(2, $this->people(['art' => 'lehrperson']));

        $url = "/admin/personen/lehrperson/{$this->teacher->id}/auskunft";
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('reference', null)->where('sections', []));
        $this->post($url, ['reference' => 'Klara Lehrperson'])->assertSessionHasErrors(['reference', 'confirmed']);
        $this->assertDatabaseMissing('security_events', ['action' => 'subject_access.contact_viewed']);
        $this->post($url, ['reference' => 'DS 2027-4', 'confirmed' => true])->assertRedirect($url);
        $response = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reference', 'DS 2027-4')->has('sections.0.entries', 2)->where('sections.1.key', 'classes'));
        $text = json_encode($response->viewData('page')['props']['sections'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('ERFUNDENE-NOTIZ', $text);
        $this->assertStringContainsString('Freitext vorhanden', $text);
        $this->post($url, ['reference' => 'DS 2027-4', 'confirmed' => true, 'free_text' => true])->assertRedirect($url);
        $text = json_encode($this->get($url)->viewData('page')['props']['sections'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        foreach (['ERFUNDENE-NOTIZ', '000 000 00 03', 'klp.6a@example.org', '6a ('] as $shown) {
            $this->assertStringContainsString($shown, $text);
        }
        foreach (['Bärtschi', 'Testerin', 'Andere', 'Elternteil', 'geheim/', 'kalender.example', $this->teacher->id] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
        $details = (string) DB::table('security_events')->where('action', 'subject_access.contact_viewed')->value('details');
        $this->assertStringContainsString($same->id, $details);
        $this->assertStringNotContainsString('Klara', $details);

        // die Nummer gilt nur für diese Person und nur kurz
        $this->get("/admin/personen/schulleitung/{$this->head->id}/auskunft")->assertInertia(fn (AssertableInertia $page) => $page->where('reference', null));
        $this->travel(11)->minutes();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()])->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('reference', null));
        $this->get("/admin/personen/lehrperson/{$this->head->id}/auskunft")->assertNotFound();
    }

    public function test_auskunft_zu_zweitgespraech_und_schulleitung(): void
    {
        $second = ContactDisclosure::of(ContactDisclosure::SECOND_TALK, [$this->second], true);
        $this->assertSame('Montag', array_column($second[0]['entries'][0], 'value', 'label')['Erreichbarkeit']);
        $head = array_column(ContactDisclosure::of(ContactDisclosure::HEAD, [$this->head])[0]['entries'][0], 'value', 'label');
        $this->assertSame([$this->class->school->name, 'hanna@gemeinde.example'], [$head['Schulhaus'], $head['E-Mail-Adresse']]);
    }

    /** Neue Spalten gehören in die Auskunft oder begründet in die Ausnahmen. */
    public function test_jede_spalte_ist_enthalten_oder_begruendet_ausgenommen(): void
    {
        $source = (string) file_get_contents(app_path('Transition/SubjectAccess/ContactDisclosure.php'));
        foreach (['transition_teachers', 'second_talk_teachers', 'sending_school_heads', 'operating_contract_people'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertTrue(isset(ContactDisclosure::NOT_DISCLOSED[$column]) || preg_match('/\$(record|teacher|head)->'.$column.'\b/', $source) === 1, "{$table}.{$column} fehlt in der Auskunft oder in NOT_DISCLOSED");
            }
        }
    }
}
