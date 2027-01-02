<?php

namespace Tests\Feature;

use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Documents\Letters;
use App\Documents\TemplateStore;
use App\Models\DocumentTemplateVersion;
use App\Models\LetterTemplate;
use App\Models\TransitionRound;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** Eigene Korrespondenzvorlagen (#640), Briefpapier (#641) und frühere Fassungen (#642). */
final class OwnLetterTemplateTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/mail/dokumente';

    private function own(string $body = 'Guten Tag {schuljahr}', string $label = 'Einladung Infoabend'): LetterTemplate
    {
        return app(TemplateStore::class)->create($label, 'Eltern der 6. Klassen', $body);
    }

    public function test_eigene_vorlage_anlegen_bearbeiten_und_loeschen(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('admin');
        $this->post(self::URL, ['label' => 'Einladung Infoabend', 'recipients' => 'Eltern'])->assertSessionHasNoErrors();
        $own = LetterTemplate::query()->sole();
        $key = $own->key();
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->has('documents', 8)->where('documents.7.key', $key)->where('documents.7.own', true));
        // leer angelegt: ein offener Punkt, also Entwurf
        $this->get('/verwaltung/briefe')->assertInertia(fn (AssertableInertia $page) => $page->has('letters', 4)->where('letters.3.key', $key)->where('letters.3.open', 1));

        $this->put(self::URL."/{$key}", ['body' => 'Schuljahr {schuljahr}'])->assertSessionHasNoErrors();
        $this->put(self::URL."/{$key}", ['body' => 'Kind {kind_name}'])->assertSessionHasErrors('body');
        $this->get("/verwaltung/briefe/{$key}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('letter.status', Letters::READY)->where('letter.label', 'Einladung Infoabend'));
        $file = $this->get("/verwaltung/einschulungen/{$round->id}/briefe/{$key}.docx")->assertOk();
        $this->assertStringContainsString('einladung-infoabend-2027-28.docx', (string) $file->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Schuljahr 2027/28', (string) $file->getContent());
        $this->assertStringStartsWith('%PDF-', (string) $this->get(self::URL."/{$key}/vorschau.pdf")->assertOk()->getContent());

        // Name nur einmal, auch nicht der einer mitgelieferten Vorlage
        $this->post(self::URL, ['label' => 'einladung infoabend'])->assertSessionHasErrors('label');
        $this->post(self::URL, ['label' => 'Terminplan'])->assertSessionHasErrors('label');
        $this->put(self::URL."/{$key}/angaben", ['label' => 'Infoabend', 'recipients' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Infoabend', $own->refresh()->label);

        // Kopie eines Briefs ja, der Vereinbarung nein
        $this->post(self::URL, ['label' => 'Kopie', 'source' => 'terminplan'])->assertSessionHasNoErrors();
        $this->assertSame(DocumentTemplates::text('terminplan'), LetterTemplate::query()->where('label', 'Kopie')->sole()->body);
        $this->post(self::URL, ['label' => 'Vertrag', 'source' => 'vereinbarung-primar'])->assertSessionHasErrors('source');

        $this->delete(self::URL.'/terminplan')->assertNotFound();
        $this->delete(self::URL."/{$key}")->assertRedirect(self::URL);
        $this->assertSame(0, DocumentTemplateVersion::query()->where('template_key', $key)->count());
        $this->get("/verwaltung/briefe/{$key}")->assertNotFound();
        $this->get('/verwaltung/briefe/eigene-x')->assertNotFound();
        // Historie und Protokoll ohne Text und Bezeichnung
        $history = DB::table(DataChanges::table())->where('subject_type', 'letter_templates')->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString('nfoabend', $history);
        $this->assertStringNotContainsString('nfoabend', DB::table('security_events')->get()->toJson());
    }

    public function test_rechte(): void
    {
        $key = $this->own()->key();
        $version = app(TemplateStore::class)->versions($key)->sole()->id;
        $this->signIn('secretariat');
        $this->post(self::URL, ['label' => 'x'])->assertForbidden();
        $this->delete(self::URL."/{$key}")->assertForbidden();
        $this->get(self::URL."/{$key}/fassungen/{$version}")->assertForbidden();
        $this->get(self::URL.'/briefpapier')->assertForbidden();
        $this->put(self::URL.'/briefpapier', [])->assertForbidden();
        // ansehen und herunterladen wie die mitgelieferten
        TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->get("/verwaltung/briefe/{$key}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit_template', false));
    }

    public function test_aendern_nur_mit_frischem_zweitem_faktor(): void
    {
        $key = $this->own()->key();
        $version = app(TemplateStore::class)->versions($key)->sole()->id;
        $this->signIn('admin');
        $this->travel(11)->minutes();
        $this->postJson(self::URL, ['label' => 'x'])->assertStatus(423);
        $this->putJson(self::URL."/{$key}", ['body' => 'x'])->assertStatus(423);
        $this->putJson(self::URL."/{$key}/angaben", ['label' => 'x'])->assertStatus(423);
        $this->deleteJson(self::URL."/{$key}")->assertStatus(423);
        $this->deleteJson(self::URL."/{$key}/fassungen/{$version}")->assertStatus(423);
        $this->putJson(self::URL.'/briefpapier', [])->assertStatus(423);
        $this->assertSame('Einladung Infoabend', LetterTemplate::query()->sole()->label);
        // ansehen geht ohne neue Bestätigung
        $this->getJson(self::URL."/{$key}/fassungen/{$version}")->assertOk();
    }

    public function test_hoechstzahl_eigener_vorlagen_und_speichern_nach_dem_loeschen(): void
    {
        foreach (range(1, TemplateStore::MAX_OWN) as $number) {
            LetterTemplate::query()->create(['label' => "Vorlage {$number}", 'recipients' => '', 'body' => 'Text']);
        }
        $this->signIn('admin');
        $this->post(self::URL, ['label' => 'Eine zu viel'])->assertSessionHasErrors('label');
        $own = LetterTemplate::query()->firstOrFail();
        app(TemplateStore::class)->delete($own);
        $this->expectException(NotFoundHttpException::class);
        app(TemplateStore::class)->save($own->key(), 'Neu', null, null);
    }

    public function test_fassungen_hoechstens_zehn_und_wiederherstellen(): void
    {
        $this->signIn('admin');
        $original = DocumentTemplates::text('terminplan');
        foreach (range(1, 12) as $number) {
            $this->put(self::URL.'/terminplan', ['body' => "Fassung {$number}"])->assertSessionHasNoErrors();
        }
        $versions = app(TemplateStore::class)->versions('terminplan');
        $this->assertSame(array_map(fn (int $number): string => "Fassung {$number}", range(12, 3)), $versions->pluck('body')->all());
        $this->get(self::URL.'/terminplan')->assertInertia(fn (AssertableInertia $page) => $page->has('versions', 10)
            ->where('versions.0.current', true)->where('versions.1.current', false)->missing('versions.0.body')->where('template.default_body', $original));
        $old = $versions[1];
        $this->getJson(self::URL."/terminplan/fassungen/{$old->id}")->assertOk()->assertJsonPath('body', 'Fassung 11')->assertHeader('Cache-Control', 'no-store, private');
        // Fassung einer anderen Vorlage
        $this->getJson(self::URL."/vorinformation-primar/fassungen/{$old->id}")->assertNotFound();
        $this->delete(self::URL."/terminplan/fassungen/{$old->id}")->assertSessionHasNoErrors();
        $this->delete(self::URL."/terminplan/fassungen/{$versions[0]->id}")->assertSessionHasErrors('version');
        $this->assertSame(9, app(TemplateStore::class)->versions('terminplan')->count());
        // die Historie der Einstellungen hält den Text nicht zusätzlich
        $history = DB::table(DataChanges::table())->where('subject_type', 'settings')->pluck('changes');
        $this->assertCount(12, $history);
        $this->assertStringNotContainsString('Fassung', $history->implode(' '));
    }

    public function test_bisheriger_text_wird_zur_fassung_und_konflikt_gemeldet(): void
    {
        app(Settings::class)->set([DocumentTemplates::key('terminplan') => 'Alter Text'], null);
        $this->signIn('admin');
        $stamp = TemplateStore::stamp('Alter Text');
        $this->put(self::URL.'/terminplan', ['body' => 'Neuer Text', 'stamp' => $stamp])->assertSessionHasNoErrors();
        $this->assertSame(['Neuer Text', 'Alter Text'], app(TemplateStore::class)->versions('terminplan')->pluck('body')->all());
        $this->put(self::URL.'/terminplan', ['body' => 'Dritter Text', 'stamp' => $stamp])->assertSessionHasErrors('body');
        $this->assertSame('Neuer Text', DocumentTemplates::text('terminplan'));
    }

    public function test_andere_organisation_sieht_nichts(): void
    {
        $own = $this->own();
        $other = (string) Str::uuid7();
        $this->signIn('admin');
        $this->put(self::URL.'/terminplan', ['body' => 'Erste Fassung'])->assertSessionHasNoErrors();
        $foreign = app(TemplateStore::class)->versions('terminplan')->firstOrFail()->id;
        DB::table('document_template_versions')->where('template_key', 'terminplan')->update(['organization_id' => $other]);
        $this->getJson(self::URL."/terminplan/fassungen/{$foreign}")->assertNotFound();
        $this->delete(self::URL."/terminplan/fassungen/{$foreign}")->assertNotFound();
        $this->assertSame(1, DB::table('document_template_versions')->where('id', $foreign)->count());

        DB::table('document_template_versions')->where('letter_template_id', $own->id)->delete();
        DB::table('letter_templates')->where('id', $own->id)->update(['organization_id' => $other]);
        $this->assertNull(LetterTemplate::findByKey($own->key()));
        $this->get(self::URL.'/'.$own->key())->assertNotFound();
        $this->delete(self::URL.'/'.$own->key())->assertNotFound();
        $this->assertSame(1, DB::table('letter_templates')->count());
    }

    public function test_briefpapier_in_word_pdf_und_vorschau(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Musterweg 1', 'school.phone' => ''], null);
        $key = $this->own()->key();
        $before = (new Letters)->bytes($round, $key, 'docx');
        $this->assertStringContainsString('w:top="1814" w:right="1417" w:bottom="1417" w:left="1417"', $before);
        $this->assertStringNotContainsString('w:val="Absender"/>', $before);

        $this->signIn('admin');
        $valid = ['sender' => '{schule} · {telefon} · {strasse}', 'footer' => "Zeile eins\n{schule}", 'left' => 30, 'right' => 20, 'top' => 40, 'bottom' => 30];
        $this->put(self::URL.'/briefpapier', $valid)->assertSessionHasNoErrors();
        // Freitext nicht in der Historie der Einstellungen (1755)
        $history = DB::table(DataChanges::table())->where('subject_type', 'settings')->whereIn('subject_id', [Letterhead::SENDER, Letterhead::FOOTER])->pluck('changes');
        $this->assertCount(2, $history);
        $this->assertStringNotContainsString('eins', $history->implode(' '));
        $this->assertStringNotContainsString('schule', $history->implode(' '));
        $docx = (new Letters)->bytes($round, $key, 'docx');
        // leere Telefonnummer: kein übriger Punkt
        $this->assertStringContainsString('Sekundarschule Musterhausen · Musterweg 1', $docx);
        $this->assertStringContainsString('Zeile eins', $docx);
        $this->assertStringContainsString('w:top="2268" w:right="1134" w:bottom="1701" w:left="1701"', $docx);
        $this->assertStringStartsWith('%PDF-', (new Letters)->bytes($round, $key, 'pdf'));
        $this->get("/verwaltung/briefe/{$key}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sender.line', 'Sekundarschule Musterhausen · Musterweg 1')->where('sender.footer', ['Zeile eins', 'Sekundarschule Musterhausen']));
        $this->assertStringStartsWith('%PDF-', (string) $this->get(self::URL.'/briefpapier/muster.pdf')->assertOk()->getContent());

        $this->put(self::URL.'/briefpapier', ['sender' => '{kontakt_technik_name}'] + $valid)->assertSessionHasErrors('sender');
        $this->put(self::URL.'/briefpapier', ['sender' => "a\nb"] + $valid)->assertSessionHasErrors('sender');
        $this->put(self::URL.'/briefpapier', ['footer' => "a\nb\nc", 'left' => 5] + $valid)->assertSessionHasErrors('left');
        $this->get(self::URL.'/briefpapier')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/mail/briefpapier', false)->where('margins.0.value', 30));
    }
}
