<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Auth\TwoFactor;
use App\Models\BoardHearing;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardCases;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\NotEnteringService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Schulpflege und Rekurse als Verfahrensverlauf (#706, U92, Datenschutz-Auflagen 1930–1933): Rechte, Leseprotokoll, Schritte,
 * durchgeführte Anhörung nur mit Datum, Anzahl im Menü. Nur erfundene Daten.
 */
final class BoardCaseTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        SendingMunicipality::query()->update(['domain' => 'primar.example']);
    }

    /** @param  array<string, mixed>|null  $board  Stufe 3, null = noch nicht überwiesen */
    private function disagreed(TransitionStudent $student, ?array $board = []): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => ParentConsent::Disagreed->value,
            ]);
        }
        if ($board !== null) {
            PlacementDecision::factory()->create($board + [
                'transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted', 'division' => null, 'decided_on' => null,
                'referred_on' => $this->day(-10),
            ]);
        }
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    private function board(): PlacementDecision
    {
        return PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->firstOrFail();
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/schulpflege';
    }

    private function heldUrl(): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/anhoerung/durchgefuehrt';
    }

    /** @return array<string, string> Schritt → Stand */
    private static function states(?PlacementDecision $board, ?BoardHearing $hearing = null): array
    {
        return array_column(BoardCases::steps($board, true, $hearing), 'state', 'key');
    }

    public function test_seite_nur_mit_zuteilung_lesen_und_mit_leseprotokoll(): void
    {
        $this->disagreed($this->student);
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertForbidden();
        }
        $before = DB::table('security_events')->where('action', 'placement_decisions.read')->count();
        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/schulpflege')
            ->has('cases', 1)
            ->where('cases.0.id', $this->student->id)
            ->where('cases.0.current_step', 'hearing')
            ->where('cases.0.placement', null)
            ->where('cases.0.mail_child', 'Zoë B.')
            ->where('can_write', true));
        $this->assertSame($before + 1, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
    }

    public function test_ohne_recht_fuer_die_schulpflege_nichts_zur_anhoerung(): void
    {
        $this->disagreed($this->student, ['hearing_held_on' => $this->day(-3)]);
        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, ['placement_decisions.board_write']))]);
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_write', false)->where('places', [])->missing('cases.0.board.lock_version')
            ->missing('cases.0.hearing')->missing('cases.0.hearing_held_on')->missing('cases.0.hearing_absence')->missing('cases.0.hearing_defaults')
            ->where('cases.0.steps', fn ($steps): bool => ! collect($steps)->contains('key', 'hearing')));
        $this->put($this->heldUrl(), ['lock_version' => $this->board()->lock_version, 'held_on' => $this->day(-1)])->assertForbidden();
    }

    public function test_schritte_folgen_dem_verfahren(): void
    {
        $this->assertSame(['referral' => 'current', 'hearing' => 'upcoming', 'decision' => 'upcoming', 'notice' => 'upcoming', 'appeal' => 'upcoming', 'appeal_decision' => 'upcoming'], self::states(null));

        $board = new PlacementDecision;
        $board->forceFill(['stage' => 3, 'referred_on' => '2027-04-26']);
        $this->assertSame('current', self::states($board)['hearing']);
        $this->assertSame('current', self::states($board, new BoardHearing)['hearing']);

        // entschieden ohne festgehaltene Anhörung: übersprungen, die Eröffnung ist an der Reihe
        $board->forceFill(['decided_on' => '2027-05-20']);
        $this->assertSame(['done', 'skipped', 'done', 'current', 'upcoming', 'upcoming'], array_values(self::states($board)));

        $board->forceFill(['hearing_held_on' => '2027-05-05', 'notified_on' => '2027-05-22']);
        $this->assertSame(['done', 'done', 'done', 'done', 'upcoming', 'upcoming'], array_values(self::states($board)));

        $board->forceFill(['appeal_filed_on' => '2027-06-01']);
        $this->assertSame('current', self::states($board)['appeal_decision']);
        $board->forceFill(['appeal_decided_on' => '2027-07-01']);
        $this->assertNotContains('current', self::states($board));

        // Rekurs vor erfasster Eröffnung: nur der Rekursentscheid ist an der Reihe
        $board->forceFill(['notified_on' => null, 'appeal_decided_on' => null]);
        $this->assertSame(['appeal_decision'], array_keys(self::states($board), 'current', true));
    }

    public function test_anhoerung_festhalten_nur_mit_datum(): void
    {
        $this->disagreed($this->student);
        $this->signIn('school_head');
        $put = fn (?string $date, ?int $version = null) => $this->put($this->heldUrl(), ['lock_version' => $version ?? $this->board()->lock_version, 'held_on' => $date]);

        $put($this->day(1))->assertSessionHasErrors('held_on');
        $put($this->day(-11))->assertSessionHasErrors('held_on');
        $put($this->day(-2), 99)->assertSessionHasErrors('lock_version');
        $put($this->day(-2))->assertSessionHasNoErrors();
        $this->assertSame($this->day(-2), $this->board()->hearing_held_on?->toDateString());
        $event = DB::table('security_events')->where('action', 'placement.hearing_recorded')->sole();
        $this->assertStringContainsString($this->student->id, (string) $event->details);
        $this->assertStringNotContainsString($this->day(-2), (string) $event->details);
        $history = DB::table('data_changes')->where('subject_type', 'placement_decisions')->pluck('changes')->implode("\n");
        $this->assertStringContainsString('hearing_held_on', $history);
        $this->assertStringNotContainsString($this->day(-2), $history);

        // danach kein Termin mehr, auch nicht an der Oberfläche vorbei
        $this->put('/verwaltung/kinder/'.$this->student->id.'/anhoerung', [
            'lock_version' => 0, 'date' => $this->day(5), 'time' => '16:00', 'place' => null,
            'school_head_name' => 'Erfundene Schulleitung', 'school_head_email' => 'schulleitung.beispiel@primar.example',
        ])->assertSessionHasErrors(['hearing' => BoardHearings::NOT_ELIGIBLE]);

        // Überweisung und Entscheid passen zur Anhörung
        $board = fn (array $data) => $this->put('/verwaltung/kinder/'.$this->student->id.'/schulpflege', $data + ['lock_version' => $this->board()->lock_version, 'referred_on' => $this->day(-10)]);
        $board(['referred_on' => $this->day(-1)])->assertSessionHasErrors('referred_on');
        $board(['decided_on' => $this->day(-3), 'division' => 'A'])->assertSessionHasErrors('decided_on');
        $board(['decided_on' => $this->day(-1), 'division' => 'A'])->assertSessionHasNoErrors();
        $this->assertSame($this->day(-2), $this->board()->hearing_held_on?->toDateString());

        // nach dem Entscheid korrigieren, höchstens bis zum Entscheid; leer nimmt zurück
        $put($this->day(0))->assertSessionHasErrors('held_on');
        $put($this->day(-1))->assertSessionHasNoErrors();
        $put(null)->assertSessionHasErrors(['hearing_absence' => BoardDecisionService::ABSENCE_REQUIRED]);
        $this->put($this->heldUrl(), ['lock_version' => $this->board()->lock_version, 'held_on' => null, 'hearing_absence' => 'waived'])->assertSessionHasNoErrors();
        $this->assertSame([null, 'waived'], [$this->board()->hearing_held_on, $this->board()->hearing_absence]);
        // ein Datum hebt den Grund auf
        $put($this->day(-1))->assertSessionHasNoErrors();
        $this->assertNull($this->board()->hearing_absence);
    }

    /** #830: ohne festgehaltene Anhörung nur mit Grund aus der festen Auswahl. */
    public function test_entscheid_ohne_anhoerung_verlangt_einen_grund(): void
    {
        $this->disagreed($this->student);
        $this->signIn('school_head');
        // Ein geplanter Termin gilt nicht als Anhörung
        $this->put('/verwaltung/kinder/'.$this->student->id.'/anhoerung', [
            'lock_version' => 0, 'date' => $this->day(5), 'time' => '16:00', 'place' => null,
            'school_head_name' => 'Erfundene Schulleitung', 'school_head_email' => 'schulleitung.beispiel@primar.example',
        ])->assertSessionHasNoErrors();
        $board = fn (array $data) => $this->put('/verwaltung/kinder/'.$this->student->id.'/schulpflege', $data + ['lock_version' => $this->board()->lock_version, 'referred_on' => $this->day(-10)]);
        $decision = ['decided_on' => $this->day(-1), 'division' => 'A'];

        $board($decision)->assertSessionHasErrors(['hearing_absence' => BoardDecisionService::ABSENCE_REQUIRED]);
        $board($decision + ['hearing_absence' => 'Kind war krank'])->assertSessionHasErrors('hearing_absence');
        $this->assertNull($this->board()->decided_on);
        // Grund ohne Entscheid geht nicht still verloren
        $board(['hearing_absence' => 'waived'])->assertSessionHasErrors('decided_on');
        $board($decision + ['hearing_absence' => 'not_attended'])->assertSessionHasNoErrors();
        $this->assertSame('not_attended', $this->board()->hearing_absence);
        $steps = array_column(BoardCases::steps($this->board(), true), 'label', 'key');
        $this->assertSame('Keine Anhörung: nicht erschienen', $steps['hearing']);
        $this->assertArrayNotHasKey('hearing', array_column(BoardCases::steps($this->board(), false), 'label', 'key'));

        // Historie nennt das Feld, nicht den Grund
        $history = DB::table('data_changes')->where('subject_type', 'placement_decisions')->pluck('changes')->implode("\n");
        $this->assertStringContainsString('hearing_absence', $history);
        $this->assertStringNotContainsString('not_attended', $history);

        // Andere Schritte senden den Grund nicht mit: er bleibt; ohne Entscheid fällt er weg
        $board($decision + ['notified_on' => $this->day(0)])->assertSessionHasNoErrors();
        $this->assertSame('not_attended', $this->board()->hearing_absence);
        $board([])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$this->board()->decided_on, $this->board()->hearing_absence]);
    }

    public function test_frueher_erfasster_entscheid_ohne_grund_bleibt_bearbeitbar(): void
    {
        $this->disagreed($this->student, ['decided_on' => $this->day(-3), 'division' => 'A']);
        $this->signIn('school_head');
        $board = fn (string $decided) => $this->put('/verwaltung/kinder/'.$this->student->id.'/schulpflege', [
            'lock_version' => $this->board()->lock_version, 'referred_on' => $this->day(-10), 'decided_on' => $decided, 'division' => 'A', 'notified_on' => $this->day(-1),
        ]);
        $board($this->day(-3))->assertSessionHasNoErrors();
        $board($this->day(-2))->assertSessionHasErrors('hearing_absence');
    }

    public function test_datenbank_erlaubt_den_grund_nicht_neben_einem_datum(): void
    {
        $this->disagreed($this->student, ['hearing_held_on' => $this->day(-3)]);
        $this->expectException(QueryException::class);
        DB::table('placement_decisions')->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['hearing_absence' => 'waived']);
    }

    public function test_rekurs_liegt_nach_dem_entscheid_und_andere_schritte_bleiben_erhalten(): void
    {
        $this->disagreed($this->student, ['hearing_held_on' => $this->day(-8)]);
        $this->signIn('school_head');
        $base = '/verwaltung/kinder/'.$this->student->id;
        $decision = ['referred_on' => $this->day(-10), 'decided_on' => $this->day(-5), 'division' => 'A', 'decision_reference' => 'SP-2027-001', 'notified_on' => $this->day(-4)];
        $board = fn (array $data) => $this->put($base.'/schulpflege', $data + $decision + ['lock_version' => $this->board()->lock_version]);
        $appeal = fn (array $data) => $this->put($base.'/rekurs', $data + ['lock_version' => $this->board()->lock_version]);

        $board([])->assertSessionHasNoErrors();
        $appeal(['appeal_filed_on' => $this->day(-7)])->assertSessionHasErrors('appeal_filed_on');
        $appeal(['appeal_filed_on' => $this->day(-3), 'appeal_reference' => 'R-7'])->assertSessionHasNoErrors();
        $board(['decided_on' => $this->day(-2), 'notified_on' => $this->day(-1)])->assertSessionHasErrors('decided_on');
        $this->put($this->heldUrl(), ['lock_version' => $this->board()->lock_version, 'held_on' => $this->day(-6)])->assertSessionHasNoErrors();

        $row = $this->board();
        $this->assertSame([$this->day(-10), $this->day(-6), $this->day(-5), $this->day(-4), $this->day(-3)], array_map(
            fn (string $column): ?string => $row->getAttribute($column)?->toDateString(),
            ['referred_on', 'hearing_held_on', 'decided_on', 'notified_on', 'appeal_filed_on'],
        ));
        $this->assertSame(['A', 'SP-2027-001', 'R-7'], [$row->division, $row->decision_reference, $row->appeal_reference]);
    }

    public function test_nicht_eintretend_loescht_das_datum_der_anhoerung(): void
    {
        $this->disagreed($this->student, ['hearing_held_on' => $this->day(-3)]);
        app(NotEnteringService::class)->mark($this->student);
        $this->assertNull($this->board()->hearing_held_on);
    }

    public function test_anhoerung_verlangt_ueberweisung_und_frischen_zweiten_faktor(): void
    {
        $this->disagreed($this->student, null);
        $this->signIn('school_head');
        $this->put($this->heldUrl(), ['lock_version' => 0, 'held_on' => $this->day(-1)])->assertSessionHasErrors('held_on');
        $this->assertSame(0, PlacementDecision::query()->where('stage', 3)->count());

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        $this->put($this->heldUrl(), ['lock_version' => 0, 'held_on' => $this->day(-1)])->assertRedirect('/admin/bestaetigen');
    }

    public function test_datenbank_erlaubt_das_datum_nur_bei_stufe_3(): void
    {
        $this->disagreed($this->student);
        $this->expectException(QueryException::class);
        DB::table('placement_decisions')->where('transition_student_id', $this->student->id)->where('stage', 2)->update(['hearing_held_on' => $this->day(-1)]);
    }

    public function test_anzahl_offener_faelle_im_menue_nur_mit_recht(): void
    {
        $this->disagreed($this->student, null);
        $this->assertSame(1, BoardCases::openCount($this->round, HouseSight::everyone()));
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $p) => $p->where('navCounts.zuteilung-schulpflege', 1));
        }
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            Inertia::flushShared();   // gemeinsame Angaben der vorigen Anfrage bleiben im Test sonst stehen
            $this->signIn($role);
            $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $p) => $p->missing('navCounts.zuteilung-schulpflege'));
        }

        // eröffnet und ohne Rekurs: nichts mehr offen
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'A',
            'referred_on' => $this->day(-10), 'decided_on' => $this->day(-5), 'notified_on' => $this->day(-4)]);
        $this->assertSame(0, BoardCases::openCount($this->round, HouseSight::everyone()));
        $this->board()->forceFill(['appeal_filed_on' => $this->day(-1)])->save();
        $this->assertSame(1, BoardCases::openCount($this->round, HouseSight::everyone()));
    }
}
