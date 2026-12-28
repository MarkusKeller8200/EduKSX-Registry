<?php

namespace Tests\Feature;

use App\Http\Controllers\Verwaltung\PlacementWishController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\TransitionForm;
use App\Transition\ParentConsent;
use App\Transition\ReadLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Rekurse und Ein-/Umteilungswünsche (#115, Schritt 10, Datenschutz-Auflagen 265–267): Rechte je Rolle, Abschnitt
 * Schulpflege/Rekurs nur mit read_sensitive (auch Kinderseite), Verschlüsselung, Höchstlänge, Locking, Löschen.
 * Nur erfundene Daten.
 */
final class PlacementWishTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const WISH = 'Erfundener Wunsch: gleiche Klasse wie Testkind Mila';

    private const REASON = 'Erfundener Grund: Klasse bereits voll';

    private const TEACHER = 'Erfundene Lehrperson Muster';

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche';
    }

    private function wish(array $values = []): PlacementWish
    {
        return PlacementWish::factory()->create($values + ['transition_student_id' => $this->student->id, 'content' => self::WISH]);
    }

    /** Abgeschlossen, ZE1 und ZE2 «nicht einverstanden», Stufe 3 überwiesen (Fall der Schulpflege). */
    private function boardCase(): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $this->student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => ParentConsent::Disagreed->value,
            ]);
        }
        $board = new PlacementDecision;
        $board->forceFill([
            'transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted',
            'referred_on' => now()->subDays(10)->toDateString(), 'decided_on' => now()->subDays(5)->toDateString(), 'division' => 'C',
        ])->save();
    }

    // ── Rechte ───────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_rechte_je_rolle(): void
    {
        $wish = $this->wish();
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertForbidden();
            $this->post('/verwaltung/kinder/'.$this->student->id.'/wuensche', ['kind' => 'class', 'content' => 'x'])->assertForbidden();
            $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'class', 'content' => 'x', 'lock_version' => 0])->assertForbidden();
            $this->delete('/verwaltung/wuensche/'.$wish->id)->assertForbidden();
            // Kinderseite ohne Abschnitt
            $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('wishes', null));
        }

        // Sekretariat: erfassen, ändern, löschen, aber weder Ergebnis noch Grund noch Schulpflege (Auflage 266)
        $this->signIn('secretariat');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wuensche', ['kind' => 'with_teacher', 'teacher_name' => 'Erfundene Lehrperson Sekretariat', 'received_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        // bisheriger Freitext ohne read_sensitive nicht änderbar, nur löschen (Auflage 642); Ändern einer Auswahl:
        // test_geaenderter_wunsch_setzt_ergebnis_zurueck
        $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'with_teacher', 'teacher_name' => 'Geändert durch Sekretariat', 'lock_version' => 0])
            ->assertForbidden();
        $this->assertSame(self::WISH, $wish->refresh()->content);
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'considered', 'lock_version' => 0])->assertForbidden();
        $this->assertSame('open', $wish->refresh()->outcome);
        $this->assertSame(2, PlacementWish::query()->count());

        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertOk();
        }
        $this->signIn('school_head');
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'not_considered', 'outcome_reason' => self::REASON, 'lock_version' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame('not_considered', $wish->refresh()->outcome);
        $this->assertSame(self::REASON, $wish->outcome_reason);

        $this->signIn('secretariat');
        $this->delete('/verwaltung/wuensche/'.$wish->id, ['lock_version' => 1])->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->find($wish->id));
    }

    public function test_sekretariat_sieht_weder_grund_noch_schulpflege(): void
    {
        $this->boardCase();
        $this->wish(['outcome' => 'considered'])->forceFill(['outcome_reason' => self::REASON])->save();

        $this->signIn('secretariat');
        $before = DB::table('security_events')->where('action', ReadLog::ACTION)->count();
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/zuteilungswuensche')
            ->missing('board_cases')
            ->has('wishes', 1)
            // bisheriger Freitext nur mit read_sensitive (Auflage 642)
            ->where('wishes.0.detail', null)
            ->where('wishes.0.editable', false)
            ->where('wishes.0.outcome', 'considered')
            ->where('wishes.0.outcome_reason', null)
            ->where('navCounts.zuteilung-wuensche', 0));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 1)->where('wishes.0.outcome_reason', null)->where('board', null));
        // Partial Reload verrät nichts mehr
        $this->get($this->pageUrl(), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'verwaltung/runden/zuteilungswuensche', 'X-Inertia-Partial-Data' => 'wishes'])
            ->assertJsonPath('props.wishes.0.outcome_reason', null);
        // nur die Seite des Kindes: Abteilung und Elternerklärung auf dem Formular (#747); die Wünsche verraten nichts davon
        $this->assertSame($before + 1, DB::table('security_events')->where('action', ReadLog::ACTION)->count());

        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wishes.0.detail', self::WISH)
            ->where('wishes.0.editable', true)
            ->where('wishes.0.outcome_reason', self::REASON));
        // Fälle der Schulpflege auf der eigenen Seite, mit Leseprotokoll (#706)
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulpflege')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cases', 1)
            ->where('cases.0.id', $this->student->id)
            ->where('cases.0.status', 'board_decided')
            ->where('cases.0.placement', 'Abteilung C – Entscheid der Schulpflege'));
        $event = DB::table('security_events')->where('action', ReadLog::ACTION)->orderByDesc('occurred_at')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"context":"list"', (string) $event->details);
    }

    public function test_bisheriger_freitext_ohne_read_sensitive_nur_art_und_ergebnis(): void
    {
        $wish = $this->wish(['kind' => 'companion', 'outcome' => 'considered']);
        $house = $this->wish(['kind' => 'school_house']);

        $this->signIn('secretariat');
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 2)
            ->where('wishes.0.detail', null)->where('wishes.0.legacy', true)->where('wishes.0.editable', false)
            ->where('wishes.1.detail', null)->where('wishes.1.legacy', true)->where('wishes.1.editable', false));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 2)->where('wishes.0.detail', null)->where('wishes.0.kind_label', 'Mit wem (bisheriger Freitext)'));
        // Freitext weder in der Liste noch auf der Kinderseite (Props für den Dialog «Ändern»)
        $this->assertStringNotContainsString('Testkind Mila', (string) $this->get($this->pageUrl())->getContent());
        $this->assertStringNotContainsString('Testkind Mila', (string) $this->get('/verwaltung/kinder/'.$this->student->id)->getContent());

        // Ändern verwirft den Freitext nicht unbemerkt: ohne read_sensitive verweigert, löschen möglich
        $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'lock_version' => $wish->lock_version])
            ->assertForbidden();
        $wish->refresh();
        $this->assertSame(self::WISH, $wish->content);
        $this->assertSame('considered', $wish->outcome);
        $this->delete('/verwaltung/wuensche/'.$house->id, ['lock_version' => $house->lock_version])->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->find($house->id));

        // mit read_sensitive: Freitext sichtbar und änderbar (überführt in die Auswahl)
        $this->signIn('school_head');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wishes.0.detail', self::WISH)->where('wishes.0.editable', true));
        $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'lock_version' => $wish->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertNull($wish->refresh()->content);
    }

    // ── Daten ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_wunsch_und_grund_verschluesselt_mit_hoechstlaenge(): void
    {
        $this->signIn('admin');
        $url = '/verwaltung/kinder/'.$this->student->id.'/wuensche';
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => str_repeat('x', 101)])->assertSessionHasErrors('teacher_name');
        $this->post($url, ['kind' => 'with_teacher'])->assertSessionHasErrors('teacher_name');
        $this->post($url, ['kind' => 'gesundheit'])->assertSessionHasErrors('kind');
        // bisherige Freitext-Arten nicht mehr neu erfassen (#204)
        $this->post($url, ['kind' => 'class', 'content' => 'x'])->assertSessionHasErrors('kind');
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => 'x', 'received_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('received_on');
        $this->post($url, ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'content' => 'wird ignoriert'])->assertSessionHasNoErrors();
        $wish = PlacementWish::query()->firstOrFail();
        $this->assertSame('open', $wish->outcome);
        $this->assertNull($wish->content);

        // Grund nur mit Ergebnis ausser «offen»
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'open', 'outcome_reason' => self::REASON, 'lock_version' => 0])
            ->assertSessionHasErrors('outcome_reason');
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'considered', 'outcome_reason' => str_repeat('x', 501), 'lock_version' => 0])
            ->assertSessionHasErrors('outcome_reason');
        $this->put('/verwaltung/wuensche/'.$wish->id.'/ergebnis', ['outcome' => 'considered', 'outcome_reason' => self::REASON, 'lock_version' => 0])
            ->assertSessionHasNoErrors();

        $raw = (array) DB::table('placement_wishes')->where('id', $wish->id)->first();
        $this->assertNotSame(self::TEACHER, $raw['teacher_name']);
        $this->assertSame(self::TEACHER, Crypt::decryptString((string) $raw['teacher_name']));
        $this->assertSame(self::REASON, Crypt::decryptString((string) $raw['outcome_reason']));
        $this->assertSame('considered', $raw['outcome']);
        $this->assertSame('with_teacher', $raw['kind']);
        $this->assertSame('school', $raw['source']);
        $this->assertSame($this->round->id, $raw['transition_round_id']);

        // Historie und Protokoll ohne Inhalte
        foreach (['data_changes', 'security_events'] as $table) {
            $dump = json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('Lehrperson Muster', (string) $dump, $table);
            $this->assertStringNotContainsString('bereits voll', (string) $dump, $table);
        }
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_wish.outcome_set')->exists());
    }

    public function test_locking_meldet_veralteten_stand(): void
    {
        $wish = $this->wish();
        $this->signIn('admin');
        $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'with_teacher', 'teacher_name' => 'Erstes Fenster', 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->put('/verwaltung/wuensche/'.$wish->id, ['kind' => 'with_teacher', 'teacher_name' => 'Zweites Fenster', 'lock_version' => 0])
            ->assertSessionHasErrors(['lock_version' => PlacementWishController::STALE]);
        $this->assertSame('Erstes Fenster', $wish->refresh()->teacher_name);
        // Ändern überführt den bisherigen Freitext in die Auswahl
        $this->assertNull($wish->content);
    }

    public function test_loeschen_mit_locking_und_nicht_fuer_kind_nicht_eintretend(): void
    {
        $wish = $this->wish();
        $this->signIn('admin');
        $url = '/verwaltung/wuensche/'.$wish->id;
        $this->delete($url)->assertSessionHasErrors('lock_version');
        $this->put($url, ['kind' => 'with_teacher', 'teacher_name' => 'Anderes Fenster', 'lock_version' => 0])->assertSessionHasNoErrors();
        // veralteter Stand: nicht gelöscht
        $this->delete($url, ['lock_version' => 0])->assertSessionHasErrors(['lock_version' => PlacementWishController::STALE]);
        $this->assertNotNull(PlacementWish::query()->find($wish->id));

        // «nicht eintretend»: kein Löschen über die Oberfläche (Wünsche löscht NotEnteringService)
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->delete($url, ['lock_version' => 1])->assertSessionHasErrors('wish');
        $this->assertNotNull(PlacementWish::query()->find($wish->id));

        $this->student->forceFill(['not_entering_at' => null])->save();
        $this->delete($url, ['lock_version' => 1])->assertSessionHasNoErrors();
        $this->assertNull(PlacementWish::query()->find($wish->id));
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_wish.deleted')->exists());
    }

    public function test_geaenderter_wunsch_setzt_ergebnis_zurueck(): void
    {
        $wish = new PlacementWish;
        $wish->forceFill(['transition_student_id' => $this->student->id, 'kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'outcome' => 'considered', 'outcome_reason' => self::REASON])->save();
        $version = $wish->refresh()->lock_version;
        $this->signIn('secretariat');
        $url = '/verwaltung/wuensche/'.$wish->id;

        // gleiche Auswahl, nur Eingangsdatum: Ergebnis bleibt
        $this->put($url, ['kind' => 'with_teacher', 'teacher_name' => self::TEACHER, 'received_on' => now()->toDateString(), 'lock_version' => $version])
            ->assertSessionHasNoErrors();
        $wish->refresh();
        $this->assertSame('considered', $wish->outcome);
        $this->assertSame(self::REASON, $wish->outcome_reason);

        // andere Lehrperson: Ergebnis «offen», Grund leer
        $this->put($url, ['kind' => 'with_teacher', 'teacher_name' => 'Erfundene andere Lehrperson', 'lock_version' => $wish->lock_version])
            ->assertSessionHasNoErrors();
        $wish->refresh();
        $this->assertSame('open', $wish->outcome);
        $this->assertNull($wish->outcome_reason);
        $this->assertSame('Erfundene andere Lehrperson', $wish->teacher_name);
    }

    public function test_wunsch_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $wish = $this->wish();
        $this->signIn('admin');
        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);

        $url = '/verwaltung/wuensche/'.$wish->id;
        $this->put($url, ['kind' => 'class', 'content' => 'Fremd', 'lock_version' => 0])->assertNotFound();
        $this->put($url.'/ergebnis', ['outcome' => 'considered', 'lock_version' => 0])->assertNotFound();
        $this->delete($url, ['lock_version' => 0])->assertNotFound();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wuensche', ['kind' => 'class', 'content' => 'Fremd'])->assertNotFound();
        $this->get($this->pageUrl())->assertNotFound();

        config(['registry.organization_id' => $wish->organization_id]);
        $wish->refresh();
        $this->assertSame(self::WISH, $wish->content);
        $this->assertSame(0, $wish->lock_version);
        $this->assertSame(1, PlacementWish::query()->count());
    }

    public function test_kein_wunsch_fuer_kind_nicht_eintretend(): void
    {
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wuensche', ['kind' => 'class', 'content' => 'x'])->assertSessionHasErrors('wish');
        $this->assertSame(0, PlacementWish::query()->count());
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', fn ($students): bool => collect($students)->doesntContain('id', $this->student->id)));
    }

    public function test_filterzaehler_offene_wuensche(): void
    {
        $this->wish();
        $this->wish(['kind' => 'class', 'outcome' => 'considered']);
        PlacementWish::factory()->create(['transition_student_id' => $this->foreignStudent->id]);
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('wishes', 3)->where('navCounts.zuteilung-wuensche', 2)
            ->where('kinds', fn ($kinds): bool => collect($kinds)->pluck('value')->all() === ['school_house', 'with_student', 'not_with_student', 'with_teacher']));
    }
}
