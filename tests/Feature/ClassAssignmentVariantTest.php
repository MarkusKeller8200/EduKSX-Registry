<?php

namespace Tests\Feature;

use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Support\Organization;
use App\Transition\ClassAssignment\AssignmentSuggestion;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\WishOutcome;
use App\Transition\ReadLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Visuelle Einteilung, Varianten und Vorschlag (#756, #757, #742, U98; Auflagen 2050–2067). Nur erfundene Daten.
 */
final class ClassAssignmentVariantTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    /**
     * @param  array<string, array{0: string|null, 1: string|null}>  $targets  Vorname → [Schulhaus, Klasse]
     * @return array<string, array{version: int|null, house_id: string|null, class_id: string|null}>
     */
    private function moves(array $targets): array
    {
        $moves = [];
        foreach ($targets as $name => [$house, $class]) {
            $student = $this->kids[$name];
            $moves[$student->id] = ['version' => $student->classAssignment()->first()?->lock_version, 'house_id' => $house, 'class_id' => $class];
        }

        return $moves;
    }

    /** @param  array<string, array{0: string|null, 1: string|null}>  $targets */
    private function move(array $targets): TestResponse
    {
        return $this->post($this->assignmentUrl('/verschieben'), ['moves' => $this->moves($targets)]);
    }

    private function variant(string $origin = 'empty'): ClassAssignmentVariant
    {
        $this->post($this->assignmentUrl('/varianten'), ['origin' => $origin])->assertSessionHasNoErrors();

        return ClassAssignmentVariant::query()->where('transition_round_id', $this->round->id)->orderByDesc('label')->firstOrFail();
    }

    /** @param  array<string, array{0: string|null, 1: string|null}>  $targets */
    private function moveIn(ClassAssignmentVariant $variant, array $targets, ?int $lockVersion = null): TestResponse
    {
        return $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/verschieben', [
            'lock_version' => $lockVersion ?? $variant->fresh()?->lock_version, 'moves' => $this->moves($targets),
        ]);
    }

    private function adopt(ClassAssignmentVariant $variant, ?int $lockVersion = null): TestResponse
    {
        return $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/uebernehmen', [
            'lock_version' => $lockVersion ?? $variant->fresh()?->lock_version, 'versions' => $this->versionsOf(array_values($this->kids)), 'eligible' => $this->eligible(), 'confirmed' => true,
        ]);
    }

    /** @return list<string> */
    private function eligible(): array
    {
        return array_values(TransitionStudent::query()->whereIn('id', array_column($this->kids, 'id'))->whereNull('not_entering_at')->get()
            ->filter(fn (TransitionStudent $s): bool => EffectivePlacement::of($s) !== null)->pluck('id')->all());
    }

    private function classOf(string $name): ?string
    {
        return $this->kids[$name]->classAssignment()->first()?->secondary_class_id;
    }

    /** @param  array<string, mixed>  $values */
    private function wish(string $child, string $kind, array $values): void
    {
        (new PlacementWish)->forceFill($values + ['transition_student_id' => $this->kids[$child]->id, 'kind' => $kind])->save();
    }

    public function test_nur_mit_beiden_rechten(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->flushSession();
            $this->signIn($role);
            $this->get($this->assignmentUrl('/planer'))->assertForbidden();
            $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertForbidden();
            $this->get($this->assignmentUrl('/varianten'))->assertForbidden();
            $this->move(['Anna' => [$this->houseA->id, null]])->assertForbidden();
            $this->post($this->assignmentUrl('/varianten'), ['origin' => 'suggestion'])->assertForbidden();
            $this->moveIn($variant, ['Anna' => [$this->houseA->id, null]])->assertForbidden();
            $this->adopt($variant)->assertForbidden();
            $this->delete('/verwaltung/klassenvarianten/'.$variant->id)->assertForbidden();
        }
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
        $this->assertSame(1, ClassAssignmentVariant::query()->count());
    }

    public function test_verschieben_speichert_mehrere_ziele_zusammen_oder_gar_nicht(): void
    {
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id], 'Ben' => [$this->houseB->id, $this->class2a->id], 'Cleo' => [$this->houseA->id, null]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', '3 Lernende eingeteilt.');
        $this->assertSame([$this->class1a->id, $this->class2a->id, null], [$this->classOf('Anna'), $this->classOf('Ben'), $this->classOf('Cleo')]);

        // Umteilen, entfernen und eine Abweichung in einem Schritt
        $this->move(['Anna' => [$this->houseB->id, $this->class2a->id], 'Ben' => [$this->houseA->id, $this->class1b->id], 'Cleo' => [null, null]])
            ->assertSessionHas('status', '2 Lernende eingeteilt, bei 1 Lernenden die Einteilung entfernt. Achtung: Bei 1 Lernenden passt die Abteilung nicht zur Abteilung der Klasse (gespeichert).');
        $this->assertSame(2, SecondaryClassAssignment::query()->count());

        // Klasse im falschen Schulhaus: nichts wird gespeichert
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id], 'Dario' => [$this->houseA->id, $this->class2a->id]])->assertSessionHasErrors();
        $this->assertSame($this->class2a->id, $this->classOf('Anna'));
        $this->assertNull($this->classOf('Dario'));

        // veralteter Stand
        $moves = $this->moves(['Anna' => [$this->houseA->id, $this->class1a->id], 'Elin' => [$this->houseA->id, null]]);
        $moves[$this->kids['Anna']->id]['version'] = 99;
        $this->post($this->assignmentUrl('/verschieben'), ['moves' => $moves])->assertSessionHasErrors();
        $this->assertSame(2, SecondaryClassAssignment::query()->count());
        $this->post($this->assignmentUrl('/verschieben'), ['moves' => []])->assertSessionHasErrors('moves');
        $this->post($this->assignmentUrl('/verschieben'), ['moves' => ['kein-kind' => ['house_id' => null]]])->assertSessionHasErrors('versions');
    }

    public function test_kind_ohne_massgebende_zuteilung_nicht_verschiebbar(): void
    {
        $this->signIn('admin');
        $moves = [$this->openPlacement->id => ['version' => null, 'house_id' => $this->houseA->id, 'class_id' => null]];
        $this->post($this->assignmentUrl('/verschieben'), ['moves' => $moves])->assertSessionHasErrors();
        $variant = $this->variant();
        $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/verschieben', ['lock_version' => 0, 'moves' => $moves])->assertSessionHasErrors();
        $this->assertSame(0, ClassAssignmentVariantPlace::query()->count());
    }

    public function test_variante_wirkt_erst_mit_der_uebernahme(): void
    {
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id], 'Ben' => [$this->houseA->id, $this->class1a->id]]);
        $variant = $this->variant('current');
        $this->assertSame(['A', 'current', 2], [$variant->label, $variant->origin, $variant->places()->count()]);

        $this->moveIn($variant, ['Anna' => [$this->houseB->id, $this->class2a->id], 'Ben' => [null, null], 'Cleo' => [$this->houseB->id, null]])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->class1a->id, $this->classOf('Anna'));
        $this->assertNull($this->classOf('Cleo'));

        $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/klasseneinteilung-planer')
            ->where('variant.label', 'A')
            ->where('students.0.class_id', $this->class2a->id)
            ->where('students.1.house_id', null)
            ->where('students.2.house_id', $this->houseB->id)->where('students.2.class_id', null));
        $this->get($this->assignmentUrl('/planer'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('variant', null)->has('variants', 1)->where('students.0.class_id', $this->class1a->id));
        $this->get($this->assignmentUrl('/varianten'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/klasseneinteilung-varianten')
            ->where('variants.0.places.'.$this->kids['Anna']->id.'.class_id', $this->class2a->id)
            ->where('students.0.class_id', $this->class1a->id));

        $this->adopt($variant)->assertRedirect($this->assignmentUrl())
            ->assertSessionHas('status', 'Variante A übernommen. 2 Lernende eingeteilt, bei 1 Lernenden die Einteilung entfernt.');
        $this->assertSame([$this->class2a->id, null, null], [$this->classOf('Anna'), $this->classOf('Ben'), $this->classOf('Cleo')]);
        $this->assertSame($this->houseB->id, $this->kids['Cleo']->classAssignment()->first()?->secondary_school_house_id);
        // nochmals: nichts zu ändern
        $this->adopt($variant)->assertSessionHas('status', 'Variante A übernommen. Keine Änderung: Die Einteilung war bereits so gespeichert.');

        $log = DB::table('security_events')->where('action', 'like', 'class_assignment.%')->pluck('action')->all();
        foreach (['class_assignment.moved', 'class_assignment.variant_created', 'class_assignment.variant_changed', 'class_assignment.variant_adopted'] as $action) {
            $this->assertContains($action, $log);
        }
        $this->assertStringNotContainsString('Erfundenkind', (string) json_encode(DB::table('security_events')->pluck('details')->all()));
    }

    public function test_uebernehmen_mit_altem_stand_abgelehnt(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->adopt($variant, 0)->assertSessionHasErrors('variant');
        $this->moveIn($variant, ['Ben' => [$this->houseA->id, null]], 0)->assertSessionHasErrors('variant');

        // Die gültige Einteilung wurde inzwischen geändert
        $versions = $this->versionsOf(array_values($this->kids));
        $this->move(['Anna' => [$this->houseB->id, $this->class2a->id]])->assertSessionHasNoErrors();
        $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/uebernehmen', ['lock_version' => $variant->fresh()?->lock_version, 'versions' => $versions])
            ->assertSessionHasErrors();
        $this->assertSame($this->class2a->id, $this->classOf('Anna'));
    }

    public function test_hoechstens_fuenf_varianten_und_freie_buchstaben_wieder_nutzbar(): void
    {
        $this->signIn('admin');
        for ($i = 0; $i < 5; $i++) {
            $this->variant();
        }
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty'])->assertSessionHasErrors('variant');
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'andere'])->assertSessionHasErrors('origin');
        $b = ClassAssignmentVariant::query()->where('label', 'B')->firstOrFail();
        $this->delete('/verwaltung/klassenvarianten/'.$b->id)->assertRedirect($this->assignmentUrl('/varianten'));
        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty'])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'B', 'C', 'D', 'E'], ClassAssignmentVariant::query()->orderBy('label')->pluck('label')->all());
    }

    public function test_abschluss_loescht_alle_varianten_und_sperrt_neue(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]]);
        $this->move(array_fill_keys(array_keys($this->kids), [$this->houseA->id, $this->class1a->id]))->assertSessionHasNoErrors();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('variant_count', 1));
        $this->post($this->assignmentUrl('/abschliessen'), ['lock_version' => $this->round->fresh()?->lock_version])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [ClassAssignmentVariant::query()->count(), ClassAssignmentVariantPlace::query()->count()]);
        $details = (array) json_decode((string) DB::table('security_events')->where('action', 'class_assignment.completed')->value('details'), true);
        $this->assertSame(1, $details['variants_deleted']);

        $this->post($this->assignmentUrl('/varianten'), ['origin' => 'current'])->assertSessionHasErrors('variant');
        $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertNotFound();
    }

    public function test_nicht_eintretend_und_nicht_einzuteilen_verlassen_die_varianten(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, null], 'Ben' => [$this->houseA->id, $this->class1a->id], 'Cleo' => [$this->houseA->id, null]]);
        $before = (int) $variant->fresh()?->lock_version;

        app(NotEnteringService::class)->mark($this->kids['Anna']);
        $this->assertSame(2, $variant->places()->count());
        $this->put('/verwaltung/kinder/'.$this->kids['Ben']->id.'/resultat', ['exit_outcome' => 'sport_school'])->assertSessionHasNoErrors();
        $this->assertSame([$this->kids['Cleo']->id], $variant->places()->pluck('transition_student_id')->all());
        $this->assertSame($before + 2, (int) $variant->fresh()?->lock_version);
    }

    public function test_klasse_mit_entwurf_bleibt_loeschbar_und_erhoeht_den_stand(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseB->id, $this->class2a->id], 'Ben' => [$this->houseB->id, null]]);
        $before = (int) $variant->fresh()?->lock_version;
        $this->delete('/verwaltung/sek-klassen/'.$this->class2a->id.'?lock_version='.$this->class2a->lock_version)->assertSessionHasNoErrors();
        $this->assertSame(1, $variant->places()->count());
        $this->delete('/verwaltung/sek-schulhaeuser/'.$this->houseB->id.'?lock_version='.$this->houseB->lock_version)->assertSessionHasNoErrors();
        $this->assertSame(0, $variant->places()->count());
        $this->assertSame($before + 2, (int) $variant->fresh()?->lock_version);
    }

    public function test_variante_einer_anderen_einschulung_oder_schule_nicht_erreichbar(): void
    {
        $this->signIn('admin');
        $other = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        $this->post('/verwaltung/einschulungen/'.$other->id.'/klasseneinteilung/varianten', ['origin' => 'empty'])->assertSessionHasNoErrors();
        $variant = ClassAssignmentVariant::query()->firstOrFail();
        $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertNotFound();
        $this->get($this->assignmentUrl('/planer?variante=unsinn'))->assertNotFound();

        $foreign = Organization::run('01937a00-0000-7000-8000-0000000000b2', function (): ClassAssignmentVariant {
            $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
            $v = new ClassAssignmentVariant;
            $v->forceFill(['transition_round_id' => $round->id, 'label' => 'A', 'origin' => 'empty'])->save();

            return $v;
        });
        $this->adopt($foreign, 0)->assertNotFound();
        $this->moveIn($foreign, ['Anna' => [$this->houseA->id, null]], 0)->assertNotFound();
        $this->delete('/verwaltung/klassenvarianten/'.$foreign->id)->assertNotFound();
    }

    public function test_vorschlag_haelt_abteilung_plaetze_und_bestehendes_ein(): void
    {
        $this->signIn('admin');
        $this->class1a->update(['division' => 'B', 'capacity' => 2]);
        $this->class1b->update(['capacity' => 1]);
        $this->class2a->update(['division' => 'A', 'capacity' => 5]);
        $this->move(['Anna' => [$this->houseB->id, $this->class2a->id], 'Cleo' => [$this->houseA->id, null]])->assertSessionHasNoErrors();

        $variant = $this->variant('suggestion');
        $places = $variant->places()->get()->keyBy('transition_student_id');
        // eingeteilt bleibt, Schulhaus von Cleo bleibt
        $this->assertSame($this->class2a->id, $places[$this->kids['Anna']->id]->secondary_class_id);
        $this->assertSame($this->class1b->id, $places[$this->kids['Cleo']->id]->secondary_class_id);
        $this->assertSame($this->class2a->id, $places[$this->kids['Elin']->id]->secondary_class_id);
        // drei Kinder der Abteilung B auf zwei Plätze: eines bleibt offen, keines überschreitet die Plätze
        $this->assertSame(2, $places->where('secondary_class_id', $this->class1a->id)->count());
        $this->assertSame(5, $places->count());
        $this->assertFalse($places->has($this->openPlacement->id));
        // wirkt nicht
        $this->assertSame(2, SecondaryClassAssignment::query()->count());
    }

    public function test_vorschlag_beachtet_trennung_regel_und_wuensche_in_dieser_reihenfolge(): void
    {
        foreach ([$this->class1a, $this->class1b, $this->class2a] as $class) {
            $class->update(['division' => null, 'capacity' => 6]);
        }
        $this->wish('Anna', 'not_with_student', ['target_student_id' => $this->kids['Ben']->id]);
        $this->wish('Cleo', 'with_student', ['target_student_id' => $this->kids['Dario']->id]);
        $this->wish('Elin', 'school_house', ['secondary_school_house_id' => $this->houseB->id]);

        $places = AssignmentSuggestion::for($this->round)['places'];
        $of = fn (string $name): ?string => $places[$this->kids[$name]->id]['class_id'] ?? null;
        $this->assertCount(6, $places);
        $this->assertNotSame($of('Anna'), $of('Ben'));
        $this->assertSame($of('Cleo'), $of('Dario'));
        $this->assertSame($this->class2a->id, $of('Elin'));
        $this->assertSame($places, AssignmentSuggestion::for($this->round)['places'], 'gleiche Daten, gleiches Ergebnis');

        // Schulhausregel geht vor den Wunsch nach einem Schulhaus, die Trennung bleibt
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->primaryClass->sending_school_id, 'secondary_school_house_id' => $this->houseA->id])->save();
        $places = AssignmentSuggestion::for($this->round)['places'];
        foreach ($places as $place) {
            $this->assertSame($this->houseA->id, $place['house_id']);
        }
        $this->assertNotSame($of('Anna'), $of('Ben'));

        // hat die Schule den Schulhauswunsch schon berücksichtigt, geht er der Regel vor (#861)
        PlacementWish::query()->where('transition_student_id', $this->kids['Elin']->id)->firstOrFail()->forceFill(['outcome' => WishOutcome::Considered->value])->save();
        $places = AssignmentSuggestion::for($this->round)['places'];
        $this->assertSame($this->class2a->id, $places[$this->kids['Elin']->id]['class_id']);
        $this->assertSame($this->houseA->id, $places[$this->kids['Fynn']->id]['house_id']);

        // die Liste schlägt dasselbe vor
        $this->signIn('admin');
        $rows = [];
        $this->get($this->assignmentUrl())->assertInertia(function (AssertableInertia $page) use (&$rows): void {
            $rows = array_column($page->toArray()['props']['students'], 'suggested_house_id', 'id');
        });
        $this->assertSame([$this->houseB->id, $this->houseA->id], [$rows[$this->kids['Elin']->id], $rows[$this->kids['Fynn']->id]]);

        // dort kein Platz mehr: Es gilt wieder die Regel
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $places = AssignmentSuggestion::for($this->round)['places'];
        $this->assertSame($this->houseA->id, $places[$this->kids['Elin']->id]['house_id']);
    }

    public function test_vorschlag_mischt_nach_geschlecht_ohne_es_auszugeben(): void
    {
        $this->signIn('admin');
        SecondaryClass::query()->whereKey($this->class2a->id)->delete();
        $this->class1a->update(['division' => null, 'capacity' => 3]);
        $this->class1b->update(['division' => null, 'capacity' => 3]);
        foreach (['Anna' => 'female', 'Ben' => 'female', 'Cleo' => 'female', 'Dario' => 'male', 'Elin' => 'male', 'Fynn' => 'male'] as $name => $gender) {
            TransitionStudentDetail::query()->create(['transition_student_id' => $this->kids[$name]->id, 'gender' => $gender]);
        }
        $variant = $this->variant('suggestion');
        $girls = $variant->places()->whereIn('transition_student_id', array_map(fn (string $n): string => $this->kids[$n]->id, ['Anna', 'Ben', 'Cleo']))->get();
        $this->assertEqualsCanonicalizing([1, 2], array_values($girls->countBy('secondary_class_id')->all()));

        // Auflage 2053: Das Geschlecht steht in keiner Antwort
        foreach (['', '/planer', '/planer?variante='.$variant->id, '/varianten', '/uebersicht'] as $page) {
            $content = $this->get($this->assignmentUrl($page))->assertOk()->getContent();
            $this->assertStringNotContainsString('gender', (string) $content, $page);
            $this->assertStringNotContainsString('female', (string) $content, $page);
        }
        $details = (array) json_decode((string) DB::table('security_events')->where('action', 'class_assignment.variant_created')->value('details'), true);
        $this->assertSame([6, true], [$details['suggested'], $details['gender_used']]);
    }

    public function test_leseprotokoll_auf_planer_und_vergleich(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        foreach (['/planer', '/planer?variante='.$variant->id, '/varianten'] as $page) {
            DB::table('security_events')->whereIn('action', [ReadLog::ACTION, ReadLog::ACTION_CLASS_ASSIGNMENTS])->delete();
            $this->get($this->assignmentUrl($page))->assertOk();
            $this->assertSame(1, DB::table('security_events')->where('action', ReadLog::ACTION)->count(), $page);
            $this->assertSame(1, DB::table('security_events')->where('action', ReadLog::ACTION_CLASS_ASSIGNMENTS)->count(), $page);
        }
    }

    public function test_plaetze_in_der_uebersicht_nur_mit_zuteilung_lesen(): void
    {
        $this->class1a->update(['capacity' => 21]);
        $seats = fn (?int $expected) => fn (AssertableInertia $page) => $page->where('houses.0.classes.0.seats', $expected);
        $this->signIn('admin');
        $this->get($this->assignmentUrl('/uebersicht'))->assertInertia($seats(21));
        $this->flushSession();
        $this->signIn('reader');
        $this->get($this->assignmentUrl('/uebersicht'))->assertInertia($seats(null));
    }

    public function test_check_regeln_und_kaskaden(): void
    {
        $variant = new ClassAssignmentVariant;
        $variant->forceFill(['transition_round_id' => $this->round->id, 'label' => 'A', 'origin' => 'empty'])->save();
        $row = fn (TransitionStudent $s, ?string $house, ?string $class): array => [
            'id' => (string) Str::uuid7(), 'organization_id' => $variant->organization_id, 'transition_round_id' => $this->round->id,
            'class_assignment_variant_id' => $variant->id, 'transition_student_id' => $s->id, 'secondary_school_house_id' => $house, 'secondary_class_id' => $class,
        ];
        $rejected = function (string $table, array $values): void {
            try {
                DB::transaction(fn () => DB::table($table)->insert($values));
                $this->fail('nicht abgelehnt: '.json_encode($values));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };
        $anna = $this->kids['Anna'];
        $rejected('class_assignment_variant_places', $row($anna, null, null));
        $rejected('class_assignment_variant_places', $row($anna, $this->houseA->id, $this->class1a->id));
        $foreign = SecondaryClass::factory()->create();
        $rejected('class_assignment_variant_places', $row($anna, null, $foreign->id));
        $base = ['organization_id' => $variant->organization_id, 'transition_round_id' => $this->round->id, 'lock_version' => 0];
        $rejected('class_assignment_variants', $base + ['id' => (string) Str::uuid7(), 'label' => 'F', 'origin' => 'empty']);
        $rejected('class_assignment_variants', $base + ['id' => (string) Str::uuid7(), 'label' => 'A', 'origin' => 'empty']);

        DB::table('class_assignment_variant_places')->insert($row($anna, null, $this->class1a->id));
        $rejected('class_assignment_variant_places', $row($anna, $this->houseA->id, null));
        DB::table('class_assignment_variant_places')->insert($row($this->kids['Ben'], $this->houseA->id, null));
        $this->round->forceDelete();
        $this->assertSame([0, 0], [DB::table('class_assignment_variants')->count(), DB::table('class_assignment_variant_places')->count()]);
    }

    public function test_nur_ein_recht_genuegt_nicht(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $roles = (array) config('eduksx.access.roles.admin');
        foreach (['placement_decisions.read_sensitive', 'class_assignments.write'] as $missing) {
            config(['eduksx.access.roles.admin' => array_values(array_diff($roles, [$missing]))]);
            $this->flushSession();
            $this->signIn('admin');
            $this->get($this->assignmentUrl('/planer'))->assertForbidden();
            $this->get($this->assignmentUrl('/varianten'))->assertForbidden();
            $this->move(['Anna' => [$this->houseA->id, null]])->assertForbidden();
            $this->post($this->assignmentUrl('/varianten'), ['origin' => 'empty'])->assertForbidden();
            $this->moveIn($variant, ['Anna' => [$this->houseA->id, null]])->assertForbidden();
            $this->adopt($variant)->assertForbidden();
            $this->delete('/verwaltung/klassenvarianten/'.$variant->id)->assertForbidden();
        }
        $this->assertSame([0, 1, 0], [SecondaryClassAssignment::query()->count(), ClassAssignmentVariant::query()->count(), ClassAssignmentVariantPlace::query()->count()]);
    }

    /** #756: Entfernen und neu Einteilen legt eine neue Zeile an; auch dann gilt der vorher gelesene Stand nicht mehr. */
    public function test_entfernt_und_neu_eingeteilt_gilt_als_geaenderter_stand(): void
    {
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $seen = $this->moves(['Anna' => [$this->houseA->id, $this->class1b->id]]);

        // eine andere Person entfernt Anna und teilt sie anders ein
        $this->move(['Anna' => [null, null]])->assertSessionHasNoErrors();
        $this->move(['Anna' => [$this->houseB->id, $this->class2a->id]])->assertSessionHasNoErrors();

        $this->post($this->assignmentUrl('/verschieben'), ['moves' => $seen]);
        $this->assertSame($this->class2a->id, $this->classOf('Anna'), 'die neuere Einteilung wurde still überschrieben');
    }

    public function test_klasse_ohne_schulhaus_entfernt_die_einteilung_nicht(): void
    {
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->move(['Anna' => [null, $this->class2a->id]])->assertSessionHasErrors('moves.'.$this->kids['Anna']->id.'.house_id');
        $this->assertSame($this->class1a->id, $this->classOf('Anna'));
    }

    public function test_variante_mit_ungueltigem_ziel_bleibt_ganz_unveraendert(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $before = $variant->fresh()?->lock_version;
        // Klasse 2a gehört zum anderen Schulhaus: auch Anna bleibt, wo sie ist
        $this->moveIn($variant, ['Anna' => [$this->houseB->id, null], 'Ben' => [$this->houseA->id, $this->class2a->id]])->assertSessionHasErrors('class_id');
        $this->assertSame([[$this->kids['Anna']->id, $this->class1a->id]], $variant->places()->get()->map(fn (ClassAssignmentVariantPlace $p): array => [$p->transition_student_id, $p->secondary_class_id])->all());
        $this->assertSame($before, $variant->fresh()?->lock_version);
    }

    public function test_uebernehmen_ist_alles_oder_nichts(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id], 'Ben' => [$this->houseB->id, $this->class2a->id]])->assertSessionHasNoErrors();
        // Schulhaus nach dem Entwurf archiviert: nimmt niemanden mehr auf
        $this->houseB->forceFill(['archived_at' => now()])->save();
        $this->adopt($variant)->assertSessionHasErrors('house_id');
        $this->assertSame(0, SecondaryClassAssignment::query()->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'class_assignment.variant_adopted')->count());
    }

    public function test_uebernehmen_abgelehnt_wenn_inzwischen_jemand_neu_eingeteilt_wurde(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $versions = $this->versionsOf(array_values($this->kids));
        // Cleo steht in der Variante als «nicht eingeteilt» und wird inzwischen eingeteilt
        $this->move(['Cleo' => [$this->houseB->id, $this->class2a->id]])->assertSessionHasNoErrors();
        $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/uebernehmen', ['lock_version' => $variant->fresh()?->lock_version, 'versions' => $versions, 'eligible' => $this->eligible(), 'confirmed' => true])
            ->assertSessionHasErrors('versions');
        $this->assertSame([null, $this->class2a->id], [$this->classOf('Anna'), $this->classOf('Cleo')]);
    }

    public function test_uebernehmen_laesst_kinder_ohne_massgebende_zuteilung_unberuehrt(): void
    {
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id], 'Ben' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $variant = $this->variant();
        $this->kids['Anna']->placementDecisions()->get()->each->forceDelete();
        $this->adopt($variant)->assertSessionHasNoErrors();
        $this->assertSame([$this->class1a->id, null], [$this->classOf('Anna'), $this->classOf('Ben')]);
    }

    public function test_planer_liefert_plaetze_und_regel_auch_fuer_eingeteilte(): void
    {
        $this->signIn('admin');
        $this->class1a->update(['capacity' => 3]);
        $this->round->forceFill(['planned_class_sizes' => ['A' => 20]])->save();
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->primaryClass->sending_school_id, 'secondary_school_house_id' => $this->houseB->id])->save();
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->get($this->assignmentUrl('/planer'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.classes.0.seats', 3)->where('houses.0.classes.1.seats', 20)->where('houses.1.classes.0.seats', null)
            // eingeteilt: Regel für den Hinweis, aber kein Vorschlag mehr
            ->where('students.0.rule_house_id', $this->houseB->id)->where('students.0.suggested_house_id', null)
            ->where('students.1.rule_house_id', $this->houseB->id)->where('students.1.suggested_house_id', $this->houseB->id));
    }

    public function test_vorschlag_macht_klassen_gleich_gross(): void
    {
        foreach ([$this->class1a, $this->class1b, $this->class2a] as $class) {
            $class->update(['division' => null]);
        }
        $sizes = fn (): array => array_count_values(array_column(AssignmentSuggestion::for($this->round)['places'], 'class_id'));
        $this->assertEqualsCanonicalizing([2, 2, 2], array_values($sizes()));

        // wer schon eingeteilt ist, zählt mit
        $this->signIn('admin');
        $this->move(['Anna' => [$this->houseA->id, $this->class1a->id], 'Ben' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([2, 2, 2], array_values($sizes()));
        $this->assertSame(2, $sizes()[$this->class1a->id]);
    }

    public function test_vorschlag_ohne_passende_klasse_laesst_offen_und_wunsch_nach_lehrperson_zaehlt(): void
    {
        foreach ([$this->class1a, $this->class1b, $this->class2a] as $class) {
            $class->update(['division' => 'A']);
        }
        $this->class2a->update(['teacher_name' => 'Erfunda Musterlehr']);
        $this->wish('Anna', 'with_teacher', ['teacher_name' => 'Erfunda Musterlehr']);
        $this->wish('Cleo', 'not_with_student', ['target_student_id' => $this->kids['Elin']->id]);
        // «nicht berücksichtigt» zählt nicht
        $this->wish('Elin', 'school_house', ['secondary_school_house_id' => $this->houseB->id, 'outcome' => 'not_considered']);

        $places = AssignmentSuggestion::for($this->round)['places'];
        $this->assertSame($this->class2a->id, $places[$this->kids['Anna']->id]['class_id']);
        $this->assertNotSame($this->class2a->id, $places[$this->kids['Elin']->id]['class_id']);
        // Abteilung B hat keine Klasse und das Primarschulhaus keine Regel: nicht im Vorschlag
        $this->assertEqualsCanonicalizing([$this->kids['Anna']->id, $this->kids['Cleo']->id, $this->kids['Elin']->id], array_keys($places));
    }

    /** Auflage 2059: Die Mischung entscheidet nur bei gleicher Klassengrösse. */
    public function test_vorschlag_stellt_gleiche_groesse_vor_die_mischung(): void
    {
        $this->signIn('admin');
        SecondaryClass::query()->whereKey($this->class2a->id)->delete();
        $this->class1a->update(['division' => null, 'capacity' => 6]);
        $this->class1b->update(['division' => null, 'capacity' => 6]);
        foreach (['Anna' => 'female', 'Ben' => 'female', 'Cleo' => 'male', 'Dario' => 'male', 'Elin' => 'male', 'Fynn' => 'female'] as $name => $gender) {
            TransitionStudentDetail::query()->create(['transition_student_id' => $this->kids[$name]->id, 'gender' => $gender]);
        }
        // 1a: zwei Mädchen, 1b: drei Knaben. Fynn (Mädchen) passt für die Mischung besser zu 1b, 1a ist aber kleiner
        $a = [$this->houseA->id, $this->class1a->id];
        $b = [$this->houseA->id, $this->class1b->id];
        $this->move(['Anna' => $a, 'Ben' => $a, 'Cleo' => $b, 'Dario' => $b, 'Elin' => $b])->assertSessionHasNoErrors();
        $this->assertSame($this->class1a->id, AssignmentSuggestion::for($this->round)['places'][$this->kids['Fynn']->id]['class_id']);
    }

    public function test_vorschlag_macht_platz_wenn_jemand_ausweichen_kann(): void
    {
        $this->signIn('admin');
        $this->class1a->update(['division' => null, 'capacity' => 1]);
        $this->class1b->update(['division' => 'A', 'capacity' => 1]);
        $this->class2a->update(['division' => null, 'capacity' => 6]);
        $this->move(['Cleo' => [$this->houseA->id, null], 'Elin' => [$this->houseA->id, null]])->assertSessionHasNoErrors();
        $suggestion = AssignmentSuggestion::for($this->round);
        $this->assertSame(6, $suggestion['suggested']);
        $this->assertEqualsCanonicalizing([$this->class1a->id, $this->class1b->id],
            [$suggestion['places'][$this->kids['Cleo']->id]['class_id'], $suggestion['places'][$this->kids['Elin']->id]['class_id']]);
    }

    /** Zuteilung nicht mehr massgebend: belegt weiter einen Platz, bleibt in Planer und Vergleich in der gültigen Klasse. */
    public function test_ohne_massgebende_zuteilung_zaehlt_der_belegte_platz(): void
    {
        $this->signIn('admin');
        $this->class1a->update(['division' => 'B', 'capacity' => 1]);
        $this->class1b->update(['division' => 'A']);
        $this->class2a->update(['division' => 'A']);
        $this->move(['Ben' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->kids['Ben']->placementDecisions()->get()->each->forceDelete();

        $variant = $this->variant('suggestion');
        $this->assertSame(0, $variant->places()->where('secondary_class_id', $this->class1a->id)->count());
        $this->get($this->assignmentUrl('/planer?variante='.$variant->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', fn ($rows): bool => collect($rows)->firstWhere('id', $this->kids['Ben']->id)['class_id'] === $this->class1a->id));
    }

    /** Auflagen 2058, 2060 */
    public function test_vergleich_nennt_nicht_mehr_einteilbare_und_liefert_nur_noetige_angaben(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Ben' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->kids['Ben']->placementDecisions()->get()->each->forceDelete();

        $this->get($this->assignmentUrl('/varianten'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('variants.0.dropped', [['id' => $this->kids['Ben']->id, 'family_name' => 'Erfundenkind', 'given_name' => 'Ben']])
            ->missing('not_placed')->missing('students.0.primary_school')->missing('students.0.primary_class'));
        $this->get($this->assignmentUrl('/planer'))->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('students.0.primary_school')->missing('students.0.primary_class'));
    }

    /** Bestätigt ist nur, was die Vorschau gezeigt hat. */
    public function test_uebernehmen_abgelehnt_wenn_eine_zuteilung_inzwischen_wegfiel(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $eligible = $this->eligible();
        $this->kids['Ben']->placementDecisions()->get()->each->forceDelete();
        $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/uebernehmen', [
            'lock_version' => $variant->fresh()?->lock_version, 'versions' => $this->versionsOf(array_values($this->kids)), 'eligible' => $eligible, 'confirmed' => true,
        ])->assertSessionHasErrors('versions');
        $this->assertNull($this->classOf('Anna'));
    }

    public function test_uebernehmen_nur_mit_bestaetigung(): void
    {
        $this->signIn('admin');
        $variant = $this->variant();
        $this->moveIn($variant, ['Anna' => [$this->houseA->id, $this->class1a->id]])->assertSessionHasNoErrors();
        $this->post('/verwaltung/klassenvarianten/'.$variant->id.'/uebernehmen', [
            'lock_version' => $variant->fresh()?->lock_version, 'versions' => $this->versionsOf(array_values($this->kids)),
        ])->assertSessionHasErrors('confirmed');
        $this->assertNull($this->classOf('Anna'));
    }
}
