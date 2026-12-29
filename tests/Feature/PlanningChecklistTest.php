<?php

namespace Tests\Feature;

use App\Access\AccountDeletion;
use App\Access\AccountDisclosure;
use App\Demo\DemoData;
use App\Models\PlanningConfirmation;
use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\RetentionRunner;
use App\Testing\TestMode;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\RoundStatus;
use App\Transition\SchoolModel;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ConfirmsPlanning;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Planung bestätigen vor dem Eröffnen (#571). Alle Angaben sind erfunden. */
final class PlanningChecklistTest extends TestCase
{
    use ConfirmsPlanning, RefreshDatabase, RoleModelFixtures;

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 10:00:00');
        Mail::fake();
        $this->round = TransitionRound::factory()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-03-31', 'second_submission_due_on' => '2027-05-14', 'links_valid_until_on' => '2027-06-30',
        ]);
    }

    private function url(string $path = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.$path;
    }

    private function open(): TestResponse
    {
        return $this->post($this->url('/eroeffnen'), ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version]);
    }

    private function state(string $point): string
    {
        return PlanningChecklist::evaluate($this->round->refresh())[$point]['state'];
    }

    private function confirm(string $point): TestResponse
    {
        $fingerprint = PlanningChecklist::evaluate($this->round->refresh())[$point]['fingerprint'];

        return $this->post($this->url('/planung/'.$point.'/bestaetigen'), ['fingerprint' => (string) $fingerprint]);
    }

    private function confirmAs(User $person, string $point): void
    {
        $fingerprint = PlanningChecklist::evaluate($this->round->refresh())[$point]['fingerprint'];
        PlanningChecklist::confirm($this->round, $point, $person, (string) $fingerprint);
    }

    public function test_eroeffnen_wird_verweigert_und_nennt_die_fehlenden_punkte(): void
    {
        $this->signIn('admin');
        $message = 'Eröffnen lässt sich die Einschulung erst, wenn die Planung bestätigt ist. Noch nicht bestätigt: ';
        $this->open()->assertSessionHasErrors(['open' => $message.implode(', ', PlanningChecklist::POINTS).'.']);

        $this->confirmPlanning($this->round);
        PlanningConfirmation::query()->where('point', 'mail_server')->delete();
        $this->open()->assertSessionHasErrors(['open' => $message.'Mailserver.']);
        $this->assertSame(RoundStatus::Draft, $this->round->refresh()->status);

        $this->confirm('mail_server')->assertSessionHasNoErrors();
        $this->open()->assertSessionHasNoErrors();
        $this->assertSame(RoundStatus::Open, $this->round->refresh()->status);
    }

    public function test_bestaetigen_haelt_person_und_zeit_fest_und_verlangt_alle_angaben(): void
    {
        $editor = $this->signIn('editor');
        $this->confirm('schedule')->assertSessionHasErrors('planning');
        $this->confirm('administration_contact')->assertSessionHasErrors('planning');
        $this->confirm('mail_server')->assertSessionHasErrors('planning');
        $this->assertSame(0, PlanningConfirmation::query()->count());

        $this->preparePlanning($this->round);
        foreach (array_keys(PlanningChecklist::POINTS) as $point) {
            $this->confirm($point)->assertSessionHasNoErrors();
            $this->assertSame(PlanningChecklist::CONFIRMED, $this->state($point), $point);
        }
        $row = PlanningConfirmation::query()->where('point', 'schedule')->sole();
        $this->assertSame($editor->id, $row->confirmed_by_id);
        $this->assertSame('2026-12-27', $row->confirmed_at->toDateString());

        // veralteter Stand: nichts bestätigen, was die Person nicht gesehen hat
        $this->post($this->url('/planung/schedule/bestaetigen'), ['fingerprint' => str_repeat('0', 64)])->assertSessionHasErrors('planning');
    }

    public function test_jede_aenderung_oeffnet_den_punkt_wieder_egal_von_wo(): void
    {
        $person = $this->confirmPlanning($this->round);

        // Hinweise zählen nicht, ein Termin schon; ein Wochenende (Warnung) hindert nicht
        $this->round->forceFill(['schedule_notes' => ['effective_on' => 'Listen prüfen.']])->save();
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('schedule'));
        $this->round->forceFill(['info_event_on' => '2027-01-09'])->save();
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('schedule'));
        $this->confirmAs($person, 'schedule');
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('schedule'));
        $this->round->forceFill(['links_valid_until_on' => '2027-07-01'])->save();
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('schedule'));
        // Wechsel des Schuljahres bei gleichen Terminen
        $this->confirmAs($person, 'schedule');
        $this->round->forceFill(['school_year_start' => 2028])->save();
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('schedule'));
        $this->round->forceFill(['effective_on' => null])->save();
        $this->assertSame(['Wirksam ab'], PlanningChecklist::evaluate($this->round)['schedule']['missing']);

        foreach (['divisions' => 'A,B', 'level_subjects' => 'mathematics', 'levels' => 'I,II'] as $column => $value) {
            $before = $this->round->refresh()->getAttribute($column);
            $this->round->forceFill([$column => $value])->save();
            $this->assertSame(PlanningChecklist::CHANGED, $this->state('school_model'), $column);
            $this->round->forceFill([$column => $before])->save();
            $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('school_model'), $column);
        }

        foreach (['administration_contact_function' => 'Schulverwaltung', 'administration_contact_phone' => '044 000 00 00'] as $column => $value) {
            $this->confirmAs($person, 'administration_contact');
            $this->round->forceFill([$column => $value])->save();
            $this->assertSame(PlanningChecklist::CHANGED, $this->state('administration_contact'), $column);
        }
        foreach (['name' => 'Neuer Name', 'email' => 'neu@schule.example'] as $column => $value) {
            $this->confirmAs($person, 'administration_contact');
            $person->forceFill([$column => $value])->save();
            $this->assertSame(PlanningChecklist::CHANGED, $this->state('administration_contact'), $column);
        }

        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('mail_server'));
        $connection = $this->verifiedMailConnection();
        // erneute Testmail ohne Änderung lässt die Bestätigung
        $connection->forceFill(['verified_at' => now()->addHour()])->save();
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('mail_server'));
        $connection->forceFill(['from_address' => 'anders@schule.example'])->save();
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('mail_server'));
        $connection->forceFill(['verified_at' => null])->save();
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('mail_server'));
    }

    public function test_gesperrtes_oder_geloeschtes_konto_oeffnet_den_punkt_und_loeschen_scheitert_nicht(): void
    {
        $person = $this->confirmPlanning($this->round);
        $this->round->forceFill(['technology_contact_function' => 'Technik', 'technology_contact_phone' => '044 000 00 00'])->save();

        $person->forceFill(['disabled_at' => now()])->save();
        $this->assertSame(PlanningChecklist::OPEN, $this->state('administration_contact'));
        $this->assertSame(PlanningChecklist::OPEN, $this->state('technology_contact'));

        $this->assertTrue(AccountDeletion::delete($person->refresh(), 'account.deleted'));
        $row = DB::table('transition_rounds')->where('id', $this->round->id)->first();
        $this->assertNull($row->administration_contact_id);
        $this->assertNull($row->technology_contact_function);
        $this->assertNull($row->technology_contact_phone);
        $this->assertSame(0, PlanningConfirmation::query()->whereNotNull('confirmed_by_id')->count());
    }

    public function test_vorbereitet_laesst_sich_nicht_abschliessen_und_so_nicht_ohne_planung_oeffnen(): void
    {
        $this->signIn('admin');
        $this->post($this->url('/abschliessen'), ['confirm' => true, 'lock_version' => $this->round->lock_version])
            ->assertSessionHasErrors(['close' => 'Eine vorbereitete Einschulung lässt sich nicht abschliessen. Bitte zuerst eröffnen.']);
        $this->assertSame(RoundStatus::Draft, $this->round->refresh()->status);
        $this->post($this->url('/wieder-oeffnen'), ['confirm' => true, 'reason' => 'correction', 'lock_version' => $this->round->lock_version])
            ->assertSessionHasErrors('reopen');
        $this->assertSame(RoundStatus::Draft, $this->round->refresh()->status);
    }

    public function test_funktion_und_telefon_gehen_nicht_auf_eine_andere_person_ueber(): void
    {
        $this->signIn('editor');
        $first = User::factory()->role('secretariat')->create();
        $second = User::factory()->role('admin')->create();
        $url = $this->url('/planung/administration_contact/person');
        $this->put($url, ['contact_id' => $first->id, 'function' => 'Schulverwaltung', 'phone' => '044 000 00 00', 'lock_version' => $this->round->lock_version])->assertSessionHasNoErrors();
        $this->put($url, ['contact_id' => $second->id, 'lock_version' => $this->round->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->round->refresh();
        $this->assertSame($second->id, $this->round->administration_contact_id);
        $this->assertNull($this->round->administration_contact_function);
        $this->assertNull($this->round->administration_contact_phone);
    }

    public function test_gesperrtes_konto_gibt_funktion_und_telefon_nicht_mehr_aus_und_loeschen_laesst_nichts_stehen(): void
    {
        $person = $this->confirmPlanning($this->round);
        $this->round->forceFill(['administration_contact_function' => 'Schulverwaltung', 'administration_contact_phone' => '044 000 00 00'])->save();
        $this->confirmAs($person, 'administration_contact');
        $person->forceFill(['disabled_at' => now()])->save();

        $this->signIn('editor');
        $response = $this->get($this->url())->assertOk();
        $props = (string) json_encode($response->viewData('page')['props']['planning']['contacts'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('044 000 00 00', $props);
        $this->assertStringNotContainsString('Schulverwaltung', $props);

        $this->assertTrue(AccountDeletion::delete($person->refresh(), 'account.deleted'));
        $this->assertSame(['0'], PlanningConfirmation::query()->whereIn('point', array_keys(PlanningChecklist::CONTACTS))->get()
            ->map(fn (PlanningConfirmation $c): string => count_chars($c->fingerprint, 3))->unique()->values()->all());
        $this->assertSame(PlanningChecklist::OPEN, $this->state('administration_contact'));
    }

    public function test_person_waehlen_nur_aus_aktiven_konten_der_verwaltung_sek(): void
    {
        $this->signIn('editor');
        $staff = User::factory()->role('secretariat')->create();
        $locked = User::factory()->role('admin')->create();
        $locked->forceFill(['disabled_at' => now()])->save();
        $primary = User::factory()->role('primary_office')->make();
        $primary->forceFill(['sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();
        $emergency = User::factory()->role('emergency')->withTwoFactor()->make();
        $emergency->forceFill(['emergency_no' => 1])->save();

        // Adresse noch nicht bestätigt (#593): nicht aktiv
        $unconfirmed = User::factory()->role('editor')->create();
        $unconfirmed->forceFill(['email_unconfirmed_since' => now()])->save();

        $ids = PlanningChecklist::candidates()->pluck('id')->all();
        $this->assertContains($staff->id, $ids);
        $this->assertEmpty(array_intersect($ids, [$locked->id, $primary->id, $emergency->id, $unconfirmed->id]));

        $url = $this->url('/planung/administration_contact/person');
        foreach ([$locked, $primary, $emergency, $unconfirmed] as $user) {
            $this->put($url, ['contact_id' => $user->id, 'lock_version' => $this->round->refresh()->lock_version])->assertSessionHasErrors('contact_id');
        }
        $this->put($url, ['contact_id' => $staff->id, 'function' => str_repeat('x', 81), 'phone' => 'abc', 'lock_version' => $this->round->lock_version])->assertSessionHasErrors(['function', 'phone']);
        $this->put($url, ['contact_id' => $staff->id, 'function' => 'Schulverwaltung', 'phone' => '044 000 00 00', 'lock_version' => $this->round->lock_version])->assertSessionHasNoErrors();
        $this->assertSame($staff->id, $this->round->refresh()->administration_contact_id);

        // Historie ohne Funktion und Telefon im Klartext
        $history = (string) json_encode(DB::table(DataChanges::table())->where('subject_type', 'transition_rounds')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('administration_contact_phone', $history);
        $this->assertStringNotContainsString('044 000 00 00', $history);
        $this->assertStringNotContainsString('Schulverwaltung', $history);
        $this->assertStringNotContainsString('044 000 00 00', (string) json_encode($this->round->toArray()));
        // Auskunft der Person nennt die Angaben
        $this->assertStringContainsString('044 000 00 00', (string) json_encode(AccountDisclosure::of($staff->refresh())));
    }

    public function test_leserolle_sieht_den_stand_ohne_namen_und_aendert_nichts(): void
    {
        $person = $this->confirmPlanning($this->round);
        $this->round->forceFill(['administration_contact_function' => 'Schulverwaltung', 'administration_contact_phone' => '044 000 00 00'])->save();

        $this->signIn('reader');
        $this->assertReadOnlyWithoutNames($person);
        $this->confirm('administration_contact')->assertForbidden();
        $this->put($this->url('/planung/modell'), [])->assertForbidden();
        $this->put($this->url('/planung/technology_contact/person'), [])->assertForbidden();
        $this->post($this->url('/planung/testmail-simulieren'), [])->assertForbidden();

        $this->signIn('editor');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('planning.contacts.administration_contact.name', $person->name)
            ->where('planning.contacts.administration_contact.phone', '044 000 00 00')
            ->where('planning.editable', true));
    }

    public function test_neues_rollenmodell_namen_nur_mit_schreibrecht(): void
    {
        $person = $this->confirmPlanning($this->round);
        $this->switchOn();

        $this->login($this->account('pedagogy.principal'));
        $this->assertReadOnlyWithoutNames($person);
        $this->confirm('school_model')->assertForbidden();

        $this->login($this->account('administration.clerk'));
        PlanningConfirmation::query()->where('point', 'school_model')->delete();
        $this->confirm('school_model')->assertSessionHasNoErrors();
        $this->open()->assertForbidden();

        $this->login($this->account('administration.pupils'));
        $this->open()->assertSessionHasNoErrors();
        $this->assertSame(RoundStatus::Open, $this->round->refresh()->status);
    }

    private function assertReadOnlyWithoutNames(User $person): void
    {
        $response = $this->get($this->url())->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->has('planning.points', 5)
            ->where('planning.points.0.state', 'confirmed')
            ->missing('planning.points.0.confirmed_by')
            ->missing('planning.contacts')
            ->missing('planning.candidates')
            ->where('planning.editable', false));
        $props = (string) json_encode($response->viewData('page')['props']['planning'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($person->name, $props);
        $this->assertStringNotContainsString($person->email, $props);
        $this->assertStringNotContainsString('044 000 00 00', $props);
    }

    public function test_modell_nur_solange_vorbereitet_und_nicht_gegen_bestehende_sek_klassen(): void
    {
        $this->signIn('editor');
        $data = fn (string $divisions): array => ['divisions' => $divisions, 'subjects' => ['mathematics'], 'levels' => 'I,II', 'lock_version' => $this->round->refresh()->lock_version];
        $house = SecondarySchoolHouse::query()->forceCreate(['name' => 'Haus Ahorn', 'sort_order' => 0]);
        SecondaryClass::query()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1c', 'division' => 'C', 'sort_order' => 0]);

        $this->put($this->url('/planung/modell'), $data('A,B'))->assertSessionHasErrors('divisions');
        $this->put($this->url('/planung/modell'), $data('A,B,C'))->assertSessionHasNoErrors();
        $this->assertSame('mathematics', $this->round->refresh()->level_subjects);

        // höchstens drei Niveaufächer (#826)
        $this->put($this->url('/planung/modell'), ['subjects' => ['mathematics', 'german', 'french', 'english']] + $data('A,B,C'))->assertSessionHasErrors(['subjects' => SchoolModel::TOO_MANY_SUBJECTS]);
        $this->assertSame('mathematics', $this->round->refresh()->level_subjects);

        $this->round->forceFill(['status' => 'open'])->save();
        $this->put($this->url('/planung/modell'), $data('A,B,C'))->assertSessionHasErrors('divisions');
    }

    public function test_abgeschlossen_nur_lesen_und_wieder_oeffnen_ohne_neue_planung(): void
    {
        $this->signIn('admin');
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->confirm('school_model')->assertSessionHasErrors();
        $this->post($this->url('/wieder-oeffnen'), ['confirm' => true, 'reason' => 'correction', 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(RoundStatus::Open, $this->round->refresh()->status);
        $this->assertSame(0, PlanningConfirmation::query()->count());
    }

    public function test_testmail_simulieren_in_entwicklung_test_und_demo_nie_in_produktion(): void
    {
        $this->signIn('editor');
        foreach (['local', 'staging', 'testing'] as $environment) {
            $this->app->detectEnvironment(fn (): string => $environment);
            $this->assertTrue(PlanningChecklist::simulationAllowed(), $environment);
        }
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertFalse(PlanningChecklist::simulationAllowed());
        config(['registry.demo.enabled' => true, 'app.url' => 'http://localhost']);
        $this->assertFalse(PlanningChecklist::simulationAllowed(), 'Demo-Schalter wirkt in Produktion nicht');
        config(['registry.demo.enabled' => false]);

        // ohne Testmodus-Schalter, wie auf der lokalen Instanz (staging)
        $this->app->detectEnvironment(fn (): string => 'staging');
        $this->assertFalse(TestMode::enabled());
        $this->withoutMiddleware(PreventRequestForgery::class);
        $url = $this->url('/planung/testmail-simulieren');
        $this->post($url, ['lock_version' => $this->round->lock_version])->assertSessionHasNoErrors();
        Mail::assertNothingSent();
        $this->assertTrue(PlanningChecklist::evaluate($this->round->refresh())['mail_server']['simulated']);
        $this->confirm('mail_server')->assertSessionHasNoErrors();
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('mail_server'));

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertSame(PlanningChecklist::CHANGED, $this->state('mail_server'));
        $this->assertContains('Mailserver', PlanningChecklist::unconfirmed($this->round));
        $this->post($url, ['lock_version' => $this->round->refresh()->lock_version])->assertNotFound();

        $this->app->detectEnvironment(fn (): string => 'demo');
        config(['registry.demo.enabled' => true]);
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('mail_server'));
    }

    public function test_fest_eingestellter_versand_sagt_in_produktion_was_zu_tun_ist(): void
    {
        config(['eduksx.mail.environment' => true]);
        $this->assertTrue(MailConnections::locked());
        $missing = fn (): string => PlanningChecklist::evaluate($this->round->refresh())['mail_server']['missing'][0];
        $this->assertStringNotContainsString('Server-Einstellung', $missing());

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertStringContainsString('fest über die Server-Einstellung', $missing());
        $this->assertStringContainsString('Administration › Mail - Kommunikation', $missing());
    }

    public function test_loeschfrist_leert_personen_funktion_und_telefon(): void
    {
        $person = $this->confirmPlanning($this->round);
        $this->round->forceFill(['status' => 'open', 'administration_contact_function' => 'Schulverwaltung', 'administration_contact_phone' => '044 000 00 00'])->save();

        app(RetentionRunner::class)->run(CarbonImmutable::parse('2027-09-15'), true);

        $row = DB::table('transition_rounds')->where('id', $this->round->id)->first();
        foreach (['administration_contact_id', 'administration_contact_function', 'administration_contact_phone', 'technology_contact_id'] as $column) {
            $this->assertNull($row->{$column}, $column);
        }
        $this->assertSame(5, PlanningConfirmation::query()->whereNull('confirmed_by_id')->count());
        // ab Schulbeginn kein Vergleich mehr: der Stand bleibt, nur ohne Namen
        $this->travelTo('2027-09-15 10:00:00');
        $this->assertSame(PlanningChecklist::CONFIRMED, $this->state('administration_contact'));
        $this->assertNotNull($person->fresh());
    }

    public function test_demo_daten_haben_eine_bestaetigte_planung(): void
    {
        config(['registry.test_mode.enabled' => true, 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
        $this->round->forceFill(['school_year_start' => 2040])->save();   // Platz für die Demo-Einschulungen
        $round = DemoData::generate(7, 30);

        $this->assertSame([], PlanningChecklist::unconfirmed($round->refresh()));
    }
}
