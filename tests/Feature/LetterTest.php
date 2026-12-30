<?php

namespace Tests\Feature;

use App\Documents\DocumentDocx;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\LetterGaps;
use App\Documents\LetterPlaceholders;
use App\Documents\Letters;
use App\Mail\Templates\MailTemplates;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Transition\RoundStatus;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Briefe einer Einschulung und ihre Platzhalter (#579, Auflagen 1581–1588). */
final class LetterTest extends TestCase
{
    use RefreshDatabase;
    use RoleModelFixtures;

    private function round(): TransitionRound
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $round->forceFill([
            'assessment_due_on' => '2027-03-02', 'pre_information_on' => '2026-12-15', 'transfer_talks_from_on' => '2027-03-03',
            'transfer_talks_to_on' => '2027-03-24', 'signatures_due_on' => '2027-04-09', 'data_delivery_due_on' => null,
        ])->save();

        return $round->refresh();
    }

    public function test_vorgaben_sind_vollstaendig_und_neutral(): void
    {
        foreach (array_keys(DocumentTemplateCatalog::LETTERS) as $key) {
            $text = DocumentTemplateCatalog::get($key)['body'] ?? '';
            $this->assertNotSame('', $text);
            $this->assertSame([], MailTemplates::unknown($text, DocumentTemplateCatalog::placeholders($key)), $key);
            $this->assertFalse(DocumentTemplates::looseBraces($text), $key);
            $this->assertFalse(DocumentTemplates::looseBrackets($text), $key);
            $this->assertStringNotContainsString('ß', $text);
            $this->assertStringNotContainsString('gratis', $text);
            $this->assertNotContains('signatures', array_column(DocumentTemplates::blocks($text, [], false), 'type'), $key);
        }
    }

    public function test_termine_in_drei_formen_ferien_und_ort(): void
    {
        app(Settings::class)->set([
            SchoolHolidays::SETTING => "Sportferien 15.02.2027–26.02.2027\nSportferien 14.02.2028–25.02.2028\nSommerferien 19.07.2027–20.08.2027\nAuffahrt 06.05.2027–07.05.2027",
            'school.locality' => '8000 Musterstadt',
        ], null);
        $round = $this->round();
        $values = Letters::values($round);

        $this->assertSame(['02.03.2027', 'Di 02.03.2027', '2. März 2027'], [$values['empfehlung'], $values['empfehlung_tag'], $values['empfehlung_lang']]);
        $this->assertSame(['03.03.2027–24.03.2027', '3. bis 24. März 2027'], [$values['gespraeche_zeitraum'], $values['gespraeche_zeitraum_lang']]);
        $this->assertSame('15. bis 26. Februar 2027', $values['sportferien_lang']);
        $this->assertSame('19. Juli bis 20. August 2027', $values['sommerferien_lang']);
        // erfasst gilt vor der Berechnung; Gründonnerstag nicht erfasst: aus Ostern
        $this->assertSame('06.05.2027–07.05.2027', $values['auffahrt']);
        $this->assertSame('Do 25.03.2027', $values['gruendonnerstag_tag']);
        $this->assertSame('2026-04-05', LetterPlaceholders::easter(2026)->toDateString());
        $this->assertSame(['', 'Dezember 2026', '2027/28', 'Musterstadt'], [$values['ostern'], $values['vorinformation_monat'], $values['schuljahr'], $values['ort']]);
        $this->assertSame(['', '', ''], [$values['datenlieferung'], $values['datenlieferung_tag'], $values['datenlieferung_lang']]);
        $this->assertSame('09.04.2027', $values['unterschriften']);
        $this->assertSame('', $values['kontakt_technik_email']);
        // jeder Platzhalter des Katalogs hat einen Wert bzw. ist leer, und umgekehrt
        $this->assertEqualsCanonicalizing(array_keys(LetterPlaceholders::catalog()), array_keys(LetterPlaceholders::values($round)));
    }

    public function test_auffahrt_wird_berechnet(): void
    {
        $this->assertSame('06.05.2027', Letters::values($this->round())['auffahrt']);
    }

    public function test_seite_rechte_und_herunterladen(): void
    {
        $round = $this->round();
        $url = '/verwaltung/einschulungen/'.$round->id.'/briefe/';
        foreach (['reader', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/briefe')->assertForbidden();
            $this->get('/verwaltung/briefe/terminplan')->assertForbidden();
            $this->get($url.'terminplan.docx')->assertForbidden();
        }
        $this->signIn('editor');
        $this->get('/verwaltung/briefe')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/briefe/index')->has('letters', 3)->where('round.id', $round->id)
            ->where('letters.0.status', Letters::INCOMPLETE)->where('letters.0.open', 0)
            // derselbe Termin in mehreren Formen zählt einmal, jeder Ort steht einmal da
            ->where('gaps.0.title', 'Administration')->where('gaps.0.items', fn ($items) => collect($items)->sort()->values()->all() === ['E-Mail', 'Funktion', 'Name', 'Telefon'])
            ->where('gaps.0.url', '/verwaltung/einschulungen/'.$round->id.'?reiter=uebersicht')
            ->where('gaps', fn ($gaps) => collect($gaps)->pluck('source')->duplicates()->isEmpty()
                && collect(collect($gaps)->firstWhere('source', 'schedule')['items'])->filter(fn ($item) => $item === 'Datenlieferung der Primarschulen bis')->count() === 1));
        foreach (array_keys(DocumentTemplateCatalog::LETTERS) as $key) {
            $word = $this->get($url.$key.'.docx')->assertOk()->assertHeader('Content-Type', DocumentDocx::MIME);
            $this->assertStringContainsString('-2027-28.docx', (string) $word->headers->get('Content-Disposition'));
            $this->assertStringContainsString('no-store', (string) $word->headers->get('Cache-Control'));
            $this->assertStringContainsString('ENTWURF', (string) $word->getContent());   // MemoryZip speichert unkomprimiert
            $this->assertStringStartsWith('%PDF-', (string) $this->get($url.$key.'.pdf')->assertOk()->getContent());
        }
        $this->get($url.'vereinbarung-primar.docx')->assertNotFound();
        $this->get($url.'terminplan.odt')->assertNotFound();
    }

    public function test_rechte_der_neuen_routen_im_rollenmodell_core(): void
    {
        $round = $this->round();
        $this->switchOn();
        $download = '/verwaltung/einschulungen/'.$round->id.'/briefe/terminplan.docx';
        $drafts = ['/admin/mail/dokumente/terminplan/vorschau', '/admin/mail/vorlagen/zugang-klp/standard/vorschau'];

        $this->login($this->account('administration.clerk'));
        $this->get('/verwaltung/briefe')->assertOk();
        $this->get($download)->assertOk();
        foreach ($drafts as $url) {
            $this->postJson($url, ['body' => 'x'])->assertForbidden();
        }

        $this->login($this->account('pedagogy.principal'));
        $this->get('/verwaltung/briefe')->assertForbidden();
        $this->get($download)->assertForbidden();

        $this->login($this->account('ict.system_admin'));
        $this->get('/verwaltung/briefe')->assertForbidden();
        $this->get($download)->assertForbidden();
        foreach ($drafts as $url) {
            $this->postJson($url, ['body' => 'x'])->assertOk();
        }
    }

    public function test_ferien_nur_mit_ganzem_namen_und_eindeutig(): void
    {
        $round = $this->round();
        app(Settings::class)->set([SchoolHolidays::SETTING => implode("\n", [
            'Sporttag 04.06.2027–04.06.2027', 'Sommersporttag 11.06.2027–11.06.2027', 'Pfingstferien 17.05.2027–21.05.2027',
            'Auffahrtsbrücke 07.05.2027–07.05.2027', 'Frühlingsferien 26.04.2027–07.05.2027', 'Frühlingsferien 03.05.2027–07.05.2027',
        ])], null);
        $values = Letters::values($round);

        $this->assertSame(['', ''], [$values['sportferien'], $values['sommerferien']]);
        // Pfingstmontag (Ostern + 50) und Auffahrt berechnet
        $this->assertSame('17.05.2027', $values['pfingstmontag']);
        $this->assertSame('06.05.2027', $values['auffahrt']);
        // zwei Treffer: nicht raten
        $this->assertSame(['', ''], [$values['fruehlingsferien'], $values['fruehlingsferien_lang']]);
        app(Settings::class)->set([DocumentTemplates::key('terminplan') => 'Ferien {fruehlingsferien}'], null);
        $this->assertContains('Frühlingsferien', Letters::problems($round, 'terminplan')['missing']);
        $this->assertStringContainsString('ENTWURF', (new Letters)->bytes($round, 'terminplan', 'docx'));
    }

    public function test_kontakte_aus_der_planung(): void
    {
        $round = $this->round();
        $admin = User::factory()->role('secretariat')->create(['name' => 'Petra Beispiel', 'email' => 'petra@schule.example']);
        $technik = User::factory()->role('admin')->create(['name' => 'Toni Muster', 'email' => 'toni@schule.example']);
        $round->forceFill([
            'administration_contact_id' => $admin->id, 'administration_contact_function' => 'Schulverwaltung', 'administration_contact_phone' => '044 000 00 00',
            'technology_contact_id' => $technik->id,
        ])->save();
        $values = Letters::values($round->refresh());

        $this->assertSame(['Petra Beispiel', 'petra@schule.example', 'Schulverwaltung', '044 000 00 00'], [
            $values['kontakt_administration_name'], $values['kontakt_administration_email'],
            $values['kontakt_administration_funktion'], $values['kontakt_administration_telefon'],
        ]);
        // freiwillige Angaben fehlen: gemeldet statt leerer Klammern
        $this->assertSame(['Toni Muster', '', ''], [$values['kontakt_technik_name'], $values['kontakt_technik_funktion'], $values['kontakt_technik_telefon']]);
        $this->assertContains('Verantwortung Technik: Telefon', Letters::problems($round, 'vorinformation-lehrpersonen')['missing']);
        $word = (new Letters)->bytes($round, 'vorinformation-primar', 'docx');
        $this->assertStringContainsString('Petra Beispiel', $word);
        $this->assertStringContainsString('petra@schule.example, 044 000 00 00', $word);

        // Übersicht ohne Werte, Vorschau mit den Angaben und ohne Zwischenspeicher (Auflagen 1750, 1751)
        $this->signIn('editor');
        $overview = $this->get('/verwaltung/briefe')->assertOk();
        $preview = $this->get('/verwaltung/briefe/vorinformation-primar')->assertOk()->assertSee('petra@schule.example');
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
        foreach (['Petra Beispiel', 'petra@schule.example', '044 000 00 00', 'Toni Muster'] as $value) {
            $overview->assertDontSee($value);
        }

        // gesperrtes Konto: nichts von dieser Person, auch nicht Funktion und Telefon
        $admin->forceFill(['disabled_at' => now()])->save();
        $values = Letters::values($round);
        foreach (['name', 'email', 'funktion', 'telefon'] as $field) {
            $this->assertSame('', $values['kontakt_administration_'.$field], $field);
        }
        $word = (new Letters)->bytes($round, 'vorinformation-primar', 'docx');
        $this->assertStringNotContainsString('Petra Beispiel', $word);
        $this->assertStringContainsString('[fehlt: Verantwortung Administration: Name]', $word);

        $this->signIn('editor');
        $this->get('/verwaltung/briefe')->assertInertia(fn (AssertableInertia $page) => $page->where('letters.0.sources', fn ($sources) => collect($sources)->contains('administration')));
        // Rechte: Namen und Adressen nur mit transition_rounds.write
        $this->signIn('reader');
        $this->get('/verwaltung/einschulungen/'.$round->id.'/briefe/vorinformation-primar.docx')->assertForbidden();
        $this->get('/verwaltung/briefe')->assertForbidden();
    }

    public function test_vorlage_pruefen_mit_vorschau_und_offenen_punkten(): void
    {
        $round = $this->round();
        $this->signIn('editor');
        $this->get('/verwaltung/briefe/vorinformation-primar?einschulung='.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/briefe/show')->where('round.id', $round->id)->where('can_edit_template', false)
            ->where('letter.status', Letters::INCOMPLETE)->has('letter.open', 0)
            ->where('gaps', fn ($gaps) => collect($gaps)->contains('source', 'administration') && collect($gaps)->where('source', 'holidays')->every(fn ($gap) => $gap['url'] === null))
            // die fehlende Angabe ist ein eigenes, hervorgehobenes Stück
            ->where('blocks', fn ($blocks) => collect($blocks)->flatMap(fn ($block) => $block['runs'])
                ->contains(fn ($run) => $run['open'] && $run['text'] === '[fehlt: Verantwortung Administration: Name]')));
        $this->get('/verwaltung/briefe/vereinbarung-primar')->assertNotFound();
        $this->signIn('admin');
        $this->get('/verwaltung/briefe/vorinformation-primar')->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit_template', true));
    }

    public function test_mitgelieferte_briefe_ohne_offene_stellen(): void
    {
        foreach (array_keys(DocumentTemplateCatalog::LETTERS) as $key) {
            $this->assertSame([], DocumentTemplates::openPoints(DocumentTemplates::text($key)), $key);
        }
    }

    public function test_status_einer_vorlage(): void
    {
        $round = $this->round();
        $key = DocumentTemplates::key('terminplan');
        $status = fn (): string => Letters::review('terminplan', Letters::values($round))['status'];
        $this->assertSame(Letters::INCOMPLETE, $status());
        app(Settings::class)->set([$key => 'Brief {empfehlung} [OFFEN: Frist prüfen]'], null);
        $this->assertSame(Letters::DRAFT, $status());
        // fehlende Angaben gehen vor
        app(Settings::class)->set([$key => 'Brief {datenlieferung} [OFFEN: Frist prüfen]'], null);
        $this->assertSame(Letters::INCOMPLETE, $status());
        app(Settings::class)->set([$key => 'Brief {empfehlung}'], null);
        $this->assertSame(Letters::CUSTOMIZED, $status());
        // mitgelieferter Text ohne Lücken: alle Platzhalter gefüllt, keine offene Stelle
        $filled = array_fill_keys(DocumentTemplateCatalog::placeholders('vorinformation-lehrpersonen'), 'x');
        $this->assertSame(Letters::READY, Letters::review('vorinformation-lehrpersonen', $filled)['status']);
    }

    public function test_fehlende_angaben_fuehren_zur_richtigen_seite(): void
    {
        $round = $this->round();
        $gaps = LetterGaps::group($round, ['telefon', 'sportferien_lang', 'sportferien', 'empfehlung_tag', 'kontakt_technik_name'], true);
        $this->assertSame(['technology', 'schedule', 'holidays', 'school'], array_column($gaps, 'source'));
        $this->assertSame(['Sportferien'], $gaps[2]['items']);
        $this->assertStringEndsWith('?reiter=terminplan', (string) $gaps[1]['url']);
        // die Sprungmarke gibt es auf der Seite «Einstellungen»
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups) => collect($groups)->contains('id', explode('#', (string) $gaps[3]['url'])[1])));
        $this->assertSame('/admin/ferien', $gaps[2]['url']);
        // jeder Platzhalter hat einen Ort
        $all = DocumentTemplateCatalog::placeholders('terminplan');
        $this->assertNotContains('', array_merge(...array_column(LetterGaps::group($round, $all, true), 'items')));
        $this->assertNull(LetterGaps::group($round, ['telefon'], false)[0]['url']);
        // abgeschlossen: Planung und Terminplan sind nur lesbar
        $round->forceFill(['status' => RoundStatus::Closed])->save();
        $closed = LetterGaps::group($round, ['empfehlung'], true)[0];
        $this->assertNull($closed['url']);
        $this->assertStringContainsString('abgeschlossen', $closed['hint']);
    }

    public function test_ohne_luecken_kein_entwurf(): void
    {
        $round = $this->round();
        app(Settings::class)->set([DocumentTemplates::key('terminplan') => 'Brief {schuljahr} {empfehlung_lang}'], null);
        $this->assertSame(['missing' => [], 'open' => []], Letters::problems($round, 'terminplan'));
        $this->assertStringNotContainsString('ENTWURF', (new Letters)->bytes($round, 'terminplan', 'docx'));
        app(Settings::class)->set([DocumentTemplates::key('terminplan') => 'Brief {datenlieferung}'], null);
        $this->assertStringContainsString('[fehlt: Datenlieferung der Primarschulen bis]', (new Letters)->bytes($round, 'terminplan', 'docx'));
    }

    public function test_designer_vorschau_und_speichern(): void
    {
        // Vorgabe: die öffentliche Demo (#737)
        $this->assertSame('https://registry-demo.eduksx.ch/demo', RegistrySettings::demoAddress());
        app(Settings::class)->set([RegistrySettings::DEMO_URL => 'https://demo.schule.example'], null);
        $this->assertSame('https://demo.schule.example', RegistrySettings::demoAddress());
        $this->signIn('secretariat');
        $this->post('/admin/mail/dokumente/terminplan/vorschau', ['body' => 'x'])->assertForbidden();
        $this->signIn('admin');
        $this->get('/admin/mail/dokumente/terminplan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template.letter', true)->where('placeholders.0.group', 'Schule und Dokument'));
        $blocks = $this->postJson('/admin/mail/dokumente/terminplan/vorschau', ['body' => "| {empfehlung} | <b> |\n{unterschriften}"])
            ->assertOk()->json('blocks');
        $this->assertSame(['row', 'paragraph'], array_column($blocks, 'type'));
        $this->assertSame(['02.03.2027', '<b>'], [$blocks[0]['runs'][0]['text'], $blocks[0]['right'][0]['text']]);
        $this->assertSame('02.03.2027', $blocks[1]['runs'][0]['text']);
        // {unterschriften} ist in Briefen ein Termin: auch mitten im Satz und mehrfach
        $this->put('/admin/mail/dokumente/terminplan', ['body' => 'bis {unterschriften}, spätestens {unterschriften}'])->assertSessionHasNoErrors();
        $this->put('/admin/mail/dokumente/terminplan', ['body' => '{gemeinde}'])->assertSessionHasErrors('body');
        $this->assertStringStartsWith('%PDF-', (string) $this->get('/admin/mail/dokumente/terminplan/vorschau.pdf')->assertOk()->getContent());
    }
}
