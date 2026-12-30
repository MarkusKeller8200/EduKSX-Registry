<?php

namespace Tests\Feature;

use App\Models\CareerEvent;
use App\Models\Learner;
use App\Models\OutboxEvent;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Export\PlacementExport;
use App\Transition\ParentConsent;
use App\Transition\Process\EffectivePlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Mandanten T2 Teil 2 (#124): Anforderungsstufen bei Schulpflege und Rekurs, in der massgebenden Zuteilung, in der
 * Schullaufbahn und in der Statistik; nicht im CSV-Export und nicht in der Outbox. Datenschutz-Auflagen 320–323.
 * Nur erfundene Daten.
 */
final class SchoolModelBoardTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const SMALL = ['suppressed' => 'small'];

    private const SECONDARY = ['suppressed' => 'secondary'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    /** Zweiteilige Sek mit Niveaus in Mathematik und Englisch (I, II). */
    private function useLevels(?TransitionRound $round = null): void
    {
        ($round ?? $this->round)->forceFill(['divisions' => 'A,B', 'level_subjects' => 'mathematics,english', 'levels' => 'I,II'])->save();
    }

    /** Abgeschlossenes Formular, ZE1 und ZE2 nicht einverstanden («Schulpflegeentscheid verlangt»). */
    private function disagreed(TransitionStudent $student): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'levels' => ['mathematics' => 'I', 'english' => 'I'], 'parent_consent' => ParentConsent::Disagreed->value,
            ]);
        }
    }

    /**
     * @param  array<string, string>|null  $levels
     */
    private function agreed(TransitionStudent $student, string $division, ?array $levels): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'special_needs_completed_at' => now()->subDays(11)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $division,
            'levels' => $levels, 'parent_consent' => ParentConsent::Agreed->value,
        ]);
    }

    private function url(string $part): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/'.$part;
    }

    private function version(): int
    {
        return (int) PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->value('lock_version');
    }

    private function day(int $daysAgo): string
    {
        return now()->subDays($daysAgo)->toDateString();
    }

    /** @return array<string, mixed> */
    private function board(array $extra = []): array
    {
        return $extra + ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(20), 'division' => 'A', 'hearing_absence' => 'waived'];
    }

    // ── Schulpflege und Rekurs ───────────────────────────────────────────────────────────────────────────────────

    public function test_schulpflege_verlangt_stufen_je_fach_und_speichert_verschluesselt(): void
    {
        $this->useLevels();
        $this->disagreed($this->student);
        $this->signIn('admin');

        $this->put($this->url('schulpflege'), $this->board())->assertSessionHasErrors(['levels.mathematics', 'levels.english']);
        $this->put($this->url('schulpflege'), $this->board(['levels' => ['mathematics' => 'III', 'english' => 'I']]))->assertSessionHasErrors('levels.mathematics');
        $this->put($this->url('schulpflege'), $this->board(['levels' => ['german' => 'I']]))->assertSessionHasErrors('levels');
        $this->put($this->url('schulpflege'), $this->board(['levels' => ['mathematics' => 'II', 'english' => 'I']]))->assertSessionHasNoErrors();

        $decision = PlacementDecision::query()->where('stage', 3)->firstOrFail();
        $this->assertSame(['mathematics' => 'II', 'english' => 'I'], $decision->levels);
        $this->assertStringNotContainsString('mathematics', (string) DB::table('placement_decisions')->where('id', $decision->id)->value('levels'));

        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('board.levels.mathematics', 'II')
            ->where('board.levels_label', 'Mathematik II, Englisch I')
            ->has('board.school_model.subjects', 2)
            ->where('board.school_model.divisions', [['value' => 'A', 'label' => 'A'], ['value' => 'B', 'label' => 'B']])
            ->where('placement', 'Abteilung A, Mathematik II, Englisch I – Entscheid der Schulpflege'));

        // Entscheid leeren → Stufen leeren
        $this->put($this->url('schulpflege'), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'levels' => ['mathematics' => 'II']])
            ->assertSessionHasNoErrors();
        $this->assertNull($decision->refresh()->levels);
        $this->assertNull($decision->division);
    }

    public function test_ohne_niveaus_sind_stufen_verboten(): void
    {
        $this->disagreed($this->student);
        $this->signIn('admin');

        $this->put($this->url('schulpflege'), $this->board(['levels' => ['mathematics' => 'I']]))->assertSessionHasErrors('levels');
        $this->put($this->url('schulpflege'), $this->board(['division' => 'C']))->assertSessionHasNoErrors();
        $this->put($this->url('rekurs'), [
            'lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2),
            'appeal_outcome' => 'changed', 'appeal_division' => 'B', 'appeal_levels' => ['mathematics' => 'I'],
        ])->assertSessionHasErrors('appeal_levels');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('board.school_model.subjects', 0)
            ->where('board.levels_label', '')
            ->where('placement', 'Abteilung C – Entscheid der Schulpflege'));
    }

    public function test_rekurs_geaendert_mit_anderer_stufe_gilt_als_zuteilung(): void
    {
        $this->useLevels();
        $this->disagreed($this->student);
        $this->signIn('admin');
        $this->put($this->url('schulpflege'), $this->board(['levels' => ['mathematics' => 'II', 'english' => 'I']]))->assertSessionHasNoErrors();
        $base = fn (): array => ['lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2), 'appeal_outcome' => 'changed', 'appeal_division' => 'A'];

        // «geändert» verlangt Stufen je Fach und eine andere Abteilung oder mindestens eine andere Stufe
        $this->put($this->url('rekurs'), $base() + ['appeal_levels' => ['mathematics' => 'I']])->assertSessionHasErrors('appeal_levels.english');
        $this->put($this->url('rekurs'), $base() + ['appeal_levels' => ['mathematics' => 'II', 'english' => 'I']])->assertSessionHasErrors('appeal_division');
        $this->put($this->url('rekurs'), $base() + ['appeal_levels' => ['english' => 'I', 'mathematics' => 'I']])->assertSessionHasNoErrors();

        $decision = PlacementDecision::query()->where('stage', 3)->firstOrFail();
        $this->assertSame(['mathematics' => 'I', 'english' => 'I'], $decision->appeal_levels);
        $this->assertStringNotContainsString('mathematics', (string) DB::table('placement_decisions')->where('id', $decision->id)->value('appeal_levels'));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('board.appeal_levels.mathematics', 'I')
            ->where('board.appeal_levels_label', 'Mathematik I, Englisch I')
            ->where('placement', 'Abteilung A, Mathematik I, Englisch I – Rekursentscheid'));

        // «bestätigt»: Stufen des Rekurses leer, massgebend wieder die Schulpflege
        $this->put($this->url('rekurs'), [
            'lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2),
            'appeal_outcome' => 'confirmed', 'appeal_levels' => ['mathematics' => 'I', 'english' => 'I'],
        ])->assertSessionHasNoErrors();
        $this->assertNull($decision->refresh()->appeal_levels);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('placement', 'Abteilung A, Mathematik II, Englisch I – Entscheid der Schulpflege'));

        // Sicherheitsprotokoll nur mit IDs
        $log = DB::table('security_events')->whereIn('action', ['placement.board_recorded', 'placement.appeal_recorded'])->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('mathematics', $log);
        $this->assertStringNotContainsString('Mathematik', $log);
    }

    public function test_rekurs_geaendert_verlangt_stufen_beim_alten_entscheid_der_schulpflege(): void
    {
        $this->useLevels();
        $this->disagreed($this->student);
        $this->signIn('admin');
        // Entscheid der Schulpflege vor #124 (ohne Stufen) direkt anlegen
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'lock_version' => 1,
            'referred_on' => $this->day(30), 'decided_on' => $this->day(20), 'division' => 'A',
        ]);

        $this->put($this->url('rekurs'), [
            'lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2),
            'appeal_outcome' => 'changed', 'appeal_division' => 'A', 'appeal_levels' => ['mathematics' => 'I', 'english' => 'II'],
        ])->assertSessionHasErrors('appeal_outcome');
        $this->assertNull(PlacementDecision::query()->where('stage', 3)->firstOrFail()->appeal_outcome);
    }

    public function test_massgebende_zuteilung_mit_stufen_aus_derselben_quelle(): void
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->agreed($student, 'B', ['english' => 'II', 'mathematics' => 'I']);
        $placement = EffectivePlacement::of($student->refresh()->load(['placementDecisions', 'form']));
        // Reihenfolge wie auf den Formularen
        $this->assertSame(['mathematics' => 'I', 'english' => 'II'], $placement?->levels);
        $this->assertSame('Abteilung B, Mathematik I, Englisch II – Zuteilungsentscheid 1', $placement?->label());

        // ohne Niveaus wie bisher
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->agreed($other, 'C', null);
        $placement = EffectivePlacement::of($other->refresh()->load(['placementDecisions', 'form']));
        $this->assertSame([], $placement?->levels);
        $this->assertSame('Abteilung C – Zuteilungsentscheid 1', $placement?->label());
    }

    // ── Auflage 320: data_changes ohne Werte ─────────────────────────────────────────────────────────────────────

    public function test_historie_ohne_werte_der_stufen(): void
    {
        $this->useLevels();
        $this->disagreed($this->student);
        $this->signIn('admin');
        $this->put($this->url('schulpflege'), $this->board(['levels' => ['mathematics' => 'II', 'english' => 'II']]))->assertSessionHasNoErrors();
        $this->put($this->url('rekurs'), [
            'lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2),
            'appeal_outcome' => 'changed', 'appeal_division' => 'B', 'appeal_levels' => ['mathematics' => 'I', 'english' => 'I'],
        ])->assertSessionHasNoErrors();
        $event = CareerEvent::factory()->create(['levels' => ['mathematics' => 'II', 'english' => 'I']]);
        $event->forceFill(['levels' => ['mathematics' => 'I', 'english' => 'I']])->save();

        $decision = PlacementDecision::query()->where('stage', 3)->firstOrFail();
        foreach ([['placement_decisions', $decision->id], ['career_events', $event->id]] as [$type, $id]) {
            $changes = DB::table('data_changes')->where('subject_type', $type)->where('subject_id', $id)->pluck('changes')->implode(' ');
            $this->assertNotSame('', $changes, $type);
            $this->assertStringNotContainsString('mathematics', $changes, $type);
            $this->assertStringNotContainsString('"II"', $changes, $type);
        }
    }

    // ── Schullaufbahn (Auflage 323) ──────────────────────────────────────────────────────────────────────────────

    public function test_uebernahme_schreibt_stufen_ohne_outbox_und_export_mit_stufen(): void
    {
        $this->useLevels();
        $this->round->forceFill(['school_year_start' => 2027, 'status' => 'closed', 'closed_at' => '2027-06-30 12:00:00'])->save();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->agreed($student, 'A', ['mathematics' => 'II', 'english' => 'I']);
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->agreed($other, 'B', null);

        // Datei der Einteilung mit einer Spalte je Niveaufach (#733), aus der massgebenden Zuteilung, ohne deren Quelle
        $round = $this->round->refresh();
        $this->assertSame(['Schulhaus Sek', 'Klasse Sek', 'Niveau Mathematik', 'Niveau Englisch'], array_slice(PlacementExport::columns($round), -4));
        $rows = PlacementExport::rows($round);
        $this->assertCount(2, $rows);
        $this->assertSame(['II', 'I'], array_slice($rows[0]['row'], -2));
        // ohne erfasste Stufe leer
        $this->assertSame(['', ''], array_slice($rows[1]['row'], -2));
        foreach ($rows as $row) {
            $this->assertCount(count(PlacementExport::columns($round)), $row['row']);
        }

        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertSessionHasNoErrors();

        $entry = Learner::query()->where('given_name', 'Zoë')->firstOrFail()->events()->firstOrFail();
        $this->assertSame('A', $entry->division);
        $this->assertSame(['mathematics' => 'II', 'english' => 'I'], $entry->levels);
        $this->assertStringNotContainsString('mathematics', (string) DB::table('career_events')->where('id', $entry->id)->value('levels'));
        $this->assertNull(Learner::query()->where('given_name', 'Léa')->firstOrFail()->events()->firstOrFail()->levels);

        // Outbox nur mit IDs
        $payloads = OutboxEvent::query()->pluck('payload')->implode(' ');
        $this->assertNotSame('', $payloads);
        $this->assertStringNotContainsString('levels', $payloads);
        $this->assertStringNotContainsString('mathematics', $payloads);
    }

    public function test_schullaufbahn_zeigt_stufen_nur_mit_recht_und_protokoll(): void
    {
        $event = CareerEvent::factory()->create(['division' => 'A', 'levels' => ['mathematics' => 'II', 'english' => 'I']]);
        $base = '/verwaltung/schullaufbahn/'.$event->learner_id;

        $this->signIn('reader');
        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('events.0.levels'));
        $this->assertSame(0, DB::table('security_events')->where('action', 'career_events.read')->count());

        $this->signIn('school_head');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->where('events.0.levels', 'Mathematik II, Englisch I'));
        $log = DB::table('security_events')->where('action', 'career_events.read')->get();
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('Mathematik', (string) $log[0]->details);
    }

    public function test_bearbeiten_behaelt_die_stufen(): void
    {
        $event = CareerEvent::factory()->create(['division' => 'A', 'levels' => ['mathematics' => 'II']]);
        $base = '/verwaltung/schullaufbahn/'.$event->learner_id.'/ereignisse/'.$event->id;
        $values = ['event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'secondary', 'grade' => 1, 'division' => 'A'];

        $this->signIn('admin');
        $this->put($base, $values + ['lock_version' => $event->lock_version, 'levels' => ['mathematics' => 'I']])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame('2027-08-17', $event->occurred_on->toDateString());
        $this->assertSame(['mathematics' => 'II'], $event->levels);

        // Stufe ausserhalb der Sekundarstufe mit erfassten Stufen: Fehlermeldung, nichts gelöscht
        $this->put($base, ['school_level' => 'primary', 'grade' => 6, 'division' => '', 'lock_version' => $event->lock_version] + $values)
            ->assertSessionHasErrors('school_level');
        $this->signIn('editor');
        $this->put($base, ['event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'primary', 'grade' => 6, 'lock_version' => $event->lock_version])
            ->assertSessionHasErrors('school_level');
        $this->assertSame(['mathematics' => 'II'], $event->refresh()->levels);
        $this->assertSame('secondary', $event->school_level?->value);
    }

    // ── Statistik (Auflagen 321, 322) ────────────────────────────────────────────────────────────────────────────

    private function statisticsRound(): TransitionRound
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $this->useLevels($round);
        $municipality = SendingMunicipality::factory()->create(['name' => 'Beispielhausen', 'sort_order' => 1]);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
        $students = TransitionStudent::factory()->count(12)
            ->sequence(fn ($sequence) => ['family_name' => 'Stufenkind'.$sequence->index, 'given_name' => 'Testa'])
            ->create(['transition_class_id' => $class->id]);
        // 7 × Mathematik I / Englisch II, 2 × Mathematik II / Englisch II (ZE1), 1 × über den Rekurs, 2 ohne Zuteilung
        foreach ($students->take(9) as $i => $student) {
            $this->agreed($student, 'A', ['mathematics' => $i < 7 ? 'I' : 'II', 'english' => 'II']);
        }
        $appeal = $students[9];
        $this->disagreed($appeal);
        PlacementDecision::factory()->create([
            'transition_student_id' => $appeal->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
            'levels' => ['mathematics' => 'I', 'english' => 'I'],
        ])->forceFill([
            'decided_on' => '2031-05-01', 'appeal_filed_on' => '2031-05-10', 'appeal_decided_on' => '2031-06-01',
            'appeal_outcome' => 'changed', 'appeal_division' => 'B', 'appeal_levels' => ['mathematics' => 'II', 'english' => 'II'],
        ])->save();

        return $round;
    }

    public function test_statistik_stufen_je_fach_aus_massgebender_zuteilung_mit_kleinzahlregel(): void
    {
        $round = $this->statisticsRound();
        $this->signIn('admin');

        $response = $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', true)
            ->has('statistics.tables', 3)
            ->where('statistics.tables.2.key', 'levels')
            ->where('statistics.tables.2.row_header', 'Niveaufach')
            ->where('statistics.tables.2.columns', [
                ['key' => 'I', 'label' => 'Stufe I'], ['key' => 'II', 'label' => 'Stufe II'], ['key' => 'none', 'label' => 'Ohne massgebende Stufe'],
            ])
            // nur Total der Sek: eine Zeile je Fach, keine Gemeinde
            ->has('statistics.tables.2.rows', 2)
            ->where('statistics.tables.2.rows.0.label', 'Mathematik')
            ->where('statistics.tables.2.rows.1.label', 'Englisch')
            // Mathematik: I = 7, II = 3 (2 ZE1 + 1 Rekurs) klein, ohne = 2 klein; zwei unterdrückte Werte bleiben offen
            ->where('statistics.tables.2.rows.0.cells.II', self::SMALL)
            ->where('statistics.tables.2.rows.0.cells.none', self::SMALL)
            ->where('statistics.tables.2.rows.0.cells.I', 7)
            // Englisch: I = 0 (Schulpflege I, aber Rekurs II massgebend), II = 10, ohne = 2 klein → II sekundär
            ->where('statistics.tables.2.rows.1.cells.I', 0)
            ->where('statistics.tables.2.rows.1.cells.II', self::SECONDARY)
            ->where('statistics.tables.2.rows.1.total', 12)
            ->where('statistics.tables.2.totals', null));

        $tables = $response->viewData('page')['props']['statistics']['tables'];
        $levels = $tables[2];
        // keine Kreuzung Abteilung × Stufe, keine Gemeinde
        $this->assertSame(['I', 'II', 'none'], array_column($levels['columns'], 'key'));
        $this->assertStringNotContainsString('Beispielhausen', (string) json_encode($levels));
        // keine Rohwerte unter der Schwelle
        foreach ($tables as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $value) {
                    $this->assertTrue(is_array($value) || $value === 0 || $value >= 5, json_encode($value) ?: '');
                }
            }
        }
        $this->assertStringNotContainsString('Stufenkind', (string) json_encode($response->viewData('page')));
        // kein Export
        $this->get('/verwaltung/statistik.csv')->assertNotFound();
        $this->get('/verwaltung/statistik/export')->assertNotFound();
    }

    public function test_statistik_stufen_nur_mit_read_sensitive_und_nur_mit_niveaus(): void
    {
        $round = $this->statisticsRound();
        $this->signIn('school_head');
        Gate::before(fn (mixed $user, string $ability): ?bool => $ability === 'statistics.read_sensitive' ? false : null);
        $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', false)
            ->has('statistics.tables', 1)
            ->where('statistics.tables.0.key', 'students'));
    }

    public function test_statistik_ohne_niveaus_ohne_stufentabelle(): void
    {
        $round = $this->statisticsRound();
        $round->forceFill(['level_subjects' => ''])->save();
        $this->signIn('admin');
        $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('statistics.tables', 2)
            ->where('statistics.tables.1.key', 'division'));
    }
}
