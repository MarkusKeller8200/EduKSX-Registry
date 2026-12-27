<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Jobs\SendTransitionMail;
use App\Mail\AccountInvitationMail;
use App\Mail\DeliveryInvitationMail;
use App\Mail\Templates\MailTemplates;
use App\Models\EmailDispatch;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Delivery\InvitationText;
use App\Transition\Delivery\MunicipalityDeliveries;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * «Vorbereitung und Planung» › Schulverwaltungen (#157): Konten je Gemeinde mit Stand «offen», Einladung mit Text
 * aus der Vorlage der Einstellungen, vor dem Versand bearbeitbar; den Zugang setzt Registry immer selbst ein. Alle
 * Namen, Adressen und Daten sind erfunden.
 */
final class PrimaryOfficeInvitationTextTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'contact_email' => 'schulverwaltung@beispielhausen.example']);
    }

    /** @param  array<string, string>  $extra */
    private function invite(array $extra = []): TestResponse
    {
        return $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->municipality->id.'/einladung', $extra + [
            'name' => 'Petra Meier',
            'email' => 'p.meier@beispielhausen.example',
            'due_on' => now()->addDays(20)->toDateString(),
        ]);
    }

    public function test_seite_zeigt_konten_je_gemeinde_und_offene_gemeinden(): void
    {
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
        $user = User::factory()->make(['name' => 'Paul Muster', 'email' => 'p.muster@musterdorf.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $other->id, 'last_login_on' => today()])->save();
        $this->signIn('editor');

        $this->get('/verwaltung/schulen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schulen/index')
            ->where('round.id', $this->round->id)
            ->where('municipalities.0.name', 'Primarschule Beispielhausen')
            ->where('municipalities.0.open', true)
            ->where('municipalities.0.accounts', [])
            ->where('municipalities.1.open', false)
            ->where('municipalities.1.accounts.0.name', 'Paul Muster')
            ->where('municipalities.1.accounts.0.status', 'active')
            // Datensparsamkeit: keine Adresse und kein Anmeldedatum je Konto
            ->missing('municipalities.1.accounts.0.email')
            ->missing('municipalities.1.accounts.0.last_login_on')
            ->where('template.subject', InvitationText::DEFAULT_SUBJECT));
    }

    public function test_gesperrtes_konto_laesst_die_gemeinde_offen(): void
    {
        $user = User::factory()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $this->municipality->id, 'disabled_at' => now()])->save();
        $this->signIn('editor');

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities.0.accounts.0.status', 'disabled')
            ->where('municipalities.0.open', true));
    }

    public function test_ohne_recht_keine_seite(): void
    {
        $this->signIn('reader');

        $this->get('/verwaltung/schulen')->assertForbidden();
    }

    public function test_bearbeiteter_text_mit_platzhaltern_und_festem_zugang(): void
    {
        $this->signIn('editor');

        $this->invite([
            'subject' => 'Bitte Liste bis {frist}',
            'message' => "Hallo {name}\n\nGemeinde {gemeinde}, Frist {frist}.\n\n{zugang}\n\nGruss {schule}",
        ])->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(AccountInvitationMail::class, function (AccountInvitationMail $mail): bool {
            $due = now()->addDays(20)->format('d.m.Y');
            $this->assertSame('Bitte Liste bis '.$due, $mail->envelope()->subject);
            $mail->assertSeeInText('Hallo Petra Meier');
            $mail->assertSeeInText('Gemeinde Primarschule Beispielhausen, Frist '.$due.'.');
            $mail->assertSeeInText('/anmelden/passwort/');
            $mail->assertSeeInText('Bitte leiten Sie diese E-Mail nicht weiter');
            $mail->assertDontSeeInText('{zugang}');

            return true;
        });
    }

    public function test_vorausgefuellter_text_traegt_die_signatur_nur_einmal(): void
    {
        // Der Dialog setzt Signatur und Gemeinde schon ein (Schlusstest: Signatur stand zweimal)
        $this->signIn('editor');
        $signature = MailTemplates::secondarySignature();
        $this->assertNotSame('', $signature);
        $this->invite(['subject' => 'Liste', 'message' => "Guten Tag {name}\n\nListe der Primarschulgemeinde {gemeinde}\n\n{zugang}\n\nFreundliche Grüsse\n".$signature])->assertSessionHasNoErrors();
        $mail = Mail::sent(AccountInvitationMail::class)->first();
        $this->assertInstanceOf(AccountInvitationMail::class, $mail);
        $text = (string) view($mail->content()->text, $mail->content()->with + $mail->buildViewData())->render();
        $this->assertStringContainsString('Liste der Primarschule Beispielhausen', $text);
        $this->assertSame(1, substr_count($text, $signature));
    }

    public function test_frist_kommt_aus_dem_terminplan(): void
    {
        $this->travelTo('2027-01-15 09:00');
        $this->round->forceFill(['data_delivery_due_on' => '2027-01-27', 'submission_due_on' => '2027-03-30'])->save();
        $this->assertSame('2027-01-27', MunicipalityDeliveries::defaultDue($this->round->refresh())->toDateString());
        // Termin vorbei: bisherige Vorgabe
        $this->travelTo('2027-02-01 09:00');
        $this->assertSame('2027-03-09', MunicipalityDeliveries::defaultDue($this->round)->toDateString());
    }

    public function test_ohne_platzhalter_zugang_folgt_der_link_am_schluss(): void
    {
        $user = User::factory()->make(['name' => 'Petra Meier', 'email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $this->municipality->id, 'last_login_on' => today()])->save();
        $this->signIn('editor');

        $this->invite(['subject' => 'Liste', 'message' => 'Nur ein Satz.'])->assertSessionHasNoErrors();

        Mail::assertSent(DeliveryInvitationMail::class, function (DeliveryInvitationMail $mail): bool {
            $mail->assertSeeInOrderInText(['Nur ein Satz.', 'Zur Übersicht Ihrer Aufträge', '/primar']);

            return true;
        });
    }

    /** Ohne Text im Dialog gilt die Vorlage «Einladung Schulverwaltung Primar» aus «Mail - Kommunikation» (#315). */
    public function test_ohne_text_gilt_die_vorlage(): void
    {
        $this->signIn('editor');

        $this->invite()->assertSessionHasNoErrors();

        Mail::assertSent(AccountInvitationMail::class, function (AccountInvitationMail $mail): bool {
            $this->assertNull($mail->customText);
            $this->assertSame('Einladung: Liste der 6. Klassen bis '.now()->addDays(20)->format('d.m.Y').' (Primarschule Beispielhausen)', $mail->envelope()->subject);
            $mail->assertSeeInText('Guten Tag Petra Meier');
            $mail->assertSeeInText('/anmelden/passwort/');
            $mail->assertDontSeeInText('{');

            return true;
        });
    }

    public function test_zu_langer_text_wird_abgelehnt(): void
    {
        $this->signIn('editor');

        $this->invite(['subject' => 'Liste', 'message' => str_repeat('x', InvitationText::MAX_TEXT + 1)])
            ->assertSessionHasErrors('message');
        Mail::assertNothingSent();
    }

    public function test_wert_mit_platzhalter_zugang_verschiebt_den_link_nicht(): void
    {
        $text = InvitationText::render("A {name}\n{zugang}\nB", ['name' => '{zugang}'], 'LINK');

        // der Wert erscheint als Text, der Link genau einmal an der Stelle des Platzhalters
        $this->assertSame("A {zugang}\nLINK\nB", $text);
        $this->assertSame(1, substr_count($text, 'LINK'));
    }

    public function test_vorlage_aus_den_einstellungen(): void
    {
        $admin = $this->signIn('admin');
        app(Settings::class)->set([
            RegistrySettings::INVITATION_SUBJECT => 'Vorlage {gemeinde}',
            RegistrySettings::INVITATION_TEXT => "Zeile 1\nZeile 2 {zugang}",
        ], (string) $admin->id);
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template.subject', 'Vorlage {gemeinde}')
            ->where('template.text', "Zeile 1\nZeile 2 {zugang}"));
        // gepflegt unter «Mail - Kommunikation › Vorlagen» (#315)
        $this->get('/admin/mail/vorlagen/einladung-primar')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/mail/vorlage')
            ->where('template.subject', 'Vorlage {gemeinde}')
            ->where('template.body', "Zeile 1\nZeile 2 {zugang}")
            ->where('template.customized', true));
    }

    /** Auflage 421: eigener Text nur im verschlüsselten Versandauftrag, nie in Protokoll oder Versandtabelle. */
    public function test_eigener_text_wird_nicht_gespeichert(): void
    {
        $this->signIn('editor');
        $this->invite(['subject' => 'Geheimbetreff', 'message' => 'Geheimtext {zugang}'])->assertSessionHasNoErrors();
        $user = User::query()->where('email', 'p.meier@beispielhausen.example')->firstOrFail();
        $user->forceFill(['last_login_on' => today()])->save();
        $this->invite(['subject' => 'Geheimbetreff', 'message' => 'Geheimtext {zugang}'])->assertSessionHasNoErrors();

        Mail::assertSent(AccountInvitationMail::class);
        Mail::assertSent(DeliveryInvitationMail::class);
        $this->assertTrue((new \ReflectionClass(SendTransitionMail::class))->implementsInterface(ShouldBeEncrypted::class));
        $this->assertSame(2, EmailDispatch::query()->count());
        foreach (['email_dispatches', 'security_events'] as $table) {
            $json = json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('Geheim', $json, $table);
        }
        $this->assertStringContainsString('custom_text', json_encode(DB::table('security_events')->where('action', 'delivery.invited')->get(), JSON_THROW_ON_ERROR));
    }
}
