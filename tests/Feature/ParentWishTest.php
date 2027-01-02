<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\OverviewController;
use App\Http\Controllers\Eltern\WishController;
use App\Models\ParentAccess;
use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Retention\Categories\WishesCategory;
use App\Retention\RetentionDates;
use App\Support\RegistrySettings;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Carbon\CarbonImmutable;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Einteilungsgesuch der Eltern (#746, U102, Auflagen 1996–1999, 2030–2033): Elternzugang nur mit Schalter und bis zur Frist,
 * eigene Gesuche ohne Ergebnis, Name ohne Rückmeldung; Verwaltung mit Herkunft, Zuordnung und E-Mail. Nur erfundene Daten.
 */
final class ParentWishTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => 'true'], null);
        $this->round->forceFill(['placement_requests_due_on' => now()->addDays(5)->toDateString()])->save();
    }

    /** @param array<string, mixed> $values */
    private function parentWish(array $values = []): PlacementWish
    {
        $wish = new PlacementWish;
        $wish->forceFill($values + [
            'transition_student_id' => $this->student->id,
            'kind' => 'with_student',
            'named_person' => 'Lia Beispielfreundin',
            'source' => PlacementWish::SOURCE_PARENT,
            'submitted_by_guardian_id' => $this->mother->id,
            'received_on' => now()->toDateString(),
        ])->save();

        return $wish;
    }

    public function test_ohne_schalter_gibt_es_die_seite_nicht(): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => 'false'], null);
        $this->signInParent();
        $this->get('/eltern/gesuch')->assertNotFound();
        $this->post('/eltern/gesuch', ['kind' => 'with_teacher', 'teacher_name' => 'Muster'])->assertNotFound();
        $this->delete('/eltern/gesuch/'.$this->parentWish()->id)->assertNotFound();
        $response = $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.wishes', null)->missing('parentWishes'));
        $this->assertParentProps($response, OverviewController::PROPS);
        $this->assertSame(1, PlacementWish::query()->count());
    }

    public function test_stellen_ersetzen_und_zurueckziehen(): void
    {
        $house = SecondarySchoolHouse::factory()->create();
        $other = SecondarySchoolHouse::factory()->create();
        $this->signInParent();
        $this->post('/eltern/gesuch', ['kind' => 'school_house', 'secondary_school_house_id' => $house->id, 'reason_code' => 'siblings'])
            ->assertSessionHasNoErrors()->assertRedirect('/eltern/gesuch');
        $wish = PlacementWish::query()->sole();
        $this->assertSame([PlacementWish::SOURCE_PARENT, $this->mother->id, 'siblings', now()->toDateString()],
            [$wish->source, $wish->submitted_by_guardian_id, $wish->reason_code, $wish->received_on?->toDateString()]);
        // ein Ergebnis der Schule galt dem bisherigen Gesuch
        $wish->forceFill(['outcome' => 'not_considered', 'outcome_reason' => 'Erfunden'])->save();
        $this->post('/eltern/gesuch', ['kind' => 'school_house', 'secondary_school_house_id' => $other->id])->assertSessionHasNoErrors();
        $wish = PlacementWish::query()->sole();
        $this->assertSame([$other->id, 'open', null, null], [$wish->secondary_school_house_id, $wish->outcome, $wish->outcome_reason, $wish->reason_code]);
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.wishes.count', 1)->where('sections.wishes.open', true));
        $this->delete('/eltern/gesuch/'.$wish->id)->assertSessionHasNoErrors();
        $this->assertSame(0, PlacementWish::query()->count());
        $this->assertSame(['placement_wish.created', 'placement_wish.updated', 'placement_wish.deleted'],
            DB::table('security_events')->where('action', 'like', 'placement_wish.%')->orderBy('id')->pluck('action')->all());
    }

    /** Hinweis zum Grund (#746, Auflage 1997): freiwillig, nur mit Grund, nie zu «nicht mit Kind», ersetzt oder geleert */
    public function test_kurzer_hinweis_zum_grund(): void
    {
        $house = SecondarySchoolHouse::factory()->create();
        $this->signInParent();
        $values = ['kind' => 'school_house', 'secondary_school_house_id' => $house->id, 'reason_code' => 'siblings', 'reason_note' => ' Der Bruder ist in der 2. Klasse. '];
        $this->post('/eltern/gesuch', $values)->assertSessionHasNoErrors();
        $wish = PlacementWish::query()->sole();
        $this->assertSame('Der Bruder ist in der 2. Klasse.', $wish->reason_note);
        $this->assertStringNotContainsString('Bruder', (string) DB::table('placement_wishes')->value('reason_note'));
        $this->assertStringNotContainsString('Bruder', (string) json_encode(DB::table('data_changes')->get()));
        $this->assertStringNotContainsString('Bruder', (string) json_encode(DB::table('security_events')->get()));
        // nach dem Senden erscheint der Hinweis nicht mehr (#1046)
        $this->assertStringNotContainsString('Der Bruder', (string) $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 1)->missing('wishes.0.note'))->getContent());

        $this->post('/eltern/gesuch', ['reason_code' => ''] + $values)->assertSessionHasErrors('reason_code');
        $this->post('/eltern/gesuch', ['reason_note' => str_repeat('a', 301)] + $values)->assertSessionHasErrors('reason_note');
        $this->assertNull(session()->getOldInput('reason_note'));
        // ohne Hinweis ersetzt: der alte ist weg
        $this->post('/eltern/gesuch', ['reason_note' => ''] + $values)->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->sole()->reason_note);

        $this->post('/eltern/gesuch', ['kind' => 'with_student', 'named_person' => 'Lia Beispiel', 'reason_code' => 'friendship', 'reason_note' => 'Lia und sie kennen sich lange.'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('kennen sich', (string) $this->get('/eltern/gesuch')->getContent());
        $this->post('/eltern/gesuch', ['kind' => 'not_with_student', 'named_person' => 'Lia Beispiel', 'reason_code' => 'other', 'reason_note' => 'Streit'])->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->where('kind', 'not_with_student')->sole()->reason_note);
    }

    /** Wie bisheriger Freitext nur mit read_sensitive (642): das Sekretariat sieht nur, dass es einen Hinweis gibt */
    public function test_hinweis_nur_mit_recht_lesbar(): void
    {
        $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster', 'reason_code' => 'other', 'reason_note' => 'Vertraulicher Hinweis']);
        foreach (['school_head' => 'Vertraulicher Hinweis', 'secretariat' => null] as $role => $note) {
            $this->signIn($role);
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('wishes.0.reason_note', $note)->where('wishes.0.has_reason_note', true));
        }
    }

    public function test_antwort_verraet_nicht_ob_es_das_kind_gibt(): void
    {
        $known = TransitionStudent::query()->whereKeyNot($this->student->id)->firstOrFail();
        $this->signInParent();
        $answers = [];
        foreach ([$known->given_name.' '.$known->family_name, 'Niemand Erfunden'] as $name) {
            $this->post('/eltern/gesuch', ['kind' => 'not_with_student', 'named_person' => $name, 'reason_code' => 'friendship'])->assertSessionHasNoErrors();
            $wish = PlacementWish::query()->sole();
            $this->assertSame([$name, null, null], [$wish->named_person, $wish->target_student_id, $wish->reason_code]);
            $props = $this->assertParentProps($this->get('/eltern/gesuch')->assertOk(), [...WishController::PROPS, 'parentWishes']);
            $this->assertStringNotContainsString($name, (string) json_encode($props, JSON_UNESCAPED_UNICODE));
            $answers[] = $props['wishes'];
        }
        // auch nach der Zuordnung gleich
        $wish->forceFill(['target_student_id' => $known->id, 'named_person' => null, 'outcome' => 'considered'])->save();
        $answers[] = $this->get('/eltern/gesuch')->viewData('page')['props']['wishes'];
        $this->assertEquals($answers[0], $answers[1]);
        $this->assertEquals($answers[0], $answers[2]);
        $this->assertArrayNotHasKey('outcome', $answers[2][0]);
        // verschlüsselt gespeichert, Protokoll ohne Name und Art
        $this->post('/eltern/gesuch', ['kind' => 'with_student', 'named_person' => 'Lia Beispielfreundin']);
        $this->assertStringNotContainsString('Lia', (string) DB::table('placement_wishes')->where('kind', 'with_student')->value('named_person'));
        $log = DB::table('security_events')->where('action', 'like', 'placement_wish.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Lia', $log);
        $this->assertStringNotContainsString('with_student', $log);
    }

    public function test_pruefung_der_eingaben(): void
    {
        $archived = SecondarySchoolHouse::factory()->create(['archived_at' => now()]);
        $this->signInParent();
        foreach ([
            [[], 'kind'],
            [['kind' => 'class'], 'kind'],
            [['kind' => 'school_house'], 'secondary_school_house_id'],
            [['kind' => 'school_house', 'secondary_school_house_id' => $archived->id], 'secondary_school_house_id'],
            [['kind' => 'with_student', 'target_student_id' => $this->student->id], 'named_person'],
            [['kind' => 'with_student', 'named_person' => str_repeat('a', 101)], 'named_person'],
            [['kind' => 'with_teacher', 'teacher_name' => ' '], 'teacher_name'],
            [['kind' => 'with_teacher', 'teacher_name' => 'Muster', 'reason_code' => 'Freitext'], 'reason_code'],
        ] as [$input, $field]) {
            $this->post('/eltern/gesuch', $input)->assertSessionHasErrors($field);
        }
        $this->assertSame(0, PlacementWish::query()->count());
        // Namen nie als «old input» in der Sitzung (Auflage 2034)
        $this->post('/eltern/gesuch', ['kind' => 'falsch', 'named_person' => 'Lia Beispielfreundin', 'teacher_name' => 'Muster', 'reason_code' => 'other']);
        $this->assertSame(['kind' => 'falsch'], session()->getOldInput());
    }

    public function test_nach_der_frist_verraet_die_loeschung_keine_zuordnung(): void
    {
        $target = TransitionStudent::query()->whereKeyNot($this->student->id)->firstOrFail();
        $this->parentWish(['named_person' => null, 'target_student_id' => $target->id]);
        $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster']);
        $this->signInParent();
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 2));
        $this->round->forceFill(['placement_requests_due_on' => now()->subDay()->toDateString()])->save();
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 1)->where('wishes.0.kind', 'with_teacher'));
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.wishes.count', 1));
    }

    public function test_frist_gilt_bis_ende_des_tages_und_ohne_frist_geschlossen(): void
    {
        $due = CarbonImmutable::parse($this->round->placement_requests_due_on?->toDateString(), 'Europe/Zurich');
        $wish = $this->parentWish();
        $student = $this->student->fresh();
        $this->assertInstanceOf(TransitionStudent::class, $student);
        $this->travelTo($due->setTime(23, 30));
        $this->assertTrue(ParentWishes::open($student));
        $this->travelTo($due->addDay()->setTime(0, 5));
        $this->assertFalse(ParentWishes::open($student));
        $this->travelBack();

        $this->signInParent();
        foreach ([now()->subDay()->toDateString(), null] as $date) {
            $this->round->forceFill(['placement_requests_due_on' => $date])->save();
            $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $page) => $page->where('open', false)->where('wishes', [])->where('houses', []));
            $this->post('/eltern/gesuch', ['kind' => 'with_teacher', 'teacher_name' => 'Muster'])->assertSessionHasErrors('wish');
            $this->delete('/eltern/gesuch/'.$wish->id)->assertSessionHasErrors('wish');
        }
        $this->assertSame(1, PlacementWish::query()->count());
    }

    public function test_gesuch_der_anderen_person_bleibt_unsichtbar(): void
    {
        $father = $this->parentWish(['submitted_by_guardian_id' => $this->father->id]);
        $school = $this->parentWish(['source' => PlacementWish::SOURCE_SCHOOL, 'submitted_by_guardian_id' => null, 'kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster']);
        $this->signInParent();
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $page) => $page->where('wishes', []));
        foreach ([$father, $school] as $wish) {
            $this->delete('/eltern/gesuch/'.$wish->id)->assertNotFound();
        }
        // dieselbe Art gleichzeitig möglich, je Person eine
        $this->post('/eltern/gesuch', ['kind' => 'with_student', 'named_person' => 'Lia Beispielfreundin'])->assertSessionHasNoErrors();
        $this->assertSame(3, PlacementWish::query()->count());
    }

    public function test_ohne_elternzugang_keine_eingabe(): void
    {
        $this->signInParent();
        ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->update(['no_access_at' => now()]);
        $this->post('/eltern/gesuch', ['kind' => 'with_teacher', 'teacher_name' => 'Muster'])->assertRedirect('/eltern/abgemeldet');
        $this->assertSame(0, PlacementWish::query()->count());
    }

    public function test_verwaltung_ordnet_zu_und_der_name_wird_geleert(): void
    {
        $wish = $this->parentWish();
        $target = TransitionStudent::query()->whereKeyNot($this->student->id)->firstOrFail();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wishes.0.unassigned', true)->where('wishes.0.from_parents', true)
            ->where('wishes.0.detail', 'Lia Beispielfreundin')->where('wishes.0.source_label', 'Elternzugang'));
        // Art und übrige Angaben bleiben, wie die Eltern sie gestellt haben
        $this->put('/verwaltung/wuensche/'.$wish->id, ['lock_version' => $wish->lock_version, 'kind' => 'with_teacher', 'teacher_name' => 'Muster', 'target_student_id' => $target->id])
            ->assertSessionHasNoErrors();
        $wish->refresh();
        $this->assertSame(['with_student', $target->id, null, null, PlacementWish::SOURCE_PARENT],
            [$wish->kind, $wish->target_student_id, $wish->named_person, $wish->teacher_name, $wish->source]);
        $this->assertSame(1, DB::table('security_events')->where('action', 'placement_wish.assigned')->count());

        $teacher = $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster']);
        $this->put('/verwaltung/wuensche/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'kind' => 'with_teacher', 'teacher_name' => 'Anders'])
            ->assertSessionHasErrors('wish');
    }

    public function test_nicht_mit_kind_auch_ohne_zuordnung_nur_mit_recht(): void
    {
        $wish = $this->parentWish(['kind' => 'not_with_student']);
        $this->signIn('secretariat');
        $response = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche')->assertOk();
        $this->assertStringNotContainsString('Beispielfreundin', (string) json_encode($response->viewData('page')['props']));
        $this->put('/verwaltung/wuensche/'.$wish->id, ['lock_version' => $wish->lock_version])->assertNotFound();
    }

    public function test_verwaltung_erfasst_gesuch_aus_einer_email(): void
    {
        $this->signIn('secretariat');
        $url = '/verwaltung/kinder/'.$this->student->id.'/wuensche';
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => 'Muster', 'source' => 'email'])->assertSessionHasErrors('received_on');
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => 'Muster', 'source' => 'parent'])->assertSessionHasErrors('source');
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => 'Muster', 'source' => 'email', 'reason_code' => 'school_route', 'received_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $wish = PlacementWish::query()->sole();
        $this->assertSame(['email', 'school_route'], [$wish->source, $wish->reason_code]);
        // zurück auf «Gespräch, Telefon oder Brief»: ohne Grund
        $this->put('/verwaltung/wuensche/'.$wish->id, ['lock_version' => $wish->lock_version, 'kind' => 'with_teacher', 'teacher_name' => 'Muster', 'source' => 'school', 'reason_code' => 'school_route'])
            ->assertSessionHasNoErrors();
        $wish->refresh();
        $this->assertSame(['school', null], [$wish->source, $wish->reason_code]);
    }

    public function test_klassenlehrperson_sieht_nur_dass_ein_gesuch_eingegangen_ist(): void
    {
        $props = fn (): array => \App\Http\Controllers\Uebertritt\WishController::props($this->student);
        // was die Verwaltung aus einem Gespräch erfasst, bleibt unsichtbar
        $this->parentWish(['source' => PlacementWish::SOURCE_SCHOOL, 'kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster', 'submitted_by_guardian_id' => null]);
        $this->assertNull($props()['direct']);

        $this->parentWish(['kind' => 'not_with_student', 'received_on' => '2027-03-02']);
        $this->parentWish(['received_on' => '2027-03-09', 'reason_code' => 'friendship']);
        $this->assertSame([], $props()['items']);
        // nur das jüngste Datum: weder Art, Name, Grund noch Anzahl
        $this->assertSame(['received_on' => '2027-03-09'], $props()['direct']);
        $this->assertStringNotContainsString('Lia', (string) json_encode($props()));

        PlacementWish::query()->where('source', PlacementWish::SOURCE_PARENT)->delete();
        $this->assertNull($props()['direct']);
        // aus einer E-Mail an die Verwaltung ebenso
        $this->parentWish(['source' => PlacementWish::SOURCE_EMAIL, 'kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Muster', 'submitted_by_guardian_id' => null, 'received_on' => '2027-03-04']);
        $this->assertSame(['received_on' => '2027-03-04'], $props()['direct']);
        // nach dem Abschluss entfällt der Zweck
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        $this->student->refresh();
        $this->assertNull($props()['direct']);
    }

    public function test_nicht_zugeordnete_namen_werden_nach_30_tagen_geloescht(): void
    {
        $open = $this->parentWish();
        $target = TransitionStudent::query()->whereKeyNot($this->student->id)->firstOrFail();
        $assigned = $this->parentWish(['kind' => 'not_with_student', 'named_person' => null, 'target_student_id' => $target->id]);
        $this->round->refresh();
        $due = RetentionDates::unassignedWishesDue($this->round);
        $this->assertSame(now()->addDays(36)->toDateString(), $due->toDateString());
        $category = new WishesCategory;
        $this->assertSame(0, $category->process($this->round, $due->subMinute(), true)->deleted);
        $this->assertSame(1, $category->process($this->round, $due, false)->deleted);
        $this->assertSame(1, $category->process($this->round, $due, true)->deleted);
        $this->assertFalse(PlacementWish::query()->whereKey($open->id)->exists());
        $this->assertTrue(PlacementWish::query()->whereKey($assigned->id)->exists());
        $this->assertSame(1, $category->process($this->round, RetentionDates::roundDue($this->round), true)->deleted);
    }

    public function test_auskunft_zeigt_das_gesuch_der_anderen_person_nur_als_hinweis(): void
    {
        $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Lehrperson Mutter']);
        $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Lehrperson Vater', 'submitted_by_guardian_id' => $this->father->id]);
        $this->parentWish(['kind' => 'with_student', 'submitted_by_guardian_id' => null]);
        $this->parentWish(['kind' => 'with_teacher', 'named_person' => null, 'teacher_name' => 'Lehrperson Mail', 'source' => PlacementWish::SOURCE_EMAIL, 'submitted_by_guardian_id' => null]);
        $user = $this->signIn('admin');
        $report = (string) json_encode(SubjectAccessReport::forStudent($user, $this->student, 'guardian_'.$this->mother->position, 'AZ-1', true), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Lehrperson Mutter', $report);
        $this->assertStringContainsString('Weiteres Gesuch vorhanden', $report);
        $this->assertStringNotContainsString('Lehrperson Vater', $report);
        $this->assertStringNotContainsString('Beispielfreundin', $report);
        $this->assertStringNotContainsString('Lehrperson Mail', $report);
        $child = (string) json_encode(SubjectAccessReport::forStudent($user, $this->student, 'student', 'AZ-2', true), JSON_UNESCAPED_UNICODE);
        foreach (['Lehrperson Mutter', 'Lehrperson Vater', 'Lehrperson Mail'] as $value) {
            $this->assertStringNotContainsString($value, $child);
        }
    }

    public function test_datenbank_erzwingt_regeln_und_migration_laesst_sich_zurueckbauen(): void
    {
        $target = TransitionStudent::query()->whereKeyNot($this->student->id)->firstOrFail();
        foreach ([
            ['named_person' => null],
            ['target_student_id' => $target->id],
            ['source' => 'school', 'submitted_by_guardian_id' => null],
            ['kind' => 'not_with_student', 'reason_code' => 'siblings'],
            ['reason_code' => 'frei'],
            ['reason_note' => 'ohne Grund'],
            ['kind' => 'not_with_student', 'reason_note' => 'Text'],
        ] as $values) {
            try {
                DB::transaction(fn () => $this->parentWish($values));
                $this->fail('Regel fehlt: '.json_encode($values));
            } catch (QueryException) {
                $this->assertSame(0, PlacementWish::query()->count());
            }
        }
        $wish = $this->parentWish();
        try {
            DB::transaction(fn () => $this->parentWish());
            $this->fail('Zweites Gesuch derselben Art');
        } catch (QueryException) {
            $this->assertSame(1, PlacementWish::query()->count());
        }
        // Person gelöscht: Gesuch bleibt ohne Verweis
        DB::table('transition_guardians')->where('id', $this->mother->id)->delete();
        $this->assertNull($wish->fresh()?->submitted_by_guardian_id);

        /** @var Migration $note */
        $note = require base_path('database/migrations/2026_12_28_100000_add_reason_note_to_placement_wishes.php');
        $note->down();
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_28_000100_add_parent_requests_to_placement_wishes.php');
        try {
            $migration->down();
            $this->fail('Rückbau trotz Gesuchen');
        } catch (RuntimeException) {
            $wish->delete();
        }
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('placement_wishes', 'named_person'));
        $migration->up();
        $this->assertTrue($this->parentWish(['submitted_by_guardian_id' => $this->father->id])->exists);
    }
}
