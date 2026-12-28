<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\BookingController;
use App\Mail\ParentAppointmentMail;
use App\Mail\ParentBookingMail;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\NotEnteringService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Gesprächsfenster (#227, Paket E4, Auflage 748, O11): KLP legt Fenster an und gibt sie frei; Eltern sehen nur freie
 * Fenster der eigenen Klasse ohne fremde Buchungen, buchen (Termin in conversation_appointments), buchen um oder sagen
 * ab bis 48 Stunden vorher; keine Doppelbuchung (UNIQUE); fremde Fenster 404; Löschen des Termins gibt das Fenster frei.
 */
final class ConversationSlotsTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private TransitionStudent $lea;

    private TransitionGuardian $leaMother;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->lea = TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('given_name', 'Léa')->sole();
        $this->leaMother = TransitionGuardian::factory()->create(['transition_student_id' => $this->lea->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Testmutter', 'first_name' => 'Tina', 'email' => 'tina.test@eltern.example']);
    }

    /** Freigegebenes Fenster in der eigenen (oder einer anderen) Klasse. */
    private function slot(string $start, ?TransitionClass $class = null, bool $released = true): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill([
            'transition_class_id' => ($class ?? $this->class)->id,
            'starts_at' => Carbon::parse($start),
            'duration_minutes' => 20,
            'place' => 'Schulzimmer 12',
            'released_at' => $released ? now() : null,
        ])->save();

        return $slot;
    }

    public function test_klp_serie_anlegen_freigeben_aendern_loeschen(): void
    {
        $this->signInTeacher();
        $date = now()->addDays(10)->toDateString();
        $starts = array_map(fn (string $time): array => ['date' => $date, 'time' => $time], ['14:00', '14:20', '14:40', '15:00']);
        $this->post('/uebertritt/gespraeche/fenster', ['starts' => $starts, 'duration' => 20, 'place' => 'Schulzimmer 12', 'release' => false])->assertSessionHasNoErrors();
        $this->assertSame(4, ConversationSlot::query()->count());
        $this->assertSame('14:40', ConversationSlot::query()->orderBy('starts_at')->get()[2]->starts_at->setTimezone('Europe/Zurich')->format('H:i'));
        $this->assertSame(0, ConversationSlot::query()->whereNotNull('released_at')->count());
        // doppelt und zu langer Ort
        $this->post('/uebertritt/gespraeche/fenster', ['starts' => [$starts[1]], 'duration' => 20, 'release' => false])->assertSessionHasErrors('date');
        $later = [['date' => $date, 'time' => '17:00']];
        $this->post('/uebertritt/gespraeche/fenster', ['starts' => $later, 'duration' => 20, 'place' => str_repeat('x', 201), 'release' => false])->assertSessionHasErrors('place');
        $this->post('/uebertritt/gespraeche/fenster', ['starts' => array_fill(0, 61, $later[0]), 'duration' => 20, 'release' => false])->assertSessionHasErrors('starts');

        $this->post('/uebertritt/gespraeche/fenster/freigeben', ['ids' => ConversationSlot::query()->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(4, ConversationSlot::query()->whereNotNull('released_at')->count());

        $slot = ConversationSlot::query()->orderBy('starts_at')->firstOrFail();
        $this->put('/uebertritt/gespraeche/fenster/'.$slot->id, ['date' => $date, 'time' => '13:30', 'duration' => 30, 'place' => 'Raum B', 'lock_version' => $slot->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('13:30', $slot->refresh()->starts_at->setTimezone('Europe/Zurich')->format('H:i'));
        // vergangener Zeitpunkt wie beim Anlegen abgelehnt (R9); heute früh am Morgen
        $this->put('/uebertritt/gespraeche/fenster/'.$slot->id, ['date' => now('Europe/Zurich')->toDateString(), 'time' => '00:00', 'duration' => 30, 'lock_version' => $slot->lock_version])
            ->assertSessionHasErrors(['date' => ConversationSlots::PAST]);
        $this->assertSame('13:30', $slot->refresh()->starts_at->setTimezone('Europe/Zurich')->format('H:i'));
        $this->delete('/uebertritt/gespraeche/fenster/'.$slot->id)->assertSessionHasNoErrors();
        $this->assertSame(3, ConversationSlot::query()->count());

        // Seite «Terminfenster» (#289): Kalender und Liste, Anzahl Kinder der Klasse für den Zähler
        $this->get('/uebertritt/terminfenster')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/terminfenster')
            ->where('needed', $this->student->transitionClass->students()->entering()->count())
            ->has('slots.items', 3)
            ->where('slots.items.0.released', true)
            ->where('slots.items.0.booked_by', null));

        // Fenster einer anderen Klasse: 404
        $foreign = $this->slot(now()->addDays(10)->toDateTimeString(), $this->foreignStudent->transitionClass);
        $this->put('/uebertritt/gespraeche/fenster/'.$foreign->id, ['date' => $date, 'time' => '08:00', 'duration' => 20, 'lock_version' => 0])->assertNotFound();
        $this->delete('/uebertritt/gespraeche/fenster/'.$foreign->id)->assertNotFound();
    }

    public function test_eltern_sehen_nur_freie_fenster_der_eigenen_klasse(): void
    {
        $free = $this->slot(now()->addDays(5)->setTime(14, 0)->toDateTimeString());
        $booked = $this->slot(now()->addDays(5)->setTime(14, 20)->toDateTimeString());
        $this->slot(now()->addDays(5)->setTime(14, 40)->toDateTimeString(), null, false);
        $this->slot(now()->addDay()->toDateTimeString());
        $this->slot(now()->addDays(5)->setTime(15, 0)->toDateTimeString(), $this->foreignStudent->transitionClass);
        app(ConversationAppointments::class)->book($this->lea, $booked);

        $this->signInParent();
        $response = $this->get('/eltern/termin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('eltern/termin')
            ->where('appointment', null)
            ->has('slots', 1)
            ->where('slots.0.id', $free->id));
        $props = $this->assertParentProps($response, BookingController::PROPS);
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        // Klasse als JSON-Wert (sonst trifft «6a» zufällig eine UUID)
        foreach (['Léa', 'Testerin', 'Tina', $booked->id, $this->lea->id, '"6a"', 'Bärtschi'] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
    }

    public function test_buchen_legt_termin_an_klp_sieht_kind_und_mail(): void
    {
        $start = now()->addDays(5)->setTime(14, 0);
        $slot = $this->slot($start->toDateTimeString());
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertRedirect('/eltern/termin')->assertSessionHasNoErrors();
        $appointment = ConversationAppointment::query()->where('transition_student_id', $this->student->id)->sole();
        $this->assertTrue($appointment->scheduled_at->equalTo($slot->starts_at));
        $this->assertSame('Schulzimmer 12', $appointment->place);
        $this->assertSame(1, ConversationSlotBooking::query()->count());
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('appointment.place', 'Schulzimmer 12')
            ->where('booking.online', true)
            ->where('booking.changeable', true));

        // Bestätigung an die bestätigte Person, ohne Kind, Klasse und Ort
        Mail::assertSent(ParentBookingMail::class, 1);
        $mail = Mail::sent(ParentBookingMail::class)->last();
        $this->assertInstanceOf(ParentBookingMail::class, $mail);
        $text = $mail->render();
        $this->assertStringContainsString($start->format('d.m.Y').', 14:00 Uhr', $text);
        foreach (['Zoë', 'Bärtschi', '6a', 'Schulzimmer', '#t='] as $value) {
            $this->assertStringNotContainsString($value, $text, $value);
        }
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'parent_booking')->count());

        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/terminfenster')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slots.items.0.booked_by', 'Zoë Bärtschi'));
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.booked_online', true)
            // die Buchung ist per E-Mail bestätigt (#723): nicht mehr offen
            ->where('students.0.confirmation', 'sent'));
        $ics = $mail->attachments()[0]->attachWith(fn () => '', fn ($data): string => $data());
        $this->assertStringContainsString('DTSTART:'.$start->copy()->setTimezone('UTC')->format('Ymd\THis\Z'), $ics);
        $this->assertStringNotContainsString('LOCATION', $ics);
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertRedirect()->assertSessionHasNoErrors();
        Mail::assertNotSent(ParentAppointmentMail::class);

        // Lehrperson verschiebt: wieder zu bestätigen
        $appointment->refresh()->forceFill(['place' => 'Aula'])->save();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.confirmation', 'changed'));
    }

    public function test_absage_hebt_die_bestaetigung_auf(): void
    {
        $slot = $this->slot(now()->addDays(5)->setTime(14, 0)->toDateTimeString());
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        $this->assertSame([], Mail::sent(ParentBookingMail::class)->last()->attachments());
        // derselbe Termin, von der Lehrperson neu eingetragen, ist nicht bestätigt
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => $slot->starts_at, 'place' => $slot->place]);
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.confirmation', 'open'));
    }

    public function test_seit_der_anzeige_verschobenes_fenster_wird_nicht_gebucht(): void
    {
        $slot = $this->slot(now()->addDays(5)->setTime(14, 0)->toDateTimeString());
        $shown = ConversationSlots::shownAs($slot);
        $this->signInParent();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slots.0', fn ($s) => $shown === $s['date'].' '.$s['time'].' '.$s['duration']));

        // die Lehrperson verschiebt das Fenster, während die Seite offen ist (#688)
        $slot->forceFill(['starts_at' => $slot->starts_at->copy()->addHour()])->save();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => $shown])->assertSessionHasErrors(['slot' => ConversationAppointments::MOVED]);
        // ohne angezeigte Zeit (Seite noch in alter Fassung) ebenfalls nichts buchen
        $this->post('/eltern/termin', ['slot' => $slot->id])->assertSessionHasErrors('shown');
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->assertSame(0, ConversationAppointment::query()->where('transition_student_id', $this->student->id)->count());

        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();
        $this->assertSame(1, ConversationSlotBooking::query()->count());
    }

    public function test_doppelbuchung_zweite_scheitert(): void
    {
        $slot = $this->slot(now()->addDays(5)->setTime(14, 0)->toDateTimeString());
        ['token' => $leaToken, 'code' => $leaCode] = $this->prepareAccess($this->leaMother);
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();

        $this->loginParent($leaToken, $leaCode);
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasErrors(['slot' => 'Dieses Zeitfenster ist inzwischen vergeben. Bitte wählen Sie ein anderes.']);
        $this->assertSame(0, ConversationAppointment::query()->where('transition_student_id', $this->lea->id)->count());
        $this->assertSame(1, ConversationSlotBooking::query()->count());

        // auch die Datenbank verhindert eine zweite Buchung desselben Fensters (gleichzeitige Anfragen)
        $other = ConversationAppointment::factory()->create(['transition_student_id' => $this->lea->id]);
        $this->expectException(UniqueConstraintViolationException::class);
        $booking = new ConversationSlotBooking;
        $booking->forceFill(['conversation_slot_id' => $slot->id, 'conversation_appointment_id' => $other->id])->save();
    }

    public function test_umbuchen_und_absagen_nur_bis_48_stunden_vorher(): void
    {
        $first = $this->slot(now()->addDays(3)->setTime(14, 0)->toDateTimeString());
        $second = $this->slot(now()->addDays(4)->setTime(14, 0)->toDateTimeString());
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $first->id, 'shown' => ConversationSlots::shownAs($first)])->assertSessionHasNoErrors();
        // umbuchen: altes Fenster wird frei
        $this->post('/eltern/termin', ['slot' => $second->id, 'shown' => ConversationSlots::shownAs($second)])->assertSessionHasNoErrors();
        $this->assertTrue(ConversationAppointment::query()->sole()->scheduled_at->equalTo($second->starts_at));
        $this->assertSame([$second->id], ConversationSlotBooking::query()->pluck('conversation_slot_id')->all());
        // absagen
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationAppointment::query()->count());
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        Mail::assertSent(ParentBookingMail::class, fn (ParentBookingMail $m): bool => $m->cancelled);

        $this->post('/eltern/termin', ['slot' => $second->id, 'shown' => ConversationSlots::shownAs($second)])->assertSessionHasNoErrors();
        // 47 Stunden vorher: nicht mehr online änderbar, keine Fenster zur Wahl
        $this->travelTo($second->starts_at->copy()->subHours(47));
        // Sitzung neu (die Zeitreise beendet die alte)
        $this->signInParentAgain();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('booking.online', true)
            ->where('booking.changeable', false)
            ->has('slots', 0));
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
        $this->post('/eltern/termin', ['slot' => $first->id, 'shown' => ConversationSlots::shownAs($first)])->assertSessionHasErrors('slot');
        $this->assertSame(1, ConversationAppointment::query()->count());
    }

    public function test_fremdes_fenster_404_und_klp_termin_hat_vorrang(): void
    {
        $foreign = $this->slot(now()->addDays(5)->toDateTimeString(), $this->foreignStudent->transitionClass);
        $own = $this->slot(now()->addDays(6)->toDateTimeString());
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $foreign->id, 'shown' => ConversationSlots::shownAs($foreign)])->assertNotFound();
        $this->post('/eltern/termin', ['slot' => 'kein-fenster'])->assertSessionHasErrors('slot');

        // Termin durch die KLP festgelegt: keine Wahl, keine Buchung
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addDays(8)]);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page->where('booking.online', false)->has('slots', 0));
        $this->post('/eltern/termin', ['slot' => $own->id, 'shown' => ConversationSlots::shownAs($own)])->assertSessionHasErrors('slot');
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
    }

    public function test_von_der_klp_belegtes_fenster_ist_fuer_eltern_keine_eigene_buchung(): void
    {
        $slot = $this->slot(now()->addDays(8)->toDateTimeString());
        $other = $this->slot(now()->addDays(9)->toDateTimeString());
        app(ConversationAppointments::class)->planInSlot($this->student, $slot, 'Schulzimmer 12', 0);
        $this->signInParent();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page->where('booking.online', false)->has('slots', 0));
        $this->post('/eltern/termin', ['slot' => $other->id, 'shown' => ConversationSlots::shownAs($other)])->assertSessionHasErrors('slot');
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
        $this->assertSame($slot->id, ConversationSlotBooking::query()->sole()->conversation_slot_id);
    }

    public function test_klp_loescht_oder_verschiebt_termin_fenster_wird_frei(): void
    {
        $slot = $this->slot(now()->addDays(5)->setTime(14, 0)->toDateTimeString());
        $this->signInParent();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();

        $this->flushSession();
        $this->signInTeacher();
        // verschieben: Buchung gilt nicht mehr
        $appointment = ConversationAppointment::query()->sole();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => $appointment->lock_version, 'appointment_id' => $appointment->id, 'date' => now()->addDays(6)->toDateString(), 'time' => '09:00'])->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->assertSame(1, ConversationAppointment::query()->count());

        // erneut buchen und löschen durch die KLP
        $this->signInParentAgain();
        $this->assertSame(1, ConversationAppointment::query()->count());
        ConversationAppointment::query()->delete();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signInTeacher();
        $appointment = ConversationAppointment::query()->sole();
        $this->delete('/uebertritt/gespraeche/'.$this->student->id, ['lock_version' => $appointment->lock_version, 'appointment_id' => $appointment->id])->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->get('/uebertritt/terminfenster')->assertInertia(fn (AssertableInertia $page) => $page->where('slots.items.0.booked_by', null));
    }

    public function test_schalter_aus_404(): void
    {
        $slot = $this->slot(now()->addDays(5)->toDateTimeString());
        $this->signInTeacher();
        config(['registry.parents.enabled' => false]);
        $this->post('/uebertritt/gespraeche/fenster', ['starts' => [['date' => now()->addDays(5)->toDateString(), 'time' => '14:00']], 'duration' => 20, 'release' => false])->assertNotFound();
        $this->post('/uebertritt/gespraeche/fenster/freigeben')->assertNotFound();
        $this->delete('/uebertritt/gespraeche/fenster/'.$slot->id)->assertNotFound();
        $this->get('/uebertritt/terminfenster')->assertNotFound();
        $this->get('/uebertritt/gespraeche')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('slots', 0));
        $this->get('/eltern/termin')->assertNotFound();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertNotFound();
        $this->delete('/eltern/termin')->assertNotFound();
    }

    public function test_abschluss_und_nicht_eintretend_loeschen(): void
    {
        $slot = $this->slot(now()->addDays(5)->toDateTimeString());
        app(ConversationAppointments::class)->book($this->student, $slot);
        app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->assertSame(1, ConversationSlot::query()->count());

        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationSlot::query()->count());
    }

    public function test_migration_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_16_030400_create_conversation_slots.php');
        $this->slot(now()->addDays(5)->toDateTimeString());
        try {
            $migration->down();
            $this->fail('Rückbau trotz Fenster');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        DB::table('conversation_slots')->delete();
        $migration->down();
        $migration->up();
        $this->assertSame(0, ConversationSlot::query()->count());
    }
}
