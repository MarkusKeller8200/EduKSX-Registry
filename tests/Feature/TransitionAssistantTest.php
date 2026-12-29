<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Mail\InvitationMail;
use App\Mail\QueryNoticeMail;
use App\Models\AccessLink;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondTalkPlan;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionMunicipalityReview;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\InvitationService;
use App\Transition\Form\FormReopener;
use App\Transition\Form\FormReviewService;
use App\Transition\Form\ReviewCause;
use App\Transition\Form\TransitionFormService;
use App\Transition\ParentConsent;
use App\Transition\Reminders;
use App\Transition\ReopenReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Assistent Übertritt (#110, #112, #113, Plan P1): Ablauf je Einschulung, Prüfliste mit Quittung je Gemeinde und
 * Sammelversand, Prüfstand der Formulare, Checkliste der Klassenlehrperson. Datenschutz-Auflagen 240–248.
 * Nur erfundene Daten mit festen Namen und .example-Adressen.
 */
final class TransitionAssistantTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private SendingMunicipality $ahorn;

    private SendingMunicipality $birken;

    private TransitionClass $otherClass;

    private TransitionTeacher $otherTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['schule.example']]);
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => (int) now()->year + 1,
            'submission_due_on' => now()->addMonths(2)->toDateString(),
            'links_valid_until_on' => now()->addMonths(4)->toDateString(),
        ]);
        $this->ahorn = SendingMunicipality::factory()->create(['name' => 'Primarschule Ahornfeld']);
        $this->birken = SendingMunicipality::factory()->create(['name' => 'Primarschule Birkental']);
        $schoolA = SendingSchool::factory()->create(['sending_municipality_id' => $this->ahorn->id, 'name' => 'Schulhaus Lindenhof 11']);
        $schoolB = SendingSchool::factory()->create(['sending_municipality_id' => $this->birken->id, 'name' => 'Schulhaus Rietacker 12']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $schoolA->id, 'name' => '6a']);
        $this->teacher = $this->teacherFor($this->class, 'klp.6a@schule.example', 'Lehrperson', 'Klara');
        $this->student = TransitionStudent::factory()->create([
            'transition_class_id' => $this->class->id, 'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
        ]);
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Testerin', 'given_name' => 'Léa']);
        $this->otherClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $schoolB->id, 'name' => '6b']);
        $this->otherTeacher = $this->teacherFor($this->otherClass, 'klp.6b@schule.example', 'Lehrer', 'Bruno');
        $this->foreignStudent = TransitionStudent::factory()->create(['transition_class_id' => $this->otherClass->id, 'family_name' => 'Fremdklasse', 'given_name' => 'Tim']);
    }

    private function teacherFor(TransitionClass $class, string $email, string $family, string $given): TransitionTeacher
    {
        $teacher = TransitionTeacher::factory()->create([
            'transition_round_id' => $this->round->id, 'email' => $email, 'family_name' => $family, 'given_name' => $given,
        ]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);

        return $teacher;
    }

    /** Abgeschlossenes Formular (erfunden) mit ZE1; optional Eltern nicht einverstanden. */
    private function submitted(TransitionStudent $student, string $consent = 'agreed'): TransitionForm
    {
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $form->forceFill(['submitted_at' => now(), 'special_needs_completed_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'parent_consent' => $consent]);
        if ($consent === ParentConsent::Disagreed->value) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'parent_consent' => ParentConsent::Disagreed->value]);
        }

        return $form->refresh();
    }

    private function confirm(SendingMunicipality $municipality): void
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$municipality->id.'/pruefung', ['confirm' => true])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @return array<string, mixed> */
    private function step(string $key, string $role = 'reader'): array
    {
        $this->signIn($role);
        $steps = null;
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$steps): void {
                $page->component('verwaltung/runden/ablauf');
                $steps = $page->toArray()['props']['steps'];
            });
        $this->assertIsArray($steps);
        foreach ($steps as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }
        $this->fail('Schritt '.$key.' fehlt.');
    }

    // ── #110 Ablauf ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_ablauf_zeigt_zwoelf_schritte_ohne_kindernamen(): void
    {
        $this->signIn('reader');
        $response = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/runden/ablauf')
            ->has('steps', 12)
            ->where('steps.0.number', 1)->where('steps.0.total', 12)->where('steps.0.office', 'Verwaltung Sek')
            ->where('steps.1.state', 'open')->where('steps.1.link', null)
            ->where('steps.10.state', 'open')->where('steps.10.label', 'Lernende einteilen')->where('steps.10.link', null)
            // Escola nur mit escola_transfers.write verlinkt
            ->where('steps.11.link', null));
        $content = (string) $response->getContent();
        foreach (['Bärtschi', 'Zoë', 'Testerin', 'Fremdklasse', 'klp.6a@schule.example'] as $name) {
            $this->assertStringNotContainsString($name, $content);
        }

        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('steps.11.link.href', '/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf'));
    }

    public function test_schritt_1_erledigt_ohne_die_freiwilligen_termine_der_zweitgespraeche(): void
    {
        // #213, U49: Meldung und «Zweitgespräche ab» sind freiwillig
        $this->round->forceFill([
            'status' => 'open', 'info_event_on' => '2027-01-10', 'preliminary_talk_due_on' => '2027-01-20', 'assessment_due_on' => '2027-02-01',
            'board_meeting_on' => '2027-05-01', 'effective_on' => '2027-08-16',
            'second_talk_report_due_on' => null, 'second_talks_from_on' => null,
        ])->save();
        $step = $this->step('open_school_year');
        $this->assertSame('done', $step['state']);
        $this->assertStringContainsString('5 von 5 Terminen', $step['progress']);
    }

    public function test_fristen_kommen_aus_dem_terminplan(): void
    {
        // Schlusstest: Schritte mit Termin im Terminplan standen auf «Frist: keine» oder nannten einen fremden Termin
        $this->round->forceFill([
            'data_delivery_due_on' => '2027-01-27', 'preliminary_talk_due_on' => '2027-02-12', 'transfer_talks_to_on' => '2027-03-24',
            'placement_from_on' => '2027-04-26', 'placement_to_on' => '2027-05-07',
        ])->save();
        $this->assertSame('2027-01-27', $this->step('upload_lists')['deadline']);
        $this->assertSame('2027-03-24', $this->step('parent_conversations')['deadline']);
        $this->assertSame('2027-04-26', $this->step('review_forms')['deadline']);
        $this->assertSame('2027-05-07', $this->step('school_assignment')['deadline']);
        // ohne Übertrittsgespräche im Terminplan gilt wie bisher das Gespräch zur voraussichtlichen Zuteilung
        $this->round->forceFill(['transfer_talks_to_on' => null])->save();
        $this->assertSame('2027-02-12', $this->step('parent_conversations')['deadline']);
    }

    public function test_ohne_wuensche_ist_die_pruefung_nach_der_frist_erledigt(): void
    {
        $this->round->forceFill(['placement_requests_due_on' => today()->addDays(3)])->save();
        $this->assertSame('open', $this->step('appeals_and_requests')['state']);
        $this->round->forceFill(['placement_requests_due_on' => today()->subDay()])->save();
        $step = $this->step('appeals_and_requests');
        $this->assertSame('done', $step['state']);
        $this->assertFalse($step['overdue']);
    }

    public function test_ablauf_nur_angemeldet(): void
    {
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertRedirect();
    }

    public function test_stand_wird_aus_den_daten_berechnet(): void
    {
        $this->assertSame('open', $this->step('upload_lists')['state']);
        ImportRun::factory()->create([
            'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->ahorn->id,
            'status' => 'applied', 'applied_at' => now(),
        ]);
        $step = $this->step('upload_lists');
        $this->assertSame('running', $step['state']);
        $this->assertSame('1 von 2 Schulgemeinden geliefert', $step['progress']);

        // Frist vorbei und nicht erledigt → überfällig
        $this->round->forceFill(['preliminary_talk_due_on' => now()->subDays(2)->toDateString()])->save();
        $step = $this->step('parent_conversations');
        $this->assertTrue($step['overdue']);
        $this->assertSame('open', $step['state']);
        $this->assertTrue($this->step('open_school_year')['current'] || $this->step('upload_lists')['current']);
    }

    public function test_einladen_und_liefern_zaehlen_lieferauftraege(): void
    {
        $step = $this->step('invite_primary_offices', 'editor');
        $this->assertSame('open', $step['state']);
        $this->assertSame('0 von 2 Schulgemeinden eingeladen', $step['progress']);
        $this->assertSame('/verwaltung/schulen?einschulung='.$this->round->id.'#schulgemeinden', $step['link']['href']);
        $this->assertNull($this->step('invite_primary_offices', 'reader')['link']);

        $due = now()->addDays(20)->toDateString();
        foreach ([$this->ahorn, $this->birken] as $municipality) {
            MunicipalityDelivery::query()->forceCreate([
                'organization_id' => $this->round->organization_id, 'transition_round_id' => $this->round->id,
                'sending_municipality_id' => $municipality->id, 'due_on' => $due, 'invited_at' => now(),
            ]);
        }
        $this->assertSame('done', $this->step('invite_primary_offices')['state']);
        $step = $this->step('upload_lists');
        $this->assertSame('open', $step['state']);
        $this->assertSame($due, $step['deadline']);

        // Gemeldete Lieferung zählt wie ein übernommener Import der Sek
        MunicipalityDelivery::query()->where('sending_municipality_id', $this->ahorn->id)->update(['delivered_at' => now()]);
        ImportRun::factory()->create([
            'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->birken->id,
            'status' => 'applied', 'applied_at' => now(),
        ]);
        $step = $this->step('upload_lists');
        $this->assertSame('done', $step['state']);
        $this->assertSame('2 von 2 Schulgemeinden geliefert', $step['progress']);
        $this->assertNull($step['deadline']);

        // Archivierte Gemeinden zählen nicht mehr
        $this->birken->refresh()->forceFill(['archived_at' => now()])->save();
        $this->assertSame('1 von 1 Schulgemeinden eingeladen', $this->step('invite_primary_offices')['progress']);
    }

    public function test_nicht_eintretende_kinder_zaehlen_nicht(): void
    {
        $this->submitted($this->student);
        TransitionStudent::query()->whereKeyNot($this->student->id)->where('transition_class_id', $this->class->id)->update(['not_entering_at' => now()]);
        $this->foreignStudent->forceFill(['not_entering_at' => now()])->save();

        $this->assertSame('1 von 1 Formularen begonnen', $this->step('parent_conversations')['progress']);
    }

    public function test_zahlen_zu_ze2_schulpflege_und_rekurs_nur_mit_read_sensitive(): void
    {
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'parent_consent' => null, 'referred_on' => now()->subDays(3)->toDateString(), 'decided_on' => now()->subDays(2)->toDateString(), 'appeal_filed_on' => now()->toDateString()]);
        $this->round->forceFill(['second_submission_due_on' => now()->subDay()->toDateString()])->save();

        // ohne read_sensitive: keine Zahl, neutraler Stand, kein «überfällig», kein Link (Auflagen 242, 261)
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            $ze2 = $this->step('plan_second_decision', $role);
            $this->assertSame('Den Stand sieht die Schulleitung.', $ze2['progress']);
            $this->assertSame('open', $ze2['state']);
            $this->assertFalse($ze2['overdue']);
            $this->assertNull($ze2['link']);
        }
        $this->assertNull($this->step('appeals_and_requests', 'reader')['progress']);
        $this->assertNull($this->step('appeals_and_requests', 'editor')['progress']);
        // Sekretariat: nur Wünsche, nichts zu Schulpflege und Rekurs (Auflage 266)
        $this->assertSame('0 Wünsche, davon 0 offen', $this->step('appeals_and_requests', 'secretariat')['progress']);
        $this->assertSame('1 ZE2-Fall (Eltern im ZE1 nicht einverstanden), 0 mit Lehrperson, 0 mitgeteilt', $this->step('plan_second_decision', 'admin')['progress']);
        $this->assertSame('1 an die Schulpflege überwiesen, 1 Rekurs, 1 noch hängig; 0 Wünsche, davon 0 offen', $this->step('appeals_and_requests', 'school_head')['progress']);
    }

    public function test_rekurse_und_wuensche_offen_bis_der_entscheid_eroeffnet_ist(): void
    {
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        $this->round->forceFill(['placement_requests_due_on' => now()->subDay()->toDateString()])->save();
        $case = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'parent_consent' => null, 'referred_on' => now()->subDays(3)->toDateString(), 'decided_on' => now()->subDays(2)->toDateString()]);
        $state = fn (string $role): string => $this->step('appeals_and_requests', $role)['state'];
        // beschlossen, aber noch nicht eröffnet (#862)
        $this->assertSame('running', $state('school_head'));
        // ohne read_sensitive verrät der Stand nichts über den Fall (Auflage 242)
        $this->assertSame('done', $state('secretariat'));

        $case->forceFill(['notified_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame('done', $state('school_head'));
        $case->forceFill(['appeal_filed_on' => now()->toDateString()])->save();
        $this->assertSame('running', $state('school_head'));
    }

    /** #862: Liegt nur noch ein Fall bei der Schulpflege, zählt deren Termin, nicht die abgelaufene Frist der Gesuche. */
    public function test_fall_bei_der_schulpflege_ist_nicht_wegen_der_gesuche_ueberfaellig(): void
    {
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'parent_consent' => null, 'referred_on' => now()->subDays(3)->toDateString(), 'decided_on' => null]);
        $wish = PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'outcome' => 'considered']);
        $gesuche = now()->subDays(5)->toDateString();
        $due = now()->addDays(20)->toDateString();
        $this->round->forceFill(['placement_requests_due_on' => $gesuche, 'board_decision_due_on' => $due, 'board_meeting_on' => null])->save();
        $step = $this->step('appeals_and_requests', 'school_head');
        $this->assertSame(['running', false, $due], [$step['state'], $step['overdue'], $step['deadline']]);

        // ohne Termin der Schulpflege keine Frist
        $this->round->forceFill(['board_decision_due_on' => null])->save();
        $step = $this->step('appeals_and_requests', 'school_head');
        $this->assertSame(['running', false, null], [$step['state'], $step['overdue'], $step['deadline']]);

        // Entscheid eröffnet, Rekurs hängig: Die Schule wartet, also keine Frist und nie «überfällig»
        $this->round->forceFill(['board_decision_due_on' => now()->subDay()->toDateString()])->save();
        $this->assertTrue($this->step('appeals_and_requests', 'school_head')['overdue']);
        PlacementDecision::query()->where('stage', 3)->update(['decided_on' => now()->subDays(2)->toDateString(), 'notified_on' => now()->subDay()->toDateString(), 'appeal_filed_on' => now()->toDateString()]);
        $step = $this->step('appeals_and_requests', 'school_head');
        $this->assertSame(['running', false, null], [$step['state'], $step['overdue'], $step['deadline']]);

        // ein offener Wunsch nach der Frist bleibt überfällig
        $wish->forceFill(['outcome' => 'open'])->save();
        $step = $this->step('appeals_and_requests', 'school_head');
        $this->assertSame(['running', true, $gesuche], [$step['state'], $step['overdue'], $step['deadline']]);
    }

    /** #868: Wer den Stand von «ZE2 planen» nicht sieht, erhält den nächsten Schritt; Übersicht und Ablauf nennen denselben. */
    public function test_schritt_mit_unbekanntem_stand_ist_nie_der_aktuelle(): void
    {
        $this->round->forceFill(['info_event_on' => now()->addDays(1), 'preliminary_talk_due_on' => now()->addDays(2), 'assessment_due_on' => now()->addDays(3),
            'board_meeting_on' => now()->addDays(90), 'effective_on' => now()->addDays(200)])->save();
        foreach ([$this->ahorn, $this->birken] as $municipality) {
            MunicipalityDelivery::query()->forceCreate(['organization_id' => $this->round->organization_id, 'transition_round_id' => $this->round->id,
                'sending_municipality_id' => $municipality->id, 'due_on' => now()->addDays(5)->toDateString(), 'invited_at' => now(), 'delivered_at' => now()]);
        }
        $this->signIn('admin');
        $this->confirm($this->ahorn);
        $this->confirm($this->birken);
        foreach (TransitionStudent::query()->where('transition_round_id', $this->round->id)->get() as $student) {
            $this->submitted($student, $student->is($this->student) ? ParentConsent::Disagreed->value : 'agreed')->forceFill(['reviewed_at' => now()])->save();
        }
        TransitionClass::query()->where('transition_round_id', $this->round->id)->get()
            ->each(fn (TransitionClass $class) => $class->forceFill(['status' => 'submitted'])->save());

        /** @return array{0: list<string>, 1: list<string>, 2: bool} aktueller Schritt im Ablauf und in der Übersicht, Stand von ZE2 sichtbar */
        $current = function (string $role): array {
            $this->signIn($role);
            $keys = fn (array $items): array => array_column(array_filter($items, fn (array $item): bool => $item['current']), 'key');
            $steps = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk()->viewData('page')['props']['steps'];
            $tasks = $this->get('/verwaltung/zuteilung')->assertOk()->viewData('page')['props']['tasks'];

            return [$keys($steps), $keys($tasks), array_column($tasks, 'known', 'key')['plan_second_decision']];
        };
        $next = ['appeals_and_requests'];
        $this->assertSame([['plan_second_decision'], ['plan_second_decision'], true], $current('school_head'));
        $this->assertSame([$next, $next, false], $current('secretariat'));

        // alle mitgeteilt: auch die Schulleitung ist beim nächsten Schritt
        $plan = SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id]);
        $plan->forceFill(['notified_at' => now(), 'notified_version' => $plan->lock_version + 1])->save();
        $this->assertSame([$next, $next, true], $current('school_head'));
        $this->assertSame([$next, $next, false], $current('secretariat'));
    }

    public function test_klassenabschluss_wartet_auf_den_zweiten_entscheid(): void
    {
        $this->round->forceFill(['submission_due_on' => now()->subDays(5)->toDateString(), 'second_submission_due_on' => now()->addDays(10)->toDateString()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => ParentConsent::Disagreed->value]);
        // Alle übrigen Kinder treten nicht ein; dieses geht ins Zweitgespräch
        TransitionStudent::query()->where('transition_round_id', $this->round->id)->whereKeyNot($this->student->id)->update(['not_entering_at' => now()]);

        $step = $this->step('submit_classes', 'admin');
        $this->assertSame([now()->addDays(10)->toDateString(), false], [$step['deadline'], $step['overdue']]);
        // ohne Zuteilung lesen verrät die Frist nichts über die Eltern (Auflage 14)
        $step = $this->step('submit_classes', 'reader');
        $this->assertSame([now()->subDays(5)->toDateString(), true], [$step['deadline'], $step['overdue']]);
    }

    public function test_schritte_9_und_10_mit_planung_und_wuenschen(): void
    {
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        $plan = SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id]);

        $ze2 = $this->step('plan_second_decision', 'admin');
        $this->assertSame('open', $ze2['state']);
        $this->assertSame('1 ZE2-Fall (Eltern im ZE1 nicht einverstanden), 1 mit Lehrperson, 0 mitgeteilt', $ze2['progress']);
        $this->assertSame('/verwaltung/einschulungen/'.$this->round->id.'/ze2', $ze2['link']['href']);

        // mitgeteilt und seither unverändert (ohne Ereignisse: Stand bleibt gleich)
        $plan->forceFill(['notified_at' => now(), 'notified_version' => $plan->lock_version + 1])->save();
        $this->assertSame('done', $this->step('plan_second_decision', 'admin')['state']);

        PlacementWish::factory()->create(['transition_student_id' => $this->student->id]);
        PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'outcome' => 'considered']);
        $wishes = $this->step('appeals_and_requests', 'secretariat');
        $this->assertSame('running', $wishes['state']);
        $this->assertSame('2 Wünsche, davon 1 offen', $wishes['progress']);
        $this->assertSame('/verwaltung/einschulungen/'.$this->round->id.'/zuteilungswuensche', $wishes['link']['href']);
        $this->assertNull($this->step('appeals_and_requests', 'reader')['link']);
    }

    public function test_zahl_der_abfragen_bleibt_konstant(): void
    {
        $count = function (): int {
            $this->signIn('admin');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        // ein ZE2-Fall schon vorher: Schritt 9 lädt die Fälle mit Eager Loading (Abfragen erst ab einem Kind)
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        $count(); // Einstellungen u. Ä. einmal laden
        $before = $count();
        foreach (range(1, 4) as $i) {
            $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Weitere '.$i]);
            $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id, 'name' => 'Schulhaus Bachwiese '.$i]);
            $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6z'.$i]);
            $this->teacherFor($class, 'klp.z'.$i.'@schule.example', 'Lehrperson', 'Zusatz');
            $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Muster', 'given_name' => 'Kind'.$i]);
            $this->submitted($student, ParentConsent::Disagreed->value);
            TransitionMunicipalityReview::query()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id, 'reviewed_at' => now(), 'classes_signature' => str_repeat('0', 64)]);
        }
        $this->assertSame($before, $count());
    }

    public function test_einschulung_nennt_den_naechsten_schritt(): void
    {
        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('next_step', 'Schuljahr eröffnen'));
    }

    // ── #112 Prüfliste, Quittung, Sammelversand ─────────────────────────────────────────────────────────────────

    public function test_pruefliste_zeigt_luecken_und_doppelte_ohne_kinder(): void
    {
        $school = $this->class->school;
        TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6c']);
        $bad = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6d']);
        $this->teacherFor($bad, 'keine-adresse', 'Ohneat', 'Otto');
        $this->teacherFor(TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6e']), 'jemand@freemail.example', 'Fremd', 'Fanny');
        // gleiche Lehrperson auch in einer Klasse von Birkental
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->otherClass->id, 'transition_teacher_id' => $this->teacher->id]);
        $otherSchool = SendingSchool::factory()->create(['sending_municipality_id' => $this->ahorn->id, 'name' => 'Schulhaus Sonnenberg 13']);
        // gleiche Klassenbezeichnung in zwei Schulhäusern ist üblich und keine Doppelte
        TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $otherSchool->id, 'name' => '6a']);

        // dieselbe Lehrperson auch in einer zweiten Klasse von Ahornfeld
        TransitionClassTeacher::factory()->create([
            'transition_class_id' => TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6f'])->id,
            'transition_teacher_id' => $this->teacher->id,
        ]);

        // mit invitations.write: Namen und Adressen
        $this->signIn('editor');
        $response = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/runden/pruefliste')
            ->has('municipalities', 2)
            ->where('with_addresses', true)
            ->where('municipalities.0.name', 'Primarschule Ahornfeld')
            ->where('municipalities.0.classes_without_teacher', fn ($list) => collect($list)->pluck('name')->sort()->values()->all() === ['6a', '6c'])
            ->where('municipalities.0.address_issues', fn ($list) => collect($list)->pluck('issue', 'email')->all() === ['keine-adresse' => 'Adresse ungültig', 'jemand@freemail.example' => 'Domain nicht freigegeben'])
            ->where('municipalities.0.duplicates', fn ($list) => collect($list)->pluck('subject')->sort()->values()->all() === ['Klara Lehrperson (klp.6a@schule.example)'])
            ->where('municipalities.0.duplicates', fn ($list) => collect($list)->firstWhere('subject', 'Klara Lehrperson (klp.6a@schule.example)')['hint'] === 'Gleiche Adresse auch in: Primarschule Birkental')
            ->where('municipalities.0.review.valid', false));

        // ohne invitations.write (reader): keine Namen, keine Adressen, nur Klassen und Anzahl (Datenschutzprüfung P1).
        // Fester Name der angemeldeten Person: ein Zufallsname wie «Klara …» stünde sonst selbst in der Seite.
        $this->signIn('reader')->forceFill(['name' => 'Lea Leserin'])->save();
        $response = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/runden/pruefliste')
            ->where('with_addresses', false)
            ->where('municipalities.0.teachers_count', 3)
            ->where('municipalities.0.address_issues', fn ($list) => collect($list)->map(fn ($i) => [$i['classes'], $i['issue'], $i['email'], $i['name']])->sortBy(0)->values()->all() === [
                ['6d', 'Adresse ungültig', null, null], ['6e', 'Domain nicht freigegeben', null, null],
            ])
            ->where('municipalities.0.duplicates', fn ($list) => collect($list)->pluck('subject')->sort()->values()->all() === ['Lehrperson der Klassen 6a, 6f'])
            // ohne invitations.write keine Vorschau des Sammelversands
            ->where('bulk', null)
            ->where('can_review', false));
        $content = (string) $response->getContent();
        foreach (['Bärtschi', 'Zoë', 'Testerin', 'Fremdklasse', '@schule.example', 'Schule.example', 'keine-adresse', 'freemail', 'Klara', 'Otto'] as $text) {
            $this->assertStringNotContainsString($text, $content);
        }
    }

    /** «Klassen geprüft» erst, wenn kein eintretendes Kind der Gemeinde ohne Klasse ist (#159 Teil B, Entscheid 5). */
    public function test_quittung_erst_ohne_kinder_ohne_klasse(): void
    {
        $unassigned = TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->ahorn->id,
            'family_name' => 'Ohneklasse', 'given_name' => 'Mia',
        ]);
        $this->signIn('editor');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung', ['confirm' => true])
            ->assertSessionHasErrors('review');
        $this->assertSame(0, TransitionMunicipalityReview::query()->count());
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('municipalities.0.unassigned_count', 1));

        // zugeteilt: Quittung möglich
        $unassigned->forceFill(['transition_class_id' => $this->class->id])->save();
        $this->confirm($this->ahorn);
        $this->assertSame(1, TransitionMunicipalityReview::query()->count());

        // nicht eintretende Kinder ohne Klasse zählen nicht
        TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->ahorn->id,
        ])->forceFill(['not_entering_at' => now()])->save();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('municipalities.0.unassigned_count', 0)
                ->where('municipalities.0.review.valid', true));
    }

    public function test_quittung_speichern_zuruecknehmen_und_protokollieren(): void
    {
        $this->signIn('reader');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung', ['confirm' => true])->assertForbidden();

        $editor = $this->signIn('editor');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung')->assertSessionHasErrors('confirm');
        $this->confirm($this->ahorn);
        $review = TransitionMunicipalityReview::query()->firstOrFail();
        $this->assertSame($editor->id, $review->reviewed_by_id);
        $event = DB::table('security_events')->where('action', 'municipality_review.confirmed')->first();
        $this->assertNotNull($event);
        $this->assertSame($editor->id, $event->actor_id);
        $this->assertStringContainsString($this->ahorn->id, (string) $event->details);
        $this->assertStringNotContainsString('schule.example', (string) json_encode($event));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('municipalities.0.review.valid', true)
                ->where('municipalities.0.review.reviewer', $editor->name));
        $this->assertSame('1 von 2 Schulgemeinden geprüft', $this->step('check_classes')['progress']);

        $this->signIn('editor');
        $this->delete('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung')->assertRedirect();
        $this->assertSame(0, TransitionMunicipalityReview::query()->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'municipality_review.withdrawn')->exists());
    }

    public function test_gemeinde_ohne_klassen_laesst_sich_nicht_quittieren(): void
    {
        $empty = SendingMunicipality::factory()->create(['name' => 'Primarschule Leerdorf']);
        $this->signIn('editor');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$empty->id.'/pruefung', ['confirm' => true])
            ->assertSessionHasErrors('review');
    }

    public function test_quittung_veraltet_nach_adressaenderung_und_import(): void
    {
        $this->signIn('admin');
        $this->confirm($this->ahorn);
        $this->travel(2)->minutes();
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu.6a@schule.example'])->assertSessionHasNoErrors();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('municipalities.0.review.stale', true)
                ->where('municipalities.0.review.valid', false));
        $this->assertSame('0 von 2 Schulgemeinden geprüft, 1 erneut zu prüfen', $this->step('check_classes')['progress']);

        // erneut quittieren, danach Import übernommen → wieder veraltet
        $this->signIn('admin');
        $this->confirm($this->ahorn);
        $this->travel(2)->minutes();
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->ahorn->id, 'status' => 'applied', 'applied_at' => now()]);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('municipalities.0.review.stale', true));
    }

    /** Klasse umbenannt, gelöscht, angelegt, Lehrperson zugeordnet oder entfernt → veraltet (Review P1). */
    public function test_quittung_veraltet_bei_geaendertem_klassenbestand(): void
    {
        $second = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        $this->teacherFor($second, 'klp.6c@schule.example', 'Lehrkraft', 'Carla');
        $stale = function (): bool {
            $value = null;
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
                ->assertInertia(function (AssertableInertia $page) use (&$value): void {
                    $value = $page->toArray()['props']['municipalities'][0]['review']['stale'];
                });

            return $value === true;
        };
        $this->signIn('admin');
        $cases = [
            'Stand der Klasse geändert (kein Bestandswechsel)' => [false, fn () => $this->class->forceFill(['status' => 'in_progress'])->save()],
            'Klasse umbenannt' => [true, fn () => $second->forceFill(['name' => '6x'])->save()],
            'Lehrperson zugeordnet' => [true, fn () => TransitionClassTeacher::factory()->create(['transition_class_id' => $second->id, 'transition_teacher_id' => $this->teacher->id])],
            // eine Lehrperson bleibt: ohne liesse sich danach nicht mehr bestätigen (#690)
            'Lehrperson entfernt' => [true, fn () => TransitionClassTeacher::query()->where('transition_class_id', $second->id)->where('transition_teacher_id', $this->teacher->id)->delete()],
            'Klasse gelöscht' => [true, fn () => $second->delete()],
            'Klasse angelegt' => [true, fn () => TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6d'])],
        ];
        foreach ($cases as $label => [$expected, $change]) {
            $this->confirm($this->ahorn);
            $this->assertFalse($stale(), $label.': frisch quittiert');
            // ohne Zeitsprung: die Prüfsumme erkennt die Änderung auch in derselben Sekunde
            $change();
            $this->assertSame($expected, $stale(), $label);
        }
    }

    // ── #690 Prüfstatus, Änderungen seit der Bestätigung, Domain ─────────────────────────────────────────────────

    /** @return array<string, mixed> Schulgemeinde Ahornfeld, wie sie die Seite zeigt */
    private function listed(int $index = 0): array
    {
        $row = null;
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$row, $index): void {
                $row = $page->toArray()['props']['municipalities'][$index];
            });
        $this->assertIsArray($row);

        return $row;
    }

    public function test_fehler_sperren_die_bestaetigung_hinweise_nicht(): void
    {
        $this->signIn('editor');
        $this->assertSame('open', $this->listed()['status']);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung';

        $empty = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        $this->assertSame('error', $this->listed()['status']);
        $this->post($url, ['confirm' => true])->assertSessionHasErrors(['review' => 'Bitte zuerst korrigieren. Ohne Lehrperson: 6c.']);

        $teacher = $this->teacherFor($empty, 'keine-adresse', 'Ohneat', 'Otto');
        $this->post($url, ['confirm' => true])->assertSessionHasErrors(['review' => 'Bitte zuerst korrigieren. Adresse der Lehrperson fehlt oder ist ungültig: 6c.']);
        $this->assertSame(0, TransitionMunicipalityReview::query()->count());

        // nicht freigegebene Domain ist nur ein Hinweis
        $teacher->forceFill(['email' => 'otto@primar.example'])->save();
        $this->assertSame('open', $this->listed()['status']);
        $this->confirm($this->ahorn);
        $this->assertSame('checked', $this->listed()['status']);
        $this->assertSame([], $this->listed()['changes']);
    }

    public function test_aenderungen_seit_der_bestaetigung_werden_genannt(): void
    {
        $second = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        $carla = $this->teacherFor($second, 'klp.6c@schule.example', 'Lehrkraft', 'Carla');
        $third = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6e']);
        $this->teacherFor($third, 'klp.6e@schule.example', 'Weg', 'Emil');
        $this->signIn('editor');
        $this->confirm($this->ahorn);
        // gespeichert sind weder Namen noch Adressen (Auflage 1890), auch nicht in der Historie
        $stored = (string) DB::table('transition_municipality_reviews')->value('classes_snapshot');
        $history = (string) json_encode(DB::table('data_changes')->where('subject_type', 'transition_municipality_reviews')->get());
        $this->assertStringContainsString('municipality_reviews', $history);
        foreach (['klp.6a', 'schule.example', 'Klara', 'Lehrperson', 'Carla'] as $text) {
            $this->assertStringNotContainsString($text, $stored);
            $this->assertStringNotContainsString($text, $history);
        }
        $this->assertStringNotContainsString(json_decode($stored, true)['teachers'][$carla->id]['email'], $history);

        $this->travel(2)->minutes();
        $this->teacher->forceFill(['email' => 'neu.6a@schule.example'])->save();
        $carla->forceFill(['family_name' => 'Neuname'])->save();
        $second->forceFill(['name' => '6x'])->save();
        $third->delete();
        $new = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6d']);
        $this->teacherFor($new, 'klp.6d@schule.example', 'Neu', 'Dora');
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->ahorn->id, 'status' => 'applied', 'applied_at' => now()]);

        $row = $this->listed();
        $this->assertSame('changed', $row['status']);
        $this->assertSame([
            'Neue Klassenliste importiert am '.now('Europe/Zurich')->format('d.m.Y'),
            'Klasse 6a: E-Mail-Adresse geändert (Klara Lehrperson)',
            'Klasse 6d: neu erfasst',
            'Klasse 6x: hiess vorher 6c',
            'Klasse 6x: Name der Lehrperson geändert, neu Carla Neuname',
            'Klasse 6e: gelöscht',
        ], $row['changes']);
        $this->assertSame(['6a' => true, '6d' => true, '6x' => true], collect($row['classes'])->pluck('changed', 'name')->all());

        // ohne invitations.write ohne Namen und ohne Zugänge
        $this->signIn('reader');
        $row = $this->listed();
        $this->assertContains('Klasse 6a: E-Mail-Adresse geändert', $row['changes']);
        $this->assertStringNotContainsString('Neuname', (string) json_encode($row));
        $this->assertSame([[], [], []], array_column($row['classes'], 'teachers'));

        // Bestätigung von vor #690 ohne Prüfstand: veraltet, nur der Import lässt sich nennen
        DB::table('transition_municipality_reviews')->update(['classes_snapshot' => null]);
        $row = $this->listed();
        $this->assertCount(1, $row['changes']);
        $this->assertFalse($row['changes_complete']);
    }

    /** Zwischen Öffnen und Bestätigen geändert: nichts wird bestätigt (#690). */
    public function test_bestaetigt_wird_nur_der_angezeigte_stand(): void
    {
        $this->teacher->forceFill(['note' => 'Notiz der Primar'])->save();
        $this->signIn('editor');
        $row = $this->listed();
        $this->assertNull($row['classes'][0]['teachers'][0]['note']);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung';
        $this->teacher->forceFill(['email' => 'anders.6a@schule.example'])->save();
        $this->post($url, ['confirm' => true, 'seen' => $row['seen']])->assertSessionHasErrors('review');
        $this->assertSame(0, TransitionMunicipalityReview::query()->count());

        $this->post($url, ['confirm' => true, 'seen' => $this->listed()['seen']])->assertSessionHasNoErrors();
        $this->assertSame('checked', $this->listed()['status']);
    }

    public function test_domain_direkt_freigeben(): void
    {
        $second = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        $this->teacherFor($second, 'carla@primar.example', 'Lehrkraft', 'Carla');
        $third = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6d']);
        $this->teacherFor($third, 'dora@primar.example', 'Lehrkraft', 'Dora');
        $private = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6e']);
        $this->teacherFor($private, 'emil@gmail.com', 'Lehrkraft', 'Emil');
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/domain';

        $this->signIn('reader');
        $this->post($url, ['domain' => 'primar.example'])->assertForbidden();
        $row = $this->listed();
        $this->assertSame([[], []], [$row['domains'], $row['allowed_domains']]);
        $this->assertStringNotContainsString('primar.example', (string) json_encode($row));

        // ohne frischen zweiten Faktor bleibt alles, wie es ist (Auflage 1891)
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp(), TwoFactor::SESSION_STEP_UP => 0]);
        $this->postJson($url, ['domain' => 'primar.example'])->assertStatus(423);
        $this->assertNull($this->ahorn->refresh()->teacher_email_domains);

        $this->signIn('admin');
        $domains = collect($this->listed()['domains'])->keyBy('domain');
        $this->assertSame(['domain' => 'primar.example', 'teachers' => 2, 'blocked' => null], $domains['primar.example']);
        $this->assertStringContainsString('dienstliche Adresse', (string) $domains['gmail.com']['blocked']);
        // nur hier gemeldete Domains, nie Freemail
        foreach (['gmail.com', 'fremd.example', 'schule.example'] as $domain) {
            $this->post($url, ['domain' => $domain])->assertSessionHasErrors('domain');
        }
        $this->assertNull($this->ahorn->refresh()->teacher_email_domains);

        $this->post($url, ['domain' => 'primar.example'])->assertSessionHasNoErrors();
        // die bisher geltende Vorgabe bleibt erhalten
        $this->assertSame('schule.example,primar.example', $this->ahorn->refresh()->teacher_email_domains);
        $this->assertSame(['gmail.com'], array_column($this->listed()['domains'], 'domain'));
        $this->assertTrue(DB::table('security_events')->where('action', 'municipality.teacher_domains_changed')->exists());
        $this->assertNull($this->birken->refresh()->teacher_email_domains);
    }

    public function test_sammelversand_nennt_ausgeschlossene_klassen_mit_grund(): void
    {
        $invited = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        app(InvitationService::class)->issue($invited, $this->teacherFor($invited, 'klp.6c@schule.example', 'Lehrkraft', 'Carla'));
        $this->signIn('editor');
        $this->confirm($this->ahorn);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('bulk.recipients.0.municipality', 'Primarschule Ahornfeld')
                ->where('bulk.excluded', fn ($list) => collect($list)->map(fn ($e) => [$e['class'], $e['municipality'], $e['reason'], $e['name']])->all() === [
                    ['6b', 'Primarschule Birkental', 'not_reviewed', null], ['6c', 'Primarschule Ahornfeld', 'active_link', 'Carla Lehrkraft'],
                ]));
    }

    public function test_fremde_organisation_ist_unsichtbar(): void
    {
        $this->submitted($this->student);
        $this->signIn('admin');
        $round = '/verwaltung/einschulungen/'.$this->round->id;
        $own = config('registry.organization_id');

        // Gemeinde einer fremden Organisation über die eigene Einschulung
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);
        $foreignMunicipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Fremdau']);
        config(['registry.organization_id' => $own]);
        $this->post($round.'/gemeinden/'.$foreignMunicipality->id.'/pruefung', ['confirm' => true])->assertNotFound();
        $this->delete($round.'/gemeinden/'.$foreignMunicipality->id.'/pruefung')->assertNotFound();

        // eigene Daten aus Sicht einer fremden Organisation
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);
        $this->get($round.'/ablauf')->assertNotFound();
        $this->get($round.'/pruefliste')->assertNotFound();
        $this->get($round.'/pruefstand')->assertNotFound();
        $this->post($round.'/gemeinden/'.$this->ahorn->id.'/pruefung', ['confirm' => true])->assertNotFound();
        $this->delete($round.'/gemeinden/'.$this->ahorn->id.'/pruefung')->assertNotFound();
        $this->post($round.'/einladungen', ['expected' => 1])->assertNotFound();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed'])->assertNotFound();

        config(['registry.organization_id' => $own]);
        $this->assertSame(0, TransitionMunicipalityReview::query()->withoutGlobalScopes()->count());
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('reviewed_at'));
        Mail::assertNothingSent();
    }

    public function test_nach_dem_abschluss_bleibt_nur_die_uebergabe_offen(): void
    {
        $current = function (): array {
            $steps = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ablauf')->viewData('page')['props']['steps'];

            return array_values(array_filter($steps, fn (array $s): bool => $s['current']));
        };
        $this->signIn('admin');
        $this->assertCount(1, $current());
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        // solange Daten der Kinder da sind, mahnt die Übergabe an die Schulverwaltung; alles andere ist beendet
        $this->assertSame(['escola_import'], array_column($current(), 'key'));
        TransitionStudent::query()->where('transition_round_id', $this->round->id)->delete();
        $this->assertSame([], $current());
    }

    public function test_quittung_gesperrt_nach_abschluss_der_einschulung(): void
    {
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/gemeinden/'.$this->ahorn->id.'/pruefung', ['confirm' => true])
            ->assertSessionHasErrors('review');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertSessionHasErrors('bulk');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_review', false)->where('bulk', null));
    }

    public function test_sammelversand_nur_an_gepruefte_klassen_ohne_aktiven_link(): void
    {
        // zweite Klasse in Ahornfeld mit bereits gültigem Link
        $invited = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6c']);
        $invitedTeacher = $this->teacherFor($invited, 'klp.6c@schule.example', 'Lehrkraft', 'Carla');
        $oldLink = app(InvitationService::class)->issue($invited, $invitedTeacher);
        Mail::fake();

        $this->signIn('editor');
        $this->confirm($this->ahorn);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefliste')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('bulk.count', 1)
                ->where('bulk.recipients.0.email', 'klp.6a@schule.example')
                ->where('bulk.skipped.active_link', 1)
                ->where('bulk.skipped.not_reviewed', 1));

        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertSessionHasNoErrors()->assertRedirect();
        Mail::assertSent(InvitationMail::class, 1);
        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail): bool {
            $this->assertStringNotContainsString('Bärtschi', $mail->render());

            return $mail->hasTo('klp.6a@schule.example');
        });
        // bestehender Link bleibt gültig, Birkental (nicht quittiert) erhält nichts
        $this->assertNull($oldLink->refresh()->revoked_at);
        $this->assertSame(0, AccessLink::query()->where('transition_class_id', $this->otherClass->id)->count());
        $bulk = DB::table('security_events')->where('action', 'invitation.bulk_sent')->first();
        $this->assertNotNull($bulk);
        $this->assertSame(1, json_decode((string) $bulk->details, true)['count'] ?? null);
        $this->assertStringNotContainsString('schule.example', (string) DB::table('security_events')->pluck('details')->implode(' '));

        // zweimal auslösen: nichts mehr offen, nichts gesendet
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertSessionHasErrors('bulk');
        Mail::assertSent(InvitationMail::class, 1);
        $this->assertSame(2, AccessLink::query()->whereNull('revoked_at')->count());
    }

    public function test_sammelversand_sendet_nichts_bei_abweichender_zahl_oder_veralteter_quittung(): void
    {
        $this->signIn('admin');
        $this->confirm($this->ahorn);
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 2])->assertSessionHasErrors('bulk');
        Mail::assertNothingSent();

        $this->travel(2)->minutes();
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu.6a@schule.example'])->assertSessionHasNoErrors();
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertSessionHasErrors('bulk');
        Mail::assertNothingSent();
        $this->assertSame(0, AccessLink::query()->count());
    }

    public function test_sammelversand_nur_mit_recht_und_offener_einschulung(): void
    {
        $this->signIn('reader');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertForbidden();

        $this->round->forceFill(['status' => 'draft'])->save();
        $this->signIn('editor');
        $this->confirm($this->ahorn);
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/einladungen', ['expected' => 1])->assertSessionHasErrors('bulk');
        Mail::assertNothingSent();
    }

    // ── #113 Prüfstand ──────────────────────────────────────────────────────────────────────────────────────────

    /** Stand, wie ihn die Seite des Kindes mitschickt (Auflage 1904) */
    private function version(TransitionStudent $student): string
    {
        return FormReviewService::version(TransitionStudent::query()->with('form')->findOrFail($student->id));
    }

    public function test_nur_abgeschlossene_formulare_lassen_sich_pruefen(): void
    {
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertSessionHasErrors('review');

        $this->submitted($this->student);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefstand')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/runden/pruefstand')
                ->has('students', 1)->where('students.0.state', 'unreviewed')->where('students.0.family_name', 'Bärtschi'));
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'reviewed'));
        $this->assertTrue(DB::table('security_events')->where('action', 'form.reviewed')->exists());
        $this->assertSame('1 von 1 abgeschlossenen Formularen geprüft, 0 Rückfragen offen', $this->step('review_forms')['progress']);

        // zurücknehmen
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'unreviewed'])->assertSessionHasNoErrors();
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('reviewed_at'));
        $this->assertTrue(DB::table('security_events')->where('action', 'form.review_withdrawn')->exists());
    }

    public function test_pruefstand_lesen_ja_setzen_nur_mit_recht(): void
    {
        $this->submitted($this->student);
        $this->signIn('reader');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefstand')->assertOk();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertForbidden();
    }

    public function test_erneutes_abschliessen_macht_die_pruefung_ungueltig(): void
    {
        $this->submitted($this->student);
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'supplement', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->forceFill(['submitted_at' => now()])->save();

        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'answered'));
    }

    /** Auflage 1902: Der Anlass der erneuten Prüfung bleibt in der Schulverwaltung Sek. */
    public function test_klassenlehrperson_sieht_den_anlass_nicht(): void
    {
        $this->submitted($this->student);
        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
        $this->signInTeacher();
        foreach (ReviewCause::cases() as $cause) {
            $form->refresh()->forceFill(['review_cause' => $cause])->save();
            foreach (['/uebertritt/uebersicht', '/uebertritt/unterschriften', '/uebertritt/kinder/'.$this->student->id] as $url) {
                $content = (string) $this->get($url)->assertOk()->getContent();
                foreach (['review_cause', 'Antwort erhalten', 'Erneut prüfen', 'Nachträgliche Änderung', '&quot;answered&quot;', '&quot;changed&quot;'] as $value) {
                    $this->assertStringNotContainsString($value, $content, $url.' '.$value);
                }
            }
        }
    }

    /** Wiederöffnen leert die Prüfung in derselben Transaktion; erneuter Abschluss in derselben Sekunde ist ungeprüft. */
    public function test_wiederoeffnen_leert_die_pruefung(): void
    {
        $this->submitted($this->student);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();
        $this->freezeSecond(function (): void {
            $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();
            $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
            $this->assertNull($form->reviewed_at);
            $this->assertNull($form->reviewed_by_id);
            $form->forceFill(['submitted_at' => now()])->save();
            $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('review.state', 'changed')->where('review.reviewed_at', null));
        });
    }

    public function test_pruefstand_schreibt_das_leseprotokoll(): void
    {
        $this->submitted($this->student);
        $this->submitted($this->foreignStudent);
        $this->signIn('reader');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefstand')->assertOk();
        $event = DB::table('security_events')->where('action', 'placement_decisions.read')->latest('id')->first();
        $this->assertNotNull($event);
        $details = json_decode((string) $event->details, true);
        $this->assertSame(['context' => 'list', 'round_id' => $this->round->id, 'count' => 2], $details);
    }

    public function test_rueckfrage_oeffnet_das_formular_ohne_mail_und_meldet_den_grund(): void
    {
        $this->submitted($this->student);
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'version' => $this->version($this->student)])->assertSessionHasErrors('reason');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'Freitext statt Grund', 'version' => $this->version($this->student)])->assertSessionHasErrors('reason');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'supplement', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();

        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
        $this->assertNull($form->submitted_at);
        $this->assertNotNull($form->reopened_at);
        $this->assertSame('supplement', $form->reopen_reason_category);
        // keine Mail (Auflage 240); Protokoll ohne Grund (Auflage 243)
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        // am nächsten Morgen ein Hinweis ohne Kind, Klasse und Grund, einmal je Stand
        $reminders = app(Reminders::class);
        $sentBefore = $reminders->sendQueriesDue($this->round);
        $this->assertSame(0, $sentBefore, 'ohne gültigen Link keine Mail');
        foreach (['form.reopened', 'form.query_opened'] as $action) {
            $event = DB::table('security_events')->where('action', $action)->first();
            $this->assertNotNull($event, $action);
            $this->assertStringNotContainsString('supplement', (string) $event->details);
        }
        $this->assertSame('0 von 0 abgeschlossenen Formularen geprüft, 1 Rückfragen offen', $this->step('review_forms')['progress']);

        // KLP der eigenen Klasse sieht Rückfrage mit Grund und in der Checkliste
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('student.query_reason', 'Angaben ergänzen'));
        $this->get('/uebertritt/uebersicht')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.checklist.query', true)
                ->where('students.0.checklist.submitted', false));
    }

    public function test_rueckfrage_meldet_am_morgen_ohne_angaben_zum_kind(): void
    {
        $this->inviteTeacher();
        $this->submitted($this->student);
        $reminders = app(Reminders::class);
        $this->assertSame(0, $reminders->sendQueriesDue($this->round));
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'supplement', 'version' => $this->version($this->student)])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->assertSame(1, $reminders->sendQueriesDue($this->round));
        Mail::assertSent(QueryNoticeMail::class, function (QueryNoticeMail $mail): bool {
            foreach (['Bärtschi', 'Zoë', '6a', 'Angaben ergänzen'] as $text) {
                $this->assertStringNotContainsString($text, $mail->envelope()->subject.$mail->render());
            }

            return $mail->hasTo($this->teacher->email);
        });
        $this->travel(1)->days();
        $this->assertSame(0, $reminders->sendQueriesDue($this->round));
    }

    public function test_rueckfrage_nur_fuer_die_eigene_klasse_sichtbar(): void
    {
        $this->submitted($this->foreignStudent);
        app(FormReopener::class)->reopen($this->foreignStudent->load('form'), ReopenReason::Signature, $this->signIn('admin'));

        // KLP von 6a: fremdes Kind nicht erreichbar (BOLA, Auflagen 240, 248)
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
        $response = $this->get('/uebertritt/uebersicht')->assertOk();
        $this->assertStringNotContainsString('Fremdklasse', (string) $response->getContent());
        $this->assertStringNotContainsString('Unterschrift fehlt oder neu nötig', (string) $response->getContent());
    }

    public function test_rueckfrage_mit_allen_sperren_des_wiederoeffnens(): void
    {
        $this->submitted($this->student, ParentConsent::Disagreed->value);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'parent_consent' => null]);

        // Stufe 3: ohne read_sensitive neutrale Meldung ohne Schulpflege (Auflage 241)
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'other', 'version' => $this->version($this->student)])
            ->assertSessionHasErrors(['reason' => FormReopener::BOARD_NEUTRAL]);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'query', 'reason' => 'other', 'version' => $this->version($this->student)])
            ->assertSessionHasErrors(['reason' => TransitionFormService::REOPEN_BOARD]);
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));

        // «nicht eintretend»: weder prüfen noch Rückfrage
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->submitted($other);
        $other->forceFill(['not_entering_at' => now()])->save();
        $this->post('/verwaltung/kinder/'.$other->id.'/pruefung', ['result' => 'query', 'reason' => 'other', 'version' => $this->version($other)])->assertSessionHasErrors('reason');
        $this->post('/verwaltung/kinder/'.$other->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($other)])->assertSessionHasErrors('review');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/pruefstand')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('students', 1));

        // abgeschlossene Einschulung: nur lesen
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/pruefung', ['result' => 'reviewed', 'version' => $this->version($this->student)])->assertSessionHasErrors('review');
    }

    // ── Checkliste der Klassenlehrperson (#110, Auflage 248) ────────────────────────────────────────────────────

    public function test_checkliste_der_klp_nur_ja_nein_der_eigenen_klasse(): void
    {
        $this->submitted($this->student);
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('students', 2)
                ->where('checklist_items.conversation', 'Gespräch')
                ->where('students.0.name', fn (string $name): bool => str_ends_with($name, ' Bärtschi'))
                ->where('students.0.checklist', [
                    'conversation' => true, 'form' => true, 'signature' => false, 'submitted' => true, 'query' => false,
                ])
                ->where('students.1.checklist.submitted', false)
                ->where('students.1.checklist.conversation', false));
    }

    // ── Datenbank ───────────────────────────────────────────────────────────────────────────────────────────────

    /** migrate → rollback → migrate (SQLite): P1 und alle späteren Migrationen (P2 #111 ff.) zurücknehmen und neu anlegen. */
    public function test_migrationen_lassen_sich_zuruecknehmen(): void
    {
        // spätere Pakete (P2 ff.) hängen Migrationen an: alles ab der ersten Migration von P1 zurücknehmen
        $first = DB::table('migrations')->where('migration', '2026_12_09_010100_add_review_to_transition_forms')->value('id');
        $this->assertNotNull($first);
        $this->assertTrue(DB::table('migrations')->where('migration', '2026_12_09_010200_create_transition_municipality_reviews')->exists());
        $steps = DB::table('migrations')->where('id', '>=', $first)->count();
        $this->artisan('migrate:rollback', ['--step' => $steps, '--force' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('transition_municipality_reviews'));
        $this->assertFalse(Schema::hasColumn('transition_forms', 'reviewed_at'));
        $this->assertFalse(Schema::hasColumn('transition_forms', 'reviewed_by_id'));
        $this->assertFalse(Schema::hasTable('municipality_deliveries'));
        $this->assertFalse(Schema::hasColumn('users', 'sending_municipality_id'));
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('municipality_deliveries'));
        $this->assertTrue(Schema::hasTable('transition_municipality_reviews'));
        $this->assertTrue(Schema::hasColumn('transition_municipality_reviews', 'classes_signature'));
        $this->assertTrue(Schema::hasColumn('transition_forms', 'reviewed_by_id'));
    }
}
