<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Signature\PaperCodeState;
use App\Standards\StandardPackages;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Templates\AddedFields;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Form\Templates\PdfMetadata;
use App\Transition\Form\Templates\PdfText;
use App\Transition\Form\Templates\StandardForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use TCPDF;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Neue Ausgaben der Standardformulare (#962): Bestehendes bleibt bei V8, Neues gilt erst nach der Freigabe. */
final class StandardFormTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const URL = '/verwaltung/formulare/zuteilungsentscheid-1';

    private const ZE1 = DocumentCodes::FIRST_DECISION;

    /** Prüfsummen von V8 (Hintergrund und Layouts). Schlägt der Test fehl: nicht nachführen, sondern neue Ausgabe anlegen. */
    private const V8 = [
        'personaldaten' => '4c069cb47570022002f7f68b5ba5ae57af7fcb71329dbd8e50fd8e46338d7444',
        'ze1' => '750776564d663221b747cc3d9aa2eed0232f383c25a09a14fd4581b377997c05',
        'ze2' => '68561ee93b4cdd81386ac3c613d55668ce5f46c79e79072bfe7824fdfa05e740',
        'rueckseite' => 'b862b30b59af72307d7a255305449aee68e1aea7f3b040486f1ac6628b189b7f',
    ];

    /** @var array<string, string> Prüfsummen veröffentlichter Ausgaben, z. B. 'ze1-2' => …; nie ändern, nur ergänzen */
    private const EDITIONS = [];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->folder = sys_get_temp_dir().'/standardformulare-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->folder);
        config(['registry.standard_forms_path' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** @param  array<string, array<string, float|int>>  $added */
    private function publish(int $edition, string $text, array $added = []): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        for ($page = 1; $page <= 2; $page++) {
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 11);
            $pdf->Text(20, 60, $text.' '.$page);
        }
        $layout = FormLayout::standard(self::ZE1);
        $layout['fields']['1.family_name']['x'] = 21.0;
        $layout['fields'] += $added;
        // jede Beschriftung auf einem eigenen, erkennbaren Fleck
        foreach (FormLayout::labels() as $index => $for) {
            $layout['labels'][] = ['for' => $for, 'page' => 1, 'x' => 100.0, 'y' => 1.0 + $index, 'w' => 10.0, 'h' => 0.5];
        }
        file_put_contents("{$this->folder}/ze1-{$edition}.pdf", FormBackground::normalize($pdf->Output('', 'S')));
        file_put_contents("{$this->folder}/ze1-{$edition}.json", json_encode($layout, JSON_THROW_ON_ERROR));
    }

    private function student(): TransitionStudent
    {
        $this->createClassWithStudents();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'submitted_at' => now()]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'agreed', 'status' => 'submitted', 'submitted_at' => now()]);

        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    private static function printed(TransitionStudent $student): string
    {
        return PdfText::of((new FormsV8)->bytes($student->fresh() ?? $student, self::ZE1)) ?? '';
    }

    public function test_v8_aendert_sich_nie_mehr(): void
    {
        $sums = [];
        foreach (FormsV8::LAYOUTS as $document => $name) {
            $layouts = FormsV8::layouts($document);
            $sums[$document] = hash('sha256', file_get_contents(base_path($layouts[0]['template'])).json_encode($layouts, JSON_THROW_ON_ERROR));
        }
        $this->assertSame(self::V8, $sums, 'Blätter ohne eigene Fassung hängen an V8: neue Ausgabe in resources/forms/standard anlegen, siehe LIESMICH dort.');
    }

    public function test_jede_mitgelieferte_ausgabe_ist_vollstaendig(): void
    {
        config(['registry.standard_forms_path' => null]);
        config()->offsetUnset('registry.standard_forms_path');
        $files = glob(resource_path('forms/standard/*.{pdf,json}'), GLOB_BRACE) ?: [];
        $sums = [];
        foreach ($files as $file) {
            $this->assertSame(1, preg_match('/^(personaldaten|ze1|ze2|rueckseite)-([2-9]|[1-9]\d+)\.(pdf|json)$/', basename($file), $part), $file);
            $edition = StandardForms::edition($part[1], (int) $part[2]);
            $sums["{$part[1]}-{$part[2]}"] = $edition['sha256'];
            $this->assertComplete($part[1], $edition);
        }
        $this->assertSame(self::EDITIONS, $sums);
    }

    /** @param array{number: int, background: string, placement: array<string, mixed>, sha256: string} $edition */
    private function assertComplete(string $document, array $edition): void
    {
        $this->assertSame([], FormLayout::problems($document, $edition['placement']));
        $this->assertSame([], FormLayout::missingLabels($document, $edition['placement']), 'Beschriftungen nennen, siehe LIESMICH.');
        FormBackground::normalize($edition['background']);
        $this->assertSame($edition['background'], PdfMetadata::strip($edition['background']), 'Metadaten im PDF: mit FormBackground::normalize bereinigen.');
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $edition['background']));
    }

    public function test_fehlerhafte_ausgabe_stoert_die_uebersicht_nicht(): void
    {
        $this->signIn('admin');
        $this->publish(2, 'ZWEI');
        $this->assertComplete(self::ZE1, StandardForms::edition(self::ZE1, 2));
        $this->post(self::URL.'/standard/2/behalten')->assertSessionHasNoErrors();
        file_put_contents($this->folder.'/ze1-3.json', '{');
        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('form_news', 0));
        $this->get(self::URL.'/standard/99999999999999999999.pdf')->assertNotFound();
    }

    public function test_gedruckte_ausgabe_bleibt_und_hinweis_kommt_nicht_zurueck(): void
    {
        $this->signIn('admin');
        $student = $this->student();
        $this->publish(2, 'ZWEI');
        $templates = new FormTemplates;
        $draft = $templates->take(self::ZE1, 2);
        $draft = $templates->save(self::ZE1, FormTemplates::placement($draft), $draft->lock_version, $draft->id);
        $this->assertFalse($draft->adapted);
        $edition = $templates->release(self::ZE1, $draft->lock_version, $draft->id);
        self::printed($student);
        $this->assertSame($edition->id, DocumentCode::query()->where('document', self::ZE1)->sole()->form_template_id);
        $layout = FormTemplates::placement($edition);
        $layout['fields']['1.family_name']['x'] = 23.0;
        $own = $templates->save(self::ZE1, $layout, null, null, $edition->id);
        $this->assertTrue($own->adapted);
        $templates->release(self::ZE1, $own->lock_version, $own->id);
        $templates->restore(self::ZE1, null);

        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('versions.1.locked', true)->where('versions.1.adapted', true)->where('versions.2.adapted', false));
        $this->delete(self::URL.'/fassungen/'.$edition->id)->assertSessionHasErrors('version');
        $this->assertStringContainsString('ZWEI', (string) PdfText::of((string) $edition->fresh()?->background()));

        // ohne Blatt lässt sie sich löschen, entschieden bleibt entschieden
        DocumentCode::query()->delete();
        $this->delete(self::URL.'/fassungen/'.$edition->id)->assertSessionHasNoErrors();
        $this->assertFalse(FormTemplate::query()->where('edition', 2)->exists());
        $this->assertNull(StandardForms::news(self::ZE1));
    }

    public function test_bestehende_blaetter_bleiben_neue_erst_nach_der_freigabe(): void
    {
        $this->signIn('admin');
        $student = $this->student();
        $before = self::printed($student);
        $sheet = DocumentCode::query()->where('document', self::ZE1)->sole();
        $this->publish(2, 'NEUERSTANDARD');

        // Hinweis, aber noch keine Wirkung
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('form_news', 1));
        $this->get('/verwaltung/formulare')->assertInertia(fn (AssertableInertia $page) => $page->where('forms', fn ($forms) => collect($forms)->pluck('news', 'slug')->filter()->keys()->all() === ['zuteilungsentscheid-1']));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('news', 2)->where('current', null));
        $this->assertNull(FormTemplates::current(self::ZE1));
        $this->assertStringContainsString('NEUERSTANDARD', PdfText::of((string) $this->get(self::URL.'/standard/2.pdf')->assertOk()->getContent()) ?? '');
        $this->get(self::URL.'/standard/3.pdf')->assertNotFound();

        $this->post(self::URL.'/standard/2')->assertRedirect(self::URL)->assertSessionHasNoErrors();
        $draft = FormTemplates::draft(self::ZE1);
        $this->assertSame(2, $draft?->edition);
        $this->assertNull(FormTemplates::current(self::ZE1));
        $this->assertNull(StandardForms::news(self::ZE1));
        $this->post(self::URL.'/freigeben', ['lock' => $draft->lock_version, 'draft' => $draft->id])->assertSessionHasErrors('blank');
        $this->post(self::URL.'/freigeben', ['lock' => $draft->lock_version, 'draft' => $draft->id, 'blank' => true, 'questions' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, FormTemplates::current(self::ZE1)?->edition);

        // das gedruckte Blatt bleibt bei V8, auch unterschrieben und nach dem Entfernen der Dateien
        $this->assertSame($before, self::printed($student));
        $this->assertNull($sheet->fresh()?->form_template_id);
        (new FormsV8)->pinPaper($student, self::ZE1);
        PlacementDecision::query()->where('transition_student_id', $student->id)->sole()->forceFill(['signed_form_received_on' => now()])->save();
        $this->assertSame($before, self::printed($student));

        File::cleanDirectory($this->folder);
        PlacementDecision::query()->where('transition_student_id', $student->id)->sole()->forceFill(['signed_form_received_on' => null, 'division' => 'A'])->save();
        DocumentCode::query()->update(['signed_at' => null]);
        $this->assertStringContainsString('NEUERSTANDARD', self::printed($student));
        $log = DB::table('security_events')->get()->toJson();
        $this->assertStringContainsString('taken', $log);
    }

    public function test_behalten_bis_zur_naechsten_ausgabe_und_verworfener_entwurf(): void
    {
        $this->signIn('admin');
        $this->publish(2, 'ZWEI');
        $this->post(self::URL.'/standard/3/behalten')->assertSessionHasErrors('layout');
        $this->post(self::URL.'/standard/2/behalten')->assertSessionHasNoErrors();
        $this->assertNull(StandardForms::news(self::ZE1));
        $this->publish(3, 'DREI');
        $this->assertSame(3, StandardForms::news(self::ZE1));
        $this->post(self::URL.'/standard/3')->assertSessionHasNoErrors();
        $draft = FormTemplates::draft(self::ZE1);
        $this->delete(self::URL.'/entwurf', ['lock' => $draft?->lock_version, 'draft' => $draft?->id])->assertSessionHasNoErrors();
        $this->assertSame(3, StandardForms::news(self::ZE1));
    }

    public function test_nie_ueber_einen_bestehenden_entwurf(): void
    {
        $this->signIn('admin');
        $draft = (new FormTemplates)->save(self::ZE1, FormLayout::standard(self::ZE1), null);
        $this->publish(2, 'ZWEI');
        $this->post(self::URL.'/standard/2')->assertSessionHasErrors('layout');
        $this->assertSame($draft->id, FormTemplate::query()->sole()->id);
        $this->assertNull($draft->fresh()?->edition);
    }

    public function test_nur_mit_einstellungen_und_frischem_zweitem_faktor(): void
    {
        $this->publish(2, 'ZWEI');
        $this->signIn('secretariat');
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('news', null));
        $this->get(self::URL.'/standard/2.pdf')->assertForbidden();
        $this->post(self::URL.'/standard/2')->assertForbidden();
        $this->post(self::URL.'/standard/2/behalten')->assertForbidden();
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->post(self::URL.'/standard/2');
        $this->assertSame(0, FormTemplate::query()->count());
    }

    private function addFields(string $definition): void
    {
        file_put_contents($this->folder.'/felder.php', "<?php return ['ze1' => [{$definition}]];");
    }

    /** @return list<string> abgedeckte Beschriftungen */
    private static function covered(TransitionStudent $student): array
    {
        $layout = (new FormsV8)->pages($student->fresh() ?? $student, self::ZE1, new FormView)[0][0];
        $names = FormLayout::labels();

        return array_values(array_map(fn (array $field): string => $names[(int) round($field['y'] - 1.0)], array_filter($layout['fields'], fn (array $field): bool => $field['type'] === 'blank')));
    }

    public function test_beschriftungen_die_die_schule_nicht_fuehrt_sind_abgedeckt(): void
    {
        $this->signIn('admin');
        $student = $this->student();
        $this->publish(2, 'ZWEI');
        $templates = new FormTemplates;
        $draft = $templates->take(self::ZE1, 2);
        // die Stellen kommen vom Browser ohne Beschriftungen, sie bleiben trotzdem beim Hintergrund
        $draft = $templates->save(self::ZE1, Arr::except(FormTemplates::placement($draft), 'labels'), $draft->lock_version, $draft->id);
        $this->assertFalse($draft->adapted);
        $templates->release(self::ZE1, $draft->lock_version, $draft->id);
        TransitionRound::query()->whereKey($student->transition_round_id)->update(['level_subjects' => 'mathematics,german,french,english']);
        $this->assertSame([], self::covered($student));

        TransitionRound::query()->whereKey($student->transition_round_id)->update(['divisions' => 'A,B', 'level_subjects' => 'mathematics,german', 'levels' => 'I,II']);
        $covered = self::covered($student);
        $this->assertEqualsCanonicalizing(['division_c', 'french', 'english', 'iii', 'level_mathematics_iii', 'level_german_iii', 'level_french_i', 'level_french_ii', 'level_french_iii', 'level_english_i', 'level_english_ii', 'level_english_iii'], $covered);
        // ein gesetztes Kreuz bleibt mit seiner Beschriftung lesbar
        PlacementDecision::query()->where('transition_student_id', $student->id)->firstOrFail()->forceFill(['division' => 'C'])->save();
        $this->assertNotContains('division_c', self::covered($student));
    }

    public function test_ausgabe_mit_neuem_feld(): void
    {
        $this->signIn('admin');
        $student = $this->student();
        $this->addFields("'hobby' => ['type' => 'text', 'label' => 'Kind: Hobby', 'group' => 'Kind', 'needs' => ['personal', 'guardian'], 'example' => 'Beispielhobby', 'value' => fn (\\App\\Models\\TransitionStudent \$s) => 'HOBBY '.\$s->street_address]");
        $student->update(['street_address' => 'EINS']);
        // V8 kennt das Feld nicht: kein Hinweis, gleicher Code
        $this->assertStringNotContainsString('HOBBY', self::printed($student));
        $v8 = DocumentCode::query()->where('document', self::ZE1)->sole();
        $this->assertSame($v8->state_hash, DocumentCodes::stateHash((new FormsV8)->values($student->refresh(), self::ZE1), self::ZE1));
        $this->assertNotContains('1.hobby', FormLayout::open(self::ZE1, FormLayout::standard(self::ZE1)));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('entries', fn ($entries) => ! collect($entries)->contains('key', 'hobby')));

        $this->publish(2, 'ZWEI', ['1.hobby' => ['page' => 1, 'x' => 20.0, 'y' => 75.0, 'w' => 60.0, 'h' => 5.0]]);
        $this->assertComplete(self::ZE1, StandardForms::edition(self::ZE1, 2));
        $this->assertStringContainsString('Beispielhobby', PdfText::of((string) $this->get(self::URL.'/standard/2.pdf')->assertOk()->getContent()) ?? '');
        $templates = new FormTemplates;
        $draft = $templates->take(self::ZE1, 2);
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('entries', fn ($entries) => collect($entries)->contains('label', 'Kind: Hobby')));
        $templates->release(self::ZE1, $draft->lock_version, $draft->id);

        // das gedruckte Blatt bleibt beim V8, ein neues zeigt das Feld
        $this->assertStringNotContainsString('HOBBY', self::printed($student));
        DocumentCode::query()->delete();
        $this->assertStringContainsString('HOBBY EINS', self::printed($student));
        $sheet = DocumentCode::query()->where('document', self::ZE1)->sole();
        $this->assertStringContainsString('HOBBY EINS', self::printed($student));
        $this->assertSame(1, DocumentCode::query()->where('document', self::ZE1)->count());
        $this->assertTrue(app(PaperCodeState::class)->isCurrent($sheet->fresh() ?? $sheet));
        // ändert sich die Angabe, ist es ein anderes Blatt
        $student->update(['street_address' => 'ZWEI']);
        $this->assertFalse(app(PaperCodeState::class)->isCurrent($sheet->fresh() ?? $sheet));
        $this->assertStringContainsString('HOBBY ZWEI', self::printed($student));
        $this->assertSame(2, DocumentCode::query()->where('document', self::ZE1)->count());
        // ohne das Recht auf Personalien leer
        $this->assertStringNotContainsString('HOBBY', PdfText::of((new FormsV8)->bytes($student->refresh(), self::ZE1, new FormView(personal: false))) ?? '');
    }

    public function test_neues_feld_nur_mit_den_genannten_rechten(): void
    {
        $student = $this->student();
        $person = DocumentCodes::PERSONAL_DATA;
        $field = fn (string $needs): int|false => file_put_contents($this->folder.'/felder.php', "<?php return ['{$person}' => ['hobby' => ['type' => 'text', 'label' => 'Hobby', 'group' => 'Kind', 'needs' => [{$needs}]]]];");
        $limit = fn (FormView $view): array => AddedFields::limit($student->refresh()->load('guardians'), $person, ['hobby' => 'x'], $view);
        $field("'personal', 'remarks', 'nationality', 'language', 'office'");
        $this->assertSame(['hobby' => 'x'], $limit(new FormView(office: true)));
        foreach ([new FormView, new FormView(personal: false, office: true), new FormView(remarks: false, office: true), new FormView(nationality: false, office: true), new FormView(language: false, office: true), new FormView(office: true, guardian: 1)] as $view) {
            $this->assertSame([], $limit($view));
        }

        // wo das Kind lebt: für Eltern nur bei gleicher Adresse, bei geschützten Kontaktangaben nie
        $field("'guardian', 'location'");
        $student->update(['street_address' => 'Musterweg 1', 'postal_code' => '8888']);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'details' => ['street_address' => 'Musterweg 1', 'postal_code' => '8888']]);
        $this->assertSame(['hobby' => 'x'], $limit(new FormView(office: true, guardian: 1)));
        $student->guardians()->where('position', 1)->firstOrFail()->update(['details' => ['street_address' => 'Anderweg 2', 'postal_code' => '8888']]);
        $this->assertSame([], $limit(new FormView(office: true, guardian: 1)));
        $this->assertSame(['hobby' => 'x'], $limit(new FormView(office: true)));
        $student->forceFill(['contact_protected_at' => now()])->save();
        $this->assertSame([], $limit(new FormView(office: true)));
    }

    public function test_weggelassenes_neues_feld_bleibt_im_editor(): void
    {
        $this->signIn('admin');
        $this->addFields("'hobby' => ['type' => 'text', 'label' => 'Hobby', 'group' => 'Kind', 'needs' => ['guardian']]");
        $this->publish(2, 'ZWEI', ['1.hobby' => ['page' => 1, 'x' => 20.0, 'y' => 75.0, 'w' => 60.0, 'h' => 5.0]]);
        $draft = (new FormTemplates)->take(self::ZE1, 2);
        $layout = FormTemplates::placement($draft);
        unset($layout['fields']['1.hobby']);
        $this->put(self::URL.'/entwurf', ['layout' => $layout, 'lock' => $draft->lock_version, 'draft' => $draft->id])->assertSessionHasNoErrors();
        $this->assertSame(['1.hobby'], FormTemplates::draft(self::ZE1)?->layout['omitted']);
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('entries', fn ($entries) => collect($entries)->contains('key', 'hobby'))
            ->where('standard.fields', fn ($fields) => collect($fields)->get('1.hobby')['w'] == 60));
    }

    public function test_signiert_wird_nur_mit_allen_beschriftungen(): void
    {
        $this->publish(2, 'ZWEI');
        $this->assertArrayHasKey('form:ze1', app(StandardPackages::class)->shippedItems(['form:ze1']));
        $file = $this->folder.'/ze1-2.json';
        $layout = json_decode((string) file_get_contents($file), true);
        file_put_contents($file, json_encode(['labels' => []] + $layout));
        $this->expectExceptionMessage('nennt nicht alle Beschriftungen: ');
        app(StandardPackages::class)->shippedItems(['form:ze1']);
    }

    public function test_ungueltige_felder_und_beschriftungen(): void
    {
        foreach (["'family_name' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind', 'needs' => ['guardian']]", "'social_security_number' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind', 'needs' => ['guardian']]",
            "'level_german_i' => ['type' => 'box', 'label' => 'x', 'group' => 'Zuteilung', 'needs' => ['guardian']]", "'neu' => ['type' => 'image', 'label' => 'x', 'group' => 'Kind', 'needs' => ['guardian']]", "'neu' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind', 'needs' => ['guardian', 'alle']]",
            "'neu' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind']", "'neu' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind', 'needs' => []]", "'neu' => ['type' => 'text', 'label' => 'x', 'group' => 'Kind', 'needs' => ['guardian', 'language']]"] as $index => $definition) {
            $this->addFields($definition);
            try {
                AddedFields::of(self::ZE1);
                $this->fail($definition);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('felder.php', $e->getMessage());
            }
        }
        unlink($this->folder.'/felder.php');
        $this->assertContains('division_a', FormLayout::missingLabels(self::ZE1, FormLayout::standard(self::ZE1)));
        $this->expectException(ValidationException::class);
        FormLayout::clean(self::ZE1, ['labels' => [['for' => 'family_name', 'page' => 1, 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1]]] + FormLayout::standard(self::ZE1));
    }

    public function test_mitgelieferte_felder_sind_gueltig(): void
    {
        config()->offsetUnset('registry.standard_forms_path');
        $this->assertFileExists(StandardForms::folder().'/felder.php');
        foreach (StandardForms::DOCUMENTS as $document) {
            // of() lehnt ungültige Felder ab; heute gibt es keines (Auflage 2372)
            $this->assertSame([], array_keys(AddedFields::of($document)));
        }
    }
}
