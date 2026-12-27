<?php

namespace Tests\Unit;

use App\Models\TransitionForm;
use App\Statistics\RoundProgress;
use App\Transition\Assistant\AssistantStep;
use App\Transition\Assistant\StepRegistry;
use App\Transition\Assistant\StepState;
use App\Transition\Deadline;
use App\Transition\Form\ReviewCause;
use App\Transition\Form\ReviewState;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Bausteine des Assistenten (#110, #113, Plan P1) ohne Datenbank: Schritte per Verzeichnis-Scan, Stände in Worten,
 * berechneter Prüfstand (E4).
 */
final class AssistantUnitTest extends TestCase
{
    public function test_registry_findet_zwoelf_eindeutige_schritte_in_fester_reihenfolge(): void
    {
        $steps = app(StepRegistry::class)->steps();
        $this->assertCount(12, $steps);
        $this->assertContainsOnlyInstancesOf(AssistantStep::class, $steps);
        $this->assertSame(range(10, 120, 10), array_map(fn (AssistantStep $s): int => $s->order(), $steps));
        $keys = array_map(fn (AssistantStep $s): string => $s->key(), $steps);
        $this->assertSame($keys, array_values(array_unique($keys)));
        $this->assertSame('open_school_year', $keys[0]);
        $this->assertSame('escola_import', $keys[11]);
    }

    public function test_staende_in_worten(): void
    {
        $this->assertSame(['Offen', 'In Bearbeitung', 'Abgeschlossen', 'Folgt'], array_map(fn (StepState $s): string => $s->label(), StepState::cases()));
    }

    public function test_pruefstand_wird_berechnet(): void
    {
        $form = new TransitionForm;
        $this->assertSame(ReviewState::None, ReviewState::of(null));
        $this->assertSame(ReviewState::None, ReviewState::of($form));

        $form->submitted_at = Carbon::parse('2027-03-01 10:00:00');
        $this->assertSame(ReviewState::Unreviewed, ReviewState::of($form));
        $form->reviewed_at = Carbon::parse('2027-03-02 08:00:00');
        $this->assertSame(ReviewState::Reviewed, ReviewState::of($form));
        // wieder geöffnet (leert die Prüfung, FormReopener) und nicht abgeschlossen → Rückfrage
        $form->submitted_at = null;
        $form->reviewed_at = null;
        $form->reopened_at = Carbon::parse('2027-03-04 09:00:00');
        $this->assertSame(ReviewState::Query, ReviewState::of($form));
        // erneut abgeschlossen → nach dem Anlass nochmals zu prüfen, auch in derselben Sekunde wie die frühere Prüfung
        $form->submitted_at = Carbon::parse('2027-03-02 08:00:00');
        $this->assertSame(ReviewState::Unreviewed, ReviewState::of($form));
        $form->review_cause = ReviewCause::Query;
        $this->assertSame(ReviewState::Answered, ReviewState::of($form));
        $form->review_cause = ReviewCause::Change;
        $this->assertSame(ReviewState::Changed, ReviewState::of($form));
        $this->assertSame(['Antwort erhalten', 'Erneut prüfen', 'Mit Rückfrage'], [ReviewState::Answered->label(), ReviewState::Changed->label(), ReviewState::Query->label()]);
        $this->assertSame([true, true, true, false, false, false], array_map(fn (ReviewState $s): bool => $s->pending(), [ReviewState::Unreviewed, ReviewState::Answered, ReviewState::Changed, ReviewState::Query, ReviewState::Reviewed, ReviewState::None]));
    }

    public function test_frist_naehert_sich_ab_vierzehn_tagen_vorher(): void
    {
        $now = Carbon::parse('2027-03-01 23:30');
        foreach (['2027-02-28' => false, '2027-03-01' => true, '2027-03-15' => true, '2027-03-16' => false] as $date => $soon) {
            $this->assertSame($soon, Deadline::soon(Carbon::parse($date), $now), $date);
        }
    }

    public function test_anteil_erst_ab_zwanzig_kindern_und_nur_mit_sichtbaren_werten(): void
    {
        $small = ['suppressed' => 'small'];
        foreach ([[[15, 19], null], [[15, 20], 75], [[239, 240], 99], [[240, 240], 100], [[$small, 40], null], [[30, $small], null]] as [[$value, $total], $percent]) {
            $progress = RoundProgress::from(['round_totals' => [['key' => 'completed', 'label' => 'x', 'value' => $value]], 'students_total' => $total]);
            $this->assertSame([$percent], array_column($progress, 'percent'));
        }
        $this->assertSame([], RoundProgress::from(['round_totals' => [], 'students_total' => 40]));
    }
}
