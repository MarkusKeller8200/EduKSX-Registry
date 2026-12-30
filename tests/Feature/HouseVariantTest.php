<?php

namespace Tests\Feature;

use App\Models\CareerClassAssignment;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\Learner;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Varianten und Vorschlag je Schulhaus (#801, U161; Auflagen 2464–2469). Nur erfundene Daten.
 *
 * Anna bis Fynn gehören nach der Regel ins Schulhaus Ahorn (A), Frieda ins Schulhaus Birke (B), Gian in keines.
 */
final class HouseVariantTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    private TransitionStudent $foreign;

    private TransitionStudent $homeless;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
        $this->withoutVite();
        $this->foreign = $this->placedStudent('Fremdenkind', 'Frieda', 'A');
        $this->homeless = $this->placedStudent('Ohnehaus', 'Gian', 'A');
        foreach ([[$this->foreign, '6f'], [$this->homeless, '6g']] as [$student, $name]) {
            $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => $name]);
            $student->forceFill(['transition_class_id' => $class->id, 'sending_municipality_id' => $class->sending_municipality_id])->save();
            if ($student === $this->foreign) {
                $this->rule($class, $this->houseB);
            }
        }
        $this->rule($this->primaryClass, $this->houseA);
    }

    private function rule(TransitionClass $class, SecondarySchoolHouse $house): void
    {
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $class->sending_school_id, 'secondary_school_house_id' => $house->id])->save();
    }

    private function schoolHead(SecondarySchoolHouse ...$houses): User
    {
        $this->flushSession();
        $user = $this->signIn('school_head');
        foreach ($houses as $house) {
            (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();
        }

        return $user;
    }

    private function variant(?SecondarySchoolHouse $house, string $origin = 'empty'): ClassAssignmentVariant
    {
        return app(ClassAssignmentVariants::class)->create($this->round, $origin, User::factory()->role('admin')->create(), $house?->id);
    }

    /** @param  list<TransitionStudent>  $students */
    private function place(array $students, SecondarySchoolHouse $house, ?SecondaryClass $class): void
    {
        app(ClassAssignmentService::class)->assign($this->round, $this->versionsOf($students), $house->id, $class?->id, User::factory()->role('admin')->create());
    }

    private function url(ClassAssignmentVariant $variant, string $action = ''): string
    {
        return '/verwaltung/klassenvarianten/'.$variant->id.$action;
    }

    private function moveIn(ClassAssignmentVariant $variant, TransitionStudent $student, ?SecondarySchoolHouse $house, ?SecondaryClass $class): TestResponse
    {
        return $this->post($this->url($variant, '/verschieben'), ['lock_version' => $variant->fresh()?->lock_version, 'moves' => [
            $student->id => ['version' => null, 'house_id' => $house?->id, 'class_id' => $class?->id],
        ]]);
    }

    /** Übernehmen mit genau dem, was die Vergleichsseite zeigt */
    private function adopt(ClassAssignmentVariant $variant): TestResponse
    {
        $rows = collect($this->rows($this->assignmentUrl('/varianten?schulhaus='.$variant->secondary_school_house_id)));

        return $this->post($this->url($variant, '/uebernehmen'), [
            'lock_version' => $variant->fresh()?->lock_version, 'confirmed' => true,
            'versions' => $rows->pluck('lock_version', 'id')->all(), 'eligible' => $rows->where('eligible', true)->pluck('id')->values()->all(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $url): array
    {
        return $this->get($url)->assertOk()->viewData('page')['props']['students'];
    }

    /** @return array{0: string|null, 1: string|null} */
    private function placeOf(TransitionStudent $student): array
    {
        $assignment = $student->classAssignment()->first();

        return [$assignment?->secondary_school_house_id, $assignment?->secondary_class_id];
    }

    private function draftOf(ClassAssignmentVariant $variant, TransitionStudent $student): ?ClassAssignmentVariantPlace
    {
        return ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $variant->id)->where('transition_student_id', $student->id)->first();
    }

    public function test_schulleitung_legt_eine_variante_fuer_ihr_schulhaus_an(): void
    {
        $this->place([$this->foreign], $this->houseB, $this->class2a);
        $this->place([$this->kids['Anna']], $this->houseA, $this->class1a);
        $this->schoolHead($this->houseA);
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'current'])->assertSessionHasNoErrors()->assertRedirect();
        $variant = ClassAssignmentVariant::query()->sole();
        $this->assertSame($this->houseA->id, $variant->secondary_school_house_id);
        $this->assertSame([$this->kids['Anna']->id], $variant->places()->pluck('transition_student_id')->all());
        $this->assertSame(1, DB::table('security_events')->where('action', 'class_assignment.variant_created')->where('details->house_id', $this->houseA->id)->count());

        foreach (['/planer?variante='.$variant->id, '/varianten'] as $page) {
            $response = $this->get($this->assignmentUrl($page))->assertInertia(fn (AssertableInertia $p) => $p->has('students', 7)->has('houses', 1)
                ->where('houses.0.id', $this->houseA->id)->where('houses.0.elsewhere', null)->has('variants', 1)->where('variants.0.house.name', 'Schulhaus Ahorn'));
            foreach ([$this->foreign->id, 'Fremdenkind', $this->class2a->id] as $hidden) {
                $this->assertStringNotContainsString($hidden, (string) $response->getContent(), $page);
            }
        }
        // auch das Leseprotokoll nennt nur gelieferte Kinder
        $this->assertSame(0, DB::table('security_events')->where('action', 'like', '%read%')->where('details', 'like', '%'.$this->foreign->id.'%')->count());
    }

    public function test_variante_wirkt_erst_mit_der_uebernahme_und_nur_im_schulhaus(): void
    {
        [$anna, $ben] = [$this->kids['Anna'], $this->kids['Ben']];
        $this->place([$this->foreign], $this->houseB, $this->class2a);
        $this->place([$anna], $this->houseA, $this->class1a);
        $this->schoolHead($this->houseA);
        $variant = $this->variant($this->houseA);
        $this->moveIn($variant, $ben, $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        $this->moveIn($variant, $this->homeless, $this->houseA, $this->class1b)->assertSessionHasNoErrors();
        $this->assertSame([null, null], $this->placeOf($ben));

        $this->adopt($variant)->assertSessionHasNoErrors();
        $this->assertSame([$this->houseA->id, $this->class1a->id], $this->placeOf($ben));
        $this->assertSame([$this->houseA->id, $this->class1b->id], $this->placeOf($this->homeless));
        // ohne Platz in der Variante: bleibt im Schulhaus, nur ohne Klasse
        $this->assertSame([$this->houseA->id, null], $this->placeOf($anna));
        // nicht eingeteilt bleibt nicht eingeteilt, das andere Schulhaus bleibt unberührt
        $this->assertSame([null, null], $this->placeOf($this->kids['Cleo']));
        $this->assertSame([$this->houseB->id, $this->class2a->id], $this->placeOf($this->foreign));
    }

    public function test_fremde_varianten_wie_unbekannt(): void
    {
        $whole = $this->variant(null);
        $other = $this->variant($this->houseB);
        $this->schoolHead($this->houseA);
        foreach ([$whole, $other] as $variant) {
            $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertNotFound();
            $this->post($this->url($variant, '/verschieben'))->assertNotFound();
            $this->post($this->url($variant, '/uebernehmen'))->assertNotFound();
            $this->delete($this->url($variant))->assertNotFound();
            $this->assertSame(4, DB::table('security_events')->where('action', 'access.foreign_house')->where('details->variant_id', $variant->id)->count());
        }
        $this->get($this->assignmentUrl('/varianten?schulhaus='.$this->houseB->id))->assertNotFound();
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty', 'house_id' => $this->houseB->id])->assertForbidden();
        foreach (['/planer', '/varianten'] as $page) {
            $this->get($this->assignmentUrl($page))->assertInertia(fn (AssertableInertia $p) => $p->where('variants', [])->where('variant_count', 0));
        }
        $this->assertSame(2, ClassAssignmentVariant::query()->count());
    }

    public function test_zwei_schulhaeuser_mit_auswahl_und_eigenen_buchstaben(): void
    {
        $this->variant(null);
        $this->schoolHead($this->houseA, $this->houseB);
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty'])->assertForbidden();
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty', 'house_id' => $this->houseA->id])->assertSessionHasNoErrors();
        }
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty', 'house_id' => $this->houseA->id])->assertSessionHasErrors();
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty', 'house_id' => $this->houseB->id])->assertSessionHasNoErrors();
        $this->assertSame(['A'], ClassAssignmentVariant::query()->where('secondary_school_house_id', $this->houseB->id)->pluck('label')->all());
        $this->get($this->assignmentUrl('/varianten?schulhaus='.$this->houseB->id))->assertInertia(fn (AssertableInertia $p) => $p->has('variants', 1)->has('scopes', 2)
            ->where('scope', $this->houseB->id)->where('students', fn ($rows): bool => collect($rows)->pluck('given_name')->sort()->values()->all() === ['Frieda', 'Gian']));
    }

    public function test_ziele_nur_im_schulhaus_auch_fuer_die_verwaltung(): void
    {
        $variant = $this->variant($this->houseA);
        $elsewhere = ['house_id' => ClassAssignmentVariants::ELSEWHERE];
        foreach (['head', 'admin'] as $who) {
            $who === 'head' ? $this->schoolHead($this->houseA) : $this->signIn('admin');
            $this->moveIn($variant, $this->kids['Anna'], $this->houseB, null)->assertSessionHasErrors($elsewhere);
            $this->moveIn($variant, $this->kids['Anna'], $this->houseB, $this->class2a)->assertSessionHasErrors();
            $this->moveIn($variant, $this->foreign, $this->houseA, $this->class1a)->assertSessionHasErrors('student_ids');
        }
        $this->assertSame(0, $variant->places()->count());
        // nur der Versuch der Schulleitung, nicht jener der Verwaltung
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.foreign_house')->where('details', 'like', '%'.$this->foreign->id.'%')->count());
    }

    public function test_verwaltung_sieht_mit_und_uebernimmt_nach_denselben_regeln(): void
    {
        $this->place([$this->foreign], $this->houseB, $this->class2a);
        $this->place([$this->kids['Anna']], $this->houseA, $this->class1a);
        $this->variant(null);
        $variant = $this->variant($this->houseA);
        $this->signIn('admin');
        $this->get($this->assignmentUrl('/varianten'))->assertInertia(fn (AssertableInertia $p) => $p->has('variants', 1)->where('variants.0.house', null)->where('scope', null)
            ->has('students', 8)->has('scopes', 2)->where('variant_count', 2));
        $response = $this->get($this->assignmentUrl('/varianten?schulhaus='.$this->houseA->id))->assertInertia(fn (AssertableInertia $p) => $p->has('variants', 1)->has('students', 7)->has('houses', 1));
        $this->assertStringNotContainsString('Fremdenkind', (string) $response->getContent());
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty', 'house_id' => $this->houseA->id])->assertForbidden();

        $this->adopt($variant)->assertSessionHasNoErrors();
        $this->assertSame([$this->houseA->id, null], $this->placeOf($this->kids['Anna']));
        $this->assertSame([$this->houseB->id, $this->class2a->id], $this->placeOf($this->foreign));
        $this->delete($this->url($variant))->assertRedirect($this->assignmentUrl('/varianten?schulhaus='.$this->houseA->id));
        // keine Variante des Schulhauses mehr: ganze Schule statt 404
        $this->get($this->assignmentUrl('/varianten?schulhaus='.$this->houseA->id))->assertInertia(fn (AssertableInertia $p) => $p->where('scope', null)->has('scopes', 1));
    }

    public function test_vorschlag_nur_mit_kindern_und_klassen_des_schulhauses(): void
    {
        // Ben: bewilligter Wunsch in das andere Schulhaus; Gian: bewilligter Wunsch hierher, ohne Regel
        foreach ([[$this->kids['Ben'], $this->houseB], [$this->homeless, $this->houseA]] as [$student, $house]) {
            (new PlacementWish)->forceFill(['transition_student_id' => $student->id, 'kind' => WishKind::SchoolHouse->value, 'secondary_school_house_id' => $house->id,
                'source' => PlacementWish::SOURCE_SCHOOL, 'outcome' => WishOutcome::Considered->value])->save();
        }
        $unknown = $this->placedStudent('Ohnehaus', 'Hanna', 'A');
        $unknown->forceFill(['transition_class_id' => $this->homeless->transition_class_id, 'sending_municipality_id' => $this->homeless->sending_municipality_id])->save();
        $this->schoolHead($this->houseA);
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'suggestion'])->assertSessionHasNoErrors();
        $variant = ClassAssignmentVariant::query()->sole();
        $placed = $variant->places()->pluck('transition_student_id')->all();
        $this->assertEqualsCanonicalizing(array_column([$this->kids['Anna'], $this->kids['Cleo'], $this->kids['Dario'], $this->kids['Elin'], $this->kids['Fynn'], $this->homeless], 'id'), $placed);
        $this->assertSame([], array_diff($variant->places()->pluck('secondary_class_id')->all(), [$this->class1a->id, $this->class1b->id]));
    }

    public function test_wunschkind_eines_anderen_schulhauses_ohne_name(): void
    {
        (new PlacementWish)->forceFill(['transition_student_id' => $this->kids['Anna']->id, 'kind' => WishKind::WithStudent->value, 'target_student_id' => $this->foreign->id, 'source' => PlacementWish::SOURCE_SCHOOL])->save();
        $variant = $this->variant($this->houseA);
        foreach (['head', 'admin'] as $who) {
            $who === 'head' ? $this->schoolHead($this->houseA) : $this->signIn('admin');
            foreach (['/planer?variante='.$variant->id, '/varianten?schulhaus='.$this->houseA->id] as $page) {
                $response = $this->get($this->assignmentUrl($page))->assertInertia(fn (AssertableInertia $p) => $p
                    ->where('students.0.wishes.0.detail', 'Kind eines anderen Schulhauses')->where('students.0.wishes.0.target_student_id', null));
                $this->assertStringNotContainsString('Fremdenkind', (string) $response->getContent());
                $this->assertStringNotContainsString($this->foreign->id, (string) $response->getContent());
            }
        }
    }

    public function test_wechsel_nimmt_das_kind_aus_der_variante_und_nennt_nur_die_anzahl(): void
    {
        [$anna, $ben] = [$this->kids['Anna'], $this->kids['Ben']];
        $variant = $this->variant($this->houseA);
        $whole = $this->variant(null);
        $this->schoolHead($this->houseA);
        $this->moveIn($variant, $anna, $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        $this->moveIn($variant, $ben, $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        $version = (int) $variant->fresh()?->lock_version;

        $this->place([$anna], $this->houseB, null);
        $this->assertNull($this->draftOf($variant, $anna));
        $this->assertNotNull($this->draftOf($variant, $ben));
        $this->assertSame([1, $version + 1], [$variant->fresh()?->left_count, $variant->fresh()?->lock_version]);
        $this->assertSame(0, $whole->fresh()?->left_count);
        $response = $this->get($this->assignmentUrl('/varianten'))->assertInertia(fn (AssertableInertia $p) => $p->where('variants.0.left', 1)->where('variants.0.dropped', []));
        $this->assertStringNotContainsString($anna->id, (string) $response->getContent());

        $this->moveIn($variant, $ben, null, null)->assertSessionHasNoErrors();
        $this->assertSame(0, $variant->fresh()?->left_count);
    }

    public function test_geaenderte_regel_nimmt_kinder_aus_der_variante(): void
    {
        $variant = $this->variant($this->houseA);
        $this->signIn('admin');
        $this->moveIn($variant, $this->kids['Anna'], $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        app(SecondaryHouseRules::class)->save($this->round, [$this->primaryClass->sending_school_id => $this->houseB->id]);
        $this->assertNull($this->draftOf($variant, $this->kids['Anna']));
        $this->assertSame(1, $variant->fresh()?->left_count);
    }

    public function test_wechsel_in_der_schullaufbahn_zaehlt_und_geht_beim_naechsten_speichern(): void
    {
        [$anna, $ben] = [$this->kids['Anna'], $this->kids['Ben']];
        $variant = $this->variant($this->houseA);
        $this->signIn('admin');
        $this->moveIn($variant, $anna, $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        $learner = Learner::factory()->create();
        $anna->forceFill(['learner_id' => $learner->id])->save();
        (new CareerClassAssignment)->forceFill(['learner_id' => $learner->id, 'school_year_start' => 2026, 'starts_on' => '2026-08-01', 'secondary_school_house_id' => $this->houseB->id, 'school_house_name' => 'Schulhaus Birke'])->save();
        $this->get($this->assignmentUrl('/varianten?schulhaus='.$this->houseA->id))->assertInertia(fn (AssertableInertia $p) => $p->where('variants.0.left', 1)->where('variants.0.dropped', []));
        $this->moveIn($variant, $ben, $this->houseA, $this->class1a)->assertSessionHasNoErrors();
        $this->assertNull($this->draftOf($variant, $anna));
        $this->assertNotNull($this->draftOf($variant, $ben));
    }

    public function test_uebernehmen_mit_veralteter_liste_abgelehnt(): void
    {
        $variant = $this->variant($this->houseA);
        $this->schoolHead($this->houseA);
        $rows = collect($this->rows($this->assignmentUrl('/varianten')));
        $this->place([$this->kids['Anna']], $this->houseB, null);
        $this->post($this->url($variant, '/uebernehmen'), ['lock_version' => $variant->fresh()?->lock_version, 'confirmed' => true,
            'versions' => $rows->pluck('lock_version', 'id')->all(), 'eligible' => $rows->where('eligible', true)->pluck('id')->values()->all()])->assertSessionHasErrors(['versions' => ClassAssignmentService::STALE]);
        $this->assertSame([$this->houseB->id, null], $this->placeOf($this->kids['Anna']));
    }

    public function test_migration_zurueck_nur_ohne_varianten_eines_schulhauses(): void
    {
        $this->variant($this->houseA);
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_30_130000_add_house_to_class_assignment_variants.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}
