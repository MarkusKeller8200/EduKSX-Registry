<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Retention\RetentionRunner;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\ExitOutcome;
use App\Transition\ReadLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Seite «Zuteilungswünsche» (#704) und Prüfung beim Einteilen (#705): Hinweise auf gegenseitige und widersprüchliche Wünsche, Rechte
 * ohne Rückschluss auf «Nicht mit Kind», Einteilung nur mit den Rechten der Klasseneinteilung, Klassenlehrperson je Sek-Klasse und
 * Kennzeichen zum Verfahren. Nur erfundene Daten.
 */
final class PlacementWishPageTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_27_011000_add_teacher_name_to_secondary_classes.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche';
    }

    /** @param  array<string, mixed>  $values */
    private function wish(string $child, string $kind, array $values): PlacementWish
    {
        $wish = new PlacementWish;
        $wish->forceFill($values + ['transition_student_id' => $this->kids[$child]->id, 'kind' => $kind])->save();

        return $wish->refresh();
    }

    private function place(string $child, SecondaryClass $class): void
    {
        $row = new SecondaryClassAssignment;
        $row->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $this->kids[$child]->id,
            'secondary_school_house_id' => $class->secondary_school_house_id, 'secondary_class_id' => $class->id,
            'division_at_assignment' => 'A', 'assigned_at' => now(),
        ])->save();
    }

    /** @return array<string, array<string, mixed>> Wunsch-ID → Angaben der Seite */
    private function wishes(): array
    {
        $wishes = [];
        $this->get($this->pageUrl())->assertOk()->assertInertia(function (AssertableInertia $page) use (&$wishes): void {
            $page->component('verwaltung/runden/zuteilungswuensche');
            $wishes = array_column($page->toArray()['props']['wishes'], null, 'id');
        });

        return $wishes;
    }

    /** @return list<string> */
    private static function types(array $wish): array
    {
        return array_values(array_unique(array_column($wish['relations'], 'type')));
    }

    public function test_gegenseitige_widerspruechliche_und_doppelte_wuensche(): void
    {
        $annaBen = $this->wish('Anna', 'with_student', ['target_student_id' => $this->kids['Ben']->id]);
        $benAnna = $this->wish('Ben', 'with_student', ['target_student_id' => $this->kids['Anna']->id]);
        $cleoDario = $this->wish('Cleo', 'with_student', ['target_student_id' => $this->kids['Dario']->id]);
        $darioCleo = $this->wish('Dario', 'not_with_student', ['target_student_id' => $this->kids['Cleo']->id]);
        $elinHouse = $this->wish('Elin', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $elinAgain = $this->wish('Elin', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $elinTeacher = $this->wish('Elin', 'with_teacher', ['teacher_name' => 'Erika Muster']);
        $rejected = $this->wish('Fynn', 'not_with_student', ['target_student_id' => $this->kids['Elin']->id, 'outcome' => 'not_considered']);
        $elinFynn = $this->wish('Elin', 'with_student', ['target_student_id' => $this->kids['Fynn']->id]);

        $this->signIn('school_head');
        $wishes = $this->wishes();
        $this->assertSame(['mutual'], self::types($wishes[$annaBen->id]));
        $this->assertSame('Ben Erfundenkind wünscht dasselbe.', $wishes[$annaBen->id]['relations'][0]['text']);
        $this->assertSame(['mutual'], self::types($wishes[$benAnna->id]));
        $this->assertSame(['conflict'], self::types($wishes[$cleoDario->id]));
        $this->assertSame(['conflict'], self::types($wishes[$darioCleo->id]));
        $this->assertSame(['duplicate'], self::types($wishes[$elinHouse->id]));
        $this->assertSame(['duplicate'], self::types($wishes[$elinAgain->id]));
        $this->assertSame([], $wishes[$elinTeacher->id]['relations']);
        // «nicht berücksichtigt» ist entschieden und widerspricht nicht mehr
        $this->assertSame([], $wishes[$rejected->id]['relations']);
        $this->assertSame([], $wishes[$elinFynn->id]['relations']);
        $this->assertSame('Fynn Erfundenkind · 6c', $wishes[$elinFynn->id]['detail']);
    }

    public function test_verschiedene_schulhaeuser_widersprechen_dem_wunsch_zusammen(): void
    {
        $together = $this->wish('Anna', 'with_student', ['target_student_id' => $this->kids['Ben']->id]);
        $annaHouse = $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $benHouse = $this->wish('Ben', 'school_house', ['secondary_school_house_id' => $this->houseB->id]);
        $this->signIn('school_head');
        $wishes = $this->wishes();
        foreach ([$together, $annaHouse, $benHouse] as $wish) {
            $this->assertSame(['conflict'], self::types($wishes[$wish->id]));
        }

        $benHouse->forceFill(['secondary_school_house_id' => $this->houseA->id])->save();
        foreach ($this->wishes() as $wish) {
            $this->assertSame([], $wish['relations']);
        }
    }

    public function test_ohne_zuteilung_lesen_kein_rueckschluss_auf_negative_wuensche(): void
    {
        $positive = $this->wish('Cleo', 'with_student', ['target_student_id' => $this->kids['Dario']->id]);
        $negative = $this->wish('Dario', 'not_with_student', ['target_student_id' => $this->kids['Cleo']->id]);
        $this->place('Cleo', $this->class1a);
        $this->signIn('secretariat');

        $response = $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 1)->where('wishes.0.id', $positive->id)->where('wishes.0.relations', [])
            ->where('assignment', null)
            // auch die Zahl im Menü verrät ihn nicht
            ->where('navCounts.zuteilung-wuensche', 1)
            ->where('kinds', fn ($kinds): bool => ! collect($kinds)->pluck('value')->contains('not_with_student')));
        $this->assertStringNotContainsString($negative->id, (string) $response->getContent());
        $this->assertSame(0, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count());
    }

    public function test_seite_und_anzahl_im_menue_nur_mit_recht(): void
    {
        $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseB->id, 'outcome' => 'considered']);
        $gone = $this->wish('Ben', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        TransitionStudent::query()->whereKey($gone->transition_student_id)->update(['not_entering_at' => now()]);
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertForbidden();
            $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->missing('navCounts.zuteilung-wuensche'));
        }
        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 2)->where('navCounts.zuteilung-wuensche', 1));
    }

    public function test_einteilung_nur_mit_rechten_und_eingeschaltet_mit_leseprotokoll(): void
    {
        $this->wish('Anna', 'with_student', ['target_student_id' => $this->kids['Ben']->id]);
        $this->place('Anna', $this->class1a);
        $this->place('Ben', $this->class2a);
        $this->place('Cleo', $this->class2a);
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            // nur Kinder aus den Wünschen, nicht Cleo
            ->has('assignment', 2)
            ->where('assignment.'.$this->kids['Anna']->id, ['house_id' => $this->houseA->id, 'class_id' => $this->class1a->id, 'label' => 'Schulhaus Ahorn, Klasse 1a']));
        $event = DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->sole();
        $this->assertStringContainsString('"count":2', (string) $event->details);

        config(['registry.features.class_assignment' => false]);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('assignment', null));
        $this->assertSame(1, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count());
    }

    public function test_klassenlehrperson_je_klasse_und_abgleich_mit_dem_wunsch(): void
    {
        $this->signIn('admin');
        $url = '/verwaltung/sek-klassen/'.$this->class1a->id;
        $this->put($url, ['name' => '1a', 'division' => null, 'teacher_name' => str_repeat('x', 101), 'lock_version' => $this->class1a->lock_version])->assertSessionHasErrors('teacher_name');
        $this->put($url, ['name' => '1a', 'division' => null, 'teacher_name' => ' Erika  Muster ', 'lock_version' => $this->class1a->lock_version])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Muster', (string) DB::table('secondary_classes')->where('id', $this->class1a->id)->value('teacher_name'), 'verschlüsselt');
        $this->class1b->update(['teacher_name' => 'Hans Muster']);
        $this->class2a->update(['teacher_name' => 'Petra Beispiel']);

        $teachers = ClassTeachers::of($this->round);
        $this->assertSame([$this->class1a->id], $teachers->classesFor('Frau Muster Erika'));
        $this->assertSame([$this->class2a->id], $teachers->classesFor('Beispiel'));
        $this->assertSame([], $teachers->classesFor('Muster'), 'zwei Lehrpersonen mit diesem Namen');
        $this->assertSame([], $teachers->classesFor('Unbekannt'));
        $this->assertSame([], $teachers->classesFor(null));

        $wish = $this->wish('Anna', 'with_teacher', ['teacher_name' => 'erika muster']);
        $this->assertSame([$this->class1a->id], $this->wishes()[$wish->id]['teacher_classes']);
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.given_name', 'Anna')->where('students.0.wishes.0.teacher_classes', [$this->class1a->id]));
        $this->put($url, ['name' => '1a', 'division' => null, 'teacher_name' => '', 'lock_version' => $this->class1a->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertNull($this->class1a->refresh()->teacher_name);
    }

    public function test_offene_verfahren_und_massgebende_entscheide_getrennt_von_den_wuenschen(): void
    {
        $this->travelTo('2027-05-10 10:00:00');
        // Anna: Entscheid eröffnet, Rekursfrist läuft; Ben: Frist abgelaufen; Cleo: Entscheid steht aus
        foreach (['Anna' => ['2027-05-03', '2027-05-04'], 'Ben' => ['2027-01-04', '2027-01-05'], 'Cleo' => [null, null]] as $child => [$decided, $notified]) {
            PlacementDecision::query()->where('transition_student_id', $this->kids[$child]->id)->sole()->forceFill(['parent_consent' => 'disagreed'])->save();
            $board = new PlacementDecision;
            $board->forceFill([
                'transition_student_id' => $this->kids[$child]->id, 'stage' => 3, 'status' => 'submitted', 'division' => $decided !== null ? 'B' : null,
                'referred_on' => '2027-01-02', 'decided_on' => $decided, 'notified_on' => $notified,
            ])->save();
        }
        $this->signIn('school_head');
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('students', 5)
            ->where('students.0.given_name', 'Anna')
            ->where('students.0.proceeding.open', 'Rekursfrist läuft')
            ->where('students.0.proceeding.decision', fn (?string $text): bool => $text !== null)
            ->where('students.1.given_name', 'Ben')
            ->where('students.1.proceeding.open', null)
            ->where('students.1.proceeding.decision', fn (?string $text): bool => $text !== null)
            ->where('students.2.given_name', 'Dario')
            ->where('students.2.proceeding', ['open' => null, 'decision' => null])
            // Cleo erscheint ohne massgebende Zuteilung nur als Zahl
            ->where('waiting_proceedings', 1));
    }

    public function test_vier_arten_erfassen_und_ergebnis_setzen_auf_der_seite(): void
    {
        $this->signIn('school_head');
        $store = '/verwaltung/kinder/'.$this->kids['Anna']->id.'/wuensche';
        $this->from($this->pageUrl());
        foreach ([
            ['kind' => 'school_house', 'secondary_school_house_id' => $this->houseA->id],
            ['kind' => 'with_student', 'target_student_id' => $this->kids['Ben']->id],
            ['kind' => 'not_with_student', 'target_student_id' => $this->kids['Cleo']->id],
            ['kind' => 'with_teacher', 'teacher_name' => 'Erika Muster'],
        ] as $values) {
            $this->post($store, $values + ['content' => 'Erfundene Begründung'])->assertSessionHasNoErrors()->assertRedirect($this->pageUrl());
        }
        $this->assertSame(0, PlacementWish::query()->whereNotNull('content')->count(), 'keine Begründung');
        $wishes = $this->wishes();
        $this->assertEqualsCanonicalizing(
            [['Schulhaus', 'Schulhaus Ahorn'], ['Mit Kind', 'Ben Erfundenkind · 6c'], ['Nicht mit Kind', 'Cleo Erfundenkind · 6c'], ['Bei Lehrperson', 'Erika Muster']],
            array_values(array_map(fn (array $w): array => [$w['kind_label'], $w['detail']], $wishes)),
        );

        // Ergebnis gesetzt: zählt nicht mehr als offen, bleibt aber in der Liste («Alle»)
        $id = (string) array_key_first($wishes);
        $this->put('/verwaltung/wuensche/'.$id.'/ergebnis', ['outcome' => 'not_considered', 'outcome_reason' => 'Erfundener Grund', 'lock_version' => $wishes[$id]['lock_version']])
            ->assertSessionHasNoErrors()->assertRedirect($this->pageUrl());
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 4)->where('navCounts.zuteilung-wuensche', 3)
            ->where('outcomes', fn ($outcomes): bool => collect($outcomes)->pluck('value')->all() === ['open', 'considered', 'not_considered'])
            // ohne Fälle der Schulpflege
            ->missing('board_cases'));
        $this->assertSame(['not_considered', 'Erfundener Grund'], [$this->wishes()[$id]['outcome'], $this->wishes()[$id]['outcome_reason']]);
    }

    public function test_ohne_zuteilung_lesen_weder_grund_noch_ergebnis_setzen(): void
    {
        $wish = $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id, 'outcome' => 'considered', 'outcome_reason' => 'ERFUNDENER-GRUND']);
        $legacy = $this->wish('Ben', 'class', ['content' => 'ERFUNDENER-FREITEXT']);
        $this->signIn('secretariat');
        $wishes = $this->wishes();
        $this->assertNull($wishes[$wish->id]['outcome_reason']);
        $this->assertNull($wishes[$legacy->id]['detail']);
        $this->assertFalse($wishes[$legacy->id]['editable']);
        $content = (string) $this->get($this->pageUrl())->getContent();
        $this->assertStringNotContainsString('ERFUNDENER-', $content);
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'open', 'lock_version' => $wish->lock_version])->assertForbidden();
        $this->assertSame('considered', $wish->refresh()->outcome);
    }

    private function leads(User $head): void
    {
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $head->id])->save();
    }

    public function test_einteilung_fehlt_ohne_recht_zum_einteilen(): void
    {
        $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $this->place('Anna', $this->class1a);
        $rights = (array) config('eduksx.access.roles.school_head');
        config(['eduksx.access.roles.school_head' => array_values(array_diff($rights, ['class_assignments.write']))]);
        $this->leads($this->signIn('school_head'));
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 1)->where('assignment', null));
        $this->assertSame(0, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count());
    }

    public function test_einteilung_nur_ins_schulhaus_und_ohne_einteilung(): void
    {
        $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $this->leads($this->signIn('school_head'));
        // niemand eingeteilt: leer, nichts gelesen
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('assignment', []));
        $this->assertSame(0, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count());

        $this->place('Anna', $this->class1a);
        SecondaryClassAssignment::query()->update(['secondary_class_id' => null]);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('assignment.'.$this->kids['Anna']->id, ['house_id' => $this->houseA->id, 'class_id' => null, 'label' => 'Schulhaus Ahorn']));
    }

    public function test_seite_und_anzahl_nur_mit_wuenschen_der_eigenen_einschulung_und_schule(): void
    {
        $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $foreign = TransitionStudent::factory()->create(['family_name' => 'Andererunde', 'given_name' => 'Ida']);
        $this->assertNotSame($this->round->id, $foreign->transition_round_id);
        (new PlacementWish)->forceFill(['transition_student_id' => $foreign->id, 'kind' => 'with_teacher', 'teacher_name' => 'Erika Muster'])->save();
        $this->signIn('school_head');
        $response = $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 1));
        $this->assertStringNotContainsString('Andererunde', (string) $response->getContent());

        config(['registry.organization_id' => '01937a00-0000-7000-8000-00000000abcd']);
        $this->get($this->pageUrl())->assertNotFound();
    }

    public function test_widersprueche_beim_selben_kind_und_beidseitig_negative_wuensche(): void
    {
        $houseA = $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseA->id]);
        $houseB = $this->wish('Anna', 'school_house', ['secondary_school_house_id' => $this->houseB->id]);
        $with = $this->wish('Ben', 'with_student', ['target_student_id' => $this->kids['Cleo']->id]);
        $without = $this->wish('Ben', 'not_with_student', ['target_student_id' => $this->kids['Cleo']->id]);
        $teacher = $this->wish('Dario', 'with_teacher', ['teacher_name' => 'Erika Muster']);
        $otherTeacher = $this->wish('Dario', 'with_teacher', ['teacher_name' => 'Petra Beispiel']);
        $elin = $this->wish('Elin', 'not_with_student', ['target_student_id' => $this->kids['Fynn']->id]);
        $fynn = $this->wish('Fynn', 'not_with_student', ['target_student_id' => $this->kids['Elin']->id]);
        $this->signIn('school_head');
        $wishes = $this->wishes();
        foreach ([$houseA, $houseB, $with, $without, $teacher, $otherTeacher] as $wish) {
            $this->assertSame(['conflict'], self::types($wishes[$wish->id]), $wish->kind);
        }
        foreach ([$elin, $fynn] as $wish) {
            $this->assertSame(['mutual'], self::types($wishes[$wish->id]));
        }

        // dieselben Hinweise beim Einteilen (#705)
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.given_name', 'Anna')->where('students.0.wishes.0.relations.0.type', 'conflict')
            ->where('students.4.given_name', 'Elin')->where('students.4.wishes.0.relations.0.type', 'mutual'));
    }

    public function test_wuensche_und_offenes_verfahren_sperren_das_einteilen_nicht(): void
    {
        $this->travelTo('2027-05-10 10:00:00');
        $this->wish('Anna', 'not_with_student', ['target_student_id' => $this->kids['Ben']->id]);
        $this->place('Ben', $this->class1a);
        PlacementDecision::query()->where('transition_student_id', $this->kids['Anna']->id)->sole()->forceFill(['parent_consent' => 'disagreed'])->save();
        (new PlacementDecision)->forceFill([
            'transition_student_id' => $this->kids['Anna']->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
            'referred_on' => '2027-01-02', 'decided_on' => '2027-01-04', 'notified_on' => '2027-01-05', 'appeal_filed_on' => '2027-01-10',
        ])->save();
        $this->signIn('school_head');
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.given_name', 'Anna')->where('students.0.proceeding.open', 'Rekurs hängig'));
        $this->post($this->assignmentUrl(), ['versions' => $this->versionsOf([$this->kids['Anna']]), 'house_id' => $this->houseA->id, 'class_id' => $this->class1a->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->class1a->id, $this->kids['Anna']->classAssignment()->sole()->secondary_class_id);
    }

    public function test_klassenlehrperson_beim_anlegen_und_nicht_beim_uebernehmen(): void
    {
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen', ['house_id' => $this->houseA->id, 'name' => '1c', 'division' => null, 'teacher_name' => 'Erika Muster'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Erika Muster', SecondaryClass::query()->where('name', '1c')->sole()->teacher_name);
        // freiwillig
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen', ['house_id' => $this->houseA->id, 'name' => '1d', 'division' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull(SecondaryClass::query()->where('name', '1d')->sole()->teacher_name);

        $next = TransitionRound::factory()->open()->create(['school_year_start' => 2028, 'divisions' => 'A,B,C']);
        $this->post('/verwaltung/einschulungen/'.$next->id.'/sek-klassen/uebernehmen')->assertSessionHasNoErrors();
        $copied = SecondaryClass::query()->where('transition_round_id', $next->id)->get();
        $this->assertCount(5, $copied);
        $this->assertSame([], $copied->pluck('teacher_name')->filter()->all());
    }

    public function test_lehrperson_mit_zwei_klassen_und_wunsch_nur_mit_anrede(): void
    {
        $this->class1a->update(['teacher_name' => 'Müller Erika']);
        $this->class2a->update(['teacher_name' => 'Erika Müller']);
        $this->assertEqualsCanonicalizing([$this->class1a->id, $this->class2a->id], ClassTeachers::of($this->round)->classesFor('Mueller, Erika'));
        $this->assertSame([], ClassTeachers::of($this->round)->classesFor('Frau'), 'Anrede allein ist kein Name');
    }

    public function test_klasse_mit_blosser_anrede_passt_zu_keiner_lehrperson(): void
    {
        $this->class1a->update(['teacher_name' => 'Frau']);
        $this->assertSame([], ClassTeachers::of($this->round)->classesFor('Hans Beispiel'), 'Klasse mit blosser Anrede passt zu niemandem');
    }

    public function test_bisherige_adresse_leitet_nach_recht_weiter(): void
    {
        $round = '/verwaltung/einschulungen/'.$this->round->id;
        $this->signIn('secretariat');
        $this->get($round.'/rekurse-wuensche')->assertRedirect($round.'/zuteilungswuensche');
        $this->signIn('school_head');
        $this->get($round.'/rekurse-wuensche')->assertRedirect($round.'/schulpflege');
        $this->signIn('reader');
        $this->get($round.'/rekurse-wuensche')->assertForbidden();
    }

    public function test_abgleich_der_lehrperson_raet_nie(): void
    {
        $this->class1a->update(['teacher_name' => 'Muster']);
        $this->assertSame([], ClassTeachers::of($this->round)->classesFor('Hans Muster'), 'bei der Klasse fehlt der Vorname');
        $this->assertSame([$this->class1a->id], ClassTeachers::of($this->round)->classesFor('Frau Muster'));
        $this->class1b->update(['teacher_name' => 'Hans Muster']);
        $this->assertSame([], ClassTeachers::of($this->round)->classesFor('Muster'), 'könnte auch Hans Muster sein');
        $this->class2a->update(['teacher_name' => 'Hans Peter Muster']);
        $this->assertSame([$this->class1b->id], ClassTeachers::of($this->round)->classesFor('Muster Hans'));
    }

    public function test_klassenlehrpersonen_nur_mit_rechten_der_einteilung(): void
    {
        $this->signIn('school_head');
        $this->class1a->update(['teacher_name' => 'Erika Muster']);
        $wish = $this->wish('Anna', 'with_teacher', ['teacher_name' => 'Erika Muster']);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('teachers', ['Erika Muster']));
        $this->assertSame([$this->class1a->id], $this->wishes()[$wish->id]['teacher_classes']);

        $this->signIn('secretariat');
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('teachers', []));
        $this->assertSame([], $this->wishes()[$wish->id]['teacher_classes']);
    }

    public function test_loeschfrist_leert_klassenlehrpersonen(): void
    {
        $this->class1a->update(['teacher_name' => 'Erika Muster']);
        $due = RetentionDates::roundDue($this->round);

        app(RetentionRunner::class)->run($due->subDay(), true);
        $this->assertSame('Erika Muster', $this->class1a->refresh()->teacher_name);
        app(RetentionRunner::class)->run($due->addDay(), true);
        $this->assertNull($this->class1a->refresh()->teacher_name);
    }

    public function test_kinder_mit_eintritt_an_eine_andere_schule_zaehlen_nicht_zum_erfuellungsgrad(): void
    {
        $this->signIn('school_head');
        $wish = $this->wish('Anna', 'with_teacher', ['teacher_name' => 'Erika Muster']);
        $this->assertTrue($this->wishes()[$wish->id]['placeable']);
        $this->kids['Anna']->forceFill(['exit_outcome' => ExitOutcome::leavingValues()[0], 'exit_outcome_at' => now()])->save();
        $this->assertFalse($this->wishes()[$wish->id]['placeable']);

        $this->signIn('secretariat');
        $this->assertTrue($this->wishes()[$wish->id]['placeable'], 'ohne die Rechte der Einteilung kein Hinweis');
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require base_path(self::MIGRATION);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('secondary_classes', 'teacher_name'));
        $migration->up();
        $this->assertNull($this->class1a->refresh()->teacher_name);
    }
}
