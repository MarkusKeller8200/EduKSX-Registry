<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Ablauf der Klassenlehrperson (#674): eigene Aufgaben nach Datum mit Fortschritt, neun Schritte mit Zuständigkeit. */
final class TeacherWorkflowTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_aufgaben_nach_datum_mit_art(): void
    {
        $this->prepare();

        $tasks = $this->props()['tasks'];
        $this->assertSame([
            ['preliminary_talk', 'deadline'], ['recommendation', 'deadline'], ['conversation', 'range'],
            ['first_decision', 'deadline'], ['signature', 'deadline'], ['second_decision', 'disagreement'],
        ], array_map(fn (array $t): array => [$t['key'], $t['kind']], $tasks));
        $this->assertSame([now()->addDays(40)->toDateString(), now()->addDays(60)->toDateString()], [$tasks[2]['date'], $tasks[2]['until']]);
        // ohne Zahl kein Stand und keine Warnung (Auflage 197)
        $this->assertSame([null, null, false], [$tasks[0]['progress'], $tasks[0]['state'], $tasks[0]['due_soon']]);
        $this->assertSame(['done' => 0, 'total' => 2], $tasks[1]['progress']);
        $this->assertTrue($tasks[1]['due_soon']);
        $this->assertSame([['done' => 0, 'total' => 0], null], [$tasks[5]['progress'], $tasks[5]['state']]);
    }

    public function test_ohne_termine_stehen_die_aufgaben_am_schluss(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['signatures_due_on' => null])->save();
        $this->signInTeacher();

        $dates = array_column($this->props()['tasks'], 'date', 'key');
        $this->assertNull($dates['signature']);
        $this->assertNotNull($dates['first_decision']);
        $this->assertNull(array_values($dates)[5]);
    }

    public function test_fortschritt_entsteht_aus_den_erfassten_daten(): void
    {
        $this->prepare();
        $other = $this->class->students()->whereKeyNot($this->student->id)->sole();
        (new ProvisionalPlacement)->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'division' => 'A',
        ])->save();
        // provisorische Zuteilung zählt nicht (Auflage 1102)
        $this->assertSame([0, 0, 0, 0], $this->done());

        // Uneinigkeit: Entscheid 1 erledigt, Entscheid 2 offen
        PlacementDecision::factory()->create(['transition_student_id' => $other->id, 'parent_consent' => 'disagreed']);
        $this->assertSame([1, 1, 1, 0], $this->done());
        $this->assertSame(1, $this->task('second_decision')['progress']['total']);

        // Entscheid 1 mit Einigung zählt erst mit dem Abschluss des Formulars
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id]);
        $this->assertSame([2, 2, 1, 0], $this->done());
        foreach ([$this->student, $other] as $student) {
            TransitionForm::query()->updateOrCreate(['transition_student_id' => $student->id])->forceFill(['submitted_at' => now()])->save();
        }
        $this->assertSame([2, 2, 2, 1], $this->done());
        $this->assertSame(['done', false], [$this->task('second_decision')['state'], $this->task('second_decision')['overdue']]);
    }

    public function test_gespraeche_ohne_ende_werden_nie_ueberfaellig(): void
    {
        $this->prepare();
        $this->round->forceFill(['transfer_talks_from_on' => now()->subDays(5)->toDateString(), 'transfer_talks_to_on' => null])->save();
        $this->assertSame(['range', null, false], [$this->task('conversation')['kind'], $this->task('conversation')['until'], $this->task('conversation')['overdue']]);

        $this->round->forceFill(['transfer_talks_from_on' => null, 'transfer_talks_to_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame(['deadline', true], [$this->task('conversation')['kind'], $this->task('conversation')['overdue']]);
    }

    public function test_nur_summen_der_eigenen_klasse(): void
    {
        $this->prepare();
        PlacementDecision::factory()->create(['transition_student_id' => $this->foreignStudent->id, 'parent_consent' => 'disagreed']);
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'not_entering_at' => now()]);

        $props = $this->props();
        $this->assertSame([2, 1], [$props['class']['students'], $props['class']['not_entering']]);
        $this->assertSame([0, 0, 0, 0], $this->done());
        $this->assertSame(0, $this->task('second_decision')['progress']['total']);
        $json = (string) json_encode([$props['class'], $props['tasks'], $props['steps']], JSON_UNESCAPED_UNICODE);
        foreach ([$this->student->id, 'Bärtschi', 'Testerin', 'Fremdklasse', '/verwaltung'] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }
    }

    public function test_neun_schritte_mit_zustaendigkeit(): void
    {
        $this->prepare();

        $steps = $this->props()['steps'];
        $this->assertSame(['school', 'school', 'own', 'parents', 'own', 'own', 'parents', 'school', 'school'], array_column($steps, 'owner'));
        $this->assertSame(range(1, 9), array_column($steps, 'number'));
        // jede Aufgabe gehört zu genau einem eigenen Schritt
        $keys = array_merge(...array_column($steps, 'tasks'));
        $this->assertEqualsCanonicalizing(array_column($this->props()['tasks'], 'key'), $keys);
    }

    public function test_verlaengerte_frist_und_ueberfaellig(): void
    {
        $this->prepare();
        $this->round->forceFill(['submission_due_on' => now()->subDays(2)->toDateString(), 'second_submission_due_on' => now()->addDays(3)->toDateString()])->save();
        $this->assertTrue($this->task('first_decision')['overdue']);

        $extended = now()->addDays(20)->toDateString();
        $this->class->forceFill(['deadline_extended_until' => $extended])->save();
        foreach (['first_decision', 'second_decision'] as $key) {
            $this->assertSame([$extended, false], [$this->task($key)['date'], $this->task($key)['overdue']], $key);
        }

        // Frist ZE2 nach der Verlängerung: gilt weiter
        $second = now()->addDays(30)->toDateString();
        $this->round->forceFill(['second_submission_due_on' => $second])->save();
        $this->assertSame([$extended, $second], [$this->task('first_decision')['date'], $this->task('second_decision')['date']]);

        $this->class->forceFill(['deadline_extended_until' => null])->save();
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->get('/uebertritt/ablauf')->assertRedirect('/uebertritt');
    }

    private function prepare(): void
    {
        $this->createClassWithStudents();
        foreach (['preliminary_talk_due_on' => 5, 'assessment_due_on' => 10, 'transfer_talks_from_on' => 40, 'transfer_talks_to_on' => 60,
            'submission_due_on' => 70, 'signatures_due_on' => 80, 'second_submission_due_on' => 90] as $field => $days) {
            $this->round->setAttribute($field, now()->addDays($days)->toDateString());
        }
        $this->round->save();
        $this->signInTeacher();
    }

    /** @return array<string, mixed> */
    private function props(): array
    {
        return $this->get('/uebertritt/ablauf')->assertOk()->viewData('page')['props'];
    }

    /** @return array<string, mixed> */
    private function task(string $key): array
    {
        return array_column($this->props()['tasks'], null, 'key')[$key];
    }

    /** @return list<int> erledigt: Empfehlungen, Gespräche, Entscheid 1, Entscheid 2 */
    private function done(): array
    {
        return array_map(fn (string $key): int => $this->task($key)['progress']['done'], ['recommendation', 'conversation', 'first_decision', 'second_decision']);
    }
}
