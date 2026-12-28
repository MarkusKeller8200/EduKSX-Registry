<?php

namespace Tests\Feature;

use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Process\NotEnteringService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Zuteilungswünsche mit Auswahl (#204, Paket Z9, Entscheid D5 = U46, Auflagen 640–645): Erfassen durch die Verwaltung
 * Sek und die Klassenlehrperson, Auswahl nur gültiger Kinder und Schulhäuser, «nicht mit Kind» nur mit
 * read_sensitive, Löschung mit der Einschulung und bei «nicht eintretend», Protokolle ohne Namen, Migration.
 * Nur erfundene Daten.
 */
final class PlacementWishSelectionTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MIGRATION = 'database/migrations/2026_12_13_090100_extend_placement_wishes_with_selection.php';

    private const TEACHER = 'Erfundene Sek-Lehrperson Quarz';

    private TransitionStudent $classmate;

    private SecondarySchoolHouse $house;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        $this->classmate = TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('family_name', 'Testerin')->firstOrFail();
        $this->house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Erfunden Nord']);
    }

    private function storeUrl(TransitionStudent $student): string
    {
        return '/verwaltung/kinder/'.$student->id.'/wuensche';
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche';
    }

    /** @param  array<string, mixed>  $values */
    private function wish(array $values): PlacementWish
    {
        $wish = new PlacementWish;
        $wish->forceFill($values + ['transition_student_id' => $this->student->id])->save();

        return $wish->refresh();
    }

    // ── Verwaltung Sek ───────────────────────────────────────────────────────────────────────────────────────────

    public function test_verwaltung_waehlt_nur_gueltige_kinder_und_schulhaeuser(): void
    {
        $this->signIn('school_head');
        $url = $this->storeUrl($this->student);

        // Schulhaus: aktiv und vorhanden
        $this->post($url, ['kind' => 'school_house'])->assertSessionHasErrors('secondary_school_house_id');
        $this->post($url, ['kind' => 'school_house', 'secondary_school_house_id' => '01937a00-0000-7000-8000-0000000000ff'])->assertSessionHasErrors('secondary_school_house_id');
        $archived = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Erfunden Alt']);
        $archived->forceFill(['archived_at' => now()])->save();
        $this->post($url, ['kind' => 'school_house', 'secondary_school_house_id' => $archived->id])->assertSessionHasErrors('secondary_school_house_id');
        $this->post($url, ['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id])->assertSessionHasNoErrors();

        // Kind: derselben Einschulung, eintretend, nicht das Kind selbst; andere Klasse erlaubt (Verwaltung)
        $otherRound = TransitionStudent::factory()->create(['family_name' => 'Andererunde', 'given_name' => 'Ida']);
        $this->assertNotSame($this->round->id, $otherRound->transition_round_id);
        $this->post($url, ['kind' => 'with_student', 'target_student_id' => $otherRound->id])->assertSessionHasErrors('target_student_id');
        $this->post($url, ['kind' => 'with_student', 'target_student_id' => $this->student->id])->assertSessionHasErrors('target_student_id');
        $leaving = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Wegzug', 'given_name' => 'Ola']);
        $leaving->forceFill(['not_entering_at' => now()])->save();
        $this->post($url, ['kind' => 'with_student', 'target_student_id' => $leaving->id])->assertSessionHasErrors('target_student_id');
        $this->post($url, ['kind' => 'with_student', 'target_student_id' => $this->foreignStudent->id])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id])->assertSessionHasNoErrors();
        // keine Begründung, kein Freitext (Auflage 640)
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'content' => 'Erfundene Begründung'])->assertSessionHasNoErrors();
        $this->assertSame(0, PlacementWish::query()->whereNotNull('content')->count());
        $this->assertSame(4, PlacementWish::query()->count());

        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 4)
            ->where('houses', [['value' => $this->house->id, 'label' => 'Schulhaus Erfunden Nord']])
            ->where('wishes', fn ($wishes): bool => collect($wishes)->pluck('detail')->contains('Schulhaus Erfunden Nord')
                && collect($wishes)->pluck('detail')->contains('Tim Fremdklasse · 6b')
                && collect($wishes)->pluck('detail')->contains('Léa Testerin · 6a')
                && collect($wishes)->pluck('detail')->contains(self::TEACHER)));
        // Kinderseite: Auswahl ohne das Kind selbst und ohne fremde Einschulung
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 4)
            ->where('wish_students', fn ($students): bool => collect($students)->pluck('value')->sort()->values()->all()
                === collect([$this->classmate->id, $this->foreignStudent->id])->sort()->values()->all()));
    }

    public function test_ohne_read_sensitive_keine_negativen_wuensche(): void
    {
        $negative = $this->wish(['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id]);
        $this->wish(['kind' => 'with_student', 'target_student_id' => $this->foreignStudent->id]);

        $this->signIn('secretariat');
        $this->post($this->storeUrl($this->student), ['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id])
            ->assertSessionHasErrors('kind');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 1)->where('wishes.0.kind', 'with_student')->where('navCounts.zuteilung-wuensche', 1)
            ->where('kinds', fn ($kinds): bool => ! collect($kinds)->pluck('value')->contains('not_with_student')));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 1)
            ->where('wish_kinds', fn ($kinds): bool => ! collect($kinds)->pluck('value')->contains('not_with_student')));
        $this->assertStringNotContainsString($negative->id, (string) $this->get($this->pageUrl())->getContent());
        $this->assertStringNotContainsString($negative->id, (string) $this->get('/verwaltung/kinder/'.$this->student->id)->getContent());
        // auch nicht über die Adresse (wie nicht vorhanden)
        $this->put('/verwaltung/wuensche/'.$negative->id, ['kind' => 'with_student', 'target_student_id' => $this->classmate->id, 'lock_version' => 0])->assertNotFound();
        $this->delete('/verwaltung/wuensche/'.$negative->id, ['lock_version' => 0])->assertNotFound();
        $this->assertNotNull(PlacementWish::query()->find($negative->id));
        // Zähler des Ablaufs ohne negative Wünsche (Auflage 643)
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('steps', fn ($steps): bool => collect($steps)->firstWhere('key', 'appeals_and_requests')['progress'] === '1 Wünsche, davon 1 offen'));

        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 2));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('steps', fn ($steps): bool => str_ends_with((string) collect($steps)->firstWhere('key', 'appeals_and_requests')['progress'], '2 Wünsche, davon 2 offen')));
    }

    // ── Klassenlehrperson ────────────────────────────────────────────────────────────────────────────────────────

    public function test_klassenlehrperson_erfasst_nur_aus_der_eigenen_klasse(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id.'/wuensche';

        // Auswahl nur Kinder der eigenen Klasse, ohne das Kind selbst (Auflage 641)
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wishes.students', [['value' => $this->classmate->id, 'label' => 'Testerin, Léa (6a)']])
            ->where('wishes.houses.0.value', $this->house->id)
            ->where('wishes.kinds', fn ($kinds): bool => collect($kinds)->pluck('value')->all() === ['school_house', 'with_student', 'not_with_student', 'with_teacher'])
            ->where('wishes.items', []));

        $this->post($url, ['kind' => 'with_student', 'target_student_id' => $this->foreignStudent->id])->assertSessionHasErrors('target_student_id');
        $this->post($url, ['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => str_repeat('x', 101)])->assertSessionHasErrors('teacher_name');
        $this->assertSame(2, PlacementWish::query()->where('source', 'class_teacher')->count());
        $this->assertSame(0, PlacementWish::query()->whereNotNull('created_by_id')->count());

        // fremde Klasse: wie nicht vorhanden
        $this->post('/uebertritt/kinder/'.$this->foreignStudent->id.'/wuensche', ['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id])->assertNotFound();

        // sieht nur die selbst erfassten Wünsche, nicht die der Verwaltung
        $school = $this->wish(['kind' => 'with_teacher', 'teacher_name' => self::TEACHER]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes.items', 2)
            ->where('wishes.items.0.kind_label', 'Nicht mit Kind')
            ->where('wishes.items.0.detail', 'Testerin, Léa (6a)'));
        $this->assertStringNotContainsString(self::TEACHER, (string) $this->get('/uebertritt/kinder/'.$this->student->id)->getContent());
        $this->delete($url.'/'.$school->id, ['lock_version' => 0])->assertNotFound();
        $this->assertNotNull(PlacementWish::query()->find($school->id));

        // löschen mit Stand
        $own = PlacementWish::query()->where('source', 'class_teacher')->where('kind', 'school_house')->firstOrFail();
        $this->delete($url.'/'.$own->id, ['lock_version' => 5])->assertSessionHasErrors('wish');
        $this->delete($url.'/'.$own->id, ['lock_version' => 0])->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->find($own->id));

        // nach dem Abschluss nicht mehr
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        $this->post($url, ['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id])->assertSessionHasErrors('form');

        // die Verwaltung sieht die Wünsche der Klassenlehrperson mit Herkunft
        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wishes', fn ($wishes): bool => collect($wishes)->pluck('source_label')->contains('Klassenlehrperson')));
    }

    // ── Löschung und Protokolle ──────────────────────────────────────────────────────────────────────────────────

    public function test_nicht_eintretend_loescht_wuensche_als_inhaber_und_als_ziel(): void
    {
        $asTarget = $this->wish(['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id]);
        $asOwner = $this->wish(['transition_student_id' => $this->classmate->id, 'kind' => 'with_student', 'target_student_id' => $this->foreignStudent->id]);
        $other = $this->wish(['kind' => 'with_teacher', 'teacher_name' => self::TEACHER]);

        $result = app(NotEnteringService::class)->mark($this->classmate);
        $this->assertSame(2, $result['wishes']);
        $this->assertNull(PlacementWish::query()->find($asTarget->id));
        $this->assertNull(PlacementWish::query()->find($asOwner->id));
        $this->assertNotNull(PlacementWish::query()->find($other->id));
    }

    public function test_loeschen_mit_der_einschulung_und_dem_genannten_kind(): void
    {
        $this->wish(['kind' => 'with_student', 'target_student_id' => $this->classmate->id]);
        $this->wish(['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id]);
        // Kind als Ziel gelöscht: Wunsch weg (Fremdschlüssel «cascade»)
        DB::table('transition_students')->where('id', $this->classmate->id)->delete();
        $this->assertSame(1, PlacementWish::query()->count());
        // Einschulung endgültig gelöscht (Papierkorb geleert): alle Wünsche weg
        TransitionRound::query()->whereKey($this->round->id)->firstOrFail()->forceDelete();
        $this->assertSame(0, DB::table('placement_wishes')->count());
    }

    public function test_datenbank_verlangt_passende_angaben_je_art(): void
    {
        $base = ['id' => '01937a00-0000-7000-8000-0000000000c1', 'organization_id' => $this->student->organization_id,
            'transition_student_id' => $this->student->id, 'transition_round_id' => $this->round->id, 'outcome' => 'open', 'lock_version' => 0];
        $rejected = [
            ['kind' => 'with_student'],
            ['kind' => 'with_student', 'target_student_id' => $this->student->id],
            ['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id, 'content' => 'Begründung'],
            ['kind' => 'with_teacher'],
            ['kind' => 'school_house'],
            ['kind' => 'not_with_teacher', 'teacher_name' => 'x'],
            ['kind' => 'class'],
            ['kind' => 'class', 'content' => 'x', 'source' => 'class_teacher'],
            ['kind' => 'source_falsch', 'source' => 'parents'],
            // Ziel aus einer anderen Einschulung
            ['kind' => 'with_student', 'target_student_id' => TransitionStudent::factory()->create()->id],
        ];
        foreach ($rejected as $values) {
            try {
                DB::transaction(fn () => DB::table('placement_wishes')->insert($values + $base));
                $this->fail('Regel hat nicht gegriffen: '.json_encode($values));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        DB::table('placement_wishes')->insert(['kind' => 'with_student', 'target_student_id' => $this->classmate->id] + $base);
        $this->assertSame(1, DB::table('placement_wishes')->count());
    }

    public function test_protokolle_ohne_namen(): void
    {
        $this->signIn('school_head');
        $this->post($this->storeUrl($this->student), ['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id])->assertSessionHasNoErrors();
        $this->post($this->storeUrl($this->student), ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER])->assertSessionHasNoErrors();
        $this->post($this->storeUrl($this->student), ['kind' => 'school_house', 'secondary_school_house_id' => $this->house->id])->assertSessionHasNoErrors();
        $this->signInTeacher();
        $this->post('/uebertritt/kinder/'.$this->classmate->id.'/wuensche', ['kind' => 'not_with_student', 'target_student_id' => $this->student->id])
            ->assertSessionHasNoErrors();

        $rows = [
            'data_changes' => DB::table('data_changes')->where('subject_type', 'placement_wishes')->get(),
            'security_events' => DB::table('security_events')->get(),
        ];
        $this->assertCount(4, $rows['data_changes']);
        foreach ($rows as $table => $entries) {
            $dump = (string) json_encode($entries, JSON_UNESCAPED_UNICODE);
            foreach (['Testerin', 'Bärtschi', 'Quarz', 'Erfunden Nord', 'not_with_student', $this->house->id] as $needle) {
                $this->assertStringNotContainsString($needle, $dump, $table.': '.$needle);
            }
        }
        // Protokoll nur mit IDs; Wunschziel nie (auch nicht als ID)
        $events = DB::table('security_events')->where('action', 'placement_wish.created')->get();
        $this->assertCount(4, $events);
        foreach ($events as $event) {
            $details = (string) $event->details;
            $this->assertStringNotContainsString('target', $details);
            $this->assertStringNotContainsString($this->house->id, $details);
        }
    }

    // ── Migration ────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_migration_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        // Gesuche der Eltern (#746) liegen darüber: zuerst zurück
        /** @var Migration $note */
        $note = require base_path('database/migrations/2026_12_28_100000_add_reason_note_to_placement_wishes.php');
        $note->down();
        /** @var Migration $parentRequests */
        $parentRequests = require base_path('database/migrations/2026_12_28_000100_add_parent_requests_to_placement_wishes.php');
        $parentRequests->down();
        $legacy = PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'kind' => 'companion', 'content' => 'Erfundener alter Wunsch']);
        $new = $this->wish(['kind' => 'with_student', 'target_student_id' => $this->classmate->id]);
        try {
            $migration->down();
            $this->fail('Rückbau trotz Wünschen mit Auswahl');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertTrue(Schema::hasColumn('placement_wishes', 'target_student_id'));

        $new->delete();
        $migration->down();
        foreach (['transition_round_id', 'secondary_school_house_id', 'target_student_id', 'teacher_name', 'source'] as $column) {
            $this->assertFalse(Schema::hasColumn('placement_wishes', $column), $column);
        }
        // bisheriger Wunsch bleibt erhalten
        $this->assertSame(1, DB::table('placement_wishes')->where('id', $legacy->id)->count());

        $migration->up();
        $this->assertSame($this->round->id, DB::table('placement_wishes')->where('id', $legacy->id)->value('transition_round_id'));
        $this->assertSame('school', DB::table('placement_wishes')->where('id', $legacy->id)->value('source'));
        $this->assertSame('Erfundener alter Wunsch', $legacy->refresh()->content);
        $this->wish(['kind' => 'not_with_student', 'target_student_id' => $this->classmate->id]);
        $this->assertSame(2, PlacementWish::query()->count());
    }
}
