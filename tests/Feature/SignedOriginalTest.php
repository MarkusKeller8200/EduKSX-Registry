<?php

namespace Tests\Feature;

use App\Access\HouseScope;
use App\Auth\TwoFactor;
use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\RoundLegalBasis;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Signature\FakeSignatureService;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\Export\SignedDecisions;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormReopener;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\TransitionFormService;
use App\Transition\Legal\LegalBases;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\TransitionDataEraser;
use App\Transition\ReopenReason;
use App\Transition\Scan\PaperScans;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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

    /** Entscheid Projektverantwortliche:r 30.12.2026 (#992, Auflage 2437) */
    public function test_falsche_person_gesperrt_bei_eingeschraenkter_bearbeitung(): void
    {
        $this->submitted();
        $sheet = $this->original();
        DB::table('restriction_periods')->insert(['id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'restriction_id' => (string) Str::uuid7(),
            'resource' => RestrictionHold::STUDENTS, 'record_id' => $this->student->id, 'restricted_at' => now('UTC')->toDateTimeString(), 'lifted_at' => null,
            'created_at' => now(), 'updated_at' => now()]);
        $this->signIn('editor');
        $url = '/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen';
        $this->post($url, ['reason' => 'incorrect_data', 'discard_sheets' => true])->assertSessionHasErrors(['discard_sheets' => FormReopener::SHEETS_HELD]);
        $this->assertNull($sheet->refresh()->superseded_at);
        $this->assertNotNull($this->student->form()->sole()->submitted_at);

        $this->post($url, ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();
        $this->assertNotNull($sheet->refresh()->superseded_at);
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
        $entry = collect($decisions->classes($this->round, SignedDecisions::BY_CLASS, $sight, null))->pluck('entries')->flatten(1)->first(fn (array $e): bool => $e['student']->id === $this->student->id);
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

    /** Einschulung mit den Formularen V8: Zuteilungsentscheide statt Formular der Sekundarschule. */
    private function useV8(): void
    {
        $this->round->forceFill(['form_version' => TransitionRound::FORMS_V8])->save();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->update(['status' => 'submitted', 'submitted_at' => now(), 'division' => 'B']);
    }

    /** Alle nötigen Personen unterschreiben das V8-Dokument mit der gezeigten Fassung. */
    private function signAll(string $document): void
    {
        $this->signInTeacher();
        foreach (array_keys(OnsiteSignatures::signers($this->student(), $document)) as $role) {
            $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift-vor-ort', [
                'document' => $document, 'role' => $role, 'method' => 'typed', 'typed_name' => 'Nora Muster',
                'form_version' => (new FormsV8)->shown($this->student(), $document),
            ])->assertSessionHasNoErrors();
        }
    }

    /** Formular mit Deepsign unterschrieben und abgeholt. */
    private function signedWithDeepsign(): SignedDocument
    {
        $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = SignatureRequest::query()->where('document_kind', 'form')->sole();
        $this->fake->sign((string) $form->provider_document_id);
        $form->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        app(SignatureWorkflow::class)->fetch($form);

        return SignedDocument::query()->where('signature_request_id', $form->id)->sole();
    }

    private function reopenAsEditor(): void
    {
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();
    }

    /** Nach der Korrektur an die Schulpflege überwiesen, noch kein Entscheid: Rekurs-Sperre. */
    private function appealPending(): PlacementDecision
    {
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted']);
        $decision->forceFill(['referred_on' => now()->toDateString()])->save();

        return $decision;
    }

    public function test_v8_zuteilungsentscheide_behalten_rechtsstand_und_fassung_nach_geaenderten_rechtsgrundlagen(): void
    {
        $this->submitted();
        $this->useV8();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->update(['parent_consent' => 'disagreed']);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'division' => 'A', 'parent_consent' => 'agreed', 'status' => 'submitted', 'submitted_at' => now()]);
        $paths = ['ze1' => DocumentPath::of('ze1'), 'ze2' => DocumentPath::of('ze2')];
        $bytes = [];
        foreach (array_keys($paths) as $document) {
            $this->signAll($document);
            $bytes[$document] = SignedOriginal::query()->where('document', $document)->sole()->pdf();
        }

        // neuer Rechtsstand und anderer Name nach der Unterschrift
        $this->travel(1)->days();
        $release = RoundLegalBasis::query()->create(['transition_round_id' => $this->round->id, 'source' => 'eduksx', 'edition' => 2, 'valid_from' => now()->toDateString(),
            'label' => 'Erfundene Fassung', 'content' => LegalBases::edition(1)['content'], 'checked_on' => now()->toDateString(), 'released_at' => now()]);
        $this->assertSame($release->id, LegalBases::current($this->round->refresh())?->id);
        TransitionStudent::query()->whereKey($this->student->id)->update(['family_name' => 'Neuername']);
        $this->signInTeacher();
        foreach ($paths as $document => $path) {
            $this->assertSame($bytes[$document], $this->get('/uebertritt/kinder/'.$this->student->id.'/entscheid-'.$path.'.pdf')->assertOk()->getContent(), $document);
        }
        $this->signIn('admin');
        foreach ($paths as $document => $path) {
            $this->assertSame($bytes[$document], $this->get('/verwaltung/kinder/'.$this->student->id.'/entscheid-'.$path.'.pdf')->assertOk()->getContent(), $document);
        }

        // Korrektur: das alte Blatt nennt den alten, das neue den neuen Rechtsstand
        $this->reopenAsEditor();
        $this->assertSame(2, SignedOriginal::query()->whereNotNull('superseded_at')->count());
        $this->resubmit();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->signAll('ze1');
        [$first, $second] = SignedOriginal::query()->where('document', 'ze1')->orderBy('version')->get()->all();
        $this->assertSame([1, 2], [$first->version, $second->version]);
        $this->assertSame($bytes['ze1'], $first->pdf());
        $this->assertNotNull($first->documentCode);
        $this->assertNull($first->documentCode->round_legal_basis_id);
        $this->assertSame($release->id, $second->documentCode?->round_legal_basis_id);
    }

    public function test_mehrere_korrekturen_behalten_jede_fassung_ohne_laengere_frist(): void
    {
        $this->submitted();
        $all = [];
        $deadline = null;
        foreach (['A', 'B', 'C'] as $i => $division) {
            if ($i > 0) {
                $this->travel(1)->days();
                $this->reopen();
                $this->resubmit();
            }
            PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->update(['division' => $division]);
            $this->signOnsite();
            $current = SignedOriginal::query()->whereNull('superseded_at')->sole();
            $this->assertSame($i + 1, $current->version);
            $deadline ??= $current->delete_after;
            $all[$current->version] = $current->pdf();
        }
        $this->assertCount(3, array_unique($all));
        $sheets = SignedOriginal::query()->orderBy('version')->get();
        $this->assertCount(3, $sheets);
        $this->assertCount(3, $sheets->pluck('document_code_id')->filter()->unique());
        foreach ($sheets as $sheet) {
            $this->assertSame($all[$sheet->version], $sheet->pdf());
            $this->assertTrue($sheet->delete_after->equalTo($deadline), 'Fassung '.$sheet->version);
        }
    }

    public function test_neuer_scan_ersetzt_den_alten_und_jeder_bleibt_bei_seinem_code(): void
    {
        $this->submitted();
        $user = $this->signIn('editor');
        $jpeg = (string) file_get_contents(base_path('tests/Fixtures/scan/seite-grau.jpg'));
        $codes = app(DocumentCodes::class);
        $old = $codes->rowFor($this->student(), 'formular', ['family_name' => 'Muster'])->refresh();
        $new = $codes->rowFor($this->student(), 'formular', ['family_name' => 'Neumuster'])->refresh();
        $first = app(PaperScans::class)->store($this->student(), $old, [$jpeg], $user);
        $this->assertNotNull($first);
        app(PaperScans::class)->store($this->student(), $new, [$jpeg, $jpeg], $user);
        $replaced = SignedOriginal::query()->sole();
        $this->assertSame([$old->id, $first->sha256, 'scan'], [$replaced->document_code_id, $replaced->sha256, $replaced->source]);
        $this->assertNotNull($replaced->superseded_at);
        $this->assertSame($new->id, PaperScan::query()->sole()->document_code_id);
    }

    public function test_rekurs_sperre_haelt_alle_fassungen_ausser_den_foerdermassnahmen(): void
    {
        $this->submitted();
        $this->original(['superseded_at' => now(), 'delete_after' => now()->addDay()]);
        $this->original(['version' => 2, 'delete_after' => now()->addDay()]);
        $this->original(['document' => 'rueckseite', 'delete_after' => now()->addDay()]);
        $board = $this->appealPending();
        $this->travel(2)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame([1, 2], SignedOriginal::query()->where('document', 'formular')->orderBy('version')->pluck('version')->all());
        $this->assertSame(0, SignedOriginal::query()->where('document', 'rueckseite')->count());

        $board->delete();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    public function test_eingeschraenkte_bearbeitung_haelt_jede_fassung_und_gibt_dreissig_tage_nachfrist(): void
    {
        $this->submitted();
        $this->original(['superseded_at' => now(), 'delete_after' => now()->addDay()]);
        $this->original(['document' => 'rueckseite', 'delete_after' => now()->addDay()]);
        DB::table('restriction_periods')->insert(['id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'restriction_id' => (string) Str::uuid7(),
            'resource' => RestrictionHold::STUDENTS, 'record_id' => $this->student->id, 'restricted_at' => now('UTC')->toDateTimeString(), 'lifted_at' => null,
            'created_at' => now('UTC')->toDateTimeString(), 'updated_at' => now('UTC')->toDateTimeString()]);
        $this->travel(5)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(2, SignedOriginal::query()->count());

        DB::table('restriction_periods')->update(['lifted_at' => now('UTC')->toDateTimeString()]);
        $this->travel(29)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(2, SignedOriginal::query()->count(), 'Nachfrist');
        $this->travel(2)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    public function test_deepsign_nach_der_uebertragung_behaelt_die_kurze_frist_auch_bei_rekurs(): void
    {
        $signed = $this->signedWithDeepsign();
        app(SignatureWorkflow::class)->markTransferred($signed);
        $deadline = $signed->refresh()->delete_after;
        $this->assertTrue($deadline->lessThan(now()->addDays(31)));
        $this->travel(3)->days();
        $this->reopenAsEditor();
        $original = SignedOriginal::query()->sole();
        $this->assertSame('deepsign', $original->source);
        $this->assertTrue($original->delete_after->equalTo($deadline));

        // liegt im Escola-Dossier: Die Rekurs-Sperre hält es hier nicht zurück
        $this->appealPending();
        $this->travelTo($deadline->copy()->subMinute());
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(1, SignedOriginal::query()->count());
        $this->travelTo($deadline->copy()->addMinute());
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    /** Wie in registry:signierte-dokumente-aufraeumen: Ohne Kopie in Escola gilt die Rekurs-Sperre, auch mit der kürzeren Frist. */
    public function test_rekurs_sperre_gilt_nach_rueckgaengig_gemachter_uebertragung(): void
    {
        $signed = $this->signedWithDeepsign();
        $workflow = app(SignatureWorkflow::class);
        $workflow->markTransferred($signed);
        $workflow->markNotTransferred($signed->refresh());
        $this->assertNull($signed->refresh()->transferred_at);
        $this->reopenAsEditor();
        $this->appealPending();
        $this->travel(40)->days();
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(1, SignedOriginal::query()->count(), 'nicht mehr in Escola, Rekurs hängig: Das einzige Original darf nicht wegfallen');
    }

    /** Der Stichtag ist eine Einstellung: Ein späterer macht aus einem nie übertragenen Original kein übertragenes. */
    public function test_rekurs_sperre_gilt_auch_nach_spaeterem_stichtag(): void
    {
        $this->signedWithDeepsign();
        $this->reopenAsEditor();
        $original = SignedOriginal::query()->sole();
        $this->appealPending();
        config(['registry.school_year.cutoff' => '08-20']);
        $this->assertTrue(PaperScans::deleteAfter($this->student(), 'formular')->greaterThan($original->delete_after), 'Stichtag wirkt');
        $this->travelTo($original->delete_after->copy()->addMinute());
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame(1, SignedOriginal::query()->count(), 'nie übertragen, Rekurs hängig');
    }

    public function test_schulleitung_eines_anderen_schulhauses_sieht_und_loescht_nichts(): void
    {
        $this->submitted();
        $sheet = $this->original(['superseded_at' => now()]);
        [$own, $other] = [SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']), SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke'])];
        (new SecondaryClassAssignment)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'secondary_school_house_id' => $own->id,
            'secondary_class_id' => null, 'division_at_assignment' => 'A', 'assigned_at' => now()])->save();
        $head = fn (SecondarySchoolHouse $house): bool => (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $this->signIn('school_head')->id])->save();

        $head($other);
        $this->get($this->url($sheet))->assertNotFound();
        $this->assertContains($this->delete($this->url($sheet, ''))->getStatusCode(), [403, 404]);
        $this->assertSame(1, SignedOriginal::query()->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'signed_originals.read')->exists());

        $head($own);
        $this->assertSame(self::PDF, $this->get($this->url($sheet))->assertOk()->getContent());
    }

    public function test_klassenlehrperson_erhaelt_nach_der_frist_kein_unterschriebenes_blatt(): void
    {
        $this->submitted();
        $this->signOnsite();
        $bytes = SignedOriginal::query()->sole()->pdf();
        $url = '/uebertritt/kinder/'.$this->student->id.'/formular.pdf';
        $this->assertSame($bytes, $this->get($url)->assertOk()->getContent());
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->assertNotSame($bytes, $this->get($url)->assertOk()->getContent());
        $this->signIn('admin');
        $this->assertSame($bytes, $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk()->getContent());
    }

    public function test_schluesselwechsel_schreibt_beide_schluessel_neu_und_laesst_das_blatt_gleich(): void
    {
        $this->submitted();
        $sheets = [$this->original(['superseded_at' => now()]), $this->original(['document' => 'rueckseite'])];
        $old = [(string) config('app.key'), (string) config('registry.special_needs_key')];
        $before = DB::table('signed_originals')->pluck('content', 'id')->all();
        $switch = function (bool $previous) use ($old): void {
            config([
                'app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => $previous ? [$old[0]] : [],
                'registry.special_needs_key' => 'base64:'.base64_encode(str_repeat('f', 32)), 'registry.special_needs_previous_keys' => $previous ? [$old[1]] : [],
                'registry.hash_key' => $old[0], 'registry.special_needs_hash_key' => $old[1],
            ]);
            $this->app->forgetInstance('encrypter');
            Crypt::clearResolvedInstance('encrypter');
        };
        $switch(true);
        $this->artisan('registry:schluessel-wechseln')->assertSuccessful();
        $switch(false);
        foreach ($sheets as $sheet) {
            $this->assertNotSame($before[$sheet->id], DB::table('signed_originals')->where('id', $sheet->id)->value('content'), $sheet->document);
            $this->assertSame(self::PDF, SignedOriginal::query()->findOrFail($sheet->id)->pdf(), $sheet->document);
        }
    }

    /** Das Original geht wegen des Schutzes nicht hinaus und neu entsteht das Blatt nicht mehr: Das darf den Download der Klasse nicht aufhalten. */
    public function test_geschuetzte_kontaktangaben_mit_geloeschter_formularfassung_blockieren_die_klasse_nicht(): void
    {
        $this->submitted();
        $this->useV8();
        $this->signAll('ze1');
        $template = FormTemplate::query()->create(['document' => 'ze1', 'version' => 1, 'released_at' => now(), 'withdrawn_at' => now()]);
        DocumentCode::query()->where('document', 'ze1')->whereNotNull('signed_at')->sole()->forceFill(['form_template_id' => $template->id])->save();
        $decisions = app(SignedDecisions::class);
        $sight = HouseScope::sight($this->signIn('admin'), 'signed_decisions.export');
        $entry = function () use ($decisions, $sight): array {
            $found = collect($decisions->classes($this->round->refresh(), SignedDecisions::BY_CLASS, $sight, null))->pluck('entries')->flatten(1)->first(fn (array $e): bool => $e['student']->id === $this->student->id);
            $this->assertIsArray($found);

            return $found;
        };
        // ohne Schutz: Original trotz gelöschter Fassung
        $this->assertSame(SignedDecisions::ONSITE, $entry()['state']);
        $this->assertNotNull($decisions->zip([$entry()], SignedDecisions::names([$entry()])));

        TransitionStudent::query()->whereKey($this->student->id)->update(['contact_protected_at' => now()]);
        $protected = $entry();
        $this->assertTrue(! in_array($protected['state'], SignedDecisions::READY, true) || $decisions->zip([$protected], SignedDecisions::names([$protected])) !== null, 'als herunterladbar angezeigt, die Datei entsteht aber nie');
    }

    /** Zwischen zwei Abgleichen weiss die Registry noch nicht, dass beim Dienst schon alle unterschrieben haben. */
    public function test_bei_deepsign_eben_fertig_unterschrieben_wird_vor_dem_oeffnen_geholt(): void
    {
        $this->submitted();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/unterschrift')->assertSessionHasNoErrors();
        $form = SignatureRequest::query()->where('document_kind', 'form')->sole();
        $this->fake->sign((string) $form->provider_document_id);
        $this->assertSame('sent', $form->refresh()->status);
        $this->reopenAsEditor();
        $this->assertSame('deepsign', SignedOriginal::query()->sole()->source);
        $this->assertSame('superseded', $form->refresh()->status);
    }

    private function secondGuardian(): TransitionGuardian
    {
        return TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'authority' => 'parental', 'last_name' => 'Zweitperson', 'first_name' => 'Zeno', 'email' => 'zeno.zweitperson@eltern.example']);
    }

    public function test_faellt_die_fehlende_unterschrift_weg_entsteht_das_blatt_und_eine_neue_person_macht_es_ungueltig(): void
    {
        $this->submitted();
        $second = $this->secondGuardian();
        $this->signOnsite();
        $this->assertSame(0, SignedOriginal::query()->count());
        $second->update(['authority' => 'information']);
        $sheet = SignedOriginal::query()->sole();
        $this->assertNull($sheet->superseded_at);
        $second->update(['authority' => 'parental']);
        $this->assertNotNull($sheet->refresh()->superseded_at);
        $second->delete();
        $this->assertSame(2, SignedOriginal::query()->whereNull('superseded_at')->sole()->version);

        // neu erfasst: Ihre Unterschrift fehlt
        $this->secondGuardian();
        $this->assertSame(0, SignedOriginal::query()->whereNull('superseded_at')->count());
    }

    public function test_schon_auf_papier_unterschrieben_entsteht_kein_zweites_blatt(): void
    {
        $this->submitted();
        $second = $this->secondGuardian();
        $this->signOnsite();
        TransitionForm::query()->where('transition_student_id', $this->student->id)->update(['form_paper_confirmed_at' => now()]);
        $second->update(['authority' => 'information']);
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    public function test_geloeschte_formularfassung_haelt_das_wiederoeffnen_nicht_auf(): void
    {
        $this->submitted();
        $this->useV8();
        $this->signAll('ze1');
        // Blatt nie entstanden, Fassung inzwischen gelöscht
        SignedOriginal::query()->delete();
        $template = FormTemplate::query()->create(['document' => 'ze1', 'version' => 1, 'released_at' => now(), 'withdrawn_at' => now()]);
        DocumentCode::query()->where('document', 'ze1')->whereNotNull('signed_at')->sole()->forceFill(['form_template_id' => $template->id])->save();
        $this->reopenAsEditor();
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->sole()->submitted_at);
    }

    public function test_protokoll_nennt_weder_art_der_unterschrift_noch_kinder_beim_loeschen_nach_frist(): void
    {
        $this->submitted();
        $this->original();
        $this->reopen();
        $context = (string) DB::table('security_events')->where('action', 'signed_originals.replaced')->value('details');
        $this->assertStringContainsString('formular', $context);
        $this->assertStringNotContainsString('onsite', $context);

        $this->original(['version' => 2]);
        DB::table('security_events')->delete();
        TransitionDataEraser::forgetPersonal($this->student());
        $this->assertSame(0, SignedOriginal::query()->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'signed_originals.replaced')->exists());
        $deleted = (string) DB::table('security_events')->where('action', 'signed_originals.deleted')->value('details');
        $this->assertStringNotContainsString($this->student->id, $deleted);
        $this->assertSame(2, json_decode($deleted, true)['count']);
    }

    public function test_einzeln_loeschen_erst_nach_rekurs_und_eingeschraenkter_bearbeitung(): void
    {
        $this->submitted();
        $sheet = $this->original(['superseded_at' => now()]);
        $board = $this->appealPending();
        $this->signIn('admin');
        $this->delete($this->url($sheet, ''))->assertSessionHasErrors('sheet');
        $this->assertSame(1, SignedOriginal::query()->count());
        $board->delete();
        $this->delete($this->url($sheet, ''))->assertSessionHasNoErrors();
        $this->assertSame(0, SignedOriginal::query()->count());
    }

    public function test_seite_des_kindes_warnt_bei_geschuetzten_kontaktangaben(): void
    {
        $this->submitted();
        $this->original();
        $this->signIn('admin');
        $url = '/verwaltung/kinder/'.$this->student->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('signed_originals_protected', false));
        TransitionStudent::query()->whereKey($this->student->id)->update(['contact_protected_at' => now()]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('signed_originals_protected', true));
    }
}
