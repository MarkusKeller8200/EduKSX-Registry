<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\SchoolModel;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Sek-Modell je Schule (KONZEPT-MANDANTEN § 5, M4, #124): Abteilungen und Niveaufächer aus den Einstellungen, Kopie
 * je Einschulung, Stufen im Formular der Klassenlehrperson, auf ZE1/ZE2 und in der Verwaltung. Erfundene Daten.
 */
final class SchoolModelTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    /** Zweiteilige Sek mit Niveaus in Mathematik und Englisch (I, II). */
    private function useLevels(): void
    {
        $this->round->forceFill(['divisions' => 'A,B', 'level_subjects' => 'mathematics,english', 'levels' => 'I,II'])->save();
    }

    /**
     * @param  array<string, mixed>  $ze1
     * @return array<string, mixed>
     */
    private function payload(array $ze1 = []): array
    {
        return [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de', 'street_address' => 'Musterweg 1', 'postal_code' => '8000',
                'locality' => 'Beispielstadt', 'phone' => '', 'reviewed' => true,
            ],
            'ze1' => $ze1 + [
                'division' => 'B', 'levels' => [], 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
                'decided_place' => 'Beispielstadt', 'decided_on' => now()->toDateString(), 'conversation_held_on' => now()->toDateString(),
                'conversation_place' => 'Schulhaus', 'conversation_remark' => '', 'parent_consent' => 'agreed',
                'parents_declared_place' => 'Beispielstadt', 'parents_declared_on' => now()->toDateString(),
            ],
            'ze2' => [],
        ];
    }

    public function test_neue_einschulung_uebernimmt_das_modell_der_schule(): void
    {
        $settings = app(Settings::class);
        $settings->set(['school_model.divisions' => 'A,B', 'school_model.level_mathematics' => true, 'school_model.levels' => 'I,II']);
        $this->signIn('editor');

        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2031, 'submission_due_on' => '2031-03-31', 'links_valid_until_on' => '2031-06-15',
        ])->assertSessionHasNoErrors();
        $round = TransitionRound::query()->where('school_year_start', 2031)->firstOrFail();
        $this->assertSame(['A,B', 'mathematics', 'I,II'], [$round->divisions, $round->level_subjects, $round->levels]);

        // spätere Änderung der Vorgabe wirkt nicht auf die bestehende Einschulung (M4)
        $settings->set(['school_model.divisions' => 'A,B,C', 'school_model.level_mathematics' => false]);
        $this->assertSame(['A,B', 'mathematics'], [$round->refresh()->divisions, $round->level_subjects]);
        // bestehende Einschulungen: A, B, C ohne Niveaus (U9)
        $this->assertSame(['A,B,C', ''], [$this->round->refresh()->divisions, $this->round->level_subjects]);
    }

    public function test_einstellungen_zeigen_und_speichern_das_modell(): void
    {
        $this->signIn('admin');

        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups', fn ($groups) => collect($groups)->contains('label', 'Abteilungen und Niveaus')));
        $this->put('/admin/einstellungen', ['values' => ['school_model.divisions' => 'A,B', 'school_model.level_english' => 'true']])
            ->assertSessionHasNoErrors();
        $this->assertSame('A,B', app(Settings::class)->string('school_model.divisions'));
        $this->assertTrue(app(Settings::class)->bool('school_model.level_english'));
        $this->put('/admin/einstellungen', ['values' => ['school_model.divisions' => 'C']])->assertSessionHasErrors('school_model.divisions');
    }

    /** #826: höchstens drei Niveaufächer, auch mit schon gespeicherten Fächern. */
    public function test_hoechstens_drei_niveaufaecher(): void
    {
        $settings = app(Settings::class);
        $settings->set(['school_model.level_mathematics' => true, 'school_model.level_german' => true, 'school_model.level_french' => true, 'school_model.level_english' => false]);
        $this->signIn('admin');
        $save = fn (array $values) => $this->put('/admin/einstellungen', ['values' => $values]);

        $save(['school_model.level_english' => 'true'])->assertSessionHasErrors(['school_model.level_english' => SchoolModel::TOO_MANY_SUBJECTS]);
        $this->assertFalse(app(Settings::class)->bool('school_model.level_english'));
        // tauschen geht in einem Schritt
        $save(['school_model.level_english' => 'true', 'school_model.level_french' => 'false'])->assertSessionHasNoErrors();

        // Vorgabe von früher mit vier Fächern: andere Einstellungen bleiben speicherbar, eine neue Einschulung nicht
        $settings->set(['school_model.level_french' => true]);
        $all = array_fill_keys(['school_model.level_mathematics', 'school_model.level_german', 'school_model.level_french', 'school_model.level_english'], 'true');
        $save($all + ['school_model.divisions' => 'A,B'])->assertSessionHasNoErrors();
        $this->assertSame('A,B', app(Settings::class)->string('school_model.divisions'));
        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2031, 'submission_due_on' => '2031-03-31', 'links_valid_until_on' => '2031-06-15',
        ])->assertSessionHasErrors('school_year_start');
        $this->assertSame(0, TransitionRound::query()->where('school_year_start', 2031)->count());
    }

    public function test_ohne_niveaus_bleibt_alles_wie_bisher(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('school_model.divisions', 3)
            ->has('school_model.subjects', 0)
            ->where('missing', fn ($m) => ! collect($m)->has('ze1.levels.mathematics')));
        $this->put($url, $this->payload(['levels' => ['mathematics' => 'I']]))->assertSessionHasErrors('ze1.levels');
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->assertNull(PlacementDecision::query()->where('stage', 1)->firstOrFail()->levels);
    }

    public function test_stufen_erfassen_pruefen_und_verschluesselt_speichern(): void
    {
        $this->useLevels();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('school_model.divisions', [['value' => 'A', 'label' => 'A'], ['value' => 'B', 'label' => 'B']])
            ->where('school_model.subjects.0.value', 'mathematics')
            ->where('school_model.subjects.1.value', 'english')
            ->has('school_model.levels', 2)
            ->where('missing', fn ($m) => collect($m)->has('ze1.levels.mathematics')));

        // nur geführte Abteilungen, Fächer und Stufen
        $this->put($url, $this->payload(['division' => 'C']))->assertSessionHasErrors('ze1.division');
        $this->put($url, $this->payload(['levels' => ['german' => 'I']]))->assertSessionHasErrors('ze1.levels');
        $this->put($url, $this->payload(['levels' => ['mathematics' => 'III']]))->assertSessionHasErrors('ze1.levels.mathematics');

        $this->put($url, $this->payload(['levels' => ['mathematics' => 'II']]))->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze1.levels.mathematics', 'II')
            ->where('missing', fn ($m) => ! collect($m)->has('ze1.levels.mathematics') && collect($m)->has('ze1.levels.english')));

        $this->put($url, $this->payload(['levels' => ['mathematics' => 'II', 'english' => 'I']]))->assertSessionHasNoErrors();
        $decision = PlacementDecision::query()->where('stage', 1)->firstOrFail();
        $this->assertSame(['mathematics' => 'II', 'english' => 'I'], $decision->levels);
        $raw = (string) DB::table('placement_decisions')->where('id', $decision->id)->value('levels');
        $this->assertStringNotContainsString('mathematics', $raw);
    }

    public function test_ze1_kreuzt_die_stufen_an(): void
    {
        $this->useLevels();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now()]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'division' => 'A', 'parent_consent' => 'agreed',
            'levels' => ['mathematics' => 'II', 'english' => 'I'],
        ]);

        $values = app(FormPdf::class)->placementDecisionValues($student->refresh(), 1);
        $this->assertTrue($values['level_mathematics_ii']);
        $this->assertFalse($values['level_mathematics_i']);
        $this->assertTrue($values['level_english_i']);
        $this->assertFalse($values['level_german_i']);
        $this->assertStringStartsWith('%PDF', app(FormPdf::class)->placementDecisionBytes($student, 1));
    }

    public function test_ze2_verlangt_und_kreuzt_die_stufen(): void
    {
        $this->useLevels();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $ze2 = ['division' => 'A', 'levels' => ['mathematics' => 'I'], 'conversation_held_on' => now()->toDateString(), 'parent_consent' => 'agreed'];
        $payload = $this->payload(['parent_consent' => 'disagreed', 'levels' => ['mathematics' => 'II', 'english' => 'II']]);
        $payload['ze2'] = $ze2;

        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze2.levels.mathematics', 'I')
            ->where('missing', fn ($m) => collect($m)->has('ze2.levels.english') && ! collect($m)->has('ze2.levels.mathematics')));

        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $values = app(FormPdf::class)->placementDecisionValues($student, 2);
        $this->assertTrue($values['level_mathematics_i']);
        $this->assertFalse($values['level_english_ii']);
    }

    public function test_schulpflege_waehlt_nur_gefuehrte_abteilungen(): void
    {
        $this->useLevels();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now()]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => 'A', 'parent_consent' => 'disagreed']);
        $this->signIn('admin');

        $this->put('/verwaltung/kinder/'.$student->id.'/schulpflege', [
            'lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => now()->toDateString(), 'decided_on' => now()->toDateString(), 'division' => 'C',
        ])->assertSessionHasErrors('division');
    }
}
