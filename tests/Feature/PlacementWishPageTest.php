<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionStudent;
use App\Transition\ClassAssignment\ClassTeachers;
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
        $this->signIn('school_head');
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
        $this->signIn('school_head');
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

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require base_path(self::MIGRATION);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('secondary_classes', 'teacher_name'));
        $migration->up();
        $this->assertNull($this->class1a->refresh()->teacher_name);
    }
}
