<?php

namespace Tests\Feature;

use App\Access\HouseScope;
use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureService;
use App\Signature\SignedOriginals;
use App\Transition\Export\SignedDecisions;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\NotEnteringService;
use App\Transition\ReopenReason;
use App\Transition\Scan\PaperScans;
use App\Auth\TwoFactor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\Unit\MemoryZipTest;

/**
 * Unterschriebene Blätter im Original (#833, U157, Auflagen 2434–2442): unverändert nach geänderten Angaben, «Ersetzt» nach einer
 * Korrektur, Rechte, Löschwege mit zwei Fassungen, Auskunft. Nur erfundene Daten.
 */
final class SignedOriginalTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const PDF = "%PDF-1.7\nerfundenes Blatt\n%%EOF";

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->useLegacyForms();
        $this->requireSpecialNeeds($this->student);
        $this->fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->fake);
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
    }

    private function submitted(): void
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'special_needs_completed_at' => now()])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'agreed']);
    }

    private function student(): TransitionStudent
    {
        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    /** Alle nötigen Personen unterschreiben vor Ort. */
    private function signOnsite(string $document = 'formular'): void
    {
        $this->signInTeacher();
        foreach (['guardian_1' => 'Erika Elternteil', 'teacher' => 'Klara Lehrperson'] as $role => $name) {
            $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', [
                'document' => $document, 'role' => $role, 'method' => 'typed', 'typed_name' => $name,
            ])->assertSessionHasNoErrors();
        }
    }

    private function reopen(bool $keep = true): void
    {
        app(TransitionFormService::class)->reopen($this->student(), ReopenReason::cases()[0], keepSheets: $keep);
    }

    private function resubmit(): void
    {
        TransitionForm::query()->where('transition_student_id', $this->student->id)->update(['submitted_at' => now()]);
    }

    /** @param  array<string, mixed>  $values */
    private function original(array $values = []): SignedOriginal
    {
        $original = new SignedOriginal($values + ['transition_student_id' => $this->student->id, 'document' => 'formular', 'source' => 'onsite', 'version' => 1, 'signed_at' => now(), 'delete_after' => now()->addYear()]);
        $original->setPdf(self::PDF);
        $original->save();

        return $original;
    }

    private function scan(string $document = 'formular', bool $keep = true): PaperScan
    {
        $scan = new PaperScan(['transition_student_id' => $this->student->id, 'document' => $document, 'pages' => 1, 'keep_replaced' => $keep, 'delete_after' => now()->addMonth()]);
        $scan->setPdf(self::PDF);
        $scan->save();

        return $scan;
    }

    private function url(SignedOriginal $original, string $suffix = '.pdf'): string
    {
        return '/verwaltung/kinder/'.$original->transition_student_id.'/unterschriebene-blaetter/'.$original->id.$suffix;
    }

    public function test_erst_die_letzte_unterschrift_legt_das_blatt_ab_und_es_bleibt_byte_gleich(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', ['document' => 'formular', 'role' => 'guardian_1', 'method' => 'typed', 'typed_name' => 'Erika Elternteil'])->assertSessionHasNoErrors();
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', ['document' => 'formular', 'role' => 'teacher', 'method' => 'typed', 'typed_name' => 'Klara Lehrperson'])->assertSessionHasNoErrors();

        $original = SignedOriginal::query()->sole();
        $bytes = $original->pdf();
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertSame(1, $original->version);
        $this->assertNull($original->superseded_at);
        $this->assertSame(DocumentCode::query()->where('document', 'formular')->sole()->id, $original->document_code_id);
        $this->assertTrue($original->delete_after->equalTo(PaperScans::deleteAfter($this->student(), 'formular')));
        $this->assertStringNotContainsString('%PDF', (string) DB::table('signed_originals')->value('content'));
        $this->assertArrayNotHasKey('content', $original->toArray());

        // geänderte Personalien, neues Logo oder Recht: dieselbe Datei
        TransitionStudent::query()->whereKey($this->student->id)->update(['family_name' => 'Neuername']);
        config(['registry.school.name' => 'Andere Schule Musterhausen']);
        $this->assertSame($bytes, $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
        $this->signIn('admin');
        $this->assertSame($bytes, $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
        $this->assertSame($bytes, $this->get($this->url($original))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent());
        // die Vorschau bleibt eine Vorschau
        $this->assertNotSame($bytes, $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf?vorschau=1')->assertOk()->getContent());
        // das Ablegen verrät nicht, wer am Gespräch fehlte
        $this->assertFalse(DB::table('security_events')->where('action', 'like', 'signed_originals.stored%')->exists());
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'signed_originals')->exists());
    }

    public function test_korrektur_behaelt_das_alte_blatt_als_ersetzt_und_legt_ein_neues_an(): void
    {
        $this->submitted();
        $this->signOnsite();
        $first = SignedOriginal::query()->sole();
        [$bytes, $deadline] = [$first->pdf(), $first->delete_after];

        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();
        $first->refresh();
        $this->assertNotNull($first->superseded_at);
        $this->assertTrue($first->delete_after->equalTo($deadline));
        $this->assertSame($bytes, $first->pdf());
        $this->assertSame(0, OnsiteSignature::query()->count());
        $this->assertNull(SignedOriginals::deliverable($this->student(), 'formular'));
        $this->assertTrue(DB::table('security_events')->where('action', 'signed_originals.replaced')->exists());

        $decision = PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole();
        $decision->update(['division' => $decision->division === 'A' ? 'B' : 'A']);
        $this->resubmit();
        $this->signOnsite();
        $second = SignedOriginal::query()->whereNull('superseded_at')->sole();
        $this->assertSame(2, $second->version);
        $this->assertNotSame($bytes, $second->pdf());
        // ein Scan des alten Blatts gehört zu dessen Code, nicht zum neuen Blatt
        $this->assertNotSame($first->document_code_id, $second->document_code_id);

        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('signed_originals', 2)
            ->where('signed_originals.0.version', 2)->where('signed_originals.0.superseded_on', null)
            ->where('signed_originals.1.version', 1)->where('signed_originals.1.superseded_on', now()->toDateString())
            ->where('signed_originals.1.code', $first->documentCode?->code));
        $this->assertSame($bytes, $this->get($this->url($first))->assertOk()->getContent());
        $this->assertSame($second->pdf(), $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
        // Lehrperson: nur das geltende Blatt, keine Adresse und kein Hinweis auf das ersetzte
        $this->signInTeacher();
        $this->assertSame($second->pdf(), $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertDontSee('signed_originals')->assertDontSee($first->id);
    }

    public function test_foerdermassnahmen_werden_beim_korrigieren_sofort_geloescht(): void
    {
        $this->submitted();
        $this->original(['document' => 'rueckseite']);
        $this->scan('rueckseite');
        $this->reopen();
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->assertSame(0, PaperScan::query()->count());
    }

    public function test_ersetzter_scan_bleibt_unveraendert_ausser_von_vor_dem_update_oder_mit_ahv_nummer(): void
    {
        $this->submitted();
        $scan = $this->scan();
        $stored = DB::table('paper_scans')->where('id', $scan->id)->first();
        $this->assertNotNull($stored);
        $this->reopen();
        $row = DB::table('signed_originals')->first();
        $this->assertNotNull($row);
        $this->assertSame([$stored->content, $stored->sha256, $stored->delete_after], [$row->content, $row->sha256, $row->delete_after]);
        $this->assertSame('scan', $row->source);
        $this->assertSame(self::PDF, SignedOriginal::query()->sole()->pdf());
        $this->assertSame(0, PaperScan::query()->count());

        // zugesagt war das sofortige Löschen (Auflage 2435)
        $this->resubmit();
        $this->scan(keep: false);
        $this->reopen();
        $this->resubmit();
        $this->scan()->forceFill(['may_show_social_security_number' => true])->save();
        $this->reopen();
        $this->assertSame(1, SignedOriginal::query()->count());
        $this->assertSame(0, PaperScan::query()->count());
    }

    public function test_vor_dem_update_begonnene_unterschrift_wird_nicht_aufbewahrt(): void
    {
        $this->submitted();
        $row = new OnsiteSignature(['transition_student_id' => $this->student->id, 'document' => 'formular', 'signer_role' => 'guardian_1']);
        $row->setTypedName('Erika Elternteil');
        $row->signed_at = now();
        $row->save();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', ['document' => 'formular', 'role' => 'teacher', 'method' => 'typed', 'typed_name' => 'Klara Lehrperson'])->assertSessionHasNoErrors();
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk();
    }

    public function test_deepsign_original_wird_vor_dem_ersetzen_geholt_und_behalten(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = SignatureRequest::query()->where('document_kind', 'form')->sole();
        $this->fake->sign((string) $form->provider_document_id);
        // unterschrieben, aber noch nicht abgeholt
        $form->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

        $this->signIn('editor');
        $url = '/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen';
        $this->fake->failNext('download', 'unreachable');
        $this->post($url, ['reason' => 'incorrect_data'])->assertSessionHasErrors('reason');
        $this->assertSame('completed', $form->refresh()->status);
        // nichts zurückgezogen, solange das Original nicht gesichert ist
        $this->assertSame([], array_filter($this->fake->calls, fn (string $call): bool => str_starts_with($call, 'withdraw:')));

        $this->post($url, ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();
        $original = SignedOriginal::query()->sole();
        $this->assertSame(['deepsign', 'formular'], [$original->source, $original->document]);
        $this->assertSame($form->refresh()->signed_sha256, $original->sha256);
        $this->assertStringStartsWith('%PDF', $original->pdf());
        $this->assertSame('superseded', $form->status);
        $this->assertSame(0, SignedDocument::query()->count());
    }

    public function test_falsche_person_auf_dem_blatt_loescht_statt_behaelt(): void
    {
        $this->submitted();
        $this->original();
        $this->scan();
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data', 'discard_sheets' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->assertSame(0, PaperScan::query()->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'signed_originals.deleted')->exists());
    }

    public function test_rechte_zum_ansehen_und_loeschen(): void
    {
        $this->submitted();
        $sheet = $this->original(['superseded_at' => now()]);
        $special = $this->original(['document' => 'rueckseite']);
        $current = $this->original(['version' => 2]);

        $this->get($this->url($sheet))->assertRedirect();
        $this->signInTeacher();
        $this->assertNotSame(200, $this->get($this->url($sheet))->getStatusCode());
        $this->flushSession();

        // anderes Kind, unbekannte Fassung
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->foreignStudent->id.'/unterschriebene-blaetter/'.$sheet->id.'.pdf')->assertNotFound();
        $this->get($this->url($sheet))->assertOk();
        $details = json_decode((string) DB::table('security_events')->where('action', 'signed_originals.read')->value('details'), true);
        $this->assertSame(1, $details['version'] ?? null);
        // ein geltendes Blatt lässt sich nicht einzeln löschen
        $this->delete($this->url($current, ''))->assertNotFound();
        $this->delete($this->url($sheet, ''))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$special->id, $current->id], SignedOriginal::query()->orderByDesc('document')->pluck('id')->all());

        // ohne Recht auf Nationalität und Erstsprache kein Formular, ohne Recht für die Beilage kein Hinweis darauf
        $roles = (array) config('eduksx.access.roles.school_head');
        config(['eduksx.access.roles.school_head' => array_values(array_diff($roles, ['transition_students.read_protected', 'transition_students.read_special_needs']))]);
        $this->signIn('school_head');
        $this->get($this->url($current))->assertForbidden();
        $this->get($this->url($special))->assertNotFound();
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->has('signed_originals', 1)->where('signed_originals.0.url', null));
    }

    public function test_geschuetzte_kontaktangaben_kommen_nicht_mit_dem_original_heraus(): void
    {
        $this->submitted();
        $this->signOnsite();
        $bytes = SignedOriginal::query()->sole()->pdf();
        TransitionStudent::query()->whereKey($this->student->id)->update(['contact_protected_at' => now()]);
        $this->assertNotSame($bytes, $this->get('/uebertritt/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
        $this->assertNull(SignedOriginals::deliverable($this->student(), 'formular'));
    }

    public function test_andere_person_macht_das_blatt_ungueltig(): void
    {
        $this->submitted();
        $this->signOnsite();
        TransitionGuardian::query()->where('transition_student_id', $this->student->id)->firstOrFail()->update(['first_name' => 'Zora', 'last_name' => 'Andersson']);
        $this->assertNotNull(SignedOriginal::query()->sole()->superseded_at);
    }

    public function test_download_fuer_das_dossier_nimmt_nur_das_geltende_original(): void
    {
        $this->submitted();
        $this->original(['superseded_at' => now()]);
        $this->signOnsite();
        $current = SignedOriginal::query()->whereNull('superseded_at')->sole();
        $decisions = app(SignedDecisions::class);
        $user = $this->signIn('admin');
        $sight = HouseScope::sight($user, 'signed_decisions.export');
        $entry = collect($decisions->classes($this->round, SignedDecisions::BY_CLASS, $sight))->pluck('entries')->flatten(1)->first(fn (array $e): bool => $e['student']->id === $this->student->id);
        $this->assertIsArray($entry);
        $this->assertSame([SignedDecisions::ONSITE, $current->size_bytes], [$entry['state'], $entry['bytes']]);
        $files = MemoryZipTest::unzip((string) $decisions->zip([$entry], SignedDecisions::names([$entry])));
        $this->assertSame([$current->pdf()], array_values($files));
    }

    public function test_jeder_loeschweg_erfasst_alle_fassungen(): void
    {
        $this->submitted();
        $versions = function (): void {
            $this->original(['superseded_at' => now(), 'delete_after' => now()->addDay()]);
            $this->original(['version' => 2, 'delete_after' => now()->addDay()]);
            $this->original(['document' => 'rueckseite', 'delete_after' => now()->addDay()]);
        };
        // Löschfrist
        $versions();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(3, SignedOriginal::query()->count());
        $this->travel(2)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(0, SignedOriginal::query()->count());

        // Fördermassnahmen am 31. Oktober
        $versions();
        $this->travelTo(sprintf('%04d-10-31 12:00:00', $this->round->school_year_start));
        $this->artisan('registry:loeschfristen')->assertSuccessful();
        $this->assertFalse(SignedOriginal::query()->where('document', DocumentCodes::SPECIAL_NEEDS)->exists());
        $this->travelBack();
        SignedOriginal::query()->delete();

        // nicht eintretend
        $versions();
        $this->assertSame(3, app(NotEnteringService::class)->mark($this->student())['signed_originals']);
        $this->assertSame(0, SignedOriginal::query()->count());

        // Kind
        $versions();
        TransitionStudent::query()->whereKey($this->student->id)->forceDelete();
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    public function test_auskunft_nennt_fassung_stand_und_loeschdatum(): void
    {
        $this->submitted();
        $this->original(['superseded_at' => now()]);
        $this->original(['version' => 2]);
        $user = User::factory()->role('admin')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $files = MemoryZipTest::unzip((string) $this->post('/verwaltung/kinder/'.$this->student->id.'/auskunft', [
            'subject' => 'student', 'requester' => 'student', 'format' => 'json', 'reference' => 'DS-2027/17', 'confirmed' => '1', 'authority_confirmed' => '1', 'copies' => '1', 'copies_confirmed' => '1',
        ])->assertOk()->getContent());
        $json = json_decode((string) collect($files)->first(fn (string $bytes, string $name): bool => str_ends_with($name, '.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $category = collect($json['categories'])->keyBy('key')['signed_documents'];
        $entries = array_map(fn (array $entry): array => array_column($entry, 'value', 'label'), $category['entries']);
        $day = now()->setTimezone('Europe/Zurich');
        $this->assertSame(['1', '2'], array_column($entries, 'Fassung'));
        $this->assertSame(['Ersetzt am '.$day->format('d.m.Y'), 'Gilt'], array_column($entries, 'Stand'));
        $this->assertCount(2, array_filter(array_column($entries, 'Wird gelöscht am')));
        foreach (array_column($entries, 'Kopie') as $path) {
            $this->assertSame(self::PDF, $files[$path]);
        }
    }

    public function test_migration_bricht_beim_rueckbau_mit_blaettern_ab(): void
    {
        $this->submitted();
        $this->original();
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_30_120200_create_signed_originals.php');
        try {
            $migration->down();
            $this->fail('Rückbau trotz Blättern.');
        } catch (RuntimeException) {
            $this->assertSame(1, SignedOriginal::query()->count());
        }
        SignedOriginal::query()->delete();
        $migration->down();
        $migration->up();
        $this->original();
        $this->assertSame(1, SignedOriginal::query()->count());
    }

    public function test_vor_dem_loeschen_einer_formularfassung_steht_die_zahl_gespeicherter_blaetter(): void
    {
        $this->submitted();
        $template = FormTemplate::query()->create(['document' => 'ze1', 'version' => 1, 'released_at' => now()]);
        $code = app(DocumentCodes::class)->rowFor($this->student(), 'ze1', ['family_name' => 'Muster'], $template->id);
        $this->original(['document' => 'ze1', 'document_code_id' => $code->id]);
        $slug = array_search('ze1', FormCatalog::inUse(), true);
        $this->signIn('admin');
        $this->get('/verwaltung/formulare/'.$slug)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('versions.0.stored', 1));
    }
}
