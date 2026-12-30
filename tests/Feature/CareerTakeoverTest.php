<?php

namespace Tests\Feature;

use App\Career\CareerEventType;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\Learner;
use App\Models\OutboxEvent;
use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\Process\NotEnteringService;
use App\Transition\ReadLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Übernahme aus der Einschulung (#81): je Kind Person und Eintritt Sek 1 mit Abteilung der massgebenden Zuteilung, ohne
 * Dubletten, nur K1 (Auflage 218), Verknüpfung über den Namen gezählt und protokolliert (Auflage 219), Rechte, Löschvorschlag
 * und Löschung der Übertrittsdaten (R9, Auflage 222). Nur erfundene Daten.
 */
final class CareerTakeoverTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private TransitionClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'closed', 'closed_at' => '2027-06-30 12:00:00']);
        $school = SendingSchool::factory()->create(['name' => 'Primarschule Erfunden']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
    }

    private function child(string $family, string $given, string $born, ?string $ze1, ?string $ze2 = null, array $extra = []): TransitionStudent
    {
        $student = TransitionStudent::factory()->withSocialSecurityNumber()->create([
            'transition_class_id' => $this->class->id, 'family_name' => $family, 'given_name' => $given, 'born_on' => $born,
        ] + $extra);
        if ($ze1 !== null || $ze2 !== null) {
            // Formular abgeschlossen: erst dann zählen ZE1/ZE2 (EffectivePlacement)
            TransitionForm::factory()->create(['transition_student_id' => $student->id])->forceFill(['submitted_at' => now()])->save();
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => $ze1]);
        }
        if ($ze2 !== null) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'division' => $ze2]);
        }

        return $student;
    }

    /** Eltern mit ZE1 und ZE2 nicht einverstanden (parent_consent ist verschlüsselt: über das Modell). */
    private function disagreed(TransitionStudent $student): void
    {
        foreach (PlacementDecision::query()->where('transition_student_id', $student->id)->get() as $decision) {
            $decision->forceFill(['parent_consent' => 'disagreed'])->save();
        }
    }

    public function test_uebernahme_legt_person_und_eintritt_an_ohne_dubletten(): void
    {
        $a = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $b = $this->child('Musterkind', 'Ben', '2015-04-05', 'C', 'B');
        $this->child('Gymikind', 'Gina', '2015-06-07', null);
        $admin = $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertRedirect('/verwaltung/schullaufbahn/uebernahme')
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'neu erfasst 2') && str_contains($s, 'ohne Abteilung nicht übernommen 1')
                && ! str_contains($s, 'Testkind'));

        $this->assertSame(2, Learner::query()->count());
        $anna = Learner::query()->where('given_name', 'Anna')->firstOrFail();
        $entry = $anna->events()->firstOrFail();
        $this->assertSame(CareerEventType::Entry, $entry->event_type);
        $this->assertSame('2027-08-01', $entry->occurred_on->toDateString());
        $this->assertSame(2027, $entry->school_year_start);
        $this->assertSame('A', $entry->division);
        $this->assertSame(1, $entry->grade);
        $this->assertSame('Primarschule Erfunden', $entry->origin_school);
        $this->assertSame($admin->id, $entry->recorded_by_id);
        // ZE2 ist massgebend
        $this->assertSame('B', Learner::query()->where('given_name', 'Ben')->firstOrFail()->events()->firstOrFail()->division);
        $this->assertSame($anna->id, $a->refresh()->learner_id);
        $this->assertNotNull($b->refresh()->career_transferred_at);
        $this->assertNotNull($this->round->refresh()->career_transferred_at);
        $this->assertSame(2, OutboxEvent::query()->where('type', 'registry.learner.enrolled')->count());

        // zweiter Lauf: keine Dubletten
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'neu erfasst 0') && str_contains($s, 'schon übernommen 2'));
        $this->assertSame(2, Learner::query()->count());
        $this->assertSame(2, CareerEvent::query()->count());
        $this->assertSame(2, DB::table('security_events')->where('action', 'career.takeover')->count());
    }

    public function test_abteilung_aus_massgebender_zuteilung_rekurs_schulpflege_ze2_ze1(): void
    {
        // Rekursentscheid «geändert» vor Schulpflege vor ZE2 vor ZE1 (EffectivePlacement, #66 U30/U38)
        $appeal = $this->child('Rekurskind', 'Rita', '2015-01-02', 'C', 'C');
        $this->disagreed($appeal);
        PlacementDecision::factory()->create([
            'transition_student_id' => $appeal->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
            'referred_on' => '2027-04-30', 'decided_on' => '2027-05-20', 'appeal_filed_on' => '2027-05-30',
            'appeal_decided_on' => '2027-06-20', 'appeal_outcome' => 'changed', 'appeal_division' => 'A', 'parent_consent' => null,
        ]);
        $board = $this->child('Schulpflegekind', 'Sven', '2015-01-03', 'A', 'A');
        $this->disagreed($board);
        PlacementDecision::factory()->create([
            'transition_student_id' => $board->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'C',
            'referred_on' => '2027-04-30', 'decided_on' => '2027-05-20', 'parent_consent' => null,
        ]);
        // ohne Einigung und ohne Entscheid der Schulpflege: keine Abteilung
        $open = $this->child('Offenkind', 'Olga', '2015-01-04', 'B', 'B');
        $this->disagreed($open);
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'neu erfasst 2') && str_contains($s, 'ohne Abteilung nicht übernommen 1'));

        $this->assertSame('A', Learner::query()->where('given_name', 'Rita')->firstOrFail()->events()->firstOrFail()->division);
        $this->assertSame('C', Learner::query()->where('given_name', 'Sven')->firstOrFail()->events()->firstOrFail()->division);
        $this->assertNull($open->refresh()->career_transferred_at);
    }

    public function test_nur_k1_abteilung_und_schule_werden_uebernommen(): void
    {
        $student = $this->child('Testkind', 'Anna', '2015-02-03', 'A', null, ['platform_id' => '01937a00-0000-7000-8000-00000000c001']);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id]);
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id);

        $learner = Learner::query()->firstOrFail();
        $this->assertSame(['born_on', 'created_at', 'family_name', 'given_name', 'id', 'lock_version', 'organization_id', 'platform_id', 'updated_at'], collect(array_keys($learner->getAttributes()))->sort()->values()->all());
        $this->assertSame('01937a00-0000-7000-8000-00000000c001', $learner->platform_id);
        $event = $learner->events()->firstOrFail();
        $this->assertNull($event->note);
        $this->assertNull($event->destination_school);
        // keine AHV-Nummer, Adresse oder Eltern irgendwo in der Schullaufbahn
        $dump = json_encode([DB::table('learners')->get(), DB::table('career_events')->get(), DB::table('outbox_events')->get()]);
        $this->assertStringNotContainsString('756', (string) preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', '', (string) $dump));
        $this->assertStringNotContainsString((string) $student->street_address, (string) $dump);
    }

    public function test_bestehende_person_wird_verknuepft_und_gezaehlt(): void
    {
        $existing = Learner::factory()->create(['family_name' => 'Testkind', 'given_name' => 'Anna', 'born_on' => '2015-02-03']);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2027-08-01', 'school_year_start' => 2027, 'event_type' => 'entry', 'school_level' => 'secondary', 'grade' => 1]);
        $student = $this->child('testkind ', 'ANNA', '2015-02-03', 'B');
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'davon 1 über Name und Geburtsdatum'));

        $this->assertSame(1, Learner::query()->count());
        $this->assertSame(1, $existing->events()->count(), 'aktive Person: kein zweiter Eintritt');
        $this->assertSame($existing->id, $student->refresh()->learner_id);
        $log = DB::table('security_events')->where('action', 'career.takeover_linked_by_name')->firstOrFail();
        $this->assertStringContainsString($existing->id, (string) $log->details);
        $this->assertStringNotContainsString('Testkind', (string) $log->details);
    }

    public function test_ausgetretene_person_erhaelt_wiedereintritt(): void
    {
        $existing = Learner::factory()->create(['family_name' => 'Testkind', 'given_name' => 'Anna', 'born_on' => '2015-02-03', 'platform_id' => '01937a00-0000-7000-8000-00000000c002']);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2021-08-16', 'school_year_start' => 2021, 'event_type' => 'entry', 'school_level' => 'primary', 'grade' => 1]);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2025-07-01', 'school_year_start' => 2024, 'event_type' => 'exit', 'school_level' => null, 'grade' => null, 'division' => null]);
        $this->child('Anders', 'Name', '2015-02-03', 'C', null, ['platform_id' => '01937a00-0000-7000-8000-00000000c002']);
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Wiedereintritt 1'));

        $this->assertSame(3, $existing->events()->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'career.takeover_linked_by_name')->count());
    }

    public function test_andere_connect_person_wird_nicht_verknuepft(): void
    {
        $existing = Learner::factory()->create(['family_name' => 'Testkind', 'given_name' => 'Anna', 'born_on' => '2015-02-03', 'platform_id' => '01937a00-0000-7000-8000-00000000c003']);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2027-08-01', 'school_year_start' => 2027, 'event_type' => 'entry', 'school_level' => 'secondary', 'grade' => 1]);
        $student = $this->child('Testkind', 'Anna', '2015-02-03', 'A', null, ['platform_id' => '01937a00-0000-7000-8000-00000000c004']);
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'von Hand zu klären 1'));

        $this->assertNull($student->refresh()->learner_id);
        $this->assertSame(1, Learner::query()->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'career.takeover_conflict')->exists());
    }

    public function test_vorschau_zeigt_vorgehen_und_konflikte_ohne_etwas_zu_schreiben(): void
    {
        $person = function (string $given, string $born, ?string $platformId, ?string $exit): Learner {
            $learner = Learner::factory()->create(['family_name' => 'Testkind', 'given_name' => $given, 'born_on' => $born, 'platform_id' => $platformId]);
            CareerEvent::factory()->create(['learner_id' => $learner->id, 'occurred_on' => '2021-08-16', 'school_year_start' => 2021, 'event_type' => 'entry', 'school_level' => 'primary', 'grade' => 1]);
            if ($exit !== null) {
                CareerEvent::factory()->create(['learner_id' => $learner->id, 'occurred_on' => $exit, 'school_year_start' => (int) substr($exit, 0, 4), 'event_type' => 'exit', 'school_level' => null, 'grade' => null, 'division' => null]);
            }

            return $learner;
        };
        $known = $person('Bekannt', '2015-01-01', null, null);
        $person('Fremd', '2015-01-02', '01937a00-0000-7000-8000-00000000c003', null);
        $person('Spaet', '2015-01-03', null, '2027-09-10');
        $person('Zurueck', '2015-01-04', null, '2025-07-01');
        $this->child('Testkind', 'Bekannt', '2015-01-01', 'A');
        $this->child('Testkind', 'Fremd', '2015-01-02', 'A', null, ['platform_id' => '01937a00-0000-7000-8000-00000000c004']);
        $this->child('Testkind', 'Neu', '2015-01-05', 'B');
        $this->child('Testkind', 'Spaet', '2015-01-03', 'A');
        $this->child('Testkind', 'Zurueck', '2015-01-04', 'A');
        // zweimal dasselbe Kind in der Einschulung: das zweite wird verknüpft
        $this->child('Zwilling', 'Zora', '2015-01-06', 'A');
        $this->child('Zwilling', 'Zora', '2015-01-06', 'A');
        $this->child('Ohne', 'Olga', '2015-01-07', null);
        $url = '/verwaltung/schullaufbahn/uebernahme/'.$this->round->id;

        $this->signIn('admin');
        $before = [Learner::query()->count(), CareerEvent::query()->count(), OutboxEvent::query()->count(), DB::table('data_changes')->count()];
        $response = $this->get($url.'/vorschau')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/uebernahme-vorschau')
            ->where('round.entry_on', '2027-08-01')->where('round.without_division', 1)
            ->has('students', 7)
            // nur Name, Geburtsdatum und Vorgehen; Abteilung und Entscheide bleiben weg (Auflage 2563)
            ->has('students.0', fn (AssertableInertia $row) => $row->where('name', 'Testkind, Bekannt')->where('born_on', '2015-01-01')
                ->where('action', 'link')->where('by_name', true)->where('reason', null)->where('twin', false)
                ->where('match', ['id' => $known->id, 'name' => 'Testkind, Bekannt'])->has('id'))
            ->where('students.1.action', 'conflict')->where('students.1.reason', 'platform_id')
            ->where('students.2.action', 'create')->where('students.2.match', null)
            ->where('students.3.action', 'conflict')->where('students.3.reason', 'timeline')
            ->where('students.4.action', 'reenter')
            ->where('students.5.action', 'create')
            ->where('students.6.action', 'link')->where('students.6.twin', true));
        $actions = array_count_values(array_column($response->viewData('page')['props']['students'], 'action'));
        $this->assertSame($before, [Learner::query()->count(), CareerEvent::query()->count(), OutboxEvent::query()->count(), DB::table('data_changes')->count()]);
        $this->assertSame(0, TransitionStudent::query()->whereNotNull('career_transferred_at')->count());

        // Leseprotokoll ohne Namen (Auflage 2563)
        $log = DB::table('security_events')->where('action', ReadLog::ACTION)->sole();
        $this->assertStringContainsString($this->round->id, (string) $log->details);
        $this->assertStringNotContainsString('Testkind', (string) $log->details);

        // der Lauf macht genau das, was die Vorschau sagt
        $this->post($url)->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'neu erfasst '.$actions['create'])
            && str_contains($s, 'verknüpft '.($actions['link'] + $actions['reenter'])) && str_contains($s, 'Wiedereintritt '.$actions['reenter'])
            && str_contains($s, 'von Hand zu klären '.$actions['conflict']));
        // danach stehen nur noch die Konflikte in der Vorschau
        $this->get($url.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page->has('students', 2)
            ->where('students.0.action', 'conflict')->where('students.1.action', 'conflict'));
    }

    public function test_vorschau_zaehlt_wiedereintritt_bei_doppeltem_kind_nur_einmal(): void
    {
        $existing = Learner::factory()->create(['family_name' => 'Zwilling', 'given_name' => 'Zora', 'born_on' => '2015-01-06']);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2021-08-16', 'school_year_start' => 2021, 'event_type' => 'entry', 'school_level' => 'primary', 'grade' => 1]);
        CareerEvent::factory()->create(['learner_id' => $existing->id, 'occurred_on' => '2025-07-01', 'school_year_start' => 2024, 'event_type' => 'exit', 'school_level' => null, 'grade' => null, 'division' => null]);
        $this->child('Zwilling', 'Zora', '2015-01-06', 'A');
        $this->child('Zwilling', 'Zora', '2015-01-06', 'A');
        $url = '/verwaltung/schullaufbahn/uebernahme/'.$this->round->id;
        $this->signIn('admin');

        $actions = array_column($this->get($url.'/vorschau')->assertOk()->viewData('page')['props']['students'], 'action');
        // der Lauf erfasst einen Wiedereintritt, das zweite Kind wird nur noch verknüpft
        $this->post($url)->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Wiedereintritt 1'));
        $this->assertSame(['reenter', 'link'], $actions);
    }

    public function test_karte_zeigt_die_zahlen_der_einschulung(): void
    {
        $this->child('Testkind', 'Anna', '2015-02-03', 'A')->forceFill(['career_transferred_at' => now()])->save();
        $this->child('Testkind', 'Ben', '2015-02-04', 'B');
        $this->child('Testkind', 'Cleo', '2015-02-05', 'B');
        $this->child('Testkind', 'Dario', '2015-02-06', null);
        $this->signIn('admin');

        $this->get('/verwaltung/schullaufbahn/uebernahme')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rounds.0.students', 4)->where('rounds.0.transferred', 1)->where('rounds.0.open', 2)->where('rounds.0.without_division', 1));
    }

    public function test_vorschau_nur_abgeschlossen_und_nur_mit_recht(): void
    {
        $url = '/verwaltung/schullaufbahn/uebernahme/';
        foreach (['editor', 'school_head', 'secretariat', 'reader'] as $role) {
            $this->signIn($role);
            $this->get($url.$this->round->id.'/vorschau')->assertForbidden();
        }
        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        $this->signIn('admin');
        $this->get($url.$open->id.'/vorschau')->assertRedirect('/verwaltung/schullaufbahn/uebernahme')->assertSessionHasErrors('round');
    }

    public function test_nur_abgeschlossene_einschulung_und_nur_admin(): void
    {
        $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $this->signIn('editor');
        $this->get('/verwaltung/schullaufbahn/uebernahme')->assertForbidden();
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertForbidden();
        $this->signIn('school_head');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertForbidden();

        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$open->id)->assertSessionHasErrors('round');
        $this->assertSame(0, Learner::query()->count());

        $this->get('/verwaltung/schullaufbahn/uebernahme')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/uebernahme')
            ->has('rounds', 1)
            ->where('rounds.0.open', 1)
            ->where('rounds.0.students', 1)
            ->where('rounds.0.deletion_proposed_on', null));
    }

    public function test_uebertrittsdaten_erst_nach_frist_loeschen(): void
    {
        $student = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        DB::table('signature_requests')->insert([
            'id' => '01937a00-0000-7000-8000-00000000d002', 'organization_id' => $student->organization_id,
            'transition_student_id' => $student->id, 'document_kind' => 'form', 'status' => 'declined', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('signed_documents')->insert([
            'id' => '01937a00-0000-7000-8000-00000000d003', 'organization_id' => $student->organization_id,
            'signature_request_id' => '01937a00-0000-7000-8000-00000000d002', 'key_ref' => 'app', 'content' => 'verschluesselt',
            'sha256' => str_repeat('a', 64), 'size_bytes' => 10, 'signed_at' => now(), 'delete_after' => now()->addYear(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $pending = $this->child('Remote', 'Dok', '2015-03-03', 'B');
        DB::table('signature_requests')->insert([
            'id' => '01937a00-0000-7000-8000-00000000d001', 'organization_id' => $pending->organization_id,
            'transition_student_id' => $pending->id, 'document_kind' => 'form', 'status' => 'declined', 'provider' => 'fake',
            'provider_document_id' => 'doc-erfunden-1', 'initiated_by_type' => 'user', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $untransferred = $this->child('Gymikind', 'Gina', '2015-06-07', null);
        $appeal = $this->child('Rekurs', 'Rita', '2015-04-03', 'B');
        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id);
        PlacementDecision::factory()->create(['transition_student_id' => $appeal->id, 'stage' => 3, 'division' => null])->forceFill(['referred_on' => '2027-06-01'])->save();

        $this->travelTo('2027-08-30 12:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->delete('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id.'/uebertrittsdaten')->assertSessionHasErrors('round');
        $this->assertTrue(TransitionStudent::query()->whereKey($student->id)->exists());

        $this->travelTo('2027-08-31 12:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->delete('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id.'/uebertrittsdaten')
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'gelöscht: 1') && str_contains($s, 'Zurückgestellt 2: Ein Verfahren'));
        $this->assertTrue(TransitionStudent::query()->whereKey($appeal->id)->exists(), 'Rekurs hängig: zurückgestellt (Auflage 91)');

        $this->assertFalse(TransitionStudent::query()->whereKey($student->id)->exists());
        $this->assertSame(0, TransitionForm::query()->where('transition_student_id', $student->id)->count());
        $this->assertSame(0, DB::table('signed_documents')->count(), 'signierte Dokumente mit gelöscht (Auflage 222)');
        $this->assertTrue(TransitionStudent::query()->whereKey($pending->id)->exists(), 'Dokument beim Dienst: zurückgestellt');
        $this->assertTrue(TransitionStudent::query()->whereKey($untransferred->id)->exists(), 'nicht übernommen: bleibt');
        // Schullaufbahn bleibt
        $this->assertSame(3, Learner::query()->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'career.transition_data_deleted')->exists());
    }

    /** Einteilung direkt setzen (Schulhaus, Klasse optional), ohne Oberfläche. */
    private function assignTo(TransitionStudent $student, SecondarySchoolHouse $house, ?SecondaryClass $class): void
    {
        (new SecondaryClassAssignment)->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $student->id,
            'secondary_school_house_id' => $house->id, 'secondary_class_id' => $class?->id,
            'division_at_assignment' => 'A', 'assigned_at' => now(),
        ])->save();
    }

    public function test_uebernahme_legt_klassenzuteilung_an_ohne_abteilung_und_zaehlt_ohne_klasse(): void
    {
        // #31, K8, Auflage 534
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1a']);
        $anna = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $ben = $this->child('Musterkind', 'Ben', '2015-04-05', 'B');
        $this->child('Ohneklasse', 'Cleo', '2015-05-06', 'A');
        $this->assignTo($anna, $house, $class);
        $this->assignTo($ben, $house, null);
        $this->signIn('admin');

        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'neu erfasst 3') && str_contains($s, 'übernommen ohne Klasse 2'));

        $this->assertSame(2, CareerClassAssignment::query()->count());
        $learnerAnna = Learner::query()->where('given_name', 'Anna')->firstOrFail();
        $row = CareerClassAssignment::query()->where('learner_id', $learnerAnna->id)->firstOrFail();
        $this->assertSame('2027-08-01', $row->starts_on->toDateString());
        $this->assertNull($row->ends_on);
        $this->assertSame(2027, $row->school_year_start);
        $this->assertSame('Schulhaus Ahorn', $row->school_house_name);
        $this->assertSame('1a', $row->class_name);
        $this->assertArrayNotHasKey('division', $row->getAttributes(), 'keine Abteilung in der Zuteilung');
        $learnerBen = Learner::query()->where('given_name', 'Ben')->firstOrFail();
        $this->assertNull(CareerClassAssignment::query()->where('learner_id', $learnerBen->id)->value('class_name'));

        // Seite der Schullaufbahn zeigt Schulhaus und Klasse, auch ohne Recht auf Abteilung
        $this->signIn('reader');
        $this->get('/verwaltung/schullaufbahn/'.$learnerAnna->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/show')
            ->has('class_assignments', 1)
            ->where('class_assignments.0.school_house_name', 'Schulhaus Ahorn')
            ->where('class_assignments.0.class_name', '1a')
            ->where('class_assignments.0.starts_on', '2027-08-01')
            ->where('class_assignments.0.ends_on', null)
            ->missing('class_assignments.0.division'));
    }

    public function test_nachtrag_nach_der_uebernahme_aendert_und_entfernt_die_klassenzuteilung(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $other = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1a']);
        $target = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $other->id, 'name' => '2b']);
        $anna = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $this->assignTo($anna, $house, $class);
        $admin = $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id);
        $learner = Learner::query()->where('given_name', 'Anna')->firstOrFail();

        $service = app(ClassAssignmentService::class);
        $anna->refresh();
        $service->assign($this->round, [$anna->id => $anna->classAssignment?->lock_version], $other->id, $target->id, $admin);
        $row = CareerClassAssignment::query()->where('learner_id', $learner->id)->sole();
        $this->assertSame('Schulhaus Birke', $row->school_house_name);
        $this->assertSame('2b', $row->class_name);

        $anna->refresh();
        $service->remove($this->round, [$anna->id => $anna->classAssignment?->lock_version], $admin);
        $this->assertSame(0, CareerClassAssignment::query()->where('learner_id', $learner->id)->count());
    }

    public function test_umbenennen_fuehrt_die_abschrift_in_der_schullaufbahn_nach(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1a']);
        $other = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1b']);
        $anna = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $ben = $this->child('Musterkind', 'Ben', '2015-04-05', 'B');
        $this->assignTo($anna, $house, $class);
        $this->assignTo($ben, $house, $other);
        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertSessionHasNoErrors();
        $learnerAnna = Learner::query()->where('given_name', 'Anna')->firstOrFail();
        $learnerBen = Learner::query()->where('given_name', 'Ben')->firstOrFail();

        $class->refresh();
        $this->put('/verwaltung/sek-klassen/'.$class->id, ['name' => '1c', 'division' => null, 'lock_version' => $class->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('1c', CareerClassAssignment::query()->where('learner_id', $learnerAnna->id)->value('class_name'));
        $this->assertSame('1b', CareerClassAssignment::query()->where('learner_id', $learnerBen->id)->value('class_name'), 'andere Klasse unverändert');

        $house->refresh();
        $this->put('/verwaltung/sek-schulhaeuser/'.$house->id, ['name' => 'Schulhaus Eiche', 'lock_version' => $house->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(['Schulhaus Eiche'], CareerClassAssignment::query()->distinct()->pluck('school_house_name')->all());
        $this->assertSame('1c', CareerClassAssignment::query()->where('learner_id', $learnerAnna->id)->value('class_name'));
    }

    public function test_nicht_eintretend_bereinigt_die_klassenzuteilung_der_schullaufbahn(): void
    {
        // Auflage 542: Markieren nach der Übernahme ist gesperrt; bei einer Wiederholung (Kind schon «nicht eintretend»,
        // aber verknüpft) räumt der Dienst die Klassenzuteilung trotzdem ab
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1a']);
        $anna = $this->child('Testkind', 'Anna', '2015-02-03', 'A');
        $this->assignTo($anna, $house, $class);
        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn/uebernahme/'.$this->round->id)->assertSessionHasNoErrors();
        $learner = Learner::query()->where('given_name', 'Anna')->firstOrFail();
        $this->assertSame(1, CareerClassAssignment::query()->where('learner_id', $learner->id)->count());

        $service = app(NotEnteringService::class);
        $anna->refresh();
        $this->assertTrue($service->preview($anna)['class_assignment']);
        try {
            $service->mark($anna);
            $this->fail('Markieren nach der Übernahme');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, CareerClassAssignment::query()->where('learner_id', $learner->id)->count());

        DB::table('transition_students')->where('id', $anna->id)->update(['not_entering_at' => now()]);
        $result = $service->mark($anna->refresh());
        $this->assertSame(1, $result['class_assignments']);
        $this->assertSame(1, $result['career_class_assignments']);
        $this->assertSame(0, CareerClassAssignment::query()->where('learner_id', $learner->id)->count());
        $this->assertSame(0, SecondaryClassAssignment::query()->where('transition_student_id', $anna->id)->count());
    }
}
