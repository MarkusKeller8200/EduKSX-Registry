<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Process\NotEnteringService;
use App\Transition\ReadLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Lernende einteilen, Wünsche sehen, Übersicht, Klassenliste und Abschluss (#31, K2–K4, K7; Auflagen 521–530, 532, 535).
 * Nur erfundene Daten.
 */
final class ClassAssignmentTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    /** @param  list<TransitionStudent>  $students */
    private function assign(array $students, string $houseId, ?string $classId): TestResponse
    {
        return $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf($students), 'house_id' => $houseId, 'class_id' => $classId]);
    }

    public function test_einteilungsseite_nur_mit_beiden_rechten(): void
    {
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->assignmentUrl())->assertForbidden();
            $this->assign([$this->kids['Anna']], $this->houseA->id, null)->assertForbidden();
            $this->post($this->assignmentUrl('/entfernen'), ['versions' => [$this->kids['Anna']->id => null]])->assertForbidden();
            $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => 0])->assertForbidden();
            $this->get('/verwaltung/sek-klassen/'.$this->class1a->id.'/liste')->assertForbidden();
        }
        $roles = (array) config('eduksx.access.roles.school_head');
        config(['eduksx.access.roles.school_head' => array_values(array_diff($roles, ['placement_decisions.read_sensitive']))]);
        $this->signIn('school_head');
        $this->get($this->assignmentUrl())->assertForbidden();
        $this->assign([$this->kids['Anna']], $this->houseA->id, null)->assertForbidden();
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
    }

    public function test_liste_nur_einteilbare_kinder_mit_zahl_zuteilung_offen_und_leseprotokoll(): void
    {
        $gone = $this->placedStudent('Weggezogen', 'Wim', 'A');
        $gone->forceFill(['not_entering_at' => now()])->save();
        $this->signIn('admin');
        $this->get($this->assignmentUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/klasseneinteilung')
            ->has('students', 6)
            ->where('students.0.family_name', 'Erfundenkind')
            ->where('students.0.given_name', 'Anna')
            ->where('students.0.division', 'A')
            ->where('students.0.primary_class', '6c')
            ->where('counts', ['entering' => 7, 'eligible' => 6, 'with_class' => 0, 'with_class_total' => 0, 'house_only' => 0, 'unassigned' => 6, 'placement_open' => 1])
            ->has('houses', 2)
            ->where('houses.0.classes.1.division', 'A')
            ->where('round.completed_at', null));

        $events = DB::table('security_events')->whereIn('action', [ReadLog::ACTION, ReadLog::ACTION_CLASS_ASSIGNMENTS])->get();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertStringContainsString('"count":6', (string) $event->details);
            $this->assertStringNotContainsString('Erfundenkind', (string) $event->details);
        }
    }

    public function test_einzeln_mehrfach_nur_schulhaus_und_entfernen(): void
    {
        $this->signIn('admin');
        // einzeln in eine Klasse: Schulhaus folgt aus der Klasse
        $this->assign([$this->kids['Anna']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors()->assertSessionHas('status', '1 Lernende:r eingeteilt.');
        $anna = SecondaryClassAssignment::query()->where('transition_student_id', $this->kids['Anna']->id)->firstOrFail();
        $this->assertSame([$this->houseA->id, $this->class1a->id, 'A'], [$anna->secondary_school_house_id, $anna->secondary_class_id, $anna->division_at_assignment]);
        $this->assertNotSame('A', DB::table('secondary_class_assignments')->where('id', $anna->id)->value('division_at_assignment'), 'Abteilung verschlüsselt');

        // fünf Kinder per Mehrfachauswahl (inkl. Umteilung von Anna)
        $five = [$this->kids['Anna'], $this->kids['Ben'], $this->kids['Cleo'], $this->kids['Dario'], $this->kids['Elin']];
        $this->assign($five, $this->houseB->id, $this->class2a->id)->assertSessionHasNoErrors()->assertSessionHas('status', '5 Lernende eingeteilt.');
        $this->assertSame(5, SecondaryClassAssignment::query()->where('secondary_class_id', $this->class2a->id)->count());

        // nur Schulhaus, Klasse offen (F5)
        $this->assign([$this->kids['Fynn']], $this->houseA->id, null)->assertSessionHasNoErrors();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.with_class', 5)->where('counts.house_only', 1)->where('counts.unassigned', 0)
            ->where('students.5.given_name', 'Fynn')->where('students.5.class_id', null)->where('students.5.house_id', $this->houseA->id));

        // entfernen
        $this->post($this->assignmentUrl('/entfernen'), ['versions' => $this->versionsOf([$this->kids['Fynn'], $this->kids['Ben']])])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Einteilung von 2 Lernenden entfernt.');
        $this->assertSame(4, SecondaryClassAssignment::query()->count());

        // Sicherheitsprotokoll nur IDs und Anzahl (Auflage 532)
        $event = DB::table('security_events')->where('action', 'class_assignment.assigned')->orderByDesc('occurred_at')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Erfundenkind', (string) $event->details);
        $this->assertStringNotContainsString('Ahorn', (string) $event->details);
    }

    public function test_klasse_muss_zum_schulhaus_und_zur_einschulung_passen(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Anna']], $this->houseB->id, $this->class1a->id)->assertSessionHasErrors('class_id');
        // Kind ohne massgebende Zuteilung (F4) bzw. aus einer anderen Einschulung: ganzer Auftrag abgelehnt
        $this->assign([$this->kids['Anna'], $this->openPlacement], $this->houseA->id, null)->assertSessionHasErrors('student_ids');
        // andere Einschulung mit festem Jahr (die Fabrik könnte sonst 2027 wählen, UNIQUE je Organisation und Jahr)
        $otherRound = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $other = TransitionStudent::factory()->create([
            'transition_class_id' => TransitionClass::factory()->create(['transition_round_id' => $otherRound->id])->id,
            'family_name' => 'Fremd', 'given_name' => 'Runde',
        ]);
        $this->assign([$this->kids['Anna'], $other], $this->houseA->id, null)->assertSessionHasErrors('student_ids');
        $this->post($this->assignmentUrl(), ['versions' => ['kein-uuid' => null], 'house_id' => $this->houseA->id])->assertSessionHasErrors('versions');
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
    }

    public function test_veralteter_stand_lehnt_den_ganzen_sammelauftrag_ab(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Anna']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        // Ansicht von vorher: Anna noch ohne Einteilung
        $this->post($this->assignmentUrl(), [
            'versions' => [$this->kids['Anna']->id => null, $this->kids['Ben']->id => null],
            'house_id' => $this->houseB->id, 'class_id' => $this->class2a->id,
        ])->assertSessionHasErrors(['versions' => 'Die Einteilung wurde inzwischen geändert. Bitte die Seite neu laden und erneut zuteilen.']);
        $this->assertSame(1, SecondaryClassAssignment::query()->count());
        $this->assertSame($this->class1a->id, SecondaryClassAssignment::query()->value('secondary_class_id'));
        // falscher Stand beim Entfernen
        $this->post($this->assignmentUrl('/entfernen'), ['versions' => [$this->kids['Anna']->id => 99]])->assertSessionHasErrors('versions');
    }

    public function test_warnung_bei_abweichender_abteilung_und_hinweis_abteilung_geaendert(): void
    {
        $this->signIn('admin');
        // Klasse 1b ist eine A-Klasse; Ben hat B (F6: speichern und warnen)
        $this->assign([$this->kids['Ben'], $this->kids['Anna']], $this->houseA->id, $this->class1b->id)->assertSessionHasNoErrors()
            ->assertSessionHas('status', '2 Lernende eingeteilt. Achtung: Bei 1 Lernenden passt die Abteilung nicht zur Abteilung der Klasse (gespeichert).');

        // Entscheid der Schulpflege ändert Annas Abteilung nach der Einteilung (K2.9)
        PlacementDecision::factory()->create(['transition_student_id' => $this->kids['Anna']->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B'])
            ->forceFill(['decided_on' => '2027-05-01'])->save();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.given_name', 'Anna')->where('students.0.division', 'B')
            ->where('students.0.division_changed', true)->where('students.0.division_mismatch', true)
            ->where('students.1.given_name', 'Ben')->where('students.1.division_changed', false)->where('students.1.division_mismatch', true));
    }

    public function test_nicht_eintretend_loescht_die_einteilung(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Cleo']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $result = app(NotEnteringService::class)->mark($this->kids['Cleo']);
        $this->assertSame(1, $result['class_assignments']);
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('students', 5)->where('counts.entering', 6));
    }

    public function test_wunsch_hinweis_mit_auswahl_ohne_freitext(): void
    {
        // bisheriger Freitext: nur Art und Ergebnis (Auflage 523)
        $legacy = PlacementWish::factory()->create(['transition_student_id' => $this->kids['Dario']->id, 'kind' => 'school_house', 'content' => 'ERFUNDENER-WUNSCHTEXT']);
        // Auswahl (#204): Schulhaus und Kind als Hinweis
        $wish = new PlacementWish;
        $wish->forceFill(['transition_student_id' => $this->kids['Anna']->id, 'kind' => 'school_house', 'secondary_school_house_id' => $this->houseB->id])->save();
        $negative = new PlacementWish;
        $negative->forceFill(['transition_student_id' => $this->kids['Anna']->id, 'kind' => 'not_with_student', 'target_student_id' => $this->kids['Ben']->id])->save();
        $this->signIn('admin');
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('show_wishes', true)
            ->where('students.3.given_name', 'Dario')
            ->where('students.3.wishes', [['id' => $legacy->id, 'kind' => 'school_house', 'kind_label' => 'Schulhaus', 'detail' => null, 'secondary_school_house_id' => null,
                'target_student_id' => null, 'teacher_classes' => [], 'relations' => [], 'outcome' => 'open', 'outcome_label' => 'Offen']])
            ->where('students.0.given_name', 'Anna')
            ->where('students.0.wishes.0.detail', $this->houseB->name)
            ->where('students.0.wishes.1.kind', 'not_with_student')
            ->where('students.0.wishes.1.detail', fn (string $detail): bool => str_starts_with($detail, $this->kids['Ben']->family_name.', '))
            ->where('students.1.wishes', []));
        $this->assertStringNotContainsString('ERFUNDENER-WUNSCHTEXT', (string) $this->get($this->assignmentUrl())->getContent());

        // auch ohne placement_wishes.write: Hinweis für alle mit Zugang zur Einteilung (#204, U46)
        $roles = (array) config('eduksx.access.roles.school_head');
        config(['eduksx.access.roles.school_head' => array_values(array_diff($roles, ['placement_wishes.write']))]);
        $this->signIn('school_head');
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('show_wishes', true)->has('students.0.wishes', 2));
    }

    public function test_uebersicht_mit_und_ohne_zuteilung_lesen(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Anna'], $this->kids['Ben'], $this->kids['Cleo']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $this->assign([$this->kids['Dario']], $this->houseB->id, null)->assertSessionHasNoErrors();
        $url = $this->assignmentUrl('/uebersicht');

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/klasseneinteilung-uebersicht')
            ->where('divisions', ['A', 'B', 'C'])
            ->where('houses.0.classes.0.count', 3)
            ->where('houses.0.classes.0.by_division', ['A' => 2, 'B' => 1, 'C' => 0])
            ->where('houses.0.classes.1.division', 'A')
            ->where('houses.1.house_only', 1)
            // eingeteilt + nur Schulhaus + nicht eingeteilt + Zuteilung offen = eintretend
            ->where('totals', ['entering' => 7, 'with_class' => 3, 'house_only' => 1, 'unassigned' => 2, 'placement_open' => 1])
            ->where('can_list', true));

        // ohne read_sensitive: nur Kinderzahlen, keine Abteilung, keine Restgrössen (Auflagen 524, 527)
        foreach (['reader', 'secretariat'] as $role) {
            $this->signIn($role);
            $response = $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('divisions', null)
                ->where('houses.0.classes.0.count', 3)
                ->where('houses.0.classes.0.by_division', null)
                ->where('houses.0.classes.1.division', null)
                ->where('houses.0.by_division', null)
                // ohne Gesamtzahl «eintretend», sonst liesse sich «Zuteilung offen» errechnen (Auflage 527)
                ->where('totals', ['entering' => null, 'with_class' => 3, 'house_only' => 1, 'unassigned' => null, 'placement_open' => null])
                ->where('can_list', false));
            $this->assertStringNotContainsString('Erfundenkind', (string) $response->getContent());
        }
    }

    public function test_zweiteilige_schule_ohne_spalte_c(): void
    {
        $this->round->forceFill(['divisions' => 'A,B'])->save();
        $this->signIn('admin');
        $this->get($this->assignmentUrl('/uebersicht'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('divisions', ['A', 'B'])
            ->where('houses.0.classes.0.by_division', ['A' => 0, 'B' => 0]));
    }

    public function test_klassenliste_mit_leseprotokoll(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Elin'], $this->kids['Ben']], $this->houseB->id, $this->class2a->id)->assertSessionHasNoErrors();
        DB::table('security_events')->delete();
        $this->get('/verwaltung/sek-klassen/'.$this->class2a->id.'/liste')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/sek-klassen/liste')
            ->where('class.house', 'Schulhaus Birke')
            // Klassenwechsler (#1000): alle Klassen der Einschulung in fester Reihenfolge, nur Bezeichnung und Schulhaus
            ->where('classes', array_map(fn (SecondaryClass $c): array => ['id' => $c->id, 'name' => $c->name, 'house' => $c->house->name], [$this->class1a, $this->class1b, $this->class2a]))
            ->has('students', 2)
            ->where('students.0.given_name', 'Ben')->where('students.0.division', 'B')
            ->where('students.1.given_name', 'Elin'));
        $contexts = DB::table('security_events')->pluck('details')->implode(' ');
        $this->assertStringContainsString('"context":"class_list"', $contexts);
        $this->assertSame(2, DB::table('security_events')->whereIn('action', [ReadLog::ACTION, ReadLog::ACTION_CLASS_ASSIGNMENTS])->count());
    }

    public function test_abschliessen_erst_wenn_alle_eine_klasse_haben_danach_markiert(): void
    {
        $this->signIn('admin');
        $all = array_values($this->kids);
        $this->assign(array_slice($all, 0, 5), $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $this->assign([$all[5]], $this->houseA->id, null)->assertSessionHasNoErrors();
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => $this->round->fresh()?->lock_version])
            ->assertSessionHasErrors(['complete' => '1 Lernende:r hat noch keine Klasse. Bitte zuerst alle Lernenden in eine Klasse einteilen.']);

        $this->assign([$all[5]], $this->houseA->id, $this->class1b->id)->assertSessionHasNoErrors();
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => $this->round->fresh()?->lock_version])->assertSessionHasNoErrors();
        $round = $this->round->fresh();
        $this->assertNotNull($round?->placement_completed_at);
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.completed_by', fn (string $name): bool => $name !== '')
            ->where('students.0.changed_after_completion', false));

        // Umteilung nach dem Abschluss: erlaubt und markiert (F8)
        $this->assign([$this->kids['Anna']], $this->houseB->id, $this->class2a->id)->assertSessionHasNoErrors();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.changed_after_completion', true)->where('students.1.changed_after_completion', false));
        // zweimal abschliessen geht nicht
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => $this->round->fresh()?->lock_version])->assertSessionHasErrors('complete');
    }

    public function test_einteilen_auch_in_abgeschlossener_einschulung(): void
    {
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->signIn('admin');
        $this->assign([$this->kids['Anna']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $this->assertSame(1, SecondaryClassAssignment::query()->count());
    }

    /** @return array<string, mixed> */
    private function step(): array
    {
        $steps = [];
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$steps): void {
                $steps = $page->toArray()['props']['steps'];
            });

        return collect($steps)->firstWhere('key', 'school_assignment');
    }

    public function test_schritt_11_im_ablauf(): void
    {
        // ohne Zuteilung lesen: nur Zahlen ohne «Zuteilung offen», kein Link (K5, Auflage 527)
        $this->signIn('reader');
        $step = $this->step();
        $this->assertSame(['Lernende einteilen', 'open', '0 Kinder mit Klasse, 0 nur mit Schulhaus', null], [$step['label'], $step['state'], $step['progress'], $step['link']]);

        $this->signIn('admin');
        $step = $this->step();
        $this->assertSame('0 von 6 Kindern eingeteilt, 6 noch ohne Klasse', $step['progress']);
        $this->assertSame('/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung', $step['link']['href']);

        $this->assign(array_values($this->kids), $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $this->assertSame('6 von 6 Kindern eingeteilt, 0 noch ohne Klasse', $this->step()['progress']);
        $this->assertSame('running', $this->step()['state']);
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => $this->round->fresh()?->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('done', $this->step()['state']);
        $this->assertSame('6 von 6 Kindern eingeteilt', $this->step()['progress']);

        // Ein Entscheid der Schulpflege ändert die Abteilung nach dem Abschluss: Schritt wieder in Bearbeitung
        $board = PlacementDecision::factory()->create(['transition_student_id' => $this->kids['Anna']->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B']);
        $board->forceFill(['decided_on' => '2027-05-01'])->save();
        $this->assertSame('running', $this->step()['state']);
        $this->assertSame('6 von 6 Kindern eingeteilt, 1 Kind wegen geänderter Abteilung neu einteilen', $this->step()['progress']);
        // ohne Zuteilung lesen bleibt der Schritt abgeschlossen (Auflage 527)
        $this->signIn('reader');
        $this->assertSame(['done', '6 Kinder mit Klasse, 0 nur mit Schulhaus'], [$this->step()['state'], $this->step()['progress']]);
        $this->signIn('admin');
        $board->forceDelete();

        // nach dem Abschluss kommt ein Kind mit massgebender Zuteilung dazu (F8)
        $this->placedStudent('Nachzuegler', 'Nina', 'A');
        $this->assertSame('6 von 7 Kindern eingeteilt, 1 Kind seit Abschluss ohne Klasse', $this->step()['progress']);

        // ohne Zuteilung lesen auch nach dem Abschluss keine Gesamtzahl (Auflage 527): 8 eintretend, davon 6 mit Klasse
        $this->signIn('reader');
        $step = $this->step();
        $this->assertSame('6 Kinder mit Klasse, 0 nur mit Schulhaus', $step['progress']);
        $this->assertSame('done', $step['state']);
        // ohne Datum: der Hinweis nennt den Tag des Abschlusses, und der kann eine 8 enthalten (z. B. 18.12.)
        $this->assertStringNotContainsString('8', $step['progress'].preg_replace('/\d{1,2}\.\d{1,2}\.\d{4}/', '', $step['note']));
        $this->assertStringNotContainsString('ohne Klasse', $step['progress']);

        // Link auf der Seite der Einschulung nur mit Recht (über auth.can in der Oberfläche)
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['class_assignments.write'] ?? null) === false));
    }

    public function test_kinderseite_zeigt_einteilung_nur_mit_recht(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Anna']], $this->houseA->id, $this->class1b->id)->assertSessionHasNoErrors();
        $url = '/verwaltung/kinder/'.$this->kids['Anna']->id;
        DB::table('security_events')->delete();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('class_assignment', ['house' => 'Schulhaus Ahorn', 'class' => '1b', 'division_changed' => false, 'changed_after_completion' => false]));
        // Anzeige der Einteilung im Leseprotokoll (Auflage 541), nur ID
        $logged = DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->pluck('details')->implode(' ');
        $this->assertStringContainsString('"context":"detail"', $logged);
        $this->assertStringContainsString($this->kids['Anna']->id, $logged);
        $this->assertStringNotContainsString('Ahorn', $logged);
        $this->get('/verwaltung/kinder/'.$this->kids['Ben']->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('class_assignment', ['house' => null, 'class' => null, 'division_changed' => false, 'changed_after_completion' => false]));
        foreach (['reader', 'secretariat'] as $role) {
            $this->signIn($role);
            DB::table('security_events')->delete();
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('class_assignment', null));
            $this->assertSame(0, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count());
        }
    }

    public function test_speichern_ohne_aenderung_schreibt_nichts(): void
    {
        $this->signIn('admin');
        $this->assign([$this->kids['Anna'], $this->kids['Ben']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors();
        $before = SecondaryClassAssignment::query()->orderBy('id')->get(['id', 'lock_version', 'updated_at'])->toArray();
        $events = DB::table('security_events')->where('action', 'class_assignment.assigned')->count();

        $this->assign([$this->kids['Anna'], $this->kids['Ben']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Keine Änderung: Die Einteilung war bereits so gespeichert.');
        $this->assertSame($before, SecondaryClassAssignment::query()->orderBy('id')->get(['id', 'lock_version', 'updated_at'])->toArray());
        $this->assertSame($events, DB::table('security_events')->where('action', 'class_assignment.assigned')->count());

        // gemischter Sammelauftrag: nur das geänderte Kind wird geschrieben
        $this->assign([$this->kids['Anna'], $this->kids['Cleo']], $this->houseA->id, $this->class1a->id)->assertSessionHasNoErrors()
            ->assertSessionHas('status', '1 Lernende:r eingeteilt. Bei 1 Lernenden war die Einteilung schon so gespeichert.');
        $this->assertSame(collect($before)->firstWhere('id', $this->kids['Anna']->classAssignment()->value('id'))['lock_version'], $this->kids['Anna']->classAssignment()->value('lock_version'));
    }

    public function test_schulhaus_und_klassen_einer_anderen_schule_sind_nicht_erreichbar(): void
    {
        $other = '01937a00-0000-7000-8000-0000000000b2';
        [$foreignHouse, $foreignClass] = Organization::run($other, function (): array {
            $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
            $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Fremd']);
            $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id, 'name' => '9z']);

            return [$house, $class];
        });
        $this->signIn('admin');

        // Einteilen in Schulhaus bzw. Klasse der anderen Schule: Validierungsfehler, nichts gespeichert
        $this->assign([$this->kids['Anna']], $foreignHouse->id, null)->assertSessionHasErrors('house_id');
        $this->assign([$this->kids['Anna']], $this->houseA->id, $foreignClass->id)->assertSessionHasErrors('class_id');
        $this->assign([$this->kids['Anna']], $foreignHouse->id, $foreignClass->id)->assertSessionHasErrors('house_id');
        $this->assertSame(0, SecondaryClassAssignment::query()->count());

        // Klasse in fremdem Schulhaus anlegen: Validierungsfehler
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen', ['house_id' => $foreignHouse->id, 'name' => '1x', 'division' => null])
            ->assertSessionHasErrors('house_id');
        // fremde Klasse bzw. fremdes Schulhaus ändern, löschen, Klassenliste: nicht gefunden
        $this->put('/verwaltung/sek-klassen/'.$foreignClass->id, ['name' => '1y', 'division' => null, 'lock_version' => 0])->assertNotFound();
        $this->delete('/verwaltung/sek-klassen/'.$foreignClass->id.'?lock_version=0')->assertNotFound();
        $this->get('/verwaltung/sek-klassen/'.$foreignClass->id.'/liste')->assertNotFound();
        $this->put('/verwaltung/sek-schulhaeuser/'.$foreignHouse->id, ['name' => 'Übernommen', 'lock_version' => 0])->assertNotFound();
        $this->delete('/verwaltung/sek-schulhaeuser/'.$foreignHouse->id.'?lock_version=0')->assertNotFound();

        $this->assertSame('9z', SecondaryClass::query()->withoutGlobalScopes()->whereKey($foreignClass->id)->value('name'));
        $this->assertSame('Schulhaus Fremd', SecondarySchoolHouse::query()->withoutGlobalScopes()->whereKey($foreignHouse->id)->value('name'));
        // die eigene Seite zeigt nichts von der anderen Schule
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('houses', 2));
    }

    public function test_filter_aus_der_adresse(): void
    {
        $this->signIn('admin');
        $this->get($this->assignmentUrl().'?division=A&house='.$this->houseA->id.'&state=unassigned&open_wishes=1&proceedings=1&missed_wishes=x&unbekannt=x')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters', ['division' => 'A', 'house' => $this->houseA->id, 'class' => '', 'state' => 'unassigned', 'school' => '', 'open_wishes' => true, 'missed_wishes' => false, 'proceedings' => true]));
        // Speichern kehrt mit den Filtern in der Adresse zurück (back() über die Herkunft)
        $url = $this->assignmentUrl().'?state=unassigned';
        $this->from($url)->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$this->kids['Anna']]), 'house_id' => $this->houseA->id, 'class_id' => null])
            ->assertRedirect($url);
    }
}
