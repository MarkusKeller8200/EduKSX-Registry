<?php

namespace Tests\Feature;

use App\Approvals\SchoolApprovals;
use App\Documents\DocumentDocx;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Mail\Templates\MailTemplates;
use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardDecisionLetter;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use ZipArchive;

/**
 * Brief «Entscheid der Schulpflege» (#740, Datenschutz-Auflagen 1986–1989): Rechte, nur nach dem Entscheid, je Person nur
 * die eigene Adresse, «ENTWURF» bis Bezirksrat und Angaben erfasst sind, nichts Verräterisches im Dateinamen. Nur erfundene Daten.
 */
final class BoardDecisionLetterTest extends TestCase
{
    use ApprovesTexts, RefreshDatabase, TransitionFixtures;

    private TransitionGuardian $first;

    private TransitionGuardian $second;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        TransitionGuardian::query()->where('transition_student_id', $this->student->id)->delete();
        $this->student->forceFill(['street_address' => 'Kinderweg 9', 'postal_code' => '8001', 'locality' => 'Kindhausen'])->save();
        $this->first = $this->guardian(1, 'Erika', ['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen']);
        $this->second = $this->guardian(2, 'Hans', null);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $this->student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => ParentConsent::Disagreed->value,
            ]);
        }
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'A',
            'levels' => ['mathematics' => 'II'], 'referred_on' => '2027-04-26', 'hearing_held_on' => '2027-05-12',
            'decided_on' => '2027-05-20', 'decision_reference' => '2027-14',
        ]);
    }

    /** @param  array<string, string>|null  $details */
    private function guardian(int $position, string $name, ?array $details): TransitionGuardian
    {
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => $position]);
        $guardian->forceFill(['first_name' => $name, 'last_name' => 'Muster', 'details' => $details])->save();

        return $guardian;
    }

    private function url(TransitionGuardian $guardian, ?TransitionStudent $student = null): string
    {
        return '/verwaltung/kinder/'.($student ?? $this->student)->id.'/schulpflege/entscheid/'.$guardian->id.'.docx';
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/schulpflege';
    }

    /** @return array<string, string> Teile der Word-Datei, Text ohne Auszeichnung unter «text» */
    private function parts(string $bytes): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'brief');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $parts = [];
        foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml', 'docProps/core.xml'] as $name) {
            $parts[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();
        unlink($path);
        $parts['text'] = html_entity_decode(strip_tags(str_replace(['<w:br/>', '</w:p>'], "\n", $parts['word/document.xml'])));

        return $parts;
    }

    private function board(): PlacementDecision
    {
        return PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->firstOrFail();
    }

    public function test_brief_mit_entscheid_und_nur_der_eigenen_adresse(): void
    {
        $this->signIn('admin');
        $response = $this->get($this->url($this->first))->assertOk();
        $this->assertSame(DocumentDocx::MIME, $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="brief-uebertritt.docx"', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $parts = $this->parts((string) $response->getContent());
        foreach (["Erika Muster\nMusterweg 1\n8888 Musterhausen", 'Zoë', '20.05.2027, Geschäft 2027-14', 'Abteilung A, Mathematik II', 'am 12.05.2027 angehört', '[fehlt: Begründung', '[fehlt: Abteilung bis zum Rekursentscheid', '[fehlt: Zuständiger Bezirksrat', 'innert 30 Tagen', 'Präsidium', 'Schreiberin oder Schreiber', 'Kopie an: Schulleitung der Primarschule'] as $text) {
            $this->assertStringContainsString($text, $parts['text']);
        }
        foreach (['Kinderweg', 'Kindhausen', 'Hans'] as $text) {
            $this->assertStringNotContainsString($text, $parts['text']);
        }
        // Eigenschaften, Kopf und Fuss verraten weder Kind noch Verfahren
        $frame = $parts['docProps/core.xml'].$parts['word/header1.xml'].$parts['word/footer1.xml'];
        foreach (['Zoë', 'Erika', 'Schulpflege', 'Rekurs', 'Entscheid'] as $text) {
            $this->assertStringNotContainsString($text, $frame);
        }

        // die zweite Person ohne eigene Adresse: Lücke statt fremder Adresse
        $other = $this->parts((string) $this->get($this->url($this->second))->assertOk()->getContent());
        $this->assertStringContainsString('Hans Muster', $other['text']);
        $this->assertStringContainsString('[fehlt: Adresse dieser Person]', $other['text']);
        foreach (['Kinderweg', 'Musterweg', 'Erika'] as $text) {
            $this->assertStringNotContainsString($text, $other['text']);
        }
    }

    public function test_entwurf_bis_offene_punkte_und_angaben_erledigt_sind(): void
    {
        $this->signIn('admin');
        $header = fn (TransitionGuardian $g): string => $this->parts((string) $this->get($this->url($g))->assertOk()->getContent())['word/header1.xml'];
        $this->assertStringContainsString('ENTWURF', $header($this->first));

        app(Settings::class)->set([
            DocumentTemplates::key(DocumentTemplateCatalog::BOARD_DECISION) => "{eltern_name}\n{eltern_adresse}\n\nEntscheid {entscheid}: {zuteilung}. Angehört am {anhoerung_am}.\n\n{begruendung}\n\nBezirksrat {bezirksrat}. {waehrend_rekurs}",
        ], null);
        // ohne Bezirksrat in den Einstellungen bleibt der Brief ein Entwurf
        $this->assertStringContainsString('ENTWURF', $header($this->first));
        app(Settings::class)->set([RegistrySettings::DISTRICT_COUNCIL => 'Musterbezirk, Musterplatz 1, 8888 Musterhausen'], null);
        $this->assertStringContainsString('Bezirksrat Musterbezirk, Musterplatz 1, 8888 Musterhausen.', $this->parts((string) $this->get($this->url($this->first))->getContent())['text']);
        // ohne Bestätigung der Schulpflege ebenfalls (#780)
        $this->assertStringContainsString('ENTWURF', $header($this->first));
        $this->approve(SchoolApprovals::BOARD_LETTER);
        // Begründung, Zuteilung während eines Rekurses und Adresse ergänzt die Schule in Word, das ist kein Entwurf
        $this->assertStringNotContainsString('ENTWURF', $header($this->first));
        $this->assertStringNotContainsString('ENTWURF', $header($this->second));

        $this->board()->forceFill(['hearing_held_on' => null])->save();
        $this->assertStringContainsString('ENTWURF', $header($this->first));
    }

    /** Vorschau als PDF (#837): gleiche Rechte, eigener Nachweis */
    public function test_vorschau_als_pdf(): void
    {
        $url = substr($this->url($this->first), 0, -5).'/vorschau.pdf';
        $this->signIn('secretariat');
        $this->get($url)->assertForbidden();
        $this->signIn('admin');
        $answer = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', (string) $answer->headers->get('Content-Disposition'));
        $this->assertStringContainsString('"preview":true', (string) DB::table('security_events')->where('action', 'placement.board_letter')->sole()->details);
    }

    public function test_leseprotokoll_und_nachweis_ohne_namen(): void
    {
        $this->signIn('admin');
        $reads = DB::table('security_events')->where('action', 'placement_decisions.read')->count();
        $this->get($this->url($this->first))->assertOk();
        $this->assertSame($reads + 1, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
        $event = DB::table('security_events')->where('action', 'placement.board_letter')->sole();
        $this->assertStringContainsString($this->first->id, (string) $event->details);
        foreach (['Muster', 'Zoë', '2027-14'] as $text) {
            $this->assertStringNotContainsString($text, (string) $event->details);
        }
    }

    public function test_nur_mit_entscheid_und_eintretend(): void
    {
        $this->signIn('admin');
        $this->board()->forceFill(['decided_on' => null, 'division' => null])->save();
        $this->get($this->url($this->first))->assertRedirect($this->pageUrl())->assertSessionHasErrors('board');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.decision_letters', []));

        $this->board()->forceFill(['decided_on' => '2027-05-20', 'division' => 'A'])->save();
        $this->student->forceFill(['not_entering_at' => now()]);
        $this->assertFalse(BoardDecisionLetter::applies($this->student, $this->board()));
        $this->assertSame(0, DB::table('security_events')->where('action', 'placement.board_letter')->count());
    }

    public function test_rechte_und_fremde_person(): void
    {
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->url($this->first))->assertForbidden();
        }
        $this->signIn('admin');
        $other = TransitionStudent::query()->where('transition_round_id', $this->round->id)->whereKeyNot($this->student->id)->firstOrFail();
        $this->get($this->url($this->first, $other))->assertNotFound();
    }

    public function test_liste_nennt_personen_und_was_zu_klaeren_ist(): void
    {
        $this->second->forceFill(['no_delivery_at' => now()])->save();
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.decision_letters', [
                ['id' => $this->first->id, 'name' => 'Erika Muster', 'address' => true, 'clarify' => false],
                ['id' => $this->second->id, 'name' => 'Hans Muster', 'address' => false, 'clarify' => true],
            ]));

        // ein widerrufener Elternzugang zählt wie ein gesperrter
        $access = new ParentAccess;
        $access->forceFill([
            'organization_id' => $this->first->organization_id, 'transition_student_id' => $this->student->id,
            'transition_guardian_id' => $this->first->id, 'revoked_at' => now(),
        ])->save();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.decision_letters.0.clarify', true));

        // der Abschluss löscht die Vermerke: allgemeiner Hinweis, auch nach dem Wiederöffnen (#771)
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.letters_access_gone', false));
        $access->delete();
        foreach ([['status' => 'closed'], ['status' => 'open', 'reopened_at' => now()]] as $state) {
            $this->round->forceFill($state)->save();
            $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
                ->where('cases.0.decision_letters.0.clarify', false)->where('cases.0.decision_letters.1.clarify', true)->where('cases.0.letters_access_gone', true));
        }

        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, ['placement_decisions.board_write']))]);
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->missing('cases.0.decision_letters')->missing('cases.0.letters_access_gone'));
        $this->get($this->url($this->first))->assertForbidden();
    }

    public function test_vorlage_ist_kein_brief_der_einschulung(): void
    {
        $key = DocumentTemplateCatalog::BOARD_DECISION;
        $text = DocumentTemplateCatalog::get($key)['body'] ?? '';
        $this->assertSame([], MailTemplates::unknown($text, DocumentTemplateCatalog::placeholders($key)));
        $this->assertFalse(DocumentTemplates::looseBraces($text));
        $this->assertFalse(DocumentTemplates::looseBrackets($text));
        $this->assertStringNotContainsString('ß', $text);
        $this->assertSame([], DocumentTemplates::openPoints($text));
        $this->assertFalse(DocumentTemplateCatalog::isLetter($key));

        $this->signIn('admin');
        $this->get('/verwaltung/briefe/'.$key.'?einschulung='.$this->round->id)->assertNotFound();
        $this->get('/verwaltung/briefe?einschulung='.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('board_letter.open', 0)->where('board_letter.council_missing', true)
            ->where('letters', fn ($letters): bool => ! collect($letters)->contains('key', $key)));
        $this->get('/admin/mail/dokumente/'.$key)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template.letter', false)->where('template.sendable', false));
    }

    /** Entscheid Projektverantwortliche:r 30.12.2026 (#1012, Auflage 2523): bei Schutz nur die Administration */
    public function test_geschuetzte_kontaktangaben_brief_nur_fuer_die_administration(): void
    {
        $this->signIn('school_head');
        $this->get($this->url($this->first))->assertOk();
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        foreach ([$this->url($this->first), str_replace('.docx', '/vorschau.pdf', $this->url($this->first))] as $url) {
            $response = $this->get($url)->assertForbidden();
            $this->assertStringNotContainsString('Musterweg', (string) $response->getContent());
        }
        $this->withoutVite()->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.contacts_hidden', true));
        $events = DB::table('security_events')->where('action', 'protected_contacts.refused')->get();
        $this->assertCount(2, $events);
        $details = (string) $events[0]->details;
        $this->assertStringContainsString('board_letter', $details);
        $this->assertStringContainsString($this->student->id, $details);
        foreach (['Muster', $this->first->id] as $text) {
            $this->assertStringNotContainsString($text, $details);
        }

        $this->signIn('admin');
        $this->get($this->url($this->first))->assertOk();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.contacts_hidden', false));
    }
}
