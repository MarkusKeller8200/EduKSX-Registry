<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Transition\Form\FormPdf;
use App\Transition\Process\WishKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Sekretariat liest Abteilung und Elternerklärung auf dem Formular (#747, Auflage 1980): nur ZE1/ZE2 auf der Seite des
 * Kindes und das Formular-PDF, mit Leseprotokoll. Nie Schulpflege, Rekurs, Notizen, Grund des Wiederöffnens, negative
 * Wünsche oder die PDF nach VSA. Nur erfundene Daten.
 */
final class FormSensitiveReadTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const NOTE = 'Erfundene Aktennotiz zum Gespräch';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill([
            'submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41),
            'reopened_at' => now()->subDays(45), 'reopen_reason_category' => 'parents_changed',
        ])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $this->student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => 'disagreed',
            ])->forceFill($stage === 2 ? ['file_note' => self::NOTE] : [])->save();
        }
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
            'referred_on' => now()->subDays(30)->toDateString(), 'decided_on' => now()->subDays(20)->toDateString(),
            'appeal_filed_on' => now()->subDays(10)->toDateString(), 'appeal_decided_on' => now()->subDay()->toDateString(),
            'appeal_outcome' => 'changed', 'appeal_division' => 'A',
        ]);
        $this->giveHandoverConsent($this->student);
    }

    private function url(string $suffix = ''): string
    {
        return '/verwaltung/kinder/'.$this->student->id.$suffix;
    }

    public function test_sekretariat_sieht_abteilung_und_elternerklaerung_sonst_nichts(): void
    {
        $this->signIn('secretariat');
        $response = $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('decisions', 2)
            ->where('decisions.0.division', 'B')
            ->where('decisions.0.parent_consent', 'disagreed')
            ->where('decisions.1.file_note', null)
            ->where('review.decisions_visible', true)
            ->where('effective_visible', false)
            ->where('decision_pdfs', false)
            ->where('board', null)
            ->where('placement', null)
            ->where('reopen_reason', null)
            ->where('status', 'submitted')
            ->where('signature_downloads.form', false)
            ->where('signature_downloads.ze2', false)
            ->where('wish_kinds', WishKind::options(false)));
        $json = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString(self::NOTE, $json);
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_decisions.read')->exists());
    }

    public function test_sekretariat_ohne_schulpflege_wunschergebnis_und_vsa_pdf(): void
    {
        $this->signIn('secretariat');
        $this->get($this->url('/formular.pdf'))->assertOk();
        foreach (['/entscheid-a.pdf', '/entscheid-b.pdf', '/unterschrift/signiert-formular.pdf', '/unterschrift/signiert-b.pdf'] as $path) {
            $this->get($this->url($path))->assertForbidden();
        }
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulpflege')->assertForbidden();
        $this->put($this->url('/schulpflege'), [])->assertForbidden();
        $this->put($this->url('/rekurs'), [])->assertForbidden();
    }

    /** Auflage 607: Unterschriften vor Ort nur mit read_sensitive. */
    public function test_formular_pdf_ohne_unterschriften_vor_ort(): void
    {
        $calls = [];
        $this->partialMock(FormPdf::class, function (MockInterface $mock) use (&$calls): void {
            $mock->shouldReceive('form')->andReturnUsing(function (mixed ...$arguments) use (&$calls): Response {
                $calls[] = $arguments;

                return response('');
            });
        });
        foreach (['secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->url('/formular.pdf'))->assertOk();
        }
        // dritte Angabe: $withOnsite
        $this->assertSame([false, true], array_column($calls, 2));
    }

    public function test_nicht_eintretend_keine_angaben_fuer_das_sekretariat(): void
    {
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->signIn('secretariat');
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('decisions', null));
    }

    public function test_bearbeiten_und_fachstelle_sehen_beides_nicht(): void
    {
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('decisions', null)->where('review.decisions_visible', false));
            $this->get($this->url('/formular.pdf'))->assertForbidden();
        }
    }

    public function test_schulleitung_und_administration_wie_bisher(): void
    {
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->has('decisions', 2)->where('decisions.1.file_note', self::NOTE)
                ->where('effective_visible', true)->where('decision_pdfs', true)
                ->whereNot('board', null)->whereNot('placement', null));
            $this->get($this->url('/formular.pdf'))->assertOk();
        }
    }
}
