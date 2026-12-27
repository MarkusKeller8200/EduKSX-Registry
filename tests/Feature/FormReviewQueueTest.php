<?php

namespace Tests\Feature;

use App\Access\RoleModel;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Form\FormReopener;
use App\Transition\Form\FormReviewService;
use App\Transition\Form\ReviewCause;
use App\Transition\ReopenReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Zuteilungsentscheid 1 als Prüfliste (#691, Auflagen 1900–1907): Zeilen ohne Grund, fünf Prüfstatus, Reihenfolge und
 * nächstes Formular im Prüfmodus, Auswahl nur mit IDs der Einschulung, angezeigter Stand. Nur erfundene Daten.
 */
final class FormReviewQueueTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private TransitionClass $second;

    /** @var array<string, TransitionStudent> */
    private array $kids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year + 1]);
        $this->class = $this->schoolClass('Primarschule Ahornfeld', 'Schulhaus Lindenhof', '6a');
        $this->second = $this->schoolClass('Primarschule Birkental', 'Schulhaus Rietacker', '6b');
        // Eingang: Anna vor drei Tagen, Bea vor zwei, Cora (andere Klasse) gestern
        $this->kids['anna'] = $this->kid($this->class, 'Anna', 'Muster', 3);
        $this->kids['bea'] = $this->kid($this->class, 'Bea', 'Beispiel', 2);
        $this->kids['cora'] = $this->kid($this->second, 'Cora', 'Fiktiv', 1);
    }

    private function schoolClass(string $municipality, string $school, string $name): TransitionClass
    {
        $municipality = SendingMunicipality::factory()->create(['name' => $municipality]);

        return TransitionClass::factory()->create([
            'transition_round_id' => $this->round->id, 'name' => $name,
            'sending_school_id' => SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id, 'name' => $school])->id,
        ]);
    }

    private function kid(TransitionClass $class, string $given, string $family, int $daysAgo): TransitionStudent
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'given_name' => $given, 'family_name' => $family]);
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $form->forceFill(['submitted_at' => now()->subDays($daysAgo)])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'parent_consent' => 'agreed']);

        return $student;
    }

    private function form(string $kid): TransitionForm
    {
        return TransitionForm::query()->where('transition_student_id', $this->kids[$kid]->id)->firstOrFail();
    }

    private function list(string $query = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/pruefstand'.$query;
    }

    /** @param  array<string, mixed>  $data */
    private function review(string $kid, array $data): TestResponse
    {
        return $this->post('/verwaltung/kinder/'.$this->kids[$kid]->id.'/pruefung', $data + ['version' => $this->version($kid)]);
    }

    private function version(string $kid): string
    {
        return FormReviewService::version(TransitionStudent::query()->with('form')->findOrFail($this->kids[$kid]->id));
    }

    private function student(string $kid, string $query = ''): string
    {
        return '/verwaltung/kinder/'.$this->kids[$kid]->id.'?pruefen=1'.$query;
    }

    /** Auswahl ohne Filter; dazu die zufällige Kennung der Liste (Auflage 1914) */
    private static function plainSelection(Collection $selection): bool
    {
        return preg_match('/^l[a-z0-9]{12}$/', (string) $selection->get('liste')) === 1
            && $selection->except('liste')->all() === ['gemeinde' => null, 'schulhaus' => null, 'klasse' => null, 'status' => null, 'sortierung' => 'eingang'];
    }

    public function test_liste_mit_schule_status_und_reihenfolge_ohne_grund(): void
    {
        app(FormReopener::class)->reopen($this->kids['bea']->load(['form', 'round']), ReopenReason::ParentsChanged, $this->signIn('admin'));
        $this->signIn('editor');
        $response = $this->get($this->list())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/pruefstand')->has('students', 3)
            ->where('selection', self::plainSelection(...))
            // nach Name: Beispiel, Fiktiv, Muster
            ->where('students.0.state', 'query')->where('students.0.submitted_at', null)->has('students.0.reopened_at')
            ->where('students.1.municipality', 'Primarschule Birkental')->where('students.1.school', 'Schulhaus Rietacker')->where('students.1.class', '6b')
            ->where('students.1.reopened_at', null)
            ->where('students.0.ranks', ['eingang' => 2, 'eingang-neu' => 2, 'stand' => 2, 'name' => 0])
            ->where('students.1.ranks', ['eingang' => 1, 'eingang-neu' => 0, 'stand' => 1, 'name' => 1])
            ->where('students.2.ranks', ['eingang' => 0, 'eingang-neu' => 1, 'stand' => 0, 'name' => 2]));
        $content = (string) $response->getContent();
        foreach (['parents_changed', 'Elternentscheid geändert', 'reason', 'review_cause'] as $value) {
            $this->assertStringNotContainsString($value, $content, $value);
        }
    }

    public function test_antwort_erhalten_und_erneut_pruefen(): void
    {
        $user = $this->signIn('editor');
        // Rückfrage → wieder abgeschlossen: Antwort erhalten; nach «geprüft» ist der Anlass weg
        $this->review('anna', ['result' => 'query', 'reason' => 'supplement'])->assertSessionHasNoErrors();
        $this->form('anna')->forceFill(['submitted_at' => now()])->save();
        $this->assertSame(ReviewCause::Query, $this->form('anna')->review_cause);
        $this->get($this->student('anna'))->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'answered'));
        $this->review('anna', ['result' => 'reviewed'])->assertSessionHasNoErrors();
        $this->assertNull($this->form('anna')->review_cause);
        $this->review('anna', ['result' => 'unreviewed'])->assertSessionHasNoErrors();
        $this->get($this->student('anna'))->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'unreviewed'));

        // ohne Rückfrage wieder geöffnet: erneut prüfen
        app(FormReopener::class)->reopen($this->kids['bea']->load(['form', 'round']), ReopenReason::Other, $user);
        $this->form('bea')->forceFill(['submitted_at' => now()])->save();
        $this->get($this->student('bea'))->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'changed'));
    }

    public function test_geaenderte_personalien_verlangen_die_erneute_pruefung(): void
    {
        $this->signIn('editor');
        // ungeprüft bleibt ungeprüft
        DB::transaction(fn () => FormReviewService::outdated($this->kids['anna']->id));
        $this->assertNull($this->form('anna')->review_cause);

        $this->review('anna', ['result' => 'reviewed'])->assertSessionHasNoErrors();
        DB::transaction(fn () => FormReviewService::outdated($this->kids['anna']->id));
        $form = $this->form('anna');
        $this->assertSame([null, null, ReviewCause::Change], [$form->reviewed_at, $form->reviewed_by_id, $form->review_cause]);
        $event = DB::table('security_events')->where('action', 'form.review_outdated')->first();
        $this->assertNotNull($event);
        $this->assertSame(['student_id' => $this->kids['anna']->id], json_decode((string) $event->details, true));
    }

    public function test_pruefmodus_folgt_der_reihenfolge_und_endet_bei_der_liste(): void
    {
        $this->signIn('editor');
        $this->get($this->student('bea'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('review_queue.pending', 3)->where('review_queue.next_url', $this->student('cora'))->where('review_queue.list_url', $this->list()));
        // ohne Prüfmodus keine Angaben zu anderen Kindern, danach bleibt die Seite
        $page = '/verwaltung/kinder/'.$this->kids['bea']->id;
        $this->get($page)->assertInertia(fn (AssertableInertia $page) => $page->where('review_queue', null));

        $selection = ['gemeinde' => null, 'schulhaus' => null, 'klasse' => null, 'status' => null, 'sortierung' => 'eingang'];
        $this->review('bea', ['result' => 'reviewed', 'selection' => $selection])->assertRedirect($this->student('cora'));
        // Rückfrage führt ebenfalls weiter, nach dem letzten zum übersprungenen
        $this->review('cora', ['result' => 'query', 'reason' => 'supplement', 'selection' => $selection])->assertRedirect($this->student('anna'));
        $this->review('anna', ['result' => 'reviewed', 'selection' => $selection])->assertRedirect($this->list())
            ->assertSessionHas('status', 'Voriges Formular als geprüft markiert. In dieser Auswahl ist nichts mehr zu prüfen.');
    }

    /** Rückfrage und «geprüft» verschieben das Kind in der Reihenfolge; trotzdem folgt das nächste, nicht das übersprungene. */
    public function test_uebersprungenes_formular_kommt_erst_am_ende_wieder(): void
    {
        $this->signIn('editor');
        // Anna übersprungen
        $this->review('bea', ['result' => 'query', 'reason' => 'supplement', 'selection' => ['sortierung' => 'eingang']])->assertRedirect($this->student('cora'));
        $this->form('bea')->forceFill(['submitted_at' => now()->subDays(2), 'review_cause' => null])->save();
        $this->review('bea', ['result' => 'reviewed', 'selection' => ['sortierung' => 'stand']])->assertRedirect($this->student('cora', '&sortierung=stand'));
    }

    public function test_pruefmodus_bleibt_in_der_auswahl(): void
    {
        $this->signIn('editor');
        $class = '&klasse='.$this->class->id.'&sortierung=name';
        $this->get($this->student('anna', '&klasse='.$this->class->id.'&sortierung=name'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('review_queue.pending', 2)->where('review_queue.next_url', $this->student('bea', $class)));
        $selection = ['klasse' => $this->class->id, 'status' => 'unreviewed', 'sortierung' => 'name'];
        $this->review('bea', ['result' => 'reviewed', 'selection' => $selection])
            ->assertRedirect('/verwaltung/kinder/'.$this->kids['anna']->id.'?pruefen=1&klasse='.$this->class->id.'&status=unreviewed&sortierung=name');
        // Cora ist noch ungeprüft, aber in einer anderen Klasse; der Status fällt weg, sonst wäre die Liste leer
        $this->review('anna', ['result' => 'reviewed', 'selection' => $selection])->assertRedirect($this->list('?klasse='.$this->class->id.'&sortierung=name'));
    }

    public function test_auswahl_nur_mit_ids_der_einschulung(): void
    {
        $other = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 5]);
        $foreign = TransitionClass::factory()->create(['transition_round_id' => $other->id]);
        $this->signIn('editor');
        $this->get($this->list('?klasse='.$foreign->id.'&gemeinde=Muster&schulhaus[]=x&status=none&sortierung=geheim&suche=Anna'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selection', self::plainSelection(...)));
        $this->review('anna', ['result' => 'reviewed', 'selection' => ['klasse' => $foreign->id, 'ziel' => 'https://fremd.example']])->assertSessionHasErrors('selection');
        $this->assertNull($this->form('anna')->reviewed_at);
        $this->review('anna', ['result' => 'reviewed', 'selection' => ['klasse' => $foreign->id]])->assertRedirect($this->student('bea'));

        // «nicht eintretend» ist nicht das nächste Formular
        $this->kids['bea']->forceFill(['not_entering_at' => now()])->save();
        $this->get($this->student('anna'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('review_queue.pending', 1)->where('review_queue.next_url', $this->student('cora')));
    }

    /** Auflage 1903: ohne Leserecht auf die Zuteilungsentscheide kein Weg zu einem anderen Kind. */
    public function test_ohne_leserecht_fuehrt_der_pruefmodus_nicht_weiter(): void
    {
        config()->set('access.today.roles.editor', ['transition_rounds.write', 'administration.access']);
        RoleModel::apply();
        $this->signIn('editor');
        $page = '/verwaltung/kinder/'.$this->kids['anna']->id;
        $this->from($page)->review('anna', ['result' => 'reviewed', 'selection' => ['sortierung' => 'eingang']])
            ->assertRedirect($page)->assertSessionHas('status', 'Formular als geprüft markiert.');
        $this->assertNotNull($this->form('anna')->reviewed_at);
    }

    public function test_geprueft_gilt_nur_fuer_den_angezeigten_stand(): void
    {
        $this->signIn('editor');
        $version = $this->version('anna');
        $this->get($this->student('anna'))->assertInertia(fn (AssertableInertia $page) => $page->where('review.version', $version)->where('review.decisions_visible', false));
        $this->kids['anna']->forceFill(['street_address' => 'Musterweg 2'])->save();
        $this->review('anna', ['result' => 'reviewed', 'version' => $version, 'selection' => []])->assertSessionHasErrors('review');
        // auch eine Rückfrage öffnet nur, was die Person gesehen hat; ohne Stand gilt nichts
        $this->review('anna', ['result' => 'query', 'reason' => 'supplement', 'version' => $version])->assertSessionHasErrors('review');
        $this->review('anna', ['result' => 'reviewed', 'version' => ''])->assertSessionHasErrors('version');
        $this->assertNotNull($this->form('anna')->submitted_at);
        $this->assertNull($this->form('anna')->reviewed_at);
        $version = $this->version('anna');
        $this->review('anna', ['result' => 'reviewed', 'version' => $version])->assertSessionHasNoErrors();
        $this->assertNotNull($this->form('anna')->reviewed_at);
        $this->signIn('admin');
        $this->get($this->student('anna'))->assertInertia(fn (AssertableInertia $page) => $page->where('review.decisions_visible', true));
    }

    public function test_migration_nur_fuer_laufende_einschulungen(): void
    {
        $migration = require database_path('migrations/2026_12_27_009000_add_review_cause_to_transition_forms.php');
        $migration->down();
        foreach (['anna', 'cora'] as $kid) {
            DB::table('transition_forms')->where('transition_student_id', $this->kids[$kid]->id)->update(['reopened_at' => now()->subDay()]);
        }
        $old = TransitionRound::factory()->create(['school_year_start' => (int) now()->year - 1, 'status' => 'closed', 'closed_at' => now()]);
        DB::table('transition_students')->where('id', $this->kids['cora']->id)->update(['transition_round_id' => $old->id, 'transition_class_id' => null]);
        // offen, aber nach dem Abschluss wieder geöffnet: Der Prüfstand war schon gelöscht
        $reopened = TransitionRound::factory()->open()->create(['school_year_start' => (int) now()->year - 2, 'reopened_at' => now()]);
        DB::table('transition_forms')->where('transition_student_id', $this->kids['bea']->id)->update(['reopened_at' => now()->subDay()]);
        DB::table('transition_students')->where('id', $this->kids['bea']->id)->update(['transition_round_id' => $reopened->id, 'transition_class_id' => null]);
        $migration->up();
        $this->assertSame(['query', null, null], array_map(
            fn (string $kid) => DB::table('transition_forms')->where('transition_student_id', $this->kids[$kid]->id)->value('review_cause'), ['anna', 'bea', 'cora']));
    }
}
