<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\PrimaryStaff;
use App\Auth\TwoFactor;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\PrimaryPasswordResetMail;
use App\Mail\PrimaryStaffPendingMail;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/**
 * Personen der Schulverwaltung einer Primarschulgemeinde (#159 Teil A, Auflagen 430–436): Primar-Admin erfasst
 * Personen der eigenen Gemeinde, die Sek bestätigt oder lehnt ab und setzt bzw. entzieht Admin. Alle Namen, Adressen
 * und Daten sind erfunden.
 */
final class PrimaryStaffTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = 'Notiz-Erfunden-7Q';

    private SendingMunicipality $municipality;

    private SendingMunicipality $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.office_email' => 'verwaltung@sek.example']);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'contact_email' => 'schulverwaltung@beispielhausen.example']);
        $this->other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
    }

    private function person(string $email, string $role = 'primary_office', ?SendingMunicipality $municipality = null, bool $confirmed = true): User
    {
        $user = User::factory()->withTwoFactor()->make(['email' => $email, 'name' => 'Erika Beispiel', 'role' => $role]);
        $user->forceFill([
            'sending_municipality_id' => ($municipality ?? $this->municipality)->id,
            'last_login_on' => $confirmed ? today() : null,
            'disabled_at' => $confirmed ? null : now(),
        ])->save();
        $profile = new PrimaryOfficeProfile(['given_name' => 'Erika', 'family_name' => 'Beispiel']);
        $profile->forceFill(['user_id' => $user->id, 'confirmed_at' => $confirmed ? now() : null])->save();

        return $user;
    }

    private function admin(): User
    {
        return $this->person('admin@beispielhausen.example', 'primary_office_admin');
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    /** @param  array<string, string>  $extra */
    private function createPerson(array $extra = []): TestResponse
    {
        return $this->post('/primar/gemeinde/personen', $extra + [
            'given_name' => 'Nora',
            'family_name' => 'Muster',
            'email' => 'n.muster@beispielhausen.example',
            'function_title' => 'Schulsekretariat',
            'contact_for' => 'Übertritt Sek',
            'phone_direct' => '000 000 00 01',
            'note' => self::NOTE,
        ]);
    }

    public function test_checks_der_datenbank(): void
    {
        $user = User::factory()->make(['email' => 'x@beispielhausen.example', 'role' => 'primary_office_admin']);
        try {
            DB::transaction(fn () => $user->save());
            $this->fail('primary_office_admin ohne Gemeinde gespeichert');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $person = $this->person('y@beispielhausen.example');
        foreach ([
            ['note' => str_repeat('a', 201)],
            ['given_name' => str_repeat('a', 60), 'family_name' => str_repeat('b', 60)],
            ['confirmed_at' => null, 'confirmed_by_id' => $person->id],
            ['phone_direct' => '1'],
        ] as $values) {
            try {
                DB::transaction(fn () => DB::table('primary_office_profiles')->where('user_id', $person->id)->update($values));
                $this->fail('CHECK verletzt, aber gespeichert: '.implode(',', array_keys($values)));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_migration_uebernimmt_bestehende_konten_als_bestaetigt(): void
    {
        $user = User::factory()->make(['email' => 'alt@beispielhausen.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $this->municipality->id, 'created_at' => now()->subYear()])->save();
        Schema::drop('primary_office_profiles');

        $migration = require database_path('migrations/2026_12_11_020200_create_primary_office_profiles.php');
        if (! $migration instanceof Migration || ! method_exists($migration, 'up')) {
            $this->fail('Migration nicht gefunden.');
        }
        $migration->up();

        $profile = PrimaryOfficeProfile::query()->findOrFail($user->id);
        $this->assertTrue($profile->isConfirmed());
        $this->assertSame($user->created_at?->toDateString(), $profile->confirmed_at?->toDateString());
        // keine automatische Admin-Vergabe (Auflage 435)
        $this->assertSame('primary_office', $user->refresh()->role);
    }

    public function test_admin_erfasst_person_gesperrt_ohne_mail_an_die_person(): void
    {
        $this->actAs($this->admin());

        $this->createPerson()->assertRedirect()->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'n.muster@beispielhausen.example')->firstOrFail();
        $this->assertSame('primary_office', $user->role);
        $this->assertSame('Nora Muster', $user->name);
        $this->assertSame($this->municipality->id, $user->sending_municipality_id);
        $this->assertFalse($user->isActive());
        $this->assertNull($user->primaryProfile?->confirmed_at);
        Mail::assertNotQueued(AccountInvitationMail::class);
        Mail::assertQueued(PrimaryStaffPendingMail::class, function (PrimaryStaffPendingMail $mail): bool {
            $this->assertTrue($mail->hasTo('verwaltung@sek.example'));
            $mail->assertDontSeeInText('Nora');
            $mail->assertDontSeeInText(self::NOTE);

            return $mail->municipality === 'Primarschule Beispielhausen';
        });
        // wartend: weder entsperren noch Einladung über die Administration
        $sek = User::factory()->role('admin')->create();
        $this->expectException(ValidationException::class);
        app(AccountAdministration::class)->enable($sek, $user);
    }

    public function test_nur_adressen_der_domain_der_gemeinde(): void
    {
        $this->actAs($this->admin());

        $this->createPerson(['email' => 'n.muster@musterdorf.example'])->assertSessionHasErrors('email');
        $this->createPerson(['email' => 'n.muster@gmail.com'])->assertSessionHasErrors('email');
        $this->assertFalse(User::query()->where('email', 'like', 'n.muster@%')->exists());
    }

    public function test_sek_bestaetigt_und_sendet_einladung(): void
    {
        $pending = $this->person('n.muster@beispielhausen.example', confirmed: false);
        $editor = $this->signIn('editor');

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities.0.accounts.0.status', 'pending')
            ->where('municipalities.0.accounts.0.email', 'n.muster@beispielhausen.example')
            ->where('municipalities.0.open', true)
            ->where('municipalities.0.will_be_admin', true));

        $this->post('/verwaltung/schulen/konten/'.$pending->id.'/bestaetigen')->assertRedirect()->assertSessionHasNoErrors();

        $pending->refresh();
        $this->assertTrue($pending->isActive());
        $this->assertSame($editor->id, $pending->primaryProfile?->confirmed_by_id);
        Mail::assertQueued(AccountInvitationMail::class, fn (AccountInvitationMail $mail): bool => $mail->hasTo('n.muster@beispielhausen.example'));
        $this->assertTrue(DB::table('security_events')->where('action', 'primary_staff.confirmed')->exists());

        // bestätigte Konten zeigen keine E-Mail (Auflage 430)
        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities.0.accounts.0.status', 'invited')
            ->missing('municipalities.0.accounts.0.email'));
    }

    public function test_sek_lehnt_ab_und_loescht(): void
    {
        $pending = $this->person('n.muster@beispielhausen.example', confirmed: false);
        $this->signIn('editor');

        $this->post('/verwaltung/schulen/konten/'.$pending->id.'/ablehnen')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull(User::query()->find($pending->id));
        $this->assertNull(PrimaryOfficeProfile::query()->find($pending->id));
        Mail::assertNothingQueued();
    }

    public function test_bestaetigte_person_laesst_sich_nicht_ablehnen(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $this->signIn('editor');

        $this->post('/verwaltung/schulen/konten/'.$person->id.'/ablehnen')->assertSessionHasErrors('account');
        $this->assertNotNull(User::query()->find($person->id));
    }

    public function test_gleichzeitig_bestaetigt_wird_nicht_mehr_abgelehnt(): void
    {
        $pending = $this->person('n.muster@beispielhausen.example', confirmed: false);
        $sek = User::factory()->role('editor')->withTwoFactor()->create();
        // Stand der zweiten Anfrage: vor der Bestätigung gelesen, Konto noch «wartend»
        $stale = User::query()->with('primaryProfile')->findOrFail($pending->id);
        $staff = app(PrimaryStaff::class);

        $staff->confirm($sek, $pending);
        try {
            $staff->reject($sek, $stale);
            $this->fail('bestätigtes Konto abgelehnt');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('account', $e->errors());
        }

        $this->assertTrue($pending->refresh()->isActive());
        $this->assertTrue((bool) $pending->primaryProfile?->isConfirmed());
        $this->assertFalse(DB::table('security_events')->where('action', 'primary_staff.rejected')->exists());
    }

    public function test_gleichzeitig_abgelehnt_wird_nicht_mehr_bestaetigt(): void
    {
        $pending = $this->person('n.muster@beispielhausen.example', confirmed: false);
        $sek = User::factory()->role('editor')->withTwoFactor()->create();
        $stale = User::query()->with('primaryProfile')->findOrFail($pending->id);
        $staff = app(PrimaryStaff::class);

        $staff->reject($sek, $pending);
        foreach (['confirm', 'reject'] as $step) {
            try {
                $staff->{$step}($sek, $stale);
                $this->fail($step.' auf ein gelöschtes Konto');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('inzwischen gelöscht', $e->errors()['account'][0]);
            }
        }

        Mail::assertNotQueued(AccountInvitationMail::class);
        $this->assertSame(1, DB::table('security_events')->where('action', 'primary_staff.rejected')->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'primary_staff.confirmed')->exists());
    }

    public function test_bearbeiten_ohne_email_und_notiz_nicht_im_protokoll(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $this->actAs($this->admin());

        $this->put('/primar/gemeinde/personen/'.$person->id, [
            'given_name' => 'Nora',
            'family_name' => 'Beispiel-Muster',
            'email' => 'neu@beispielhausen.example',
            'note' => self::NOTE,
            'lock_version' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $person->refresh();
        $this->assertSame('n.muster@beispielhausen.example', $person->email);
        $this->assertSame('Nora Beispiel-Muster', $person->name);
        $this->assertSame(self::NOTE, $person->primaryProfile?->note);
        $events = json_encode(DB::table('security_events')->get(), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('primary_staff.updated', $events);
        $this->assertStringContainsString('note', $events);
        $this->assertStringNotContainsString(self::NOTE, $events);
        $this->assertStringNotContainsString('Beispiel-Muster', $events);
    }

    public function test_passwort_zuruecksetzen_behaelt_den_zweiten_faktor(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $secret = $person->two_factor_secret;
        $hash = $person->password;
        $this->actAs($this->admin());

        $this->post('/primar/gemeinde/personen/'.$person->id.'/passwort')->assertRedirect()->assertSessionHasNoErrors();

        $person->refresh();
        $this->assertNotSame($hash, $person->password);
        $this->assertSame($secret, $person->two_factor_secret);
        $this->assertNotNull($person->two_factor_confirmed_at);
        Mail::assertQueued(PrimaryPasswordResetMail::class, function (PrimaryPasswordResetMail $mail): bool {
            $mail->assertSeeInText('zurückgesetzt durch die Schulverwaltung Ihrer Schulgemeinde');
            $mail->assertSeeInText('/anmelden/passwort/');

            return $mail->hasTo('n.muster@beispielhausen.example');
        });
    }

    public function test_passwort_nicht_fuer_sich_selbst_und_nicht_bei_wartenden(): void
    {
        $admin = $this->admin();
        $pending = $this->person('n.muster@beispielhausen.example', confirmed: false);
        $this->actAs($admin);

        $this->post('/primar/gemeinde/personen/'.$admin->id.'/passwort')->assertSessionHasErrors('account');
        $this->post('/primar/gemeinde/personen/'.$pending->id.'/passwort')->assertSessionHasErrors('account');
        Mail::assertNotQueued(PrimaryPasswordResetMail::class);
    }

    public function test_fremde_gemeinde_ergibt_404(): void
    {
        $foreign = $this->person('p.muster@musterdorf.example', municipality: $this->other);
        $this->actAs($this->admin());

        $this->put('/primar/gemeinde/personen/'.$foreign->id, ['given_name' => 'X', 'family_name' => 'Y'])->assertNotFound();
        $this->post('/primar/gemeinde/personen/'.$foreign->id.'/passwort')->assertNotFound();
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/gemeinde')
            ->where('can_manage', true)
            ->has('people', 1));
        $this->assertSame('Erika Beispiel', $foreign->refresh()->name);
    }

    public function test_primar_ohne_admin_nur_lesend(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $this->person('o.muster@beispielhausen.example');
        $this->actAs($person);

        $this->get('/primar/gemeinde')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/gemeinde')
            ->where('municipality.name', 'Primarschule Beispielhausen')
            ->where('can_manage', false)
            ->has('people', 2));
        $this->createPerson()->assertForbidden();
        $this->post('/primar/gemeinde/personen/'.$person->id.'/passwort')->assertForbidden();
    }

    public function test_admin_setzt_nur_die_sek(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $admin = $this->admin();
        $this->actAs($admin);

        $this->put('/verwaltung/schulen/konten/'.$person->id.'/admin', ['admin' => true])->assertForbidden();
        $this->put('/primar/gemeinde/personen/'.$person->id, ['given_name' => 'Nora', 'family_name' => 'Muster', 'role' => 'primary_office_admin'])->assertSessionHasNoErrors();
        $this->assertSame('primary_office', $person->refresh()->role);

        $this->signIn('editor');
        $this->put('/verwaltung/schulen/konten/'.$person->id.'/admin', ['admin' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('primary_office_admin', $person->refresh()->role);
        $this->put('/verwaltung/schulen/konten/'.$admin->id.'/admin', ['admin' => false])->assertSessionHasNoErrors();
        $this->assertSame('primary_office', $admin->refresh()->role);
        Mail::assertQueued(AccountNoticeMail::class, 2);
        $this->assertSame(1, DB::table('security_events')->where('action', 'primary_staff.admin_revoked')->count());
    }

    public function test_einladung_durch_sek_macht_admin_nur_ohne_aktiven_admin(): void
    {
        $this->admin();
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->signIn('editor');

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities.0.will_be_admin', false));
        $this->post('/verwaltung/einschulungen/'.$round->id.'/gemeinden/'.$this->municipality->id.'/einladung', [
            'name' => 'Petra Meier',
            'email' => 'p.meier@beispielhausen.example',
            'due_on' => now()->addDays(20)->toDateString(),
        ])->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'p.meier@beispielhausen.example')->firstOrFail();
        $this->assertSame('primary_office', $user->role);
        $this->assertTrue((bool) $user->primaryProfile?->isConfirmed());
    }

    public function test_rollenwechsel_in_der_administration_bleibt_gesperrt(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $sek = User::factory()->role('admin')->create();

        $this->expectException(ValidationException::class);
        app(AccountAdministration::class)->changeRole($sek, $person, 'primary_office_admin');
    }

    public function test_unbestaetigte_personen_nach_30_tagen_geloescht(): void
    {
        $old = $this->person('alt@beispielhausen.example', confirmed: false);
        DB::table('primary_office_profiles')->where('user_id', $old->id)->update(['created_at' => now()->subDays(31)]);
        $fresh = $this->person('neu@beispielhausen.example', confirmed: false);
        $confirmed = $this->person('aktiv@beispielhausen.example');
        DB::table('primary_office_profiles')->where('user_id', $confirmed->id)->update(['created_at' => now()->subDays(90)]);

        $this->artisan('registry:primar-personen-aufraeumen')->assertSuccessful();

        $this->assertNull(User::query()->find($old->id));
        $this->assertNotNull(User::query()->find($fresh->id));
        $this->assertNotNull(User::query()->find($confirmed->id));
    }

    public function test_loeschlauf_prueft_nach_der_sperre_und_laeuft_nach_einem_fehler_weiter(): void
    {
        $people = [];
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $people[] = $this->person($name.'@beispielhausen.example', confirmed: false);
        }
        DB::table('primary_office_profiles')->update(['created_at' => now()->subDays(31)]);
        // der Lauf hat alle vier gelesen: Das erste Löschen scheitert, beim zweiten wird ein weiteres Konto bestätigt
        $order = [];
        $confirmed = null;
        User::deleting(function (User $user) use (&$order, &$confirmed, $people): void {
            $order[] = $user->id;
            if (count($order) === 1) {
                throw new RuntimeException('Erfundener Fehler mit '.$user->email);
            }
            if ($confirmed === null) {
                $confirmed = collect($people)->pluck('id')->diff($order)->first();
                DB::table('primary_office_profiles')->where('user_id', $confirmed)->update(['confirmed_at' => now()]);
            }
        });
        Log::spy();

        $this->artisan('registry:primar-personen-aufraeumen')
            ->expectsOutputToContain('Unbestätigte Personen gelöscht: 2.')
            ->expectsOutputToContain('Nicht gelöscht wegen eines Fehlers: 1.')
            ->assertFailed();

        $this->assertEqualsCanonicalizing([$order[0], $confirmed], User::query()->whereIn('id', collect($people)->pluck('id'))->pluck('id')->all());
        Log::shouldHaveReceived('error')->once()->with('registry.primary_staff.purge_failed', ['exception' => RuntimeException::class]);
        $this->assertSame(2, DB::table('security_events')->where('action', 'primary_staff.expired')->count());
    }

    public function test_ohne_frischen_zweiten_faktor_keine_aenderung(): void
    {
        $person = $this->person('n.muster@beispielhausen.example');
        $pending = $this->person('w.wartet@beispielhausen.example', confirmed: false);
        // angemeldet mit zweitem Faktor, aber nicht mehr frisch
        $stale = [TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()];
        $this->actingAs($this->admin())->withSession($stale);

        $this->createPerson()->assertRedirect('/bestaetigen');
        $this->post('/primar/gemeinde/personen/'.$person->id.'/passwort')->assertRedirect('/bestaetigen');

        $this->actingAs(User::factory()->role('editor')->withTwoFactor()->create())->withSession($stale);
        $this->post('/verwaltung/schulen/konten/'.$pending->id.'/bestaetigen')->assertRedirect('/bestaetigen');
        $this->put('/verwaltung/schulen/konten/'.$person->id.'/admin', ['admin' => true])->assertRedirect('/bestaetigen');
        $this->assertSame('primary_office', $person->refresh()->role);
        $this->assertNotNull($pending->refresh()->disabled_at);
        Mail::assertNothingQueued();
    }
}
