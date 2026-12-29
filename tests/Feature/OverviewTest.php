<?php

namespace Tests\Feature;

use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Models\MunicipalityDelivery;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Statistics\StatisticsArchive;
use App\Support\SmallCounts;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Process\RoundSchedule;
use App\Transition\ReadLog;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Überblick (#564, Auflagen 1564–1569): Dashboard, Statistik, Ablauf und Terminplan je Gruppe. Nur erfundene Daten.
 */
final class OverviewTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    private const SEK_PAGES = ['/verwaltung/dashboard', '/verwaltung/statistik', '/verwaltung/terminplan'];

    /** Termine, die nur die Verwaltung Sek sieht (ohne Frist ZE2, die die Klassenlehrperson sieht). */
    private const INTERNAL = ['second_talk_report_due_on', 'second_talks_from_on', 'board_meeting_on', 'board_decision_due_on'];

    /** Alle sichtbaren Schlüssel der Primarschulverwaltung («bis» steckt im Zeitraum der Einteilung). */
    private const PUBLIC = [
        'pre_information_on', 'template_sent_on', 'info_event_on', 'data_delivery_due_on', 'links_sent_on', 'preliminary_talk_due_on',
        'assessment_due_on', 'gymnasium_exam_on', 'placement_requests_due_on', 'submission_due_on', 'signatures_due_on',
        'placement_from_on', 'attachments_due_on', 'decision_letters_on', 'links_valid_until_on', 'effective_on',
        'transfer_talks_from_on', 'first_regrading_on',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_rechte_der_verwaltung_sek(): void
    {
        foreach (self::SEK_PAGES as $url) {
            $this->get($url)->assertRedirect('/anmelden');
        }
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/dashboard')->assertForbidden();
            $this->get('/verwaltung/statistik')->assertForbidden();
            $this->get('/verwaltung/terminplan')->assertOk();
        }
        foreach (['admin', 'school_head', 'secretariat'] as $role) {
            $this->signIn($role);
            foreach (self::SEK_PAGES as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_sekretariat_kommt_nicht_in_die_administration(): void
    {
        $user = $this->signIn('secretariat');
        $this->assertTrue(Gate::forUser($user)->allows('transition_statistics.read'));
        foreach (['administration.access', 'statistics.read', 'statistics.read_sensitive', 'placement_decisions.read_sensitive'] as $ability) {
            $this->assertFalse(Gate::forUser($user)->allows($ability), $ability);
        }
        $this->get('/admin')->assertForbidden();
    }

    public function test_alte_adresse_der_statistik_leitet_um(): void
    {
        $this->signIn('school_head');
        $this->get('/admin/statistik')->assertStatus(302)->assertRedirect('/verwaltung/statistik');
        $this->get('/admin/statistik?einschulung=abc')->assertRedirect('/verwaltung/statistik?einschulung=abc');
    }

    public function test_sekretariat_ohne_abteilungen_und_zuteilungsentscheide_auch_im_dashboard(): void
    {
        $this->createClassWithStudents();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'status' => 'submitted', 'division' => 'A']);
        $this->signIn('secretariat');

        foreach (['/verwaltung/statistik' => 'admin/statistik', '/verwaltung/dashboard' => 'ueberblick/dashboard'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component($component)
                ->where('sensitive', false)
                ->has('statistics.tables', 1)
                ->where('statistics.tables.0.key', 'students')
                ->where('statistics.round_totals', fn ($totals): bool => collect($totals)->pluck('key')
                    ->intersect(['decided', 'ze2'])->isEmpty()));
        }
    }

    public function test_terminplan_sek_zeigt_alle_termine_und_link_nur_mit_schreibrecht(): void
    {
        $round = $this->roundWithAllDates();

        $this->signIn('reader');
        $this->get('/verwaltung/terminplan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ueberblick/terminplan')
            ->where('edit_url', null)
            ->where('entries', fn ($entries): bool => collect($entries)->pluck('key')
                ->intersect([...self::INTERNAL, 'second_submission_due_on'])->count() === 5));
        $this->signIn('editor');
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('edit_url', '/verwaltung/einschulungen/'.$round->id));
    }

    public function test_primar_sieht_nur_die_eigene_gemeinde(): void
    {
        $this->createClassWithStudents();
        $office = $this->primaryOffice($this->class->sending_municipality_id);
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'not_entering_at' => now()]);
        $foreign = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 2]);
        $this->actAs($office);

        // gleiche Bezugsmenge wie die Kinderliste: auch «nicht eintretend» zählt, keine Kennzahl zu Formularen
        $expected = TransitionStudent::query()->where('transition_round_id', $this->round->id)
            ->where('sending_municipality_id', $this->class->sending_municipality_id)->count();
        $this->get('/primar/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ueberblick/statistik')
            ->where('area', 'primary')
            ->has('tables', 1)
            ->has('tables.0.rows', 6)
            ->where('tables.0.rows.0.value', 1)
            ->where('tables.0.rows.2.value', $expected)
            // «nicht eintretend» bleibt verborgen (Auflage 1435): kein weiterer Schlüssel
            ->where('summary', fn ($summary) => collect($summary)->keys()->sort()->values()->all()
                === ['bista_incomplete', 'classes', 'classes_with_teacher', 'editable', 'students', 'unassigned', 'urls'])
            ->where('summary.students', $expected)
            ->has('rounds', 1));

        foreach (['statistik', 'ablauf', 'terminplan'] as $part) {
            $this->get('/primar/'.$part.'?einschulung='.$foreign->id)->assertNotFound();
        }
        foreach (self::SEK_PAGES as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_primar_sieht_nur_die_termine_der_positivliste(): void
    {
        $this->createClassWithStudents();
        $this->setAllDates($this->round);
        $this->actAs($this->primaryOffice($this->class->sending_municipality_id));

        $this->get('/primar/terminplan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('edit_url', null)
            ->missing('steps')->missing('checks')->missing('editing')
            ->where('entries', fn ($entries): bool => collect($entries)->pluck('key')
                ->reject(fn (string $key): bool => $key === 'gymnasium_results_on')->sort()->values()->all()
                === collect(self::PUBLIC)->sort()->values()->all()));
        $this->get('/primar/ablauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ueberblick/ablauf')
            ->where('steps', function ($steps): bool {
                $keys = collect($steps)->flatMap(fn (array $s) => collect($s['dates'])->pluck('key'));

                return $keys->intersect([...self::INTERNAL, 'second_submission_due_on'])->isEmpty()
                    && ! str_contains((string) json_encode($steps), '/verwaltung');
            }));
    }

    public function test_primar_ablauf_zeigt_nur_den_eigenen_stand(): void
    {
        $this->createClassWithStudents();
        $this->actAs($this->primaryOffice($this->class->sending_municipality_id));
        $delivery = MunicipalityDelivery::query()->where('transition_round_id', $this->round->id)->where('sending_municipality_id', $this->class->sending_municipality_id);
        $check = fn (array $values, string $tone, ?string $first, ?string $second) => tap($delivery->clone()->update($values), fn () => $this->get('/primar/ablauf')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('steps', 11)
                ->where('summary.tone', $tone)
                ->where('steps', function ($steps) use ($first, $second): bool {
                    $own = collect($steps)->where('own', true)->values();

                    return $own->pluck('key')->all() === ['delivery', 'completion']
                        && ($own[0]['state']['tone'] ?? null) === $first
                        && ($own[1]['state']['tone'] ?? null) === $second
                        // Schritte anderer Stellen nie mit Stand (Auflage 1568)
                        && collect($steps)->where('own', false)->whereNotNull('state')->isEmpty();
                })));

        $open = ['delivered_at' => null, 'completed_at' => null];
        $check($open + ['due_on' => now()->addDays(5)->toDateString()], 'action', 'action', null);
        $check($open + ['due_on' => now()->subDays(5)->toDateString()], 'overdue', 'overdue', null);
        $check(['delivered_at' => now(), 'completed_at' => null], 'action', 'done', 'action');
        $check(['delivered_at' => now(), 'completed_at' => now()], 'done', 'done', 'done');
        // von selbst geschlossen bzw. Frist vorbei: nie als erledigt
        $check(['delivered_at' => now(), 'completed_at' => now(), 'completed_automatically' => true], 'overdue', 'done', 'overdue');
        $check($open + ['completed_automatically' => false, 'due_on' => now()->subDays(60)->toDateString()], 'overdue', 'overdue', 'overdue');
    }

    public function test_klassenlehrperson_nur_summen_der_eigenen_klasse(): void
    {
        $this->createClassWithStudents();
        $this->signInTeacher();

        $response = $this->get('/uebertritt/statistik?klasse='.$this->foreignStudent->transition_class_id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ueberblick/statistik')
            ->where('area', 'teacher')
            ->where('tables.0.rows.0.value', 2)
            ->has('tables', 3)
            ->has('tables.1.rows', 4)
            ->has('tables.2.rows', 3)
            ->where('progress.students', 2)
            ->has('progress.checklist', 4)
            ->where('progress.checklist.0.href', '/uebertritt/uebersicht#filter=gespraech')
            // keine Liste nach Zuteilungsentscheid (Auflagen 601, 1830)
            ->where('progress.steps.1.key', 'allocation')
            ->where('progress.steps.1.href', null));
        $all = $response->viewData('page')['props'];
        $props = (string) json_encode([$all['tables'], $all['progress'], $all['class']]);
        foreach (['Bärtschi', 'Fremdklasse', 'Beilage «Fördermassnahmen»', 'Sonderp', '%'] as $never) {
            $this->assertStringNotContainsString($never, $props);
        }
        foreach ([...self::SEK_PAGES, '/primar/statistik'] as $url) {
            $this->get($url)->assertRedirect('/anmelden');
        }
    }

    public function test_klassenlehrperson_statistik_und_uebersicht_zaehlen_gleich(): void
    {
        $this->createClassWithStudents();
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'not_entering_at' => now()]);
        $this->signInTeacher();

        $overview = $this->get('/uebertritt/uebersicht')->assertOk()->viewData('page')['props'];
        $entering = collect($overview['students'])->whereNotNull('checklist');
        $this->assertSame([2, 1], [$overview['figures']['students'], $overview['figures']['not_entering']]);
        $this->assertCount(2, $entering);

        $progress = $this->get('/uebertritt/statistik')->assertOk()->viewData('page')['props']['progress'];
        $this->assertSame([2, 1, $overview['figures']['queries']], [$progress['students'], $progress['not_entering'], $progress['queries']]);
        foreach ($progress['checklist'] as $item) {
            $this->assertSame($entering->filter(fn (array $s): bool => $s['checklist'][$item['key']])->count(), $item['done'], $item['key']);
            $this->assertSame($item['done'] < $item['total'], ! str_ends_with($item['href'], '#filter=eintretend'), $item['key']);
        }
    }

    public function test_klassenlehrperson_termine_und_frist_zuteilungsentscheid_2(): void
    {
        $this->createClassWithStudents();
        $this->setAllDates($this->round);
        $this->signInTeacher();

        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $page) => $page->missing('steps')->missing('checks')->missing('editing'));
        foreach (['/uebertritt/terminplan', '/uebertritt/ablauf'] as $url) {
            $json = (string) json_encode($this->get($url)->assertOk()->viewData('page')['props']);
            foreach (self::INTERNAL as $key) {
                $this->assertStringNotContainsString($key, $json, $url);
            }
            $this->assertStringContainsString('second_submission_due_on', $json, $url);
        }
        // verlängerte Frist der Klasse: Die Klassenseite zeigt die Frist ZE2 nicht, der Überblick auch nicht
        $extended = $this->round->submission_due_on->copy()->addYear();
        $this->class->forceFill(['deadline_extended_until' => $extended])->save();
        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entries', function ($entries) use ($extended): bool {
                $all = collect($entries);
                $first = $all->firstWhere('key', 'submission_due_on');

                return ! $all->pluck('key')->contains('second_submission_due_on')
                    && $first['date'] === $extended->toDateString() && str_ends_with($first['label'], '(verlängert)')
                    && $all->pluck('date')->all() === $all->pluck('date')->sort()->values()->all();
            }));
        $this->get('/uebertritt/ablauf')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('steps', fn ($steps): bool => collect($steps)->flatMap(fn (array $s) => $s['dates'])
                ->contains(fn (array $d): bool => $d['key'] === 'submission_due_on' && $d['date'] === $extended->toDateString())));
    }

    public function test_ohne_link_kein_ueberblick(): void
    {
        foreach (['statistik', 'ablauf', 'terminplan'] as $part) {
            $this->get('/uebertritt/'.$part)->assertRedirect('/uebertritt');
        }
    }

    public function test_primar_startseite_statistik_und_liste_zaehlen_gleich(): void
    {
        $this->createClassWithStudents();
        $office = $this->primaryOffice($this->class->sending_municipality_id);
        MunicipalityDelivery::query()->where('transition_round_id', $this->round->id)
            ->update(['delivered_at' => now(), 'delivered_by_id' => $office->id]);
        // Lücke beim nicht eintretenden Kind: zählt nirgends als «nachzutragen» (Auflage 1435)
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'not_entering_at' => now(), 'bista_missing_mask' => 1]);
        $this->actAs($office);

        $list = $this->get('/primar/einschulungen/'.$this->round->id.'/kinder')->assertOk()->viewData('page')['props'];
        $children = count($list['students']);
        $gaps = $list['delivery']['bista_incomplete'];
        // zwei eintretende und das nicht eintretende Kind der eigenen Gemeinde
        $this->assertSame(3, $children);
        $this->assertSame(collect($list['students'])->filter(fn (array $s): bool => $s['missing'] !== [])->count(), $gaps);
        $this->get('/primar')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deliveries.0.students', $children)
            ->where('deliveries.0.unassigned', 0)
            ->where('deliveries.0.bista_incomplete', $gaps));
        $this->get('/primar/statistik')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tables.0.rows.2.value', $children)
            ->where('tables.0.rows.3.value', 0)
            ->where('tables.0.rows.4.value', $children - $gaps)
            ->where('tables.0.rows.5.value', $gaps)
            ->where('summary.students', $children)
            ->where('summary.unassigned', 0)
            ->where('summary.bista_incomplete', $gaps));
    }

    public function test_primar_statistik_zaehlt_klassen_mit_lehrperson_und_verlinkt_listen(): void
    {
        $this->createClassWithStudents();
        TransitionClass::factory()->create([
            'transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => 'Ohne LP',
        ]);
        $this->actAs($this->primaryOffice($this->class->sending_municipality_id));

        $base = '/primar/einschulungen/'.$this->round->id;
        $with = TransitionClass::query()->where('transition_round_id', $this->round->id)->whereHas('teachers')->count();
        $this->get('/primar/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.classes', 2)
            ->where('summary.classes_with_teacher', $with)
            ->where('summary.urls.incomplete', $base.'/kinder?angaben=offen')
            ->where('summary.urls.teachers', $base.'/klassen#lehrpersonen'));
        $this->assertLessThan(2, $with);
        $this->get($base.'/kinder?angaben=offen')->assertOk();
    }

    public function test_primar_ohne_zugang_nach_beendeter_freigabe(): void
    {
        $this->createClassWithStudents();
        $this->actAs($this->primaryOffice($this->class->sending_municipality_id));
        $this->get('/primar/statistik?einschulung='.$this->round->id)->assertOk();

        // Abschluss der Einschulung beendet die Freigaben (RoundClosing, UT8)
        MunicipalityDeliveries::endRound($this->round);

        foreach (['statistik' => 'tables', 'ablauf' => 'steps', 'terminplan' => 'entries'] as $part => $prop) {
            $this->get('/primar/'.$part.'?einschulung='.$this->round->id)->assertNotFound();
            $this->get('/primar/'.$part)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('round', null)->has($prop, 0));
        }
    }

    public function test_eltern_sitzung_ohne_ueberblick_der_lehrperson(): void
    {
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->signInParent();

        foreach (['statistik', 'ablauf', 'terminplan'] as $part) {
            $this->get('/uebertritt/'.$part)->assertRedirect('/uebertritt');
        }
    }

    public function test_klassenlehrperson_lesen_der_zuteilungsentscheide_steht_im_protokoll(): void
    {
        $this->createClassWithStudents();
        $this->signInTeacher();
        $reads = fn (): int => DB::table('security_events')->where('action', ReadLog::ACTION)->count();

        foreach (['statistik', 'ablauf'] as $part) {
            $before = $reads();
            $this->get('/uebertritt/'.$part)->assertOk();
            $this->assertSame($before + 1, $reads(), $part);
        }
    }

    public function test_sekretariat_sieht_kleine_zahlen_nur_unterdrueckt(): void
    {
        $this->createClassWithStudents();
        $this->signIn('secretariat');

        foreach (['/verwaltung/statistik', '/verwaltung/dashboard'] as $url) {
            $statistics = $this->get($url)->assertOk()->viewData('page')['props']['statistics'];
            $values = collect($statistics['tables'])->flatMap(fn (array $table): array => [
                ...collect($table['rows'])->flatMap(fn (array $row) => array_values($row['cells']))->all(),
                ...array_values($table['totals'] ?? []),
            ])->concat(collect($statistics['round_totals'])->pluck('value'))->push($statistics['students_total']);
            $this->assertTrue($values->contains(fn (mixed $v): bool => ! is_int($v)), $url);
            $this->assertSame([], $values->filter(fn (mixed $v): bool => is_int($v) && $v > 0 && $v < SmallCounts::threshold())->all(), $url);
        }
    }

    public function test_neues_rollenmodell_gleiche_zugaenge(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.pupils'));
        foreach (self::SEK_PAGES as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin')->assertForbidden();
        $this->get('/verwaltung/statistik')->assertInertia(fn (AssertableInertia $page) => $page->where('sensitive', false));

        $this->login($this->account('pedagogy.principal'));
        foreach ([...self::SEK_PAGES, '/admin'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->login($this->account('administration.clerk'));
        $this->get('/verwaltung/dashboard')->assertForbidden();
        $this->get('/verwaltung/statistik')->assertForbidden();
        $this->get('/verwaltung/terminplan')->assertOk();
    }

    public function test_hinweise_je_termin_speichern_und_pruefen(): void
    {
        $round = $this->roundWithAllDates();
        $this->signIn('editor');
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $data = fn (array $notes): array => [...RoundSchedule::dates($round->refresh()), 'lock_version' => $round->lock_version, 'schedule_notes' => $notes];

        foreach ([
            ['unbekannt' => 'Text'],
            ['info_event_on' => str_repeat('x', RoundSchedule::NOTE_MAX + 1)],
            ['info_event_on' => "Zeile 1\nZeile 2"],
            ['info_event_on' => ['verschachtelt']],
        ] as $invalid) {
            $this->put($url, $data($invalid))->assertSessionHasErrors();
            $this->assertNull($round->refresh()->schedule_notes);
        }

        $long = str_repeat('ü', RoundSchedule::NOTE_MAX);
        $this->put($url, $data(['info_event_on' => 'Raum reservieren.', 'submission_due_on' => $long, 'effective_on' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['info_event_on' => 'Raum reservieren.', 'submission_due_on' => $long], $round->refresh()->schedule_notes);
        $this->assertArrayNotHasKey('schedule_notes', $round->toArray());
        // die Historie hält fest, dass sich etwas geändert hat, nie den Text
        $history = (string) json_encode(DB::table(DataChanges::table())->where('subject_type', 'transition_rounds')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('schedule_notes', $history);
        $this->assertStringNotContainsString('Raum reservieren', $history);

        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entries', fn ($entries): bool => collect($entries)->firstWhere('key', 'info_event_on')['note'] === 'Raum reservieren.'));
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.schedule_notes.info_event_on', 'Raum reservieren.')
            // Druckblatt (#574)
            ->where('print_sheet.school_year', $round->schoolYearLabel('lang'))
            ->where('print_sheet.entries', fn ($entries): bool => collect($entries)->firstWhere('key', 'info_event_on')['note'] === 'Raum reservieren.'));
    }

    /** Hinweise sind intern (#573): in keiner Antwort an Primar, Klassenlehrpersonen oder Eltern. */
    public function test_hinweise_nie_an_primar_lehrpersonen_oder_eltern(): void
    {
        $this->createClassWithStudents();
        $this->setAllDates($this->round);
        $this->createGuardians();
        $this->round->forceFill(['schedule_notes' => array_fill_keys(RoundSchedule::noteKeys(), 'INTERNERHINWEIS')])->save();
        $office = $this->primaryOffice($this->class->sending_municipality_id);
        $check = function (array $urls): void {
            foreach ($urls as $url) {
                $props = $this->get($url)->assertOk()->viewData('page')['props'];
                $json = (string) json_encode($props);
                // Termine und Schritte ohne den Schlüssel «note» (die Statistik hat ein eigenes Feld gleichen Namens)
                $dates = (string) json_encode([$props['entries'] ?? [], $props['steps'] ?? []]);
                $this->assertStringNotContainsString('INTERNERHINWEIS', $json, $url);
                $this->assertStringNotContainsString('"note":', $dates, $url);
                $this->assertStringNotContainsString('schedule_notes', $json, $url);
                if (str_ends_with($url, '/terminplan')) {
                    $this->assertStringContainsString('"school_year":', $json, $url);
                }
            }
        };

        $this->actAs($office);
        $check(['/primar', '/primar/statistik', '/primar/ablauf', '/primar/terminplan',
            '/primar/einschulungen/'.$this->round->id.'/kinder']);
        $this->signInTeacher();
        $check(['/uebertritt/uebersicht', '/uebertritt/statistik', '/uebertritt/ablauf', '/uebertritt/terminplan']);
        $this->signInParent();
        $check(['/eltern/uebersicht', '/eltern/angaben']);
    }

    /** Hinweise nur mit `transition_rounds.write` (#573, Auflage 1572). */
    public function test_hinweise_nicht_an_leserollen(): void
    {
        $round = $this->roundWithNotes();
        foreach (['reader', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->assertNotesHidden($round, $role);
        }
    }

    /** Massgebend ist das Recht, nicht der Schreibschutz der abgeschlossenen Einschulung (Auflage 1572). */
    public function test_hinweise_mit_schreibrecht_auch_bei_abgeschlossener_einschulung(): void
    {
        $round = $this->roundWithNotes();
        $round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        foreach (['editor', 'secretariat', 'admin'] as $role) {
            $this->signIn($role);
            $this->assertNotesShown($round, $role);
        }
        $this->signIn('reader');
        $this->assertNotesHidden($round, 'reader');
    }

    public function test_neues_rollenmodell_hinweise_nur_mit_schreibrecht(): void
    {
        $this->switchOn();
        $round = $this->roundWithNotes();
        foreach (['administration.special_needs', 'pedagogy.principal'] as $function) {
            $this->login($this->account($function));
            $this->assertNotesHidden($round, $function);
        }
        $this->login($this->account('administration.clerk'));
        $this->assertNotesShown($round, 'administration.clerk');
    }

    /** Aufgaben ohne genaue Zahlen und Hinweise: Sie umgingen sonst die Kleinzahlregel (#662, Auflage 1791). */
    public function test_dashboard_aufgaben_nur_mit_erlaubten_feldern(): void
    {
        $this->createClassWithStudents();
        $this->signIn('school_head');
        $props = $this->get('/verwaltung/dashboard')->assertOk()->viewData('page')['props'];

        $this->assertNotEmpty($props['tasks']);
        foreach ($props['tasks'] as $task) {
            $this->assertEqualsCanonicalizing(['number', 'total', 'key', 'label', 'office', 'state', 'state_label', 'overdue', 'due_soon', 'deadline', 'link', 'current'], array_keys($task));
            $this->assertContains($task['state'], ['open', 'running']);
        }
        $this->assertCount(1, array_filter($props['tasks'], fn (array $task): bool => $task['current']));
    }

    public function test_dashboard_ohne_aufgaben_nach_abschluss_und_mit_festgehaltenen_zahlen(): void
    {
        $this->createClassWithStudents();
        $this->signIn('school_head');
        $this->assertTrue(StatisticsArchive::freeze($this->round));
        // nach der Löschung rechnete der Ablauf nur noch mit zurückgestellten Kindern
        $this->get('/verwaltung/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tasks', null)->where('progress', []));
        // Ablauf (#669) und Zuteilung: Hinweis statt Zahlen aus dem Restbestand
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('archived', true)->where('steps', [])->where('offices', []));
        $this->get('/verwaltung/zuteilung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round', null)->where('archived', $this->round->id)->where('tasks', [])->where('signatures', null)->where('planned_talks', null));
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('next_step', null)->where('round.schedule_steps', [])->where('round.open_students_count', null));
        $this->get('/verwaltung/terminplan?einschulung='.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('steps', []));
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('rounds.0.students_count', null));

        $closed = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 3]);
        $closed->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->get('/verwaltung/dashboard?einschulung='.$closed->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tasks', null)->where('closed', true));
    }

    /** Frist zu ZE2 nur mit `placement_decisions.read_sensitive` (Auflage 242), auch «nähert sich» und «überfällig». */
    public function test_frist_ze2_nur_mit_recht_in_dashboard_und_ablauf(): void
    {
        $this->createClassWithStudents();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/ablauf';
        foreach ([3 => 'due_soon', -3 => 'overdue'] as $days => $flag) {
            $this->round->forceFill(['second_talks_from_on' => null, 'submission_due_on' => now()->addDays($days)->toDateString(), 'second_submission_due_on' => now()->addDays($days)->toDateString()])->save();
            foreach (['secretariat' => false, 'school_head' => true] as $role => $shown) {
                $this->signIn($role);
                foreach (['/verwaltung/dashboard' => 'tasks', $url => 'steps'] as $path => $prop) {
                    $step = collect($this->get($path)->assertOk()->viewData('page')['props'][$prop])->firstWhere('key', 'plan_second_decision');
                    $this->assertSame('open', $step['state'], "{$role} {$path}");
                    $this->assertSame($shown, $step['deadline'] !== null, "{$role} {$path}");
                    $this->assertSame($shown && $flag === 'due_soon', $step['due_soon'], "{$role} {$path}");
                    $this->assertSame($shown && $flag === 'overdue', $step['overdue'], "{$role} {$path}");
                }
            }
        }
    }

    /** Fortschritt aus der Ausgabe der Statistik; der Rest ist nie rückrechenbar (Auflagen 1569, 1790). */
    public function test_fortschritt_ohne_rueckrechenbaren_rest(): void
    {
        $this->createClassWithStudents();
        TransitionStudent::factory()->count(22)->create(['transition_class_id' => $this->class->id]);
        // auch die zweite Gemeinde über der Schwelle, sonst ist schon das Total verborgen
        TransitionStudent::factory()->count(5)->create(['transition_class_id' => $this->foreignStudent->transition_class_id]);
        $students = TransitionStudent::query()->where('transition_round_id', $this->round->id)->get();
        $total = $students->count();
        $complete = fn (int $count) => $students->take($count)->each(fn (TransitionStudent $s) => TransitionForm::query()->where('transition_student_id', $s->id)->exists()
            ? null : TransitionForm::factory()->create(['transition_student_id' => $s->id])->forceFill(['submitted_at' => now()])->save());
        $this->signIn('secretariat');
        $progress = fn (): array => $this->get('/verwaltung/dashboard')->assertOk()->viewData('page')['props']['progress'];

        $complete(10);
        $this->assertSame(['completed'], array_column($progress(), 'key'), 'ohne Zuteilungsentscheide');
        $statistics = $this->get('/verwaltung/statistik')->viewData('page')['props']['statistics'];
        $this->assertStringNotContainsString('rest', (string) json_encode($statistics));
        $this->assertSame($total, $statistics['students_total']);
        $this->assertSame([10, intdiv(1000, $total)], [$progress()[0]['value'], $progress()[0]['percent']]);

        $complete($total - 2);
        $this->assertSame(['suppressed' => 'secondary'], $progress()[0]['value'], 'zwei fehlende Kinder bleiben verborgen');
        $this->assertNull($progress()[0]['percent']);
    }

    /** Mit verborgenem Total grenzte ein Wert über der Summe der sichtbaren Gemeinden die kleine Gemeinde ein (Auflage 1790). */
    public function test_fortschritt_grenzt_kleine_gemeinde_nicht_ein(): void
    {
        $this->createClassWithStudents();
        TransitionStudent::factory()->count(22)->create(['transition_class_id' => $this->class->id]);
        $students = TransitionStudent::query()->where('transition_round_id', $this->round->id)->get()
            ->sortBy(fn (TransitionStudent $s): int => $s->sending_municipality_id === $this->class->sending_municipality_id ? 0 : 1)->values();
        $visible = $students->where('sending_municipality_id', $this->class->sending_municipality_id)->count();
        $this->assertGreaterThan($visible, $students->count());
        $complete = fn (int $count) => $students->take($count)->each(fn (TransitionStudent $s) => TransitionForm::query()->where('transition_student_id', $s->id)->exists()
            ? null : TransitionForm::factory()->create(['transition_student_id' => $s->id])->forceFill(['submitted_at' => now()])->save());
        $this->signIn('secretariat');
        $completed = fn (): array => $this->get('/verwaltung/dashboard')->assertOk()->viewData('page')['props']['progress'][0];

        $complete(10);
        $this->assertSame(['suppressed' => 'secondary'], $completed()['total']);
        $this->assertSame(10, $completed()['value']);
        $complete($visible + 1);
        $this->assertSame(['suppressed' => 'secondary'], $completed()['value']);
    }

    public function test_dashboard_aufgaben_nur_mit_recht_auf_einschulungen(): void
    {
        $this->createClassWithStudents();
        config()->set('access.today.roles.secretariat', ['transition_statistics.read', 'administration.access']);
        RoleModel::apply();
        $this->signIn('secretariat');
        $this->get('/verwaltung/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('statistics.tables')->where('tasks', null));
    }

    public function test_archivierte_schulgemeinde_nur_mit_kindern_in_der_statistik(): void
    {
        $this->createClassWithStudents();
        SendingMunicipality::query()->update(['archived_at' => now()]);
        $empty = SendingMunicipality::factory()->create(['name' => 'Leerhausen']);
        $this->signIn('secretariat');
        $rows = fn (): array => array_column($this->get('/verwaltung/statistik')->assertOk()->viewData('page')['props']['statistics']['tables'][0]['rows'], 'label');

        $with = $rows();
        $this->assertContains('Leerhausen', $with);
        $this->assertGreaterThan(1, count($with), 'archiviert, aber mit Kindern');
        $empty->forceFill(['archived_at' => now()])->save();
        $this->assertNotContains('Leerhausen', $rows());
    }

    public function test_ablauf_mahnt_nach_dem_abschluss_nicht_mehr(): void
    {
        $this->createClassWithStudents();
        $this->round->forceFill(['submission_due_on' => now()->subDays(3)->toDateString()])->save();
        $this->signIn('school_head');
        $overdue = fn (): int => collect($this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()->viewData('page')['props']['steps'])->where('overdue', true)->count();

        $this->assertGreaterThan(0, $overdue());
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->assertSame(0, $overdue());
    }

    private function roundWithNotes(): TransitionRound
    {
        $round = $this->roundWithAllDates();
        $round->forceFill(['schedule_notes' => ['info_event_on' => 'INTERNERHINWEIS']])->save();

        return $round;
    }

    private function assertNotesHidden(TransitionRound $round, string $who): void
    {
        foreach (['/verwaltung/terminplan', '/verwaltung/einschulungen/'.$round->id] as $url) {
            $props = $this->get($url)->assertOk()->viewData('page')['props'];
            $json = (string) json_encode($props);
            $this->assertStringNotContainsString('INTERNERHINWEIS', $json, "{$who} {$url}");
            $this->assertStringNotContainsString('schedule_notes', $json, "{$who} {$url}");
            $this->assertStringNotContainsString('default_notes', $json, "{$who} {$url}");
            $this->assertStringNotContainsString(RoundSchedule::DEFAULT_NOTES['info_event_on'], $json, "{$who} {$url}");
            $dates = (string) json_encode([$props['entries'] ?? [], $props['print_sheet'] ?? [], $props['round']['schedule_checks'] ?? []]);
            $this->assertStringNotContainsString('"note":', $dates, "{$who} {$url}");
        }
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $page) => $page->where('notes', false));
    }

    private function assertNotesShown(TransitionRound $round, string $who): void
    {
        $this->get('/verwaltung/terminplan?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notes', true)
            ->where('entries', fn ($entries): bool => collect($entries)->firstWhere('key', 'info_event_on')['note'] === 'INTERNERHINWEIS'));
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.schedule_notes.info_event_on', 'INTERNERHINWEIS')
            ->has('default_notes')
            ->where('print_sheet.entries', fn ($entries): bool => collect($entries)->firstWhere('key', 'info_event_on')['note'] === 'INTERNERHINWEIS'));
    }

    private function roundWithAllDates(): TransitionRound
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 1]);
        $this->setAllDates($round);

        return $round;
    }

    private function setAllDates(TransitionRound $round): void
    {
        $day = now()->addMonth()->startOfDay();
        foreach (array_keys([...RoundSchedule::FIELDS, ...RoundSchedule::DEADLINES]) as $index => $field) {
            $round->setAttribute($field, $day->copy()->addDays($index)->toDateString());
        }
        $round->save();
    }

    private function primaryOffice(string $municipalityId): User
    {
        $user = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $municipalityId, 'last_login_on' => today()])->save();
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipalityId]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $user->id])->save();

        return $user;
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }
}
