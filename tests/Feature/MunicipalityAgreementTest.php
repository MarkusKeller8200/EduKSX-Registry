<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Documents\DocumentMarkup;
use App\Documents\DocumentPdf;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\MunicipalityAgreement;
use App\Mail\AgreementMail;
use App\Mail\Templates\MailTemplates;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/** Vereinbarung mit der Primarschulgemeinde aus der Dokumentvorlage (#585, Auflagen 1620–1624). */
final class MunicipalityAgreementTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPLATE = '/admin/mail/dokumente/vereinbarung-primar';

    /** @param  array<string, mixed>  $values */
    private function municipality(array $values = []): SendingMunicipality
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde E']);
        $municipality->forceFill($values + [
            'contact_email' => 'schulverwaltung@gemeinde-e.example', 'postal_street' => 'Musterweg 1', 'postal_locality' => '8888 Musterhausen',
        ])->save();

        return $municipality;
    }

    private function template(string $text): void
    {
        app(Settings::class)->set([DocumentTemplates::key(DocumentTemplateCatalog::AGREEMENT) => $text], null);
    }

    public function test_vorgabe_ist_vollstaendig(): void
    {
        $text = DocumentTemplateCatalog::get(DocumentTemplateCatalog::AGREEMENT)['body'] ?? '';
        $this->assertSame([], MailTemplates::unknown($text, DocumentTemplateCatalog::placeholders(DocumentTemplateCatalog::AGREEMENT)));
        $this->assertLessThan(DocumentTemplates::MAX_BODY, mb_strlen($text));
        $this->assertSame([], DocumentTemplates::openPoints($text));
        $this->assertStringNotContainsString('ß', $text);
        // keine Angaben einer bestimmten Schule: die Vorlage gilt für jede Sekundarschule
        foreach (['name', 'street', 'locality', 'phone', 'email', 'website'] as $field) {
            $this->assertStringNotContainsStringIgnoringCase((string) config('registry.school.'.$field) ?: 'Sekundarschule Bülach', $text);
        }
        $this->assertDoesNotMatchRegularExpression('/b(ü|ue)lach/iu', $text);
        $this->assertDoesNotMatchRegularExpression('/@|https?:|\b0\d\d \d{3}/', $text);
        $blocks = array_count_values(array_column(DocumentMarkup::parse($text), 'type'));
        $this->assertSame(1, $blocks[DocumentMarkup::SIGNATURES]);
        $this->assertSame(1, $blocks[DocumentMarkup::PAGE_BREAK]);
        // jede eckige Klammer der Vorgabe ist ein erkannter offener Punkt
        $this->assertSame(substr_count($text, '['), count(DocumentTemplates::openPoints($text)));
    }

    public function test_beispiele_und_vorschau_ohne_angaben_der_eigenen_schule(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Eigenort', 'school.street' => 'Eigenweg 7', RegistrySettings::PROCESSORS => 'Eigenhost AG'], null);
        foreach (array_keys(DocumentTemplateCatalog::all()) as $key) {
            $this->assertStringNotContainsString('Eigen', implode(' ', DocumentTemplates::exampleValues($key)));
        }
        $this->signIn('admin');
        $this->get(self::TEMPLATE)->assertOk()->assertDontSee('Eigenweg 7')->assertDontSee('Eigenhost');
        // im Dokument der Schulgemeinde stehen die echten Angaben
        $values = MunicipalityAgreement::values($this->municipality());
        $this->assertSame(['Sekundarschule Eigenort', 'Eigenhost AG'], [$values['schule'], $values['dritte']]);
    }

    public function test_auszeichnung_und_werte(): void
    {
        $blocks = DocumentTemplates::blocks("# Titel\nZeile **{gemeinde}**\nzwei\n\n- Punkt [offen klären]\n{strasse}", ['gemeinde' => '**# {schule}**', 'schule' => 'X', 'strasse' => '']);
        $this->assertSame(['title', 'paragraph', 'item', 'paragraph', 'signatures'], array_column($blocks, 'type'));
        // ein Wert wird nie zur Auszeichnung und nie noch einmal ersetzt
        $this->assertSame(['text' => '**# {schule}**', 'bold' => true, 'open' => false], $blocks[1]['runs'][1]);
        $this->assertTrue($blocks[2]['runs'][1]['open']);
        $this->assertStringStartsWith('[fehlt: ', $blocks[3]['runs'][0]['text']);
    }

    public function test_vorlage_bearbeiten(): void
    {
        foreach (['editor', 'secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get('/admin/mail/dokumente')->assertForbidden();
            $this->get(self::TEMPLATE)->assertForbidden();
            $this->get(self::TEMPLATE.'/vorschau.pdf')->assertForbidden();
            $this->put(self::TEMPLATE, ['body' => 'x'])->assertForbidden();
        }
        $this->signIn('admin');
        $this->get('/admin/mail/dokumente')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/mail/dokumente')->has('documents', 6)->where('documents.0.customized', false));
        $this->get(self::TEMPLATE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/mail/dokument')->where('step_up_fresh', true));
        $this->get('/admin/mail/dokumente/gibt-es-nicht')->assertNotFound();
        $this->get('/admin/mail/zweiter-faktor?zurueck=dokumente&vorlage=vereinbarung-primar')->assertRedirect(self::TEMPLATE);
        $this->assertStringStartsWith('%PDF-', (string) $this->get(self::TEMPLATE.'/vorschau.pdf')->assertOk()->getContent());

        $this->put(self::TEMPLATE, ['body' => ''])->assertSessionHasErrors('body');
        $this->put(self::TEMPLATE, ['body' => 'Text {unbekannt}'])->assertSessionHasErrors('body');
        foreach (['Text {Gemeinde}', 'Text {gemeinde', 'Frist [OFFEN: klären', 'Frist [ OFFEN: klären]', 'Frist klären]'] as $body) {
            $this->put(self::TEMPLATE, ['body' => $body])->assertSessionHasErrors('body');
        }
        $this->put(self::TEMPLATE, ['body' => 'Hier {unterschriften} im Satz'])->assertSessionHasErrors('body');
        $this->put(self::TEMPLATE, ['body' => "{unterschriften}\n\n{unterschriften}"])->assertSessionHasErrors('body');
        $this->put(self::TEMPLATE, ['body' => "# Neu\n\nMit {gemeinde}."])->assertSessionHasNoErrors()->assertRedirect(self::TEMPLATE);
        $this->assertSame("# Neu\n\nMit {gemeinde}.", DocumentTemplates::text(DocumentTemplateCatalog::AGREEMENT));
        $event = DB::table('security_events')->where('action', 'settings.updated')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Mit {gemeinde}', (string) $event->details);

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->put(self::TEMPLATE, ['body' => 'Anders'])->assertRedirect(route('admin.step-up'));
        $this->assertStringContainsString('Neu', DocumentTemplates::text(DocumentTemplateCatalog::AGREEMENT));
    }

    public function test_entwurf_laesst_sich_herunterladen_aber_nicht_senden(): void
    {
        Mail::fake();
        app(Settings::class)->set(['school.phone' => '044 000 00 00', 'school.email' => 'schulverwaltung@sek-musterhausen.example'], null);
        $municipality = $this->municipality(['postal_street' => null]);
        $url = '/verwaltung/schulen/'.$municipality->id;
        $this->signIn('secretariat');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreement.missing', ['Strasse oder Postfach der Schulgemeinde', 'Schuljahr, auf das übergetreten wird (neuste nicht abgeschlossene Einschulung)', 'Beigezogene Dritte mit Zweck und Ort (Einstellungen)'])
            ->where('agreement.missing_keys', ['gemeinde_strasse', 'schuljahr', 'dritte'])
            ->has('agreement.open', 0)
            ->where('agreement.blocked', 'Es fehlen noch Angaben.')
            ->where('agreement.can_edit_template', false));
        $response = $this->get($url.'/vereinbarung.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('Vereinbarung-Uebertritt-testgemeinde-e.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline', (string) $this->get($url.'/vereinbarung.pdf?vorschau=1')->assertOk()->headers->get('Content-Disposition'));
        $this->post($url.'/vereinbarung/senden', ['email' => $municipality->contact_email])->assertSessionHasErrors('agreement');

        // unvollständiger offener Punkt sperrt auch dann, wenn er am Formular vorbei gespeichert wurde
        $this->template('Mit {gemeinde}, Frist [OFFEN: klären');
        $this->assertSame('Die Vorlage enthält noch offene Punkte.', MunicipalityAgreement::blocked($municipality));

        // ohne offene Punkte fehlt noch die Strasse
        $this->template('Mit {gemeinde}, {gemeinde_strasse}.');
        $this->assertSame('Es fehlen noch Angaben.', MunicipalityAgreement::blocked($municipality));
        Mail::assertNothingSent();
        $this->assertNull($municipality->refresh()->agreement_sent_at);
    }

    /** Eine Vereinbarung je Übertritt: Schuljahr der neusten nicht abgeschlossenen Einschulung, keine Kündigungsfrist. */
    public function test_gilt_fuer_das_schuljahr_der_laufenden_einschulung(): void
    {
        $municipality = $this->municipality();
        TransitionRound::factory()->create(['school_year_start' => 2028, 'status' => 'closed']);
        $this->assertSame('', MunicipalityAgreement::values($municipality)['schuljahr']);
        TransitionRound::factory()->create(['school_year_start' => 2026, 'status' => 'open']);
        TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'draft']);
        $this->assertSame('2027/28', MunicipalityAgreement::values($municipality)['schuljahr']);

        app(Settings::class)->set([RegistrySettings::PROCESSORS => 'Muster Hosting AG', 'school.phone' => '044 000 00 00', 'school.email' => 'sek@schule.example'], null);
        $this->assertNull(MunicipalityAgreement::blocked($municipality));
        $text = DocumentTemplates::text(DocumentTemplateCatalog::AGREEMENT);
        $this->assertStringContainsString('nur für den Übertritt auf das Schuljahr {schuljahr}', $text);
        $this->assertStringContainsString('spätestens '.config('registry.retention.personal_months_after_cutoff').' Monate nach Beginn des Schuljahres', $text);
    }

    public function test_pdf_seiten_und_entwurf(): void
    {
        $pages = fn (string $text, bool $draft = false): int => preg_match_all('~/Type\s*/Page\b~', (new DocumentPdf)->render(DocumentMarkup::parse($text), [
            'title' => 'T', 'sender' => 'Schule', 'footer' => str_repeat('Langer Name ', 12), 'draft' => $draft, 'parties' => [['name' => 'A'], ['name' => 'B']],
        ]));
        $this->assertSame(1, $pages('Kurz'));
        $this->assertSame(2, $pages("Eins\n\n---\n\nZwei", true));
        // der Block der Unterschriften bricht nie um: genau eine Seite mehr, sobald er nicht mehr passt
        $this->assertSame(2, $pages(str_repeat("Zeile\n\n", 24)."## Unterschriften\n\n{unterschriften}"));
    }

    public function test_senden(): void
    {
        Mail::fake();
        $this->template('Mit {gemeinde}, {gemeinde_strasse}.');
        $municipality = $this->municipality();
        $version = $municipality->lock_version;
        $url = '/verwaltung/schulen/'.$municipality->id.'/vereinbarung/senden';

        $this->signIn('reader');
        $this->post($url, ['email' => $municipality->contact_email])->assertForbidden();
        $this->get('/verwaltung/schulen/'.$municipality->id.'/vereinbarung.pdf')->assertForbidden();
        $this->get('/verwaltung/schulen/'.$municipality->id.'/vereinbarung.docx')->assertForbidden();

        $this->signIn('secretariat');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->post($url, ['email' => $municipality->contact_email])->assertRedirect(route('step-up'));
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post($url, ['email' => 'alt@gemeinde-e.example'])->assertSessionHasErrors('agreement');
        Mail::assertNothingSent();

        $this->post($url, ['email' => $municipality->contact_email])->assertSessionHasNoErrors();
        Mail::assertSent(AgreementMail::class, function (AgreementMail $mail): bool {
            $this->assertCount(1, $mail->attachments());
            $this->assertStringContainsString('Testgemeinde E', $mail->envelope()->subject);

            return $mail->hasTo('schulverwaltung@gemeinde-e.example');
        });
        $municipality->refresh();
        $this->assertNotNull($municipality->agreement_sent_at);
        $this->assertSame($version, $municipality->lock_version, 'offenes Formular bleibt speicherbar');
        $event = DB::table('security_events')->where('action', 'municipality.agreement_sent')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('gemeinde-e.example', (string) $event->details);
    }

    public function test_gesperrte_empfaenger_und_fehler_beim_versand(): void
    {
        $this->template('Mit {gemeinde}.');
        $this->assertSame('Die Schulgemeinde ist archiviert.', MunicipalityAgreement::blocked($this->municipality(['archived_at' => now()])));
        $municipality = SendingMunicipality::query()->firstOrFail();
        $municipality->forceFill(['archived_at' => null, 'contact_email' => null])->save();
        $this->assertSame('Die Funktions-E-Mail der Schulgemeinde fehlt.', MunicipalityAgreement::blocked($municipality));
        $municipality->forceFill(['contact_email' => 'jemand@gmail.com'])->save();
        $this->assertStringContainsString('private Adresse', (string) MunicipalityAgreement::blocked($municipality));

        $municipality->forceFill(['contact_email' => 'schulverwaltung@gemeinde-e.example'])->save();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('550 schulverwaltung@gemeinde-e.example'));
        $this->signIn('secretariat');
        $this->post('/verwaltung/schulen/'.$municipality->id.'/vereinbarung/senden', ['email' => $municipality->contact_email])->assertSessionHasErrors('agreement');
        $this->assertNull($municipality->refresh()->agreement_sent_at);
        $this->assertSame(1, DB::table('security_events')->where('action', 'municipality.agreement_failed')->count());
    }
}
