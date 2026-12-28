<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Models\ConversationAppointment;
use App\Models\TransitionStudent;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Gespräche planen (#198, Paket Z3 aus #189): Termin des Zuteilungsgesprächs je Kind der eigenen Klasse (BOLA),
 * Anzeige im Formular des Kindes, Verwaltung Sek sieht nur die Zahl, «nicht eintretend» löscht sofort (Auflage 603),
 * kein Versand an Eltern (Auflage 605). Nur erfundene Daten.
 */
final class ConversationAppointmentTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MIGRATION = 'database/migrations/2026_12_13_030100_create_conversation_appointments.php';

    private const SLOTS_MIGRATION = 'database/migrations/2026_12_16_030400_create_conversation_slots.php';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    private function second(): TransitionStudent
    {
        return TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('given_name', 'Léa')->firstOrFail();
    }

    private function appointment(TransitionStudent $student): ?ConversationAppointment
    {
        return ConversationAppointment::query()->where('transition_student_id', $student->id)->first();
    }

    public function test_termine_erfassen_aendern_und_loeschen(): void
    {
        $this->signInTeacher();
        $second = $this->second();

        $this->get('/uebertritt/gespraeche')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/gespraeche')
            ->where('class.name', '6a')
            ->has('students', 2)
            ->where('students.0.family_name', 'Bärtschi')
            ->where('students.0.date', null)
            ->where('students.0.lock_version', 0));

        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 0, 'date' => '2027-01-20', 'time' => '16:30', 'place' => ' Schulzimmer 6a '])
            ->assertSessionHasNoErrors();
        $this->put('/uebertritt/gespraeche/'.$second->id, ['lock_version' => 0, 'date' => '2027-01-21', 'time' => '07:45', 'place' => ''])
            ->assertSessionHasNoErrors();

        $first = $this->appointment($this->student);
        $this->assertNotNull($first);
        // Zeit in Europe/Zurich, Ort getrimmt; leerer Ort bleibt leer
        $this->assertSame('2027-01-20 16:30', $first->scheduled_at->copy()->setTimezone('Europe/Zurich')->format('Y-m-d H:i'));
        $this->assertSame('Schulzimmer 6a', $first->place);
        $this->assertNull($this->appointment($second)?->place);
        $this->assertSame(1, $first->lock_version);

        // ändern mit aktuellem Stand; veralteter Stand wird abgelehnt
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 1, 'appointment_id' => $first->id, 'date' => '2027-01-22', 'time' => '17:00', 'place' => 'Gruppenraum'])
            ->assertSessionHasNoErrors();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 1, 'appointment_id' => $first->id, 'date' => '2027-01-23', 'time' => '17:00', 'place' => 'Gruppenraum'])
            ->assertSessionHasErrors('lock_version');
        // zweites Fenster legt nicht doppelt an
        $this->put('/uebertritt/gespraeche/'.$second->id, ['lock_version' => 0, 'date' => '2027-01-24', 'time' => '08:00'])
            ->assertSessionHasErrors('lock_version');

        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conversation_appointment.date', '2027-01-22')
            ->where('conversation_appointment.time', '17:00')
            ->where('conversation_appointment.place', 'Gruppenraum')
            ->missing('conversation_appointment.lock_version')->missing('conversation_appointment.appointment_id'));

        // Pflichtfelder und Länge des Orts
        $this->put('/uebertritt/gespraeche/'.$second->id, ['lock_version' => 1, 'date' => '', 'time' => '', 'place' => str_repeat('x', 201)])
            ->assertSessionHasErrors(['date', 'time', 'place']);

        // löschen nur mit aktuellem Stand
        $this->delete('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 1, 'appointment_id' => $first->id])->assertSessionHasErrors('lock_version');
        $this->delete('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 2, 'appointment_id' => $first->id])->assertSessionHasNoErrors();
        $this->assertNull($this->appointment($this->student));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conversation_appointment', null));
        $this->assertSame(1, ConversationAppointment::query()->count());

        // Protokoll nur mit IDs, kein Termin und kein Ort
        $logged = DB::table('security_events')->where('action', 'like', 'conversation_appointment.%')->pluck('details')->implode("\n");
        $this->assertStringContainsString($this->student->id, $logged);
        $this->assertStringNotContainsString('Gruppenraum', $logged);
        $this->assertStringNotContainsString('2027-01-22', $logged);

        // kein Versand an Eltern (Auflage 605): nur Einladung und Code an die Lehrperson
        Mail::assertSentCount(2);
    }

    public function test_nur_eigene_klasse(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->foreignStudent->id, 'place' => 'Zimmer Fremdklasse']);
        $this->signInTeacher();

        $this->get('/uebertritt/gespraeche')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('students', 2))
            ->assertDontSee('Fremdklasse')
            ->assertDontSee('Zimmer Fremdklasse');
        $this->put('/uebertritt/gespraeche/'.$this->foreignStudent->id, ['lock_version' => 1, 'date' => '2027-01-20', 'time' => '16:30'])
            ->assertNotFound();
        $this->delete('/uebertritt/gespraeche/'.$this->foreignStudent->id, ['lock_version' => 1])->assertNotFound();
        $this->assertSame('Zimmer Fremdklasse', $this->appointment($this->foreignStudent)?->place);
    }

    public function test_ohne_anmeldung_kein_zugang(): void
    {
        $this->get('/uebertritt/gespraeche')->assertRedirect();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 0, 'date' => '2027-01-20', 'time' => '16:30'])
            ->assertRedirect();
        $this->assertSame(0, ConversationAppointment::query()->count());
    }

    public function test_nach_ablauf_der_frist_nur_lesen(): void
    {
        $this->signInTeacher();
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();

        $this->get('/uebertritt/gespraeche')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.locked', true));
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => 0, 'date' => '2027-01-20', 'time' => '16:30'])
            ->assertSessionHasErrors('appointment');
        $this->assertSame(0, ConversationAppointment::query()->count());
    }

    public function test_uebersicht_zuteilung_zeigt_nur_die_zahl(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id]);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->foreignStudent->id]);

        $this->signIn('reader');
        $response = $this->get('/verwaltung/zuteilung')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/zuteilung/index')
                ->where('round.id', $this->round->id)
                ->where('planned_talks', 2));
        // keine Namen, keine Termine, kein Ort
        foreach (['Bärtschi', 'Zoë', 'Fremdklasse', 'Schulzimmer 6a', '2027-01-20'] as $value) {
            $response->assertDontSee($value);
        }
        $this->assertSame(2, ConversationAppointments::plannedCount($this->round, HouseSight::everyone()));
    }

    public function test_nicht_eintretend_loescht_den_termin_sofort(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'place' => 'MERKWERT-TERMINORT']);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/nicht-eintretend', ['confirm' => true])->assertSessionHasNoErrors();

        $this->assertNull($this->appointment($this->student));
        $this->assertSame(0, ConversationAppointments::plannedCount($this->round, HouseSight::everyone()));
        $event = DB::table('security_events')->where('action', 'student.not_entering')->first();
        $this->assertNotNull($event);
        $details = json_decode((string) $event->details, true);
        $this->assertIsArray($details);
        $this->assertSame(1, $details['conversation_appointments']);
        // Historie der Löschung ohne Werte
        $this->assertStringNotContainsString('MERKWERT-TERMINORT', DB::table('data_changes')->pluck('changes')->implode("\n"));
    }

    public function test_geloescht_mit_kind_und_rueckbau_nur_ohne_termine(): void
    {
        // Kind aus der Fixture: eine neue Einschulung aus der Factory kann mit dem festen Jahr der Fixture kollidieren
        $appointment = ConversationAppointment::factory()->create(['transition_student_id' => $this->second()->id]);
        TransitionStudent::query()->whereKey($appointment->transition_student_id)->delete();
        $this->assertSame(0, DB::table('conversation_appointments')->count());

        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id]);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Termine');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertTrue(Schema::hasTable('conversation_appointments'));
        ConversationAppointment::query()->delete();
        // spätere Gesprächsfenster (#227) verweisen auf die Termine: zuerst zurücknehmen
        /** @var Migration $slots */
        $slots = require base_path(self::SLOTS_MIGRATION);
        $slots->down();
        $migration->down();
        $this->assertFalse(Schema::hasTable('conversation_appointments'));
        $migration->up();
        $slots->up();
        $this->assertTrue(Schema::hasTable('conversation_appointments'));
    }
}
