<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\PrimaryAccessEnd;
use App\Access\RoleRequests;
use App\Auth\TwoFactor;
use App\Mail\AccountInvitationMail;
use App\Mail\DeliveryInvitationMail;
use App\Mail\DeliveryReceivedMail;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\HomeRoute;
use App\Testing\TestMode;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Import\ImportFields;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/**
 * Schulverwaltung einer Primarschulgemeinde (#111, Entscheid Markus 2026-12-08; Auflagen 250–256, 259): Einladung durch
 * die Sek, eigenes Konto an eine Gemeinde gebunden, Upload nur der eigenen Gemeinde. Alle Namen, Adressen und Daten
 * sind erfunden.
 */
final class PrimaryOfficeTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    private SendingMunicipality $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.office_email' => 'verwaltung@sek.example']);
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'contact_email' => 'schulverwaltung@beispielhausen.example']);
        $this->other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
    }

    private function primaryOffice(?SendingMunicipality $municipality = null, string $email = 'p.meier@beispielhausen.example'): User
    {
        $user = User::factory()->withTwoFactor()->make(['email' => $email, 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => ($municipality ?? $this->municipality)->id, 'last_login_on' => today()])->save();

        return $user;
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function invite(SendingMunicipality $municipality, string $email = 'p.meier@beispielhausen.example'): TestResponse
    {
        return $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$municipality->id.'/einladung', [
            'name' => 'Petra Meier',
            'email' => $email,
            'due_on' => now()->addDays(20)->toDateString(),
        ]);
    }

    private function deliveryFor(User $user, ?SendingMunicipality $municipality = null): MunicipalityDelivery
    {
        $delivery = new MunicipalityDelivery([
            'transition_round_id' => $this->round->id,
            'sending_municipality_id' => ($municipality ?? $this->municipality)->id,
        ]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $user->id])->save();

        return $delivery;
    }

    private function csv(string ...$families): string
    {
        $lines = ['Schulhaus;Klasse;Name;Vorname;Geburtsdatum;KLP Name;KLP Vorname;KLP Telefon;KLP E-Mail;Name Mutter'];
        foreach ($families as $i => $family) {
            $lines[] = 'Schulhaus Bühl;6a;'.$family.';Lea'.$i.';12.03.2015;Kälin;Jürg;;k.kaelin@beispielhausen.example;Elternteil';
        }

        return implode("\r\n", $lines)."\r\n";
    }

    /** Upload und Zuordnung als Primar-Verwaltung; gibt den Lauf in der Vorschau zurück. */
    private function prepare(string $content): ImportRun
    {
        $location = (string) $this->post('/primar/einschulungen/'.$this->round->id.'/liste', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $content),
            // wird ignoriert: die Gemeinde kommt aus dem Konto
            'sending_municipality_id' => $this->other->id,
        ])->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#/primar/importe/([0-9a-f-]{36})/zuordnung$#', $location);
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])
            ->assertRedirect('/primar/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    public function test_einladung_oeffnet_ausgesetzten_zugang_der_gemeinde_wieder(): void
    {
        $user = $this->primaryOffice(email: 'schulverwaltung@beispielhausen.example');
        PrimaryAccessEnd::pause($user);
        $this->assertFalse($user->refresh()->isActive());

        // nur die Einladung öffnet ihn, nicht das Entsperren
        $admin = $this->signIn('admin');
        try {
            $this->unlockAccount($admin, $user);
            $this->fail('Entsperren darf nicht gehen.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ausgesetzt', $e->getMessage());
        }
        $this->signIn('editor');
        $this->invite($this->municipality, 'schulverwaltung@beispielhausen.example')->assertRedirect()->assertSessionHasNoErrors();

        // neues Konto statt des bisherigen: nichts geht auf die nächste Person über (#616)
        $this->assertNull(User::query()->find($user->id));
        $user = User::query()->where('email', 'schulverwaltung@beispielhausen.example')->sole();
        $this->assertTrue($user->isActive());
        $this->assertNull($user->primary_access_paused_at);
        $this->assertSame('Petra Meier', $user->name);
        $this->assertSame('primary_office_admin', $user->role);
        $this->assertNull($user->two_factor_secret);
        $this->assertSame(1, User::query()->where('email', 'schulverwaltung@beispielhausen.example')->count());
        // neue Person: Link zum Setzen des Passworts statt nur Hinweis auf den Auftrag
        Mail::assertSent(AccountInvitationMail::class, fn (AccountInvitationMail $mail): bool => $mail->hasTo('schulverwaltung@beispielhausen.example'));
    }

    /** #616: Rechte, Protokoll und Verweise der bisherigen Person gehen nicht auf die nächste über. */
    public function test_naechste_person_uebernimmt_weder_rechte_noch_handlungen(): void
    {
        $user = $this->primaryOffice(email: 'schulverwaltung@beispielhausen.example');
        $this->assign($user, 'primary_office');
        $earlier = TransitionRound::factory()->create(['school_year_start' => 2026]);
        $delivery = new MunicipalityDelivery;
        $delivery->forceFill(['transition_round_id' => $earlier->id, 'sending_municipality_id' => $this->municipality->id, 'due_on' => '2026-03-31',
            'invited_at' => now(), 'invited_user_id' => $user->id, 'delivered_at' => now(), 'delivered_by_id' => $user->id])->save();
        SecurityLog::step('delivery.completed', ['type' => 'account', 'id' => $user->id], 'ok', $user->organization_id, [], null, new Actor('user', $user->id));

        PrimaryAccessEnd::pause($user);
        $assignment = DB::table('access_assignments')->where('subject', $user->id)->sole();
        $this->assertSame(['revoked', 'system'], [$assignment->state, $assignment->ended_by_id]);
        $this->assertDatabaseHas('security_events', ['action' => 'access.assignment.revoked', 'target_id' => $assignment->id]);

        $this->signIn('editor');
        $this->invite($this->municipality, 'schulverwaltung@beispielhausen.example')->assertSessionHasNoErrors();
        $next = User::query()->where('email', 'schulverwaltung@beispielhausen.example')->sole();
        $this->assertNotSame($user->id, $next->id);
        $this->assertDatabaseMissing('access_assignments', ['subject' => $next->id]);
        $this->assertSame([null, null], [$delivery->refresh()->invited_user_id, $delivery->delivered_by_id]);
        $this->assertDatabaseMissing('security_events', ['actor_id' => $next->id]);
        $this->assertDatabaseMissing('security_events', ['actor_id' => $user->id]);
        $this->assertDatabaseHas('security_events', ['action' => 'primary_staff.replaced']);
    }

    public function test_neue_einladung_nimmt_die_ankuendigung_zurueck(): void
    {
        $user = $this->primaryOffice();
        $user->forceFill(['primary_access_ends_on' => today()->addDays(10)])->save();
        $this->signIn('editor');
        $this->invite($this->municipality)->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->primary_access_ends_on);
    }

    public function test_sek_laedt_ein_und_legt_ein_konto_der_gemeinde_an(): void
    {
        $this->signIn('editor');

        $this->invite($this->municipality)->assertRedirect()->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'p.meier@beispielhausen.example')->firstOrFail();
        // erste Person ohne aktiven Admin der Gemeinde wird Admin (#159 Teil A)
        $this->assertSame('primary_office_admin', $user->role);
        $this->assertSame($this->municipality->id, $user->sending_municipality_id);
        $delivery = MunicipalityDelivery::query()->firstOrFail();
        $this->assertSame($user->id, $delivery->invited_user_id);
        $this->assertNull($delivery->delivered_at);
        Mail::assertSent(AccountInvitationMail::class, function (AccountInvitationMail $mail): bool {
            $this->assertTrue($mail->hasTo('p.meier@beispielhausen.example'));
            $mail->assertSeeInText('Primarschule Beispielhausen');
            $mail->assertSeeInText('/anmelden/passwort/');
            $mail->assertSeeInText($this->round->name);

            return true;
        });
        $this->assertSame('delivery_invitation', EmailDispatch::query()->firstOrFail()->message_type);
        $this->assertTrue(DB::table('security_events')->where('action', 'delivery.invited')->exists());
        $this->assertTrue(DB::table('security_events')->where('action', 'account.created')->exists());

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.municipalities.0.delivery.invited_name', 'Petra Meier')
            ->where('municipalities.0.invite_domain', 'beispielhausen.example'));
    }

    public function test_bestehendes_konto_derselben_gemeinde_erhaelt_nur_den_lieferauftrag(): void
    {
        $user = $this->primaryOffice();
        $this->signIn('secretariat');

        $this->invite($this->municipality)->assertSessionHasNoErrors();

        $this->assertSame(1, User::query()->where('role', 'primary_office')->count());
        Mail::assertNotSent(AccountInvitationMail::class);
        Mail::assertSent(DeliveryInvitationMail::class, fn (DeliveryInvitationMail $mail): bool => $mail->hasTo($user->email) && ! $mail->reminder);
    }

    public function test_einladung_nur_an_adressen_der_gemeinde(): void
    {
        $this->signIn('editor');
        User::factory()->create(['email' => 'sek.person@beispielhausen.example', 'role' => 'editor']);
        $this->primaryOffice($this->other, 'a.muster@musterdorf.example');

        // andere Domain, Freemail, Sek-Konto, Konto einer anderen Gemeinde
        $this->invite($this->municipality, 'p.meier@musterdorf.example')->assertSessionHasErrors('email');
        $this->invite($this->municipality, 'p.meier@gmail.com')->assertSessionHasErrors('email');
        $this->invite($this->municipality, 'sek.person@beispielhausen.example')->assertSessionHasErrors('email');
        $this->invite($this->other, 'a.muster@musterdorf.example')->assertSessionHasNoErrors();
        // Subdomain ist erlaubt
        $this->invite($this->municipality, 'p.meier@schule.beispielhausen.example')->assertSessionHasNoErrors();

        // ohne Funktionsadresse bzw. mit Freemail-Funktionsadresse keine Einladung
        $this->municipality->forceFill(['contact_email' => 'beispielhausen@gmail.com'])->save();
        $this->invite($this->municipality, 'x.y@gmail.com')->assertSessionHasErrors('email');
        $this->municipality->forceFill(['contact_email' => null])->save();
        $this->invite($this->municipality, 'x.y@beispielhausen.example')->assertSessionHasErrors('email');
        // archivierte Gemeinde
        $this->other->forceFill(['archived_at' => now()])->save();
        $this->invite($this->other, 'b.muster@musterdorf.example')->assertSessionHasErrors('email');
    }

    public function test_einladen_braucht_recht_offene_einschulung_und_frischen_zweiten_faktor(): void
    {
        $this->signIn('reader');
        $this->invite($this->municipality)->assertForbidden();

        $this->signIn('school_head');
        $this->invite($this->municipality)->assertForbidden();

        // editor ohne frische Bestätigung: Bestätigung ausserhalb der Administration (Auflage 252)
        $editor = User::factory()->role('editor')->withTwoFactor()->create();
        $this->actingAs($editor)->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->invite($this->municipality)->assertRedirect('/bestaetigen');
        $this->get('/bestaetigen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/bestaetigen')->where('action', '/bestaetigen')->where('layout', 'admin'));

        $this->signIn('editor');
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->invite($this->municipality)->assertSessionHasErrors('delivery');
        $this->assertSame(0, MunicipalityDelivery::query()->count());
    }

    public function test_primar_verwaltung_sieht_nur_die_eigene_startseite(): void
    {
        $user = $this->primaryOffice();
        $this->deliveryFor($user);
        $this->actAs($user);

        $this->assertSame(route('primar.index'), HomeRoute::for($user));
        $this->get('/primar')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/start')
            ->where('municipality', 'Primarschule Beispielhausen')
            ->has('deliveries', 1)
            ->where('deliveries.0.round.id', $this->round->id));

        // keine Verwaltung Sek, keine Administration, kein Import der Sek (Auflage 250)
        $this->get('/verwaltung/einschulungen')->assertForbidden();
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertForbidden();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/import')->assertForbidden();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertForbidden();
        $this->get('/verwaltung/schullaufbahn')->assertForbidden();
        $this->get('/admin')->assertForbidden();
        $this->invite($this->municipality)->assertForbidden();

        // Sek-Konten sehen /primar nicht
        $this->signIn('admin');
        $this->get('/primar')->assertForbidden();
    }

    public function test_upload_der_eigenen_gemeinde_bis_geliefert(): void
    {
        $user = $this->primaryOffice();
        $delivery = $this->deliveryFor($user);
        $this->actAs($user);

        $this->get('/primar/einschulungen/'.$this->round->id.'/liste')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/create')
            ->where('fixedMunicipality', 'Primarschule Beispielhausen')
            ->where('layout', 'primary')
            ->where('municipalities', []));

        $run = $this->prepare($this->csv('Bärtschi', 'Testerin'));
        $this->assertSame($this->municipality->id, $run->sending_municipality_id);
        $this->get('/primar/importe/'.$run->id.'/vorschau')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/preview')
            ->where('layout', 'primary')
            ->where('urls.apply', '/primar/importe/'.$run->id.'/uebernehmen')
            ->where('summary.valid', 2));
        $this->assertTrue(DB::table('security_events')->where('action', 'delivery.preview_read')->exists());

        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertRedirect('/primar/importe/'.$run->id.'/ergebnis');

        $this->assertSame(2, TransitionStudent::query()->count());
        $delivery->refresh();
        $this->assertNotNull($delivery->delivered_at);
        $this->assertSame($run->id, $delivery->import_run_id);
        $this->assertSame($user->id, $delivery->delivered_by_id);
        Mail::assertSent(DeliveryReceivedMail::class, function (DeliveryReceivedMail $mail): bool {
            $this->assertTrue($mail->hasTo('verwaltung@sek.example'));
            $this->assertSame(1, $mail->classes);
            $this->assertSame(2, $mail->students);
            $this->assertStringEndsWith('/pruefliste', $mail->link);
            $mail->assertDontSeeInText('Bärtschi');
            $mail->assertDontSeeInText('Kälin');

            return true;
        });
        $this->assertSame('delivery_received', EmailDispatch::query()->where('message_type', 'delivery_received')->value('message_type'));

        // Sek sieht «geliefert» je Gemeinde
        $this->signIn('editor');
        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.municipalities.0.name', 'Primarschule Beispielhausen')
            ->where('lists.municipalities.0.delivery.delivered_on', now()->toDateString())
            ->where('lists.municipalities.0.students_count', 2));
    }

    /** Auflage 1532: Endet der Zugang zwischen Prüfung und Übernahme, wird nichts übernommen. */
    public function test_ende_des_zugangs_waehrend_der_uebernahme(): void
    {
        $user = $this->primaryOffice();
        $delivery = $this->deliveryFor($user);
        $this->actAs($user);
        $run = $this->prepare($this->csv('Bärtschi'));

        $ended = false;
        DB::listen(function (QueryExecuted $query) use ($delivery, &$ended): void {
            // erste Abfrage nach der Prüfung des Laufs: Sperre der Einschulung in der Transaktion
            if (! $ended && DB::transactionLevel() > 1 && str_contains($query->sql, 'from "transition_rounds"')) {
                $ended = true;
                DB::table('municipality_deliveries')->where('id', $delivery->id)->update(['ended_at' => now()]);
            }
        });
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertNotFound();

        $this->assertTrue($ended);
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertNull($delivery->refresh()->delivered_at);
    }

    public function test_erneuter_upload_ueberschreibt_bestehende_kinder_nicht(): void
    {
        $user = $this->primaryOffice();
        $this->deliveryFor($user);
        $this->actAs($user);
        $run = $this->prepare($this->csv('Bärtschi'));
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertRedirect('/primar/importe/'.$run->id.'/ergebnis');
        $student = TransitionStudent::query()->firstOrFail();
        $student->forceFill(['given_name' => 'Geprüft'])->save();

        // gleiche Person in der neuen Datei: Dublette «existing», wird nicht übernommen (Auflage 259)
        $second = $this->prepare(implode("\r\n", [
            'Schulhaus;Klasse;Name;Vorname;Geburtsdatum;KLP Name;KLP Vorname;KLP Telefon;KLP E-Mail',
            'Schulhaus Bühl;6a;Bärtschi;Geprüft;12.03.2015;Kälin;Jürg;;k.kaelin@beispielhausen.example',
        ])."\r\n");
        // schon vorhandene Kinder lassen sich nicht als eigenes Kind importieren
        $this->post('/primar/importe/'.$second->id.'/entscheid', ['row' => $second->rows()->value('id'), 'resolution' => 'include'])->assertSessionHasErrors('row');
        $this->post('/primar/importe/'.$second->id.'/uebernehmen')->assertRedirect('/primar/importe/'.$second->id.'/ergebnis');
        $this->assertSame(1, TransitionStudent::query()->count());
        $this->assertSame('Geprüft', $student->refresh()->given_name);
    }

    public function test_lauf_einer_anderen_gemeinde_oder_der_sek_ist_nicht_erreichbar(): void
    {
        $own = $this->primaryOffice();
        $this->deliveryFor($own);
        $foreign = $this->primaryOffice($this->other, 'a.muster@musterdorf.example');
        $this->deliveryFor($foreign, $this->other);

        $this->actAs($foreign);
        $run = $this->prepare($this->csv('Muster'));

        $this->actAs($own);
        foreach (['zuordnung', 'vorschau', 'fehler.csv'] as $step) {
            $this->get('/primar/importe/'.$run->id.'/'.$step)->assertNotFound();
        }
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => []])->assertNotFound();
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertNotFound();
        $this->post('/primar/importe/'.$run->id.'/verwerfen')->assertNotFound();
        $this->assertSame(0, TransitionStudent::query()->count());

        // Lauf der Sek für die eigene Gemeinde: nicht über /primar
        $this->signIn('editor');
        $location = (string) $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $this->csv('Sek')),
            'sending_municipality_id' => $this->municipality->id,
        ])->headers->get('Location');
        $sekRun = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->actAs($own);
        $this->get('/primar/importe/'.$sekRun->id.'/zuordnung')->assertNotFound();
    }

    public function test_ohne_lieferauftrag_oder_nach_abschluss_kein_upload(): void
    {
        $user = $this->primaryOffice();
        $this->actAs($user);
        $this->get('/primar/einschulungen/'.$this->round->id.'/liste')->assertNotFound();

        $delivery = $this->deliveryFor($user);
        $this->get('/primar/einschulungen/'.$this->round->id.'/liste')->assertOk();
        $run = $this->prepare($this->csv('Bärtschi'));

        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->get('/primar/einschulungen/'.$this->round->id.'/liste')->assertNotFound();
        $this->get('/primar/importe/'.$run->id.'/vorschau')->assertNotFound();
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page->has('deliveries', 0));

        // archivierte Gemeinde
        $this->round->forceFill(['status' => 'open', 'closed_at' => null])->save();
        $this->municipality->refresh()->forceFill(['archived_at' => now()])->save();
        $this->get('/primar/importe/'.$run->id.'/vorschau')->assertNotFound();
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page->where('municipality', null)->has('deliveries', 0));
        $this->assertNull($delivery->refresh()->delivered_at);
    }

    public function test_rolle_nur_ueber_die_einladung(): void
    {
        $admin = $this->signIn('admin');
        $primary = $this->primaryOffice();
        $editor = User::factory()->role('editor')->create();

        // weder anlegen noch Rollenwechsel hin oder weg noch Antrag (Auflage 253)
        $this->post('/admin/benutzer', ['name' => 'X Y', 'email' => 'x.y@example.org', 'role' => 'primary_office'])->assertSessionHasErrors('role');
        $this->put('/admin/benutzer/'.$editor->id.'/rolle', ['role' => 'primary_office'])->assertSessionHasErrors('role');
        $this->put('/admin/benutzer/'.$primary->id.'/rolle', ['role' => 'editor'])->assertSessionHasErrors('role');
        $this->assertSame('primary_office', $primary->refresh()->role);
        try {
            app(RoleRequests::class)->request($admin, $primary, 'admin', 'GN-2026-1');
            $this->fail('Antrag für ein Primar-Konto darf nicht möglich sein.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }
        try {
            app(AccountAdministration::class)->create($admin, 'X Y', 'x.y@example.org', 'primary_office');
            $this->fail('Anlegen mit primary_office darf nicht möglich sein.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role', $e->errors());
        }

        // Liste der Administration zeigt die Gemeinde
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users', fn ($users): bool => collect($users)->contains(fn (array $u): bool => $u['role_label'] === 'Schulverwaltung Primarschule – Primarschule Beispielhausen' && $u['role_fixed'] === true)));
    }

    public function test_datenbank_verlangt_gemeinde_genau_bei_primary_office(): void
    {
        $this->expectException(QueryException::class);
        User::factory()->create(['role' => 'primary_office']);
    }

    public function test_datenbank_verbietet_gemeinde_bei_rollen_der_sek(): void
    {
        $user = User::factory()->role('editor')->create();
        $this->expectException(QueryException::class);
        $user->forceFill(['sending_municipality_id' => $this->municipality->id])->save();
    }

    /** Vor der ersten Anmeldung enthält die Erinnerung einen neuen Passwortlink: frischer zweiter Faktor wie beim Einladen (#590). */
    public function test_erinnern_mit_passwortlink_nur_mit_frischem_zweitem_faktor(): void
    {
        $user = $this->primaryOffice();
        $user->forceFill(['last_login_on' => null])->save();
        $delivery = $this->deliveryFor($user);
        $this->signIn('editor');
        $url = '/verwaltung/lieferungen/'.$delivery->id.'/erinnerung';

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->post($url)->assertRedirect('/bestaetigen');
        $this->assertSame(0, EmailDispatch::query()->count());

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'delivery_reminder')->count());
    }

    public function test_erinnern_einmal_am_tag_an_die_eingeladene_person(): void
    {
        $user = $this->primaryOffice();
        $delivery = $this->deliveryFor($user);
        $this->signIn('editor');
        // Erinnern und Frist ändern ohne erneuten Code (#590)
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(3)->getTimestamp()]);

        $this->post('/verwaltung/lieferungen/'.$delivery->id.'/erinnerung')->assertRedirect(url('/'))->assertSessionHasNoErrors();
        Mail::assertSent(DeliveryInvitationMail::class, fn (DeliveryInvitationMail $mail): bool => $mail->hasTo($user->email) && $mail->reminder);
        $this->post('/verwaltung/lieferungen/'.$delivery->id.'/erinnerung')->assertSessionHasErrors('delivery');
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'delivery_reminder')->count());

        $this->put('/verwaltung/lieferungen/'.$delivery->id.'/frist', ['due_on' => now()->addDays(30)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(30)->toDateString(), $delivery->refresh()->due_on->toDateString());
        $this->put('/verwaltung/lieferungen/'.$delivery->id.'/frist', ['due_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('due_on');
    }

    public function test_erinnerung_kommt_vor_der_frist_von_selbst(): void
    {
        $user = $this->primaryOffice();
        $user->forceFill(['last_login_on' => today()])->save();
        $delivery = $this->deliveryFor($user);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now()->subDays(5)])->save();
        $round = $delivery->round;
        $round->forceFill(['reminder_days_before' => 5])->save();
        $deliveries = app(MunicipalityDeliveries::class);

        $this->assertSame(0, $deliveries->remindDue($round));
        $this->travel(6)->days();
        $this->assertSame(1, $deliveries->remindDue($round));
        Mail::assertSent(DeliveryInvitationMail::class, fn (DeliveryInvitationMail $mail): bool => $mail->hasTo($user->email) && $mail->reminder);
        // höchstens einmal je Frist
        $this->travel(1)->days();
        $this->assertSame(0, $deliveries->remindDue($round));

        // nie angemeldet, geliefert oder Frist vorbei: keine Mail
        $delivery->refresh()->forceFill(['last_reminded_at' => null])->save();
        $user->forceFill(['last_login_on' => null])->save();
        $this->assertSame(0, $deliveries->remindDue($round));
        $user->forceFill(['last_login_on' => today()])->save();
        $delivery->forceFill(['delivered_at' => now()])->save();
        $this->assertSame(0, $deliveries->remindDue($round));
        $delivery->forceFill(['delivered_at' => null])->save();
        $this->travel(10)->days();
        $this->assertSame(0, $deliveries->remindDue($round));
    }

    public function test_archivieren_der_gemeinde_sperrt_ihre_konten(): void
    {
        $user = $this->primaryOffice();
        $this->signIn('admin');
        $this->municipality->refresh();

        $this->put('/verwaltung/schulen/'.$this->municipality->id, [
            'name' => $this->municipality->name,
            'contact_email' => $this->municipality->contact_email,
            'contact_phone' => null,
            'has_agreement' => false,
            'archived' => true,
            'sort_order' => 0,
            'lock_version' => $this->municipality->lock_version,
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($user->refresh()->disabled_at);
        // Löschen nicht möglich, solange ein Konto an der Gemeinde hängt
        $this->delete('/verwaltung/schulen/'.$this->municipality->id)->assertSessionHasErrors('municipality');
    }

    public function test_ohne_erste_anmeldung_erhaelt_die_person_wieder_den_link_zum_passwort(): void
    {
        $user = $this->primaryOffice();
        $user->forceFill(['last_login_on' => null])->save();
        $this->signIn('editor');

        $this->invite($this->municipality)->assertSessionHasNoErrors();
        Mail::assertSent(AccountInvitationMail::class, fn (AccountInvitationMail $mail): bool => $mail->hasTo($user->email));
        Mail::assertNotSent(DeliveryInvitationMail::class);

        $user->forceFill(['last_login_on' => today()])->save();
        $this->invite($this->municipality)->assertSessionHasNoErrors();
        Mail::assertSent(DeliveryInvitationMail::class);
    }

    public function test_administration_aendert_adresse_nur_in_der_domain_der_gemeinde(): void
    {
        $user = $this->primaryOffice();
        $this->signIn('admin');

        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => 'p.meier@gmail.com'])->assertSessionHasErrors('email');
        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => 'p.meier@musterdorf.example'])->assertSessionHasErrors('email');
        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => 'petra.meier@beispielhausen.example'])->assertSessionHasNoErrors();
        $this->assertSame('petra.meier@beispielhausen.example', $user->refresh()->email);
    }

    public function test_testperson_der_primar_verwaltung_an_der_ersten_gemeinde(): void
    {
        $persona = collect(TestMode::personas())->firstWhere('role', 'primary_office');
        $this->assertInstanceOf(User::class, $persona);
        $this->assertNotNull($persona->sending_municipality_id);
    }
}
