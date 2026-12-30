<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Mail\DeliveryReceivedMail;
use App\Mail\InvitationMail;
use App\Mail\ParentAccessMail;
use App\Mail\ParentConfirmMail;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Standards\StandardCatalog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › «Mail - Kommunikation» (#315): Vorlagen je Mail mit Platzhaltern und Vorschau, Signatur der Sek für
 * Einladungen und Mails ohne Gemeinde, Signatur der Schulverwaltung Primar für Mails zu ihrer Gemeinde.
 */
final class MailCommunicationTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/admin/mail/verbindungen', '/admin/mail/versand', '/admin/mail/vorlagen', '/admin/mail/vorlagen/anmeldecode'];

    private function fresh(): void
    {
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function invitation(): InvitationMail
    {
        return new InvitationMail('Erika Muster', '6a', 'Schulhaus Linde', 'https://registry.schule.example/x', '31.03.2027', '30.04.2027');
    }

    public function test_rechte(): void
    {
        foreach ([...self::PAGES, '/admin/mail/protokoll'] as $path) {
            $this->get($path)->assertRedirect('/anmelden');
        }
        foreach (['reader', 'editor', 'secretariat', 'special_needs', 'school_head'] as $role) {
            $this->signIn($role);
            foreach (self::PAGES as $path) {
                $this->get($path)->assertForbidden();
            }
            $this->put('/admin/mail/vorlagen/anmeldecode/standard', ['subject' => 'x', 'body' => 'y'])->assertForbidden();
            $this->put('/admin/mail/signatur', ['signature' => 'x'])->assertForbidden();
        }
        $this->get('/admin/mail/protokoll')->assertForbidden();

        $this->signIn('admin');
        $this->get('/admin/mail')->assertRedirect('/admin/mail/verbindungen');
        foreach ([...self::PAGES, '/admin/mail/protokoll'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get('/admin/mail/vorlagen/gibt-es-nicht')->assertNotFound();
        $this->get('/admin/mail/vorlagen/anmeldecode/gibt_es_nicht')->assertNotFound();
    }

    public function test_jede_vorlage_ist_vollstaendig_und_ohne_reste(): void
    {
        $this->signIn('admin');
        $this->get('/admin/mail/vorlagen')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/mail/vorlagen')
            ->where('groups', fn ($groups): bool => collect($groups)->sum(fn ($g) => count($g['templates'])) === count(MailTemplateCatalog::all()))
            ->where('signature.default', MailTemplates::DEFAULT_SIGNATURE));

        foreach (MailTemplateCatalog::all() as $key => $template) {
            $known = MailTemplateCatalog::placeholders($key);
            foreach ($template['required'] as $required) {
                $this->assertContains($required, $known, $key);
            }
            $examples = [];
            foreach ($known as $name) {
                $examples[$name] = MailTemplateCatalog::PLACEHOLDERS[$name][1] ?? $this->fail('Beispiel fehlt: '.$name);
            }
            foreach ($template['variants'] as $variant => $texts) {
                $this->assertSame([], MailTemplates::unknown($texts['subject'].' '.$texts['body'], $known), $key.'/'.$variant);
                $rendered = MailTemplates::render($key, $variant, $examples, null);
                $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $rendered['subject'].$rendered['body'], $key.'/'.$variant);
                $this->assertStringContainsString("Freundliche Grüsse\n", $rendered['body'], $key.'/'.$variant);
                foreach (MailTemplateCatalog::NOT_IN_SUBJECT as $name) {
                    $this->assertStringNotContainsString('{'.$name.'}', $texts['subject'], 'nie im Betreff (Auflage 1200): '.$key);
                }
                $this->assertFalse(MailTemplates::containsUrl($texts['subject'].' '.$texts['body']), 'keine eigenen Links (Auflage 1203): '.$key);
            }
            $this->get('/admin/mail/vorlagen/'.$key)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.key', $key)
                ->where('placeholders', fn ($list): bool => collect($list)->pluck('name')->sort()->values()->all() === collect($known)->sort()->values()->all()));
        }
    }

    public function test_vorlage_speichern_pruefen_und_verwenden(): void
    {
        $admin = $this->signIn('admin');
        $url = '/admin/mail/vorlagen/liste-geliefert/standard';

        // ohne frischen zweiten Faktor: zuerst bestätigen
        $this->travel(61)->minutes();
        $this->put($url, ['subject' => 'Liste da', 'body' => 'Text'])->assertRedirect(route('admin.step-up'));
        $this->travelBack();
        $this->fresh();

        // unbekannte Platzhalter, Link im Betreff, leere Felder
        $this->put($url, ['subject' => 'Liste {unbekannt}', 'body' => 'Hallo {name}'])->assertSessionHasErrors(['subject']);
        $this->put($url, ['subject' => 'Liste {link}', 'body' => 'Text'])->assertSessionHasErrors(['subject']);
        $this->put($url, ['subject' => '', 'body' => ''])->assertSessionHasErrors(['subject', 'body']);
        $this->put($url, ['subject' => 'x', 'body' => str_repeat('x', MailTemplates::MAX_BODY + 1)])->assertSessionHasErrors(['body']);
        $this->assertSame(0, DB::table('settings')->where('key', 'like', MailTemplates::PREFIX.'%')->count());

        // ohne {link} und {signatur}: beides wird angehängt
        $this->put($url, ['subject' => 'Liste von {gemeinde}', 'body' => "Neue Liste von {gemeinde}.\r\n\r\n\r\n\r\nDanke."])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/mail/vorlagen/liste-geliefert');
        $mail = new DeliveryReceivedMail('Primarschule Beispielhausen', 'Einschulung 2027/28', '01.03.2027', 2, 40, 'https://registry.schule.example/verwaltung');
        $this->assertSame('Liste von Primarschule Beispielhausen', $mail->envelope()->subject);
        $body = (string) $mail->content()->with['body'];
        $this->assertStringStartsWith("Neue Liste von Primarschule Beispielhausen.\n\nDanke.\n\nhttps://registry.schule.example/verwaltung", $body);
        $this->assertStringEndsWith(MailTemplates::secondarySignature(), $body);

        // Protokoll nur mit Schlüsseln, nie mit Inhalten
        $event = DB::table('security_events')->where('action', 'settings.updated')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"mail_template_changed":true', (string) $event->details);
        $this->assertStringNotContainsString('Neue Liste', (string) $event->details);
        $this->get('/admin/mail/vorlagen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->flatMap(fn ($g) => $g['templates'])->firstWhere('key', 'liste-geliefert')['customized'] === true));

        // Vorgabe wiederherstellen: gespeicherter Wert entfällt
        $default = MailTemplateCatalog::get('liste-geliefert')['variants']['standard'];
        $this->put($url, ['subject' => $default['subject'], 'body' => $default['body']])->assertSessionHas('status', 'Vorgabe wiederhergestellt.');
        app(Settings::class)->flush();
        $this->assertSame(0, DB::table('settings')->where('key', 'like', MailTemplates::PREFIX.'%')->count());
        $this->assertNotNull($admin);
    }

    /** Eigener Text nur in der Einstellung, nie in der Historie (#971, Auflage 2402). */
    public function test_eigener_text_steht_nicht_in_der_historie(): void
    {
        $this->signIn('admin');
        $this->fresh();
        $key = array_key_first(array_diff_key(MailTemplateCatalog::all(), array_flip(StandardCatalog::FIXED_MAILS)));
        $variant = array_key_first(MailTemplateCatalog::get($key)['variants']);
        [, $bodyKey] = MailTemplates::keys($key, $variant);
        foreach (['MERKWERT eins', 'MERKWERT zwei'] as $text) {
            $this->put("/admin/mail/vorlagen/{$key}/{$variant}", ['subject' => 'MERKWERT Betreff', 'body' => $text])->assertSessionHasNoErrors();
            $this->put('/admin/mail/signatur', ['signature' => $text])->assertSessionHasNoErrors();
        }
        $this->assertStringContainsString('MERKWERT zwei', app(Settings::class)->string($bodyKey));
        $history = DB::table('data_changes')->where('subject_type', 'settings')->get();
        $this->assertGreaterThanOrEqual(5, $history->count());
        $this->assertSame(['{"value":"changed"}'], $history->pluck('changes')->map(fn (string $c): string => (string) json_encode(json_decode($c)))->unique()->values()->all());
    }

    /** Auflagen 1200, 1203: keine Namen im Betreff, keine eigenen Links; zweiter Faktor für jede Änderung. */
    public function test_namen_im_betreff_und_links_werden_abgewiesen(): void
    {
        $this->signIn('admin');
        $this->fresh();
        $url = '/admin/mail/vorlagen/gespraechstermin/standard';
        $body = MailTemplateCatalog::get('gespraechstermin')['variants']['standard']['body'];

        foreach (['Termin {kind}', 'Termin {teilnehmende}'] as $subject) {
            $this->put($url, ['subject' => $subject, 'body' => $body])->assertSessionHasErrors('subject');
        }
        foreach (['Mehr unter www.schule.example', 'Siehe https://schule.example/info', 'Siehe sek-muster.ch'] as $text) {
            $this->put($url, ['subject' => 'Termin', 'body' => $body."\n".$text])->assertSessionHasErrors('body');
        }
        $this->put('/admin/mail/signatur', ['signature' => "{schule}\nwww.sek-muster.example"])->assertSessionHasErrors('signature');
        // E-Mail-Adressen bleiben erlaubt
        $this->put('/admin/mail/signatur', ['signature' => "{schule}\nschulverwaltung@sek-muster.example"])->assertSessionHasNoErrors();

        // direkt gesetzte Einstellung: Namen im Betreff werden beim Versand geleert
        [$subjectKey] = MailTemplates::keys('gespraechstermin', 'standard');
        app(Settings::class)->set([$subjectKey => 'Termin {kind} {klasse}']);
        $this->assertSame('Termin 6a', MailTemplates::render('gespraechstermin', 'standard', ['kind' => 'Lea M.', 'klasse' => '6a'])['subject']);
    }

    public function test_aenderungen_nur_mit_frischem_zweitem_faktor(): void
    {
        $this->signIn('admin');
        $step = route('admin.step-up');
        $this->travel(11)->minutes();
        $this->put('/admin/mail/absender', ['values' => ['mail.from_name' => 'X']])->assertRedirect($step);
        $this->put('/admin/mail/versand', ['routes' => []])->assertRedirect($step);
        // Vorlagen und Signatur: 60 Minuten (#590)
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        $this->put('/admin/mail/vorlagen/anmeldecode/standard', ['subject' => 'Code', 'body' => '{code}'])->assertRedirect($step);
        $this->put('/admin/mail/signatur', ['signature' => 'Gruss'])->assertRedirect($step);
        $this->assertSame(0, DB::table('settings')->count());
        $this->travelBack();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        // nach der Bestätigung zurück zur Vorlage bzw. Fassung
        $this->get('/admin/mail/vorlagen/rollenantrag/granted')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('step_up_url', '/admin/mail/zweiter-faktor?zurueck=vorlagen&vorlage=rollenantrag&fassung=granted'));
        $this->get('/admin/mail/zweiter-faktor?zurueck=vorlagen&vorlage=rollenantrag&fassung=granted')->assertRedirect('/admin/mail/vorlagen/rollenantrag/granted');
        $this->get('/admin/mail/zweiter-faktor?zurueck=vorlagen&vorlage=anmeldecode&fassung=standard')->assertRedirect('/admin/mail/vorlagen/anmeldecode');
        $this->get('/admin/mail/zweiter-faktor?zurueck=vorlagen&vorlage=fremd')->assertRedirect('/admin/mail/vorlagen');
    }

    /** Auflagen 1201, 1202: fester Schutzhinweis in Elternmails, Signatur der Gemeinde. */
    public function test_elternmails_mit_festem_schutzhinweis_und_signatur_der_gemeinde(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', 'school.locality' => '9999 Musterhausen']);
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $municipality->forceFill(['mail_signature' => "Schulverwaltung Primar\nBeispielhausen"])->save();
        foreach (['eltern-zugang', 'eltern-bestaetigen'] as $key) {
            [, $bodyKey] = MailTemplates::keys($key, 'standard');
            app(Settings::class)->set([$bodyKey => "{anrede}\n\nKurz: {link}\n\nFreundliche Grüsse\n{signatur}"]);
        }

        $access = (string) (new ParentAccessMail('Erika', 'https://registry.schule.example/e#t=x', '15.06.2027'))->signedBy($municipality)->content()->with['body'];
        $this->assertStringContainsString('Der Code vom Brief steht nie in einer E-Mail.', $access);
        $this->assertStringContainsString('Der Link gilt bis 15.06.2027. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.', $access);
        $this->assertStringEndsWith("Der Link gilt bis 15.06.2027. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.\n\nFreundliche Grüsse\nSchulverwaltung Primar\nBeispielhausen", $access);

        // auch an die noch unbestätigte Adresse: Signatur der Gemeinde (Entscheid Markus 14.12.2026, Auflage 1201)
        $confirm = (new ParentConfirmMail('Erika', 'https://registry.schule.example/b#t=y', 48))->signedBy($municipality);
        $text = (string) $confirm->content()->with['body'];
        $this->assertStringContainsString("Der Link gilt 48 Stunden. Bitte leiten Sie diese E-Mail nicht weiter.\n\nFreundliche Grüsse", $text);
        $this->assertStringEndsWith("Schulverwaltung Primar\nBeispielhausen", $text);
    }

    public function test_gespeicherter_einladungstext_endet_mit_signatur(): void
    {
        $migration = require base_path('database/migrations/2026_12_19_031600_use_signature_in_saved_invitation_text.php');
        DB::table('settings')->insert(['key' => 'invitation.primary_text', 'value' => json_encode("Hallo {name}\r\n\r\nFreundliche Grüsse\r\n{schule}\r\n"), 'updated_at' => now()]);

        $migration->up();
        $this->assertSame("Hallo {name}\n\nFreundliche Grüsse\n{signatur}", json_decode((string) DB::table('settings')->value('value'), true));
        $migration->down();
        $this->assertSame("Hallo {name}\n\nFreundliche Grüsse\n{schule}", json_decode((string) DB::table('settings')->value('value'), true));
    }

    public function test_wert_mit_platzhalter_wird_nicht_ersetzt(): void
    {
        $body = MailTemplates::renderBody("Hallo {name}\n{link}\n{signatur}", ['name' => '{link}', 'link' => 'LINK', 'signatur' => 'SIG'], ['link', 'signatur']);

        $this->assertSame("Hallo {link}\nLINK\nSIG", $body);
    }

    public function test_signatur_der_sek(): void
    {
        $this->signIn('admin');
        $this->fresh();
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', 'school.office' => 'Schulverwaltung', 'school.street' => 'Schulweg 1', 'school.locality' => '9999 Musterhausen']);

        $this->put('/admin/mail/signatur', ['signature' => 'Gruss {unbekannt}'])->assertSessionHasErrors('signature');
        $this->put('/admin/mail/signatur', ['signature' => str_repeat('x', MailTemplates::MAX_SIGNATURE + 1)])->assertSessionHasErrors('signature');
        $this->put('/admin/mail/signatur', ['signature' => "{kontaktstelle} der {schule}\n\n{adresse}"])->assertSessionHasNoErrors();

        $expected = "Schulverwaltung der Sekundarschule Musterhausen\nSchulweg 1, 9999 Musterhausen";
        $this->assertSame($expected, MailTemplates::secondarySignature());
        $this->assertStringEndsWith("Freundliche Grüsse\n".$expected, trim((string) $this->invitation()->content()->with['body']));
        $this->get('/admin/mail/vorlagen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature.preview', $expected)
            ->where('signature.customized', true));
    }

    public function test_signatur_der_gemeinde_nur_fuer_mails_zur_gemeinde(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $empty = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf']);
        $municipality->forceFill(['mail_signature' => "Schulverwaltung Primar\nBeispielhausen"])->save();

        // Mail an Klassenlehrperson der Gemeinde: Signatur der Gemeinde, als ID oder Modell
        $this->assertStringEndsWith("Freundliche Grüsse\nSchulverwaltung Primar\nBeispielhausen", trim((string) $this->invitation()->signedBy($municipality->id)->content()->with['body']));
        $this->assertStringEndsWith("Freundliche Grüsse\nSchulverwaltung Primar\nBeispielhausen", trim((string) $this->invitation()->signedBy($municipality)->content()->with['body']));
        // ohne eigene Signatur bzw. ohne Gemeinde: Signatur der Sek
        $sek = MailTemplates::secondarySignature();
        $this->assertStringEndsWith($sek, trim((string) $this->invitation()->signedBy($empty)->content()->with['body']));
        $this->assertStringEndsWith($sek, trim((string) $this->invitation()->signedBy(null)->content()->with['body']));
        $this->assertStringEndsWith($sek, trim((string) $this->invitation()->signedBy('00000000-0000-4000-8000-000000000000')->content()->with['body']));
        // Mails der Sek an die Schulverwaltung Primar: immer Signatur der Sek
        $delivery = (new DeliveryReceivedMail('Primarschule Beispielhausen', 'Einschulung', '01.03.2027', 1, 20, 'https://registry.schule.example/v'))->signedBy($municipality);
        $this->assertNull($delivery->signatureText);
        $this->assertStringEndsWith($sek, trim((string) $delivery->content()->with['body']));

        // Übersicht in der Administration: nur ob vorhanden, nicht der Inhalt
        $this->signIn('admin');
        $this->get('/admin/mail/vorlagen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities', fn ($list): bool => collect($list)->firstWhere('name', 'Primarschule Beispielhausen')['has_signature'] === true
                && collect($list)->firstWhere('name', 'Primarschule Musterdorf')['has_signature'] === false
                && ! str_contains((string) json_encode($list), 'Schulverwaltung Primar')));
    }

    public function test_primar_admin_pflegt_die_signatur_der_eigenen_gemeinde(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $person = function (string $email, string $role) use ($municipality): User {
            $user = User::factory()->withTwoFactor()->make(['email' => $email, 'name' => 'Erika Beispiel', 'role' => $role]);
            $user->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();
            $profile = new PrimaryOfficeProfile(['given_name' => 'Erika', 'family_name' => 'Beispiel']);
            $profile->forceFill(['user_id' => $user->id, 'confirmed_at' => now()])->save();

            return $user;
        };
        $staff = $person('staff@beispielhausen.example', 'primary_office');
        $admin = $person('admin@beispielhausen.example', 'primary_office_admin');

        $this->actingAs($staff)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put('/primar/gemeinde/signatur', ['signature' => 'Fremd'])->assertForbidden();

        // ohne frischen zweiten Faktor keine Änderung
        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        $this->put('/primar/gemeinde/signatur', ['signature' => 'Neu'])->assertRedirect();
        $this->assertNull($municipality->refresh()->mail_signature);
        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put('/primar/gemeinde/signatur', ['signature' => str_repeat('x', 1001)])->assertSessionHasErrors('signature');
        $this->put('/primar/gemeinde/signatur', ['signature' => "Schulverwaltung\nhttps://gemeinde.example/login"])->assertSessionHasErrors('signature');
        $this->put('/primar/gemeinde/signatur', ['signature' => "  Schulverwaltung Primar\r\n\r\n\r\nTelefon 000  "])->assertSessionHasNoErrors();
        $this->assertSame("Schulverwaltung Primar\n\nTelefon 000", $municipality->refresh()->mail_signature);
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipality.mail_signature', "Schulverwaltung Primar\n\nTelefon 000")
            ->where('municipality.secondary_signature', MailTemplates::secondarySignature()));

        // leer: wieder Signatur der Sek; Protokoll ohne Inhalt
        $this->put('/primar/gemeinde/signatur', ['signature' => ''])->assertSessionHasNoErrors();
        $this->assertNull($municipality->refresh()->mail_signature);
        $events = DB::table('security_events')->where('action', 'municipality.mail_signature_changed')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Telefon', $events);
        $this->assertSame(2, DB::table('security_events')->where('action', 'municipality.mail_signature_changed')->count());
        // Freitext steht auch nicht in der Historie (#971, Auflage 2402)
        $this->assertStringNotContainsString('Schulverwaltung Primar', DB::table('data_changes')->where('subject_type', 'sending_municipalities')->pluck('changes')->implode(' '));
    }
}
