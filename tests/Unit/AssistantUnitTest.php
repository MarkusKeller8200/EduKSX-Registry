<?php

namespace Tests\Unit;

use App\Models\TransitionForm;
use App\Transition\Assistant\AssistantStep;
use App\Transition\Assistant\StepRegistry;
use App\Transition\Assistant\StepState;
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
        $this->assertSame(['offen', 'läuft', 'erledigt', 'folgt'], array_map(fn (StepState $s): string => $s->label(), StepState::cases()));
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
        // erneut abgeschlossen → ungeprüft, auch in derselben Sekunde wie die frühere Prüfung
        $form->submitted_at = Carbon::parse('2027-03-02 08:00:00');
        $this->assertSame(ReviewState::Unreviewed, ReviewState::of($form));
        $this->assertSame('Rückfrage', ReviewState::Query->label());
    }
}
