<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Auth\TwoFactor;
use App\Http\Middleware\OwnSchoolHouse;
use App\Models\CareerEvent;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\DocumentCodes;
use App\Transition\Process\WishKind;
use App\Transition\Scan\PaperScans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Jede Adresse, die eine Schulleitung erreicht, begrenzt sie auf ihr Schulhaus (#439 Paket 5b, Auflagen 1551, 1557, 1558). Eine neue
 * Adresse ohne Eintrag lässt den Test scheitern. Nur erfundene Daten.
 */
final class HousePagesTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    /** Listen und Zahlen: nur Kinder, die das Konto sieht. GET prüft der Durchlauf unten mit einem fremden Kind. */
    private const FILTERED = [
        'GET admin', 'GET admin/statistik', 'GET verwaltung/dashboard', 'GET verwaltung/statistik', 'GET verwaltung/zuteilung', 'GET verwaltung/terminplan',
        'GET verwaltung/einschulungen', 'GET verwaltung/einschulungen/{round}', 'GET verwaltung/einschulungen/{round}/ablauf',
        'GET verwaltung/einschulungen/{round}/klassen', 'GET verwaltung/einschulungen/{round}/pruefliste', 'GET verwaltung/einschulungen/{round}/pruefstand',
        'GET verwaltung/einschulungen/{round}/schulhaus-regeln', 'GET verwaltung/einschulungen/{round}/schulpflege', 'GET verwaltung/einschulungen/{round}/sek-klassen',
        'GET verwaltung/einschulungen/{round}/unterschriebene-entscheide', 'GET verwaltung/einschulungen/{round}/ze2',
        'GET verwaltung/einschulungen/{round}/zuteilungswuensche',
    ];

    /** IDs im Formular oder Sammelaktion: der Dienst wirkt nur auf sichtbare Kinder */
    private const COLLECTIVE = [
        'POST verwaltung/einschulungen/{round}/ze2/mitteilungen', 'POST verwaltung/einschulungen/{round}/unterschriebene-entscheide',
    ];

    /** Klasseneinteilung (Paket 5c) und Schullaufbahn (Paket 5d) ruhen bis dahin */
    private const LATER = '#^\w+ verwaltung/(einschulungen/\{round\}/klasseneinteilung|klassenvarianten|schullaufbahn|sek-klassen/\{class\}/liste)#';

    /** Rollen und Rechte aus dem Core mit eigener Prüfung: Konten, keine Kinder */
    private const RIGHTS = '#^\w+ verwaltung/rechte(/|$)#';

    private const WITHOUT_CHILDREN = [
        // Konten, Anträge und Einstellungen
        'GET admin/bestaetigen', 'POST admin/bestaetigen', 'GET admin/rollenantraege', 'POST admin/rollenantraege/loeschung/{user}/ablehnen',
        'POST admin/rollenantraege/loeschung/{user}/bestaetigen', 'POST admin/rollenantraege/{roleRequest}/ablehnen', 'POST admin/rollenantraege/{roleRequest}/bestaetigen',
        'GET admin/titelbilder', 'GET verwaltung/rechte-freigabe', 'POST verwaltung/rechte-freigabe', 'POST verwaltung/rechte-freigabe/{id}/{step}',
        // Weiterleitungen
        'GET admin/einstellungen/zweiter-faktor', 'GET admin/mail', 'GET admin/organisationen/{path?}', 'GET admin/primarschulgemeinden/{path?}', 'GET verwaltung',
        'GET verwaltung/einschulung/{part}', 'GET verwaltung/zuteilung/{part}', 'GET verwaltung/runden/{pfad?}', 'GET verwaltung/unterschriebene-entscheide',
        'GET verwaltung/einschulungen/{round}/rekurse-wuensche', 'GET verwaltung/einschulungen/{round}/ze2-anfragen', 'GET verwaltung/einschulungen/{round}/ze2-lehrpersonen',
        // Lehrpersonen für Zweitgespräche, Sek-Klassen des eigenen Schulhauses, Bilder, Vorlagen, Kalenderabo
        'POST verwaltung/einschulungen/{round}/ze2-lehrpersonen', 'PUT verwaltung/ze2-lehrpersonen/{teacher}', 'DELETE verwaltung/ze2-lehrpersonen/{teacher}',
        'POST verwaltung/einschulungen/{round}/sek-klassen', 'PUT verwaltung/sek-klassen/{class}', 'DELETE verwaltung/sek-klassen/{class}',
        'GET verwaltung/sek-schulhaeuser/{house}/bild', 'GET verwaltung/vorlagen/{template}', 'POST verwaltung/terminplan/abo', 'DELETE verwaltung/terminplan/abo',
        'POST verwaltung/halt/kennung',
    ];

    private TransitionStudent $foreign;

    private TransitionStudent $own;

    private SecondTalkRequest $foreignRequest;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassAssignmentRound();
        $this->own = $this->kids['Anna'];
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6f']);
        $this->foreign = $this->placedStudent('Fremdenkind', 'Frieda', 'A');
        $this->foreign->forceFill(['transition_class_id' => $class->id, 'sending_municipality_id' => $class->sending_municipality_id])->save();
        foreach ([[$this->primaryClass, $this->houseA], [$class, $this->houseB]] as [$primary, $house]) {
            (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $primary->sending_school_id, 'secondary_school_house_id' => $house->id])->save();
        }
        // uneinig bis zur Schulpflege, mit Anfrage und Planung: erscheint für die Verwaltung auf jeder Liste
        foreach ([$this->own, $this->foreign] as $student) {
            PlacementDecision::query()->where('transition_student_id', $student->id)->get()->each(fn (PlacementDecision $d) => $d->forceFill(['parent_consent' => 'disagreed'])->save());
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B', 'parent_consent' => 'disagreed']);
            $request = new SecondTalkRequest;
            $request->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $student->id, 'requested_at' => now(), 'message' => 'Bitte melden', 'lock_version' => 1])->save();
            SecondTalkPlan::factory()->create(['transition_student_id' => $student->id, 'secondary_teacher_email' => 'sek@schule.example']);
        }
        $this->foreignRequest = $request;
    }

    private function schoolHead(): User
    {
        $user = $this->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();

        return $user;
    }

    /** @return array<string, \Illuminate\Routing\Route> Adressen der Verwaltung, die das Konto mit seinen Rechten erreicht */
    private function reachable(User $user): array
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('#^(verwaltung|admin)(/|$)#', $route->uri()) === 1
                && array_all(OwnSchoolHouse::abilities($route), fn (string $ability): bool => AccountRights::has($user, $ability))) {
                $routes[$route->methods()[0].' '.$route->uri()] = $route;
            }
        }

        return $routes;
    }

    public function test_jede_adresse_ist_eingetragen(): void
    {
        $listed = [...self::FILTERED, ...self::COLLECTIVE, ...self::WITHOUT_CHILDREN];
        $missing = [];
        $routes = $this->reachable($this->schoolHead());
        foreach ($routes as $key => $route) {
            $bound = array_intersect($route->parameterNames(), ['student', 'wish', 'secondTalkRequest'])
                || str_starts_with($route->uri(), 'verwaltung/klassen/{class}');
            if ($bound) {
                // zentrale Sperre je Kind
                $this->assertContains(OwnSchoolHouse::class, app('router')->gatherRouteMiddleware($route), $key);
            } elseif (! in_array($key, $listed, true) && preg_match(self::LATER, $key) !== 1 && preg_match(self::RIGHTS, $key) !== 1) {
                $missing[] = $key;
            }
        }
        $this->assertSame([], $missing);
        $this->assertSame([], array_values(array_diff($listed, array_keys($routes))), 'Eintrag ohne Adresse');
    }

    public function test_keine_liste_zeigt_ein_fremdes_kind(): void
    {
        $this->withoutVite();
        $pages = array_map(fn (string $key): string => '/'.str_replace('{round}', $this->round->id, substr($key, 4)), self::FILTERED);
        $shown = 0;
        $this->signIn('admin');
        foreach ($pages as $page) {
            $shown += str_contains((string) $this->followingRedirects()->get($page)->getContent(), $this->foreign->id) ? 1 : 0;
        }
        // Gegenprobe: Die Verwaltung sieht das Kind auf den Listen
        $this->assertGreaterThanOrEqual(3, $shown);

        $this->flushSession();
        $this->schoolHead();
        foreach ($pages as $page) {
            $response = $this->followingRedirects()->get($page);
            $this->assertSame(200, $response->getStatusCode(), $page);
            $content = (string) $response->getContent();
            $this->assertStringNotContainsString($this->foreign->id, $content, $page);
            $this->assertStringNotContainsString('Fremdenkind', $content, $page);
            $this->assertStringNotContainsString($this->foreignRequest->id, $content, $page);
        }
        $this->get('/verwaltung/klassen/'.$this->foreign->transition_class_id)->assertNotFound();
    }

    public function test_zahlen_nur_zu_sichtbaren_kindern(): void
    {
        $this->withoutVite();
        $url = '/verwaltung/einschulungen/'.$this->round->id;
        $count = TransitionStudent::query()->count();
        $check = function (int $students, int $classes, int $cases) use ($url): void {
            $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rounds.0.students_count', $students)->where('rounds.0.classes_count', $classes)->where('navCounts.zuteilung-schulpflege', $cases));
            $this->get('/verwaltung/statistik')->assertInertia(fn (AssertableInertia $page) => $page->where('statistics.classes_count', $classes));
            $this->get($url.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page->has('students', $cases)->has('requests', $cases));
            $this->get($url.'/pruefliste')->assertInertia(fn (AssertableInertia $page) => $page->has('municipalities', $classes));
        };
        $this->signIn('admin');
        $check($count, 2, 2);
        $this->schoolHead();
        $check($count - 1, 1, 1);
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('counts', null)->where('totals.classes', 1));
        $this->get($url.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.classes.0.assigned', 0)->where('houses.1.classes.0.assigned', null)->where('houses.1.assigned', 0));
    }

    public function test_sammelversand_nur_fuer_sichtbare_kinder(): void
    {
        config(['registry.teacher_email.allowed_domains' => ['schule.example']]);
        SecondTalkPlan::query()->toBase()->update(['notified_at' => null]);
        $this->schoolHead();
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/ze2/mitteilungen')->assertRedirect();
        $this->assertNotNull(SecondTalkPlan::query()->where('transition_student_id', $this->own->id)->sole()->notified_at);
        $this->assertNull(SecondTalkPlan::query()->where('transition_student_id', $this->foreign->id)->sole()->notified_at);
    }

    public function test_wunsch_mit_fremdem_kind_nur_mit_namen(): void
    {
        $wish = fn (TransitionStudent $of, TransitionStudent $with): PlacementWish => tap(new PlacementWish, fn (PlacementWish $w) => $w->forceFill([
            'transition_student_id' => $of->id, 'kind' => WishKind::WithStudent->value, 'target_student_id' => $with->id, 'source' => PlacementWish::SOURCE_SCHOOL])->save());
        $mine = $wish($this->own, $this->foreign);
        $theirs = $wish($this->foreign, $this->own);
        $this->withoutVite()->schoolHead();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche';
        $response = $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('wishes', 1)->where('navCounts.zuteilung-wuensche', 1)
            ->where('wishes.0.id', $mine->id)->where('wishes.0.detail', 'Frieda Fremdenkind')->where('wishes.0.target_student_id', null)->where('wishes.0.editable', false)
            ->where('students', fn ($students): bool => ! collect($students)->pluck('value')->contains($this->foreign->id)));
        $this->assertStringNotContainsString($this->foreign->id, (string) $response->getContent());
        $student = $this->get('/verwaltung/kinder/'.$this->own->id)->assertOk();
        $this->assertStringContainsString('Frieda Fremdenkind', (string) $student->getContent());
        $this->assertStringNotContainsString($this->foreign->id, (string) $student->getContent());

        // dieselbe Meldung wie bei einer unbekannten ID
        $new = fn (string $id): array => ['kind' => WishKind::WithStudent->value, 'target_student_id' => $id];
        $store = '/verwaltung/kinder/'.$this->own->id.'/wuensche';
        foreach ([$this->foreign->id, '01999999-9999-7999-8999-999999999999'] as $id) {
            $this->post($store, $new($id))->assertSessionHasErrors(['target_student_id' => 'Bitte ein Kind aus der Liste wählen.']);
        }
        $this->put('/verwaltung/wuensche/'.$mine->id, $new($this->kids['Ben']->id) + ['lock_version' => $mine->fresh()?->lock_version])->assertSessionHasErrors('wish');
        $this->put('/verwaltung/wuensche/'.$theirs->id, $new($this->kids['Ben']->id) + ['lock_version' => 1])->assertNotFound();
        $this->delete('/verwaltung/wuensche/'.$theirs->id, ['lock_version' => 1])->assertNotFound();
        $this->assertSame(2, PlacementWish::query()->count());
    }

    /** R5: Was auch aus einer anderen Rolle kommt, gilt für die ganze Schule; was nur aus der Funktion Schulleitung kommt, nicht. */
    public function test_recht_aus_zweiter_rolle_gilt_fuer_die_ganze_schule(): void
    {
        $user = $this->schoolHead();
        $this->assertFalse(HouseScope::has($user, $this->foreign, 'placement_decisions.read'));
        $this->assertTrue(HouseScope::has($user, $this->own, 'placement_decisions.read', 'placement_decisions.read_sensitive'));
        $user->forceFill(['role' => 'secretariat'])->save();
        $this->assertTrue(HouseScope::has($user, $this->foreign, 'placement_decisions.read'));
        $this->assertFalse(HouseScope::has($user, $this->foreign, 'transition_students.read_special_needs'));
    }

    /** Sekretariat, Lesen oder Auskunft dazu: Seite des fremden Kindes offen, Rückseite, Scans, Codes und Auskunft nicht (Auflagen 1551, 2168) */
    public function test_dokumente_und_auskunft_mit_zweiter_rolle(): void
    {
        $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $this->houseA->id, 'user_id' => $user->id])->save();
        $this->withoutVite();
        $this->get('/verwaltung/kinder/'.$this->own->id.'/auskunft')->assertOk();
        $unknown = $this->getJson('/verwaltung/kinder/01999999-9999-7999-8999-999999999999/auskunft')->assertNotFound()->json('message');
        $foreign = $this->getJson('/verwaltung/kinder/'.$this->foreign->id.'/auskunft')->assertNotFound()->json('message');
        $this->assertSame(str_replace('01999999-9999-7999-8999-999999999999', $this->foreign->id, (string) $unknown), $foreign);

        // Schullaufbahn: bis Paket 5d gesperrt (Auflage 2169)
        $learner = CareerEvent::factory()->create(['division' => 'B'])->learner;
        $this->get('/verwaltung/schullaufbahn/'.$learner->id.'/auskunft')->assertNotFound();

        $this->assertTrue(PaperScans::mayView($user, $this->own, DocumentCodes::SECOND_DECISION));
        $this->assertFalse(PaperScans::mayView($user, $this->foreign, DocumentCodes::SPECIAL_NEEDS));
        $this->assertFalse(PaperScans::mayView($user, $this->foreign, DocumentCodes::SECOND_DECISION));
    }

    public function test_regelseite_zeigt_fremde_schulhaeuser_nur_mit_gesamtzahl(): void
    {
        $this->withoutVite();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/schulhaus-regeln';
        $class = TransitionClass::query()->findOrFail($this->foreign->transition_class_id);
        $open = fn (int $expected) => fn (AssertableInertia $page) => $page
            ->where('schools', fn ($schools): bool => collect($schools)->firstWhere('id', $class->sending_school_id)['open'] === $expected);
        $this->signIn('admin');
        $this->get($url)->assertInertia($open(1))->assertInertia(fn (AssertableInertia $page) => $page->where('elsewhere', null));
        $this->schoolHead();
        $this->get($url)->assertInertia($open(0))->assertInertia(fn (AssertableInertia $page) => $page->where('elsewhere', [$this->houseB->id => ['open' => 1, 'assigned' => 0]]));
    }

    public function test_protokoll_zu_schulleitungen_fuenf_jahre_zu_kindern_ein_jahr(): void
    {
        $categories = (array) config('eduksx.security_log.categories');
        foreach (['house_heads_changed', 'house_rules_changed', 'house_deleted', 'house_archived', 'house_restored'] as $action) {
            $this->assertSame('roles', $categories['class_assignment.'.$action]);
        }
        $this->assertArrayNotHasKey('class_assignment.house_changed', $categories);
        $this->assertArrayNotHasKey('access.foreign_house', $categories);
    }

    public function test_abfragen_wachsen_nicht_mit_der_zahl_der_kinder(): void
    {
        $this->withoutVite()->schoolHead();
        $urls = array_map(fn (string $page): string => '/verwaltung/einschulungen/'.$this->round->id.'/'.$page, ['klassen', 'pruefstand', 'ze2', 'zuteilungswuensche']);
        $queries = function (string $url): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $before = array_map($queries, $urls);
        for ($i = 0; $i < 6; $i++) {
            $student = $this->placedStudent('Weitereskind', 'Nummer'.$i, 'A');
            PlacementDecision::query()->where('transition_student_id', $student->id)->get()->each(fn (PlacementDecision $d) => $d->forceFill(['parent_consent' => 'disagreed'])->save());
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B', 'parent_consent' => 'disagreed']);
        }
        foreach (array_map($queries, $urls) as $i => $count) {
            $this->assertLessThanOrEqual($before[$i] + 2, $count, $urls[$i]);
        }
    }

    public function test_hinweis_ohne_schulhaus(): void
    {
        $this->withoutVite();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('withoutHouse', true)->where('rounds.0.students_count', 0));
        $this->schoolHead();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('withoutHouse', false));
        SecondarySchoolHouseHead::query()->delete();
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('withoutHouse', false));
        $this->assertSame(2, SecondarySchoolHouse::query()->count());
    }
}
