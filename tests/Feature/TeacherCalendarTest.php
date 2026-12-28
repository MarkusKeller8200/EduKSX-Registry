<?php

namespace Tests\Feature;

use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Overview\ScheduleView;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Übertrittskalender der Klassenlehrperson (#676, Auflagen 1814–1816). Nur erfundene Daten. */
final class TeacherCalendarTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private TransitionStudent $lea;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-11 08:00', 'Europe/Zurich'));
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $this->lea = TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('given_name', 'Léa')->sole();
    }

    private function appointment(TransitionStudent $student, string $at, ?int $minutes = null): ConversationAppointment
    {
        return ConversationAppointment::query()->create(['transition_student_id' => $student->id, 'scheduled_at' => Carbon::parse($at, 'Europe/Zurich'), 'duration_minutes' => $minutes, 'place' => 'Zimmer 12']);
    }

    private function slot(string $at, ?TransitionClass $class = null): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => ($class ?? $this->class)->id, 'starts_at' => Carbon::parse($at, 'Europe/Zurich'), 'duration_minutes' => 20])->save();

        return $slot;
    }

    /** @return array{conversations: list<array<string, mixed>>, slots: list<array<string, mixed>>} */
    private function calendar(): array
    {
        $props = $this->get('/uebertritt/terminplan')->assertOk()->viewData('page')['props'];

        return ['conversations' => $props['conversations'], 'slots' => $props['slots']];
    }

    public function test_gespraeche_und_freie_fenster_nur_der_eigenen_klasse(): void
    {
        $this->appointment($this->student, '2027-01-20 16:30', 45);
        $foreign = TransitionClass::factory()->create(['transition_round_id' => $this->round->id]);
        $this->appointment(TransitionStudent::factory()->create(['transition_class_id' => $foreign->id, 'transition_round_id' => $this->round->id]), '2027-01-20 16:30');
        $this->slot('2027-01-21 14:00');
        $this->slot('2027-01-21 14:00', $foreign);
        $this->slot('2027-01-08 14:00');   // vorbei
        $this->signInTeacher();

        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->component('uebertritt/terminplan')
            ->where('class.name', '6a')->where('parents', true)
            ->has('conversations', 1)
            ->where('conversations.0.date', '2027-01-20')->where('conversations.0.time', '16:30')->where('conversations.0.duration', 45)
            ->where('conversations.0.status', 'letter')->where('conversations.0.second', false)->where('conversations.0.conflicts', [])
            ->has('slots', 1)->where('slots.0.duration', 20)->where('slots.0.released', false));

        // ohne Elternzugang weder Fenster noch Stand
        config(['registry.parents.enabled' => false]);
        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('parents', false)
            ->where('slots', [])->where('conversations.0.status', null));

        // «nicht eintretend» erscheint nicht
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->assertSame([], $this->calendar()['conversations']);
    }

    public function test_ueberschneidungen_sind_hinweise(): void
    {
        $first = $this->appointment($this->student, '2027-01-20 16:00');
        $second = $this->appointment($this->lea, '2027-01-20 16:30');
        $this->slot('2027-01-20 17:00');
        $this->signInTeacher();
        $conflicts = fn (): array => array_column($this->calendar()['conversations'], 'conflicts');

        // direkt nacheinander ist keine Überschneidung
        $this->assertSame([[], []], $conflicts());

        $second->forceFill(['scheduled_at' => Carbon::parse('2027-01-20 16:20', 'Europe/Zurich'), 'duration_minutes' => 60])->save();
        $this->assertSame([['Gleichzeitig mit einem anderen Gespräch'], ['Gleichzeitig mit einem anderen Gespräch', 'Gleichzeitig mit einem freien Terminfenster']], $conflicts());
        $this->assertSame(['Gleichzeitig mit einem Gespräch'], $this->calendar()['slots'][0]['conflicts']);

        // Ferien
        $holiday = ScheduleView::holidays()[0] ?? null;
        if ($holiday !== null && $holiday['from'] > '2027-01-11') {
            $first->forceFill(['scheduled_at' => Carbon::parse($holiday['from'].' 10:00', 'Europe/Zurich')])->save();
            $this->assertContains('In den Ferien: '.$holiday['name'], array_merge(...$conflicts()));
        }

        // Wochenende; Vergangenes wird nicht mehr gemeldet
        $first->forceFill(['scheduled_at' => Carbon::parse('2027-01-23 10:00', 'Europe/Zurich')])->save();
        $this->assertSame(['Am Wochenende'], $conflicts()[1]);
        $this->travelTo(Carbon::parse('2027-01-24 10:00', 'Europe/Zurich'));
        $this->signInTeacherAgain();
        $this->assertSame([[], []], $conflicts());
    }

    public function test_zweites_gespraech_nur_bei_geltender_planung_mit_leseprotokoll(): void
    {
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => Carbon::parse('2027-02-02 15:00', 'Europe/Zurich')]);
        $this->signInTeacher();
        $reads = fn (): int => DB::table('security_events')->where('action', 'placement_decisions.read')->count();
        $before = $reads();
        $this->assertSame([], $this->calendar()['conversations']);
        $this->assertSame($before, $reads());

        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'disagreed']);
        $entry = $this->calendar()['conversations'][0];
        $this->assertTrue($entry['second']);
        $this->assertTrue($entry['locked']);
        $this->assertSame('2027-02-02', $entry['date']);
        $this->assertSame($before + 1, $reads());
        $this->assertStringNotContainsString('Erfundene Sek-Lehrperson', (string) json_encode($entry));
        // derselbe Stand wie ein erstes Gespräch ohne Versand, sonst verrät ihn die Liste
        $this->assertSame('letter', $entry['status']);

        $details = fn (TransitionStudent $student): int => DB::table('security_events')->where('action', 'placement_decisions.read')
            ->where('details', 'like', '%"detail"%')->where('details', 'like', '%'.$student->id.'%')->count();
        $this->getJson('/uebertritt/gespraeche/'.$this->student->id.'/personen')->assertOk();
        $this->getJson('/uebertritt/gespraeche/'.$this->lea->id.'/personen')->assertOk();
        $this->assertSame(1, $details($this->student));
        $this->assertSame(0, $details($this->lea));
    }

    public function test_nach_der_frist_nur_lesbar_und_abfragen_unabhaengig_von_der_anzahl(): void
    {
        $this->appointment($this->student, '2027-01-20 16:30');
        $this->signInTeacher();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->calendar();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $count();
        $one = $count();
        $this->appointment($this->lea, '2027-01-21 16:30');
        $this->assertSame($one, $count());

        $this->assertFalse($this->calendar()['conversations'][0]['locked']);
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->assertTrue($this->calendar()['conversations'][0]['locked']);
    }

    public function test_erziehungsberechtigte_erst_beim_oeffnen_und_nur_namen(): void
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'first_name' => 'Tina', 'last_name' => 'Testmutter', 'email' => 'tina.test@eltern.example']);
        $this->appointment($this->student, '2027-01-20 16:30');
        $url = '/uebertritt/gespraeche/'.$this->student->id.'/personen';
        $this->get($url)->assertRedirect('/uebertritt');
        $this->signInTeacher();
        $this->assertStringNotContainsString('Testmutter', (string) json_encode($this->calendar()));
        $response = $this->getJson($url)->assertOk()->assertExactJson(['guardians' => ['Tina Testmutter']]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $other = TransitionStudent::factory()->create(['transition_class_id' => TransitionClass::factory()->create(['transition_round_id' => $this->round->id])->id, 'transition_round_id' => $this->round->id]);
        $this->getJson('/uebertritt/gespraeche/'.$other->id.'/personen')->assertNotFound();
    }

    public function test_dauer_speichern_ohne_gesendete_bestaetigung_zu_entwerten(): void
    {
        $appointment = $this->appointment($this->student, '2027-01-20 16:30');
        $key = AppointmentConfirmations::key($appointment);
        $this->signInTeacher();
        $save = fn (array $data) => $this->put('/uebertritt/gespraeche/'.$this->student->id, $data + ['lock_version' => $appointment->refresh()->lock_version, 'appointment_id' => $appointment->id, 'date' => '2027-01-20', 'time' => '16:30', 'place' => 'Zimmer 12']);

        // unveränderte Vorgabe und ein älteres Formular ohne Dauer ändern nichts
        $save(['duration' => 30])->assertSessionHasNoErrors();
        $save([])->assertSessionHasNoErrors();
        $this->assertNull($appointment->refresh()->duration_minutes);
        $this->assertSame($key, AppointmentConfirmations::key($appointment));

        $save(['duration' => 45])->assertSessionHasNoErrors();
        $this->assertSame(45, $appointment->refresh()->minutes());
        $this->assertNotSame($key, AppointmentConfirmations::key($appointment));
        $save([])->assertSessionHasNoErrors();
        $this->assertSame(45, $appointment->refresh()->minutes());
        $save(['duration' => 4])->assertSessionHasErrors('duration');
        $save(['duration' => 241])->assertSessionHasErrors('duration');
    }

    public function test_dauer_des_gebuchten_fensters_bleibt_beim_verschieben(): void
    {
        $slot = $this->slot('2027-01-20 14:00');
        $slot->forceFill(['released_at' => now()])->save();
        $service = app(ConversationAppointments::class);
        $appointment = $service->book($this->student, $slot);
        $this->assertSame(20, $appointment->refresh()->duration_minutes);
        // Buchung von früher, ohne eigene Dauer
        DB::table('conversation_appointments')->update(['duration_minutes' => null]);
        $moved = $service->save($this->student, Carbon::parse('2027-01-20 16:00', 'Europe/Zurich'), null, $appointment->refresh()->lock_version, known: $appointment->id);
        $this->assertSame(20, $moved->refresh()->minutes());
        $this->assertNull($moved->booking);
        $this->assertNotNull($slot->refresh());
        $this->assertNull($slot->booking);
    }

    private function signInTeacherAgain(): void
    {
        Mail::fake();
        $this->signInTeacher();
    }
}
