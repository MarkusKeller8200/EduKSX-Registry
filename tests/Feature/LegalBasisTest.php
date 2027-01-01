<?php

namespace Tests\Feature;

use App\Access\AccountDisclosure;
use App\Models\DocumentCode;
use App\Models\LegalBasis;
use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\RoundLegalBasis;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Categories\RoundWorkCategory;
use App\Retention\RetentionDates;
use App\Signature\OnsiteSignatures;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Output;
use App\Transition\Form\OverlayPdf;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Legal\LegalBases;
use App\Transition\Legal\LegalBlock;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Rechtsgrundlagen je Einschulung (#832, U156, Auflage 2443). Der Wortlaut der Testfassungen ist erfunden. */
final class LegalBasisTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const ZE1 = DocumentCodes::FIRST_DECISION;

    private const URL = '/verwaltung/rechtsgrundlagen';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // fester Tag im Vorjahr der Testfassungen: sonst fiele eine zweite Einschulung ab 2027 auf dasselbe Schuljahr
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00', 'Europe/Zurich'));
        $this->createClassWithStudents();
        $this->folder = sys_get_temp_dir().'/rechtsgrundlagen-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        copy(resource_path('legal/1.json'), $this->folder.'/1.json');
        config(['registry.legal_path' => $this->folder]);
        Carbon::setTestNow(Carbon::parse('2027-02-01 12:00', 'Europe/Zurich'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        array_map(unlink(...), glob($this->folder.'/*.json') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private static function input(string $mark = 'ERFUNDENERTEXT', string $checked = '2027-01-15'): array
    {
        return [
            'label' => 'Testfassung '.$mark, 'checked_on' => $checked,
            'laws' => [['heading' => 'Testgesetz, LS 000.000 · § 1', 'paragraphs' => ['3bis '.$mark.' erster Absatz.', 'Zweiter Absatz.']]],
            'supplement' => '§ 2', 'collection' => 'Nachtrag 999', 'vsa_templates' => 'Frühjahr 2017', 'form_version' => 'V8',
        ];
    }

    private function edition(int $number, string $mark): void
    {
        file_put_contents($this->folder."/{$number}.json", json_encode(self::input($mark), JSON_THROW_ON_ERROR));
    }

    private function prepared(?TransitionStudent $student = null): TransitionStudent
    {
        $student ??= $this->student;
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'last_name' => 'Muster', 'first_name' => 'Eva']);
        TransitionForm::factory()->create(['transition_student_id' => $student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B', 'parent_consent' => 'agreed']);

        return TransitionStudent::query()->findOrFail($student->id);
    }

    /** @param  array<string, mixed>  $data */
    private function release(string $source, string|int $key, string $from, array $data = [], ?string $round = null): TestResponse
    {
        return $this->post(self::URL.'/einschulungen/'.($round ?? $this->round->id).'/freigeben', $data + ['source' => $source, 'key' => (string) $key, 'valid_from' => $from, 'confirm' => true]);
    }

    private static function text(string $bytes): string
    {
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $bytes, $matches, PREG_OFFSET_CAPTURE);
        $text = '';
        foreach ($matches[0] as $i => [$header, $offset]) {
            $stream = substr($bytes, $offset + strlen($header), (int) $matches[1][$i][0]);
            $text .= @gzuncompress($stream) ?: '';
        }

        return $text;
    }

    private static function sheet(TransitionStudent $student, string $document = self::ZE1): string
    {
        return self::text(app(FormsV8::class)->bytes($student->fresh() ?? $student, $document));
    }

    public function test_jede_mitgelieferte_fassung_ist_vollstaendig_und_hat_platz(): void
    {
        config(['registry.legal_path' => resource_path('legal')]);
        $this->assertSame(LegalBases::BUNDLED, min(LegalBases::numbers()));
        foreach (LegalBases::numbers() as $number) {
            $edition = LegalBases::edition($number);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $edition['checked_on']);
            $this->assertNotSame('', $edition['content']['collection']);
            $this->assertTrue(LegalBlock::fits($edition['content']), "Fassung {$number}");
        }
        $this->assertSame('2026-12-28', LegalBases::edition(1)['checked_on']);
        $this->assertSame('VSG Nachtrag 126, VSV Nachtrag 134', LegalBases::edition(1)['content']['collection']);
    }

    public function test_ohne_freigabe_bleibt_das_formular_unveraendert(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'NEUERTEXT');
        $text = self::sheet($student);
        $this->assertStringNotContainsString('NEUERTEXT', $text);
        $this->assertNull(DocumentCode::query()->where('document', self::ZE1)->sole()->round_legal_basis_id);
        $this->signIn('secretariat');
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/rechtsgrundlagen')->where('bundled.current', true)->where('news', 2)->has('releases', 0));
        // Fassung 1 freigeben heisst: der Aufdruck bleibt
        $this->release('eduksx', 1, '2027-02-01')->assertSessionHasNoErrors();
        $this->student->forceFill(['given_name' => 'Neuername'])->save();
        $this->assertStringNotContainsString('legal', implode(' ', array_keys(app(FormsV8::class)->pages($student->fresh() ?? $student, self::ZE1, new FormView)[1][0]['fields'])));
    }

    public function test_zwei_einschulungen_drucken_je_ihren_rechtsstand(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $first = $this->prepared();
        $round = $this->round;
        $this->createClassWithStudents();
        TransitionRound::query()->whereKey($this->round->id)->update(['form_version' => TransitionRound::FORMS_V8]);
        $second = $this->prepared();
        $this->assertNotSame($first->transition_round_id, $second->transition_round_id);
        $this->signIn('admin');
        $this->post(self::URL.'/fassungen', self::input('EIGENERTEXT'))->assertSessionHasNoErrors();
        $own = LegalBasis::query()->sole();
        $this->release('eduksx', 2, '2027-02-01', round: $round->id)->assertSessionHasNoErrors();
        $this->release('own', $own->id, '2027-02-01', ['lock_version' => $own->lock_version], $second->transition_round_id)->assertSessionHasNoErrors();

        foreach ([[$first, 'FASSUNGZWEI', 'EIGENERTEXT'], [$second, 'EIGENERTEXT', 'FASSUNGZWEI']] as [$student, $shown, $other]) {
            $text = self::sheet($student);
            $this->assertStringContainsString($shown, $text);
            $this->assertStringNotContainsString($other, $text);
            $this->assertStringContainsString('am 15. Januar 2027', $text);
            // Nummer wie eingegeben, und vom gedruckten Text bleibt nichts auslesbar
            $this->assertStringContainsString('(3bis)', $text);
            foreach (['Dezember 2026', 'Promotion', bin2hex('Promotion'), 'Leistungsbeurteilung'] as $old) {
                $this->assertStringNotContainsStringIgnoringCase($old, $text);
            }
        }
        // nur die Zuteilungsentscheide führen den Block
        $this->assertStringNotContainsString('FASSUNGZWEI', self::sheet($first, DocumentCodes::SPECIAL_NEEDS));
    }

    public function test_geplante_fassung_gilt_ab_ihrem_tag_und_die_bisherige_bleibt_nachvollziehbar(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $user = $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $this->release('eduksx', 3, '2027-03-01')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2027-02-28 23:59', 'Europe/Zurich'));
        $this->assertSame(2, LegalBases::current($this->round)?->edition);
        Carbon::setTestNow(Carbon::parse('2027-03-01 00:01', 'Europe/Zurich'));
        $this->assertSame(3, LegalBases::current($this->round)?->edition);

        $this->flushSession();
        $this->signIn('secretariat');
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->has('releases', 2)
            ->where('releases.0.state', 'current')->where('releases.0.valid_from', '2027-03-01')
            ->where('releases.1.state', 'past')->where('releases.1.released_by', $user->name)
            ->where('releases.1.content.laws.0.paragraphs.0', '3bis FASSUNGZWEI erster Absatz.'));
        $this->assertSame(2, DB::table('security_events')->where('action', 'round.legal_basis_released')->count());
    }

    public function test_gedrucktes_blatt_behaelt_fassung_und_pruefdatum(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        self::sheet($student);
        $this->release('eduksx', 3, '2027-02-10')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2027-05-20 12:00', 'Europe/Zurich'));
        $text = self::sheet($student);
        $this->assertStringContainsString('FASSUNGZWEI', $text);
        $this->assertStringContainsString('am 15. Januar 2027', $text);
        $this->assertStringNotContainsString('Mai 2027', $text);
        // neuer Stand, neues Blatt: heute gültige Fassung
        PlacementDecision::query()->where('transition_student_id', $student->id)->firstOrFail()->forceFill(['division' => 'A'])->save();
        $this->assertStringContainsString('FASSUNGDREI', self::sheet($student));
    }

    public function test_freigegebener_wortlaut_aendert_sich_nie(): void
    {
        $this->signIn('admin');
        $this->post(self::URL.'/fassungen', self::input('ERSTERSTAND'))->assertSessionHasNoErrors();
        $own = LegalBasis::query()->sole();
        $this->release('own', $own->id, '2027-02-01', ['lock_version' => 0])->assertSessionHasNoErrors();
        $this->put(self::URL.'/fassungen/'.$own->id, self::input('ZWEITERSTAND') + ['lock_version' => 0])->assertSessionHasNoErrors();
        // veralteter Stand: weder speichern noch freigeben
        $this->put(self::URL.'/fassungen/'.$own->id, self::input('DRITTERSTAND') + ['lock_version' => 0])->assertSessionHasErrors('label');
        $this->release('own', $own->id, '2027-02-05', ['lock_version' => 0])->assertSessionHasErrors('key');
        $this->assertSame('3bis ERSTERSTAND erster Absatz.', RoundLegalBasis::query()->sole()->content['laws'][0]['paragraphs'][0]);
        $this->delete(self::URL.'/fassungen/'.$own->id)->assertSessionHasNoErrors();
        $this->assertSame('Testfassung ERSTERSTAND', LegalBases::current($this->round)?->label);
    }

    public function test_freigabe_nur_mit_bestaetigung_und_nicht_rueckwirkend(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-01-31')->assertSessionHasErrors('valid_from');
        $this->release('eduksx', 2, '2027-02-01', ['confirm' => false])->assertSessionHasErrors('confirm');
        $this->release('eduksx', 9, '2027-02-01')->assertSessionHasErrors('key');
        $this->release('eduksx', 2, '2027-02-20')->assertSessionHasNoErrors();
        $this->release('eduksx', 1, '2027-02-20')->assertSessionHasErrors('valid_from');
        $planned = RoundLegalBasis::query()->sole();
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $current = LegalBases::current($this->round);
        self::sheet($this->prepared());
        $this->delete(self::URL.'/freigaben/'.$planned->id)->assertSessionHasNoErrors();
        $this->delete(self::URL.'/freigaben/'.$current?->id)->assertSessionHasErrors('release');
        $this->assertSame([$current?->id], RoundLegalBasis::query()->pluck('id')->all());

        TransitionRound::query()->whereKey($this->round->id)->update(['status' => RoundStatus::Closed->value, 'closed_at' => now()]);
        $this->release('eduksx', 1, '2027-03-20')->assertSessionHasErrors('valid_from');
    }

    public function test_rechte(): void
    {
        foreach (['reader'] as $role) {
            $this->signIn($role);
            $this->get(self::URL)->assertForbidden();
        }
        $this->signIn('editor');
        $this->get(self::URL)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit', false)->where('can_release', false));
        $this->post(self::URL.'/fassungen', self::input())->assertForbidden();
        $this->release('eduksx', 1, '2027-02-01')->assertForbidden();
        $this->assertSame([0, 0], [LegalBasis::query()->count(), RoundLegalBasis::query()->count()]);
    }

    public function test_eigene_fassung_muss_passen_und_druckbar_sein(): void
    {
        $this->signIn('admin');
        $long = self::input();
        $long['laws'][0]['paragraphs'] = array_fill(0, 12, str_repeat('Sehr langer erfundener Wortlaut. ', 40));
        $this->post(self::URL.'/fassungen', $long)->assertSessionHasErrors(['laws' => LegalBlock::TOO_LONG]);
        $this->post(self::URL.'/fassungen', self::input('Знак'))->assertSessionHasErrors('laws.0.paragraphs.0');
        $this->post(self::URL.'/fassungen', self::input(checked: '2027-02-02'))->assertSessionHasErrors('checked_on');
        $this->assertSame(0, LegalBasis::query()->count());
    }

    public function test_vorschau_je_fassung_ohne_kind(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('editor');
        $bytes = (string) $this->get(self::URL.'/vorschau/eduksx/2/zuteilungsentscheid-2.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringContainsString('FASSUNGZWEI', self::text($bytes));
        $this->get(self::URL.'/vorschau/eduksx/7/zuteilungsentscheid-1.pdf')->assertNotFound();
        $this->assertSame(0, DocumentCode::query()->count());
    }

    public function test_eigenes_formular_behaelt_seinen_text(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $templates = new FormTemplates;
        $draft = $templates->upload(self::ZE1, (string) file_get_contents(resource_path('forms/v8-ze1.pdf')), FormTemplates::placement(null, self::ZE1), null);
        $templates->release(self::ZE1, $draft->lock_version, $draft->id);
        $this->assertStringNotContainsString('FASSUNGZWEI', self::sheet($student));
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('own_forms', ['Zuteilungsentscheid 1']));
    }

    public function test_einschulung_loeschen_nimmt_freigaben_und_blaetter_mit(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        self::sheet($student);
        $release = RoundLegalBasis::query()->sole();
        $this->assertSame($release->id, DocumentCode::query()->where('document', self::ZE1)->sole()->round_legal_basis_id);
        DB::table('transition_rounds')->where('id', $this->round->id)->delete();
        $this->assertSame([0, 0], [RoundLegalBasis::query()->count(), DocumentCode::query()->count()]);
    }

    public function test_hintergrund_ohne_rechtstext_mit_pruefsumme(): void
    {
        foreach (LegalBlock::BACKGROUNDS as $file => $sha256) {
            $this->assertSame($sha256, hash_file('sha256', base_path($file)), $file);
        }
    }

    public function test_irrtum_am_selben_tag_ist_korrigierbar_solange_nichts_gedruckt_ist(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('releases.0.cancellable', true));
        $this->delete(self::URL.'/freigaben/'.RoundLegalBasis::query()->sole()->id)->assertSessionHasNoErrors();
        $this->assertNull(LegalBases::current($this->round));
    }

    public function test_unterschriebenes_blatt_behaelt_den_rechtsstand_auch_bei_schon_gedrucktem_anderem_stand(): void
    {
        $student = $this->prepared();
        $name = function (string $name) use ($student): void {
            $student->forceFill(['given_name' => $name])->save();
        };
        $sign = function (string $role) use ($student): void {
            (new FormsV8)->pin($student, self::ZE1);
            $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => self::ZE1, 'signer_role' => $role]);
            $row->setTypedName('Nora Muster');
            $row->signed_at = now();
            $row->save();
        };
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $this->release('eduksx', 3, '2027-02-02')->assertSessionHasNoErrors();
        $name('Anna');
        self::sheet($student);
        Carbon::setTestNow(Carbon::parse('2027-02-03 12:00', 'Europe/Zurich'));
        $name('Berta');
        $this->assertStringContainsString('FASSUNGDREI', self::sheet($student));
        $name('Anna');
        $sign(OnsiteSignatures::TEACHER);
        $shown = (new FormsV8)->shown($student->fresh() ?? $student, self::ZE1);
        foreach (['Clara', 'Berta', 'Anna'] as $given) {
            $name($given);
            $this->assertStringContainsString('FASSUNGZWEI', self::sheet($student), $given);
            $sign('guardian_1');
            OnsiteSignature::query()->where('signer_role', 'guardian_1')->delete();
            $this->assertSame($shown, (new FormsV8)->shown($student->fresh() ?? $student, self::ZE1), $given);
        }
    }

    public function test_vor_ort_unterschreiben_nur_mit_dem_gezeigten_rechtsstand(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $release = RoundLegalBasis::query()->create(['transition_round_id' => $this->round->id, 'source' => 'eduksx', 'edition' => 2, 'valid_from' => '2027-02-01',
            'label' => 'Zwei', 'content' => LegalBases::edition(2)['content'], 'checked_on' => '2027-01-15', 'released_at' => now()]);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $sign = fn (string $version): TestResponse => $this->from($url)->post($url.'/unterschrift-vor-ort', [
            'document' => self::ZE1, 'role' => 'guardian_1', 'method' => 'typed', 'typed_name' => 'Eva Muster', 'form_version' => $version]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('onsite.documents.0.form_version', 'standard.'.$release->id));
        $sign('standard')->assertSessionHasErrors(['onsite' => OnsiteSignatures::OTHER_VERSION]);
        $this->assertSame(0, OnsiteSignature::query()->count());
        $sign('standard.'.$release->id)->assertSessionHasNoErrors();
        $this->assertSame($release->id, DocumentCode::query()->whereNotNull('signed_at')->sole()->round_legal_basis_id);
    }

    public function test_deepsign_sendet_den_geltenden_rechtsstand(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $view = new FormView(output: Output::Upload);
        $this->assertStringContainsString('FASSUNGZWEI', self::text(app(FormsV8::class)->bytes($student, self::ZE1, $view)));
    }

    public function test_freigebende_person_nur_fuer_freigebende_und_mit_frist(): void
    {
        $this->edition(2, 'FASSUNGZWEI');
        $user = $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        $this->assertStringContainsString('Rechtsgrundlagen freigegeben', (string) json_encode(AccountDisclosure::of($user), JSON_UNESCAPED_UNICODE));
        $this->signIn('editor');
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->where('releases.0.released_by', null));

        $category = new RoundWorkCategory;
        $due = RetentionDates::roundDue($this->round);
        $category->process($this->round, $due->subDay(), true);
        $this->assertTrue(LegalBases::hasPersons($this->round));
        $category->process($this->round, $due, true);
        $release = RoundLegalBasis::query()->sole();
        $this->assertNull($release->released_by_id);
        $this->assertSame('3bis FASSUNGZWEI erster Absatz.', $release->content['laws'][0]['paragraphs'][0]);
    }

    public function test_fremde_schule_sieht_nichts(): void
    {
        $basis = LegalBasis::query()->create(['label' => 'Fremd', 'checked_on' => '2027-01-15', 'content' => LegalBases::edition(1)['content']]);
        DB::table('legal_bases')->where('id', $basis->id)->update(['organization_id' => (string) Str::uuid7()]);
        $this->signIn('admin');
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->has('own', 0));
        $this->get(self::URL.'/vorschau/own/'.$basis->id.'/zuteilungsentscheid-1.pdf')->assertNotFound();
        $this->delete(self::URL.'/fassungen/'.$basis->id)->assertNotFound();
        $this->release('own', $basis->id, '2027-02-01', ['lock_version' => 0])->assertSessionHasErrors('key');
        // Zahl statt Kennung: nicht gefunden statt Datenbankfehler
        $this->get(self::URL.'/vorschau/own/5/zuteilungsentscheid-1.pdf')->assertNotFound();
    }

    public function test_sammeldruck_mischt_rechtsstaende_je_blatt(): void
    {
        $first = $this->prepared();
        $second = $this->prepared(TransitionStudent::query()->where('family_name', 'Testerin')->where('transition_round_id', $this->round->id)->sole());
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        self::sheet($first);
        $this->release('eduksx', 3, '2027-02-02')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2027-02-02 08:00', 'Europe/Zurich'));

        $print = fn (TransitionStudent ...$students): string => self::text((string) app(FormPdf::class)
            ->signatureSheets(array_map(fn (TransitionStudent $s): TransitionStudent => $s->fresh() ?? $s, $students), fn (): bool => true)->getContent());
        $text = $print($first, $second);
        $this->assertSame([1, 1], [substr_count($text, 'FASSUNGZWEI'), substr_count($text, 'FASSUNGDREI')]);
        // das schon gedruckte Blatt zuerst, das neue danach
        $this->assertLessThan(strpos($text, 'FASSUNGDREI'), strpos($text, 'FASSUNGZWEI'));
        $this->assertSame([2, 3], [app(FormsV8::class)->legal($first, self::ZE1)?->edition, app(FormsV8::class)->legal($second, self::ZE1)?->edition]);
    }

    public function test_papierbestaetigung_haelt_den_rechtsstand_des_zugeordneten_blatts_fest(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        self::sheet($student);
        $paper = DocumentCode::query()->where('document', self::ZE1)->sole();
        $this->release('eduksx', 3, '2027-02-02')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2027-02-03 12:00', 'Europe/Zurich'));
        // Schreibweise berichtigt und neu gedruckt; unterschrieben zurück kommt das alte Blatt
        $student->forceFill(['given_name' => 'Zora'])->save();
        $this->assertStringContainsString('FASSUNGDREI', self::sheet($student));
        (new FormsV8)->pinPaper($student->fresh() ?? $student, self::ZE1, $paper);
        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->firstOrFail()->forceFill(['signed_form_received_on' => '2027-02-03'])->save();

        $text = self::sheet($student);
        $this->assertStringContainsString('FASSUNGZWEI', $text);
        $this->assertStringNotContainsString('FASSUNGDREI', $text);
        $this->assertSame($paper->round_legal_basis_id, DocumentCode::query()->whereNotNull('signed_at')->sole()->round_legal_basis_id);
    }

    public function test_zuteilungsentscheid_2_waehlt_seinen_rechtsstand_unabhaengig_vom_ersten(): void
    {
        $student = $this->prepared();
        $this->edition(2, 'FASSUNGZWEI');
        $this->edition(3, 'FASSUNGDREI');
        $this->signIn('secretariat');
        $this->release('eduksx', 2, '2027-02-01')->assertSessionHasNoErrors();
        self::sheet($student);
        $this->release('eduksx', 3, '2027-02-20')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2027-02-20 08:00', 'Europe/Zurich'));
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'A']);

        $second = self::sheet($student, DocumentCodes::SECOND_DECISION);
        $this->assertStringContainsString('FASSUNGDREI', $second);
        $this->assertStringContainsString('am 15. Januar 2027', $second);
        foreach (['FASSUNGZWEI', 'Promotion', bin2hex('Promotion'), 'Dezember 2026'] as $old) {
            $this->assertStringNotContainsStringIgnoringCase($old, $second);
        }
        $this->assertStringContainsString('FASSUNGZWEI', self::sheet($student));
    }

    public function test_absatznummern_stehen_auf_einer_zeile_und_lange_texte_ungekuerzt_im_block(): void
    {
        $overlay = new OverlayPdf;
        foreach (['kurz' => 1, 'mittel' => 3, 'lang' => 5, 'sehr lang' => 7, 'fast voll' => 8] as $name => $repeat) {
            $input = self::input();
            $input['laws'][0]['paragraphs'] = array_map(
                fn (string $number): string => $number.' '.trim(str_repeat('Erfundener Wortlaut mit Umlauten äöü und «Guillemets». ', $repeat)).' ENDE'.$number,
                ['1', '3bis', '3ter', '3quater', '10', '10bis'],
            );
            $content = LegalBases::content($input);
            $this->assertTrue(LegalBlock::fits($content), $name);
            [$layout, $values] = LegalBlock::apply(OverlayPdf::layout('v8-ze1-2'), [], $content, Carbon::parse('2027-01-15'));
            foreach ($layout['fields'] as $key => $field) {
                if (! str_starts_with($key, 'legal_') || $field['type'] !== 'area') {
                    continue;
                }
                $fit = $overlay->fitArea($field, (string) $values[$key]);
                $this->assertSame($values[$key], $fit['text'], "{$name}: {$key} ist gekürzt");
                if (str_ends_with($key, '_number')) {
                    // eine Zeile: 1,15 × Schriftgrad
                    $this->assertLessThan(1.5 * $fit['size'] * 25.4 / 72, $fit['height'], "{$name}: Nummer «{$values[$key]}» bricht um");
                }
            }
        }
    }

    public function test_unterschrift_nach_mitternacht_verlangt_den_neuen_rechtsstand(): void
    {
        $student = $this->prepared();
        foreach ([[2, '2027-02-01'], [3, '2027-02-02']] as [$number, $from]) {
            $this->edition($number, 'FASSUNG'.$number);
            RoundLegalBasis::query()->create(['transition_round_id' => $this->round->id, 'source' => 'eduksx', 'edition' => $number, 'valid_from' => $from,
                'label' => 'Test', 'content' => LegalBases::edition($number)['content'], 'checked_on' => '2027-01-15', 'released_at' => now()]);
        }
        Carbon::setTestNow(Carbon::parse('2027-02-01 23:55', 'Europe/Zurich'));
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$student->id;
        $sign = fn (string $version): TestResponse => $this->from($url)->post($url.'/unterschrift-vor-ort', [
            'document' => self::ZE1, 'role' => 'guardian_1', 'method' => 'typed', 'typed_name' => 'Eva Muster', 'form_version' => $version]);
        $before = (new FormsV8)->shown($student, self::ZE1);
        Carbon::setTestNow(Carbon::parse('2027-02-02 00:05', 'Europe/Zurich'));
        $sign($before)->assertSessionHasErrors(['onsite' => OnsiteSignatures::OTHER_VERSION]);
        // abgelehnt heisst: weder Unterschrift noch Blatt
        $this->assertSame([0, 0], [OnsiteSignature::query()->count(), DocumentCode::query()->count()]);
        $sign((new FormsV8)->shown($student->fresh() ?? $student, self::ZE1))->assertSessionHasNoErrors();
        $this->assertSame(3, RoundLegalBasis::query()->findOrFail(DocumentCode::query()->sole()->round_legal_basis_id)->edition);
    }

    public function test_datum_am_anfang_ist_keine_absatznummer(): void
    {
        $input = self::input();
        $input['laws'][0]['paragraphs'] = ['28. Juni 2027 tritt dies in Kraft.', '2 Zweiter Absatz.'];
        [$layout, $values] = LegalBlock::apply(OverlayPdf::layout('v8-ze1-2'), [], LegalBases::content($input), Carbon::parse('2027-01-15'));
        $this->assertSame('28. Juni 2027 tritt dies in Kraft.', $values['legal_0_0']);
        $this->assertArrayNotHasKey('legal_0_0_number', $layout['fields']);
        $this->assertSame(['2', 'Zweiter Absatz.'], [$values['legal_0_1_number'], $values['legal_0_1']]);
    }
}
