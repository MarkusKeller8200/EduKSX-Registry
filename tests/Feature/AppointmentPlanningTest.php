<?php

namespace Tests\Feature;

use App\Mail\ParentAppointmentMail;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
use App\Transition\ParentConsent;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Gespräche planen mit Terminfenstern (#684, Auflagen 1870–1878): Die Klassenlehrperson wählt ein eigenes freies Fenster, die
 * Eltern ändern diesen Termin nicht online; Hinweise auf Überschneidungen und belegte Zeiten ohne Kind. Nur erfundene Daten.
 */
final class AppointmentPlanningTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
    }

    private function second(): TransitionStudent
    {
        return TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('given_name', 'Léa')->firstOrFail();
    }

    private function slot(Carbon $at, bool $released = true, ?string $classId = null): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill([
            'transition_class_id' => $classId ?? $this->class->id, 'starts_at' => $at, 'duration_minutes' => 25,
            'place' => 'Schulzimmer 12', 'released_at' => $released ? now() : null,
        ])->save();

        return $slot;
    }

    /** @return array{lock_version: int, appointment_id: string|null, slot: string, place: string} */
    private static function choice(ConversationSlot $slot, int $version = 0): array
    {
        return ['lock_version' => $version, 'appointment_id' => $version > 0 ? ConversationAppointment::query()->first()?->id : null, 'slot' => $slot->id, 'place' => 'Gruppenraum'];
    }

    public function test_fenster_waehlen_belegt_es_und_eltern_aendern_es_nicht(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0), false);
        $other = $this->slot(now()->addDays(11)->setTime(14, 0));
        $this->signInTeacher();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $this->put($url, self::choice($slot))->assertSessionHasNoErrors();

        $appointment = ConversationAppointment::query()->sole();
        $this->assertTrue($appointment->scheduled_at->equalTo($slot->starts_at));
        $this->assertSame([25, 'Gruppenraum'], [$appointment->minutes(), $appointment->place]);
        $this->assertTrue(ConversationSlotBooking::query()->sole()->by_teacher);
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.booked_online', false)
            ->where('students.0.in_slot', true)
            ->has('slots', 1)
            ->where('slots.0.id', $other->id)
            ->missing('slots.0.key'));

        // die Eltern sehen keine eigene Buchung und können weder umbuchen noch absagen
        $this->assertNull(ConversationSlots::bookingOf($this->student->refresh()));
        foreach ([fn () => app(ConversationAppointments::class)->book($this->student, $other), fn () => app(ConversationAppointments::class)->cancelBooking($this->student)] as $attempt) {
            try {
                $attempt();
                $this->fail('Eltern ändern einen Termin der Klassenlehrperson');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('slot', $e->errors());
            }
        }

        // anderes Fenster: das erste ist wieder frei; löschen gibt auch das zweite frei
        $this->put($url, self::choice($other, $appointment->refresh()->lock_version))->assertSessionHasNoErrors();
        $this->assertSame($other->id, ConversationSlotBooking::query()->sole()->conversation_slot_id);
        $this->delete($url, ['lock_version' => $appointment->refresh()->lock_version, 'appointment_id' => $appointment->id])->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->assertNull($slot->refresh()->released_at);

        // Protokoll nur mit IDs
        $logged = DB::table('security_events')->where('action', 'conversation_appointment.saved')->pluck('details')->implode("\n");
        $this->assertStringContainsString($slot->id, $logged);
        $this->assertStringNotContainsString('Gruppenraum', $logged);
    }

    public function test_vergebenes_vergangenes_und_veraltetes_fenster(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $past = $this->slot(now()->subDay());
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->second()->id, self::choice($slot))->assertSessionHasNoErrors();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $this->put($url, self::choice($slot))->assertSessionHasErrors(['slot' => ConversationAppointments::SLOT_TAKEN]);
        $this->put($url, self::choice($past))->assertSessionHasErrors('slot');
        $this->put($url, self::choice($slot, 3))->assertSessionHasErrors('lock_version');
        $this->assertSame(1, ConversationAppointment::query()->count());
    }

    public function test_fremdes_fenster_fremdes_kind_und_ohne_elternzugang_404(): void
    {
        $foreign = $this->slot(now()->addDays(10), true, $this->foreignStudent->transition_class_id);
        $own = $this->slot(now()->addDays(10));
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, self::choice($foreign))->assertSessionHasErrors(['slot' => ConversationAppointments::SLOT_GONE]);
        $this->put('/uebertritt/gespraeche/'.$this->foreignStudent->id, self::choice($own))->assertNotFound();
        config(['registry.parents.enabled' => false]);
        $this->put('/uebertritt/gespraeche/'.$this->student->id, self::choice($own))->assertNotFound();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->has('slots', 0)->where('students.0.letters', 0));
        $this->assertSame(0, ConversationAppointment::query()->count());
    }

    public function test_buchung_der_eltern_bleibt_wenn_nur_der_ort_aendert(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $appointment = app(ConversationAppointments::class)->book($this->student, $slot);
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, [
            'lock_version' => $appointment->refresh()->lock_version, 'appointment_id' => $appointment->id, 'date' => $slot->starts_at->toDateString(), 'time' => '14:00', 'duration' => 25, 'place' => 'Aula',
        ])->assertSessionHasNoErrors();
        $this->assertFalse(ConversationSlotBooking::query()->sole()->by_teacher);
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.booked_online', true)->where('students.0.place', 'Aula')->where('students.0.waiver_lifted', false));
        // die Buchung hat einen Verzicht aufgehoben (RO21 c): nur ja/nein
        ConversationSlotBooking::query()->sole()->forceFill(['waiver_lifted' => true])->save();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.waiver_lifted', true));
    }

    public function test_ueberschneidung_mit_zweitem_gespraech_neutral_und_im_leseprotokoll(): void
    {
        // immer ein Werktag, sonst kommt der Hinweis auf das Wochenende dazu
        $at = now()->addDays(10)->subDay()->nextWeekday()->setTime(14, 0);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->second()->id, 'scheduled_at' => $at]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => ParentConsent::Disagreed->value]);
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => $at]);
        $this->signInTeacher();
        $reads = fn (): int => DB::table('security_events')->where('action', 'placement_decisions.read')->count();
        $before = $reads();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('busy', 1)
            ->where('students', fn ($students): bool => collect($students)->firstWhere('id', $this->second()->id)['conflicts'] === ['Gleichzeitig mit einem anderen Gespräch']));
        $this->assertSame($before + 1, $reads());
    }

    public function test_ueberschneidung_und_zweites_gespraech_ohne_kind(): void
    {
        $at = now()->addDays(10)->setTime(14, 0);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => $at]);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->second()->id, 'scheduled_at' => $at->copy()->addMinutes(10)]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => ParentConsent::Disagreed->value]);
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => $at->copy()->addDays(3), 'place' => 'MERKWERT-ZWEITER-ORT']);

        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertOk()->assertDontSee('MERKWERT-ZWEITER-ORT')->assertDontSee('zweites-')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('students.0.conflicts.0', 'Gleichzeitig mit einem anderen Gespräch')
                ->has('busy', 1)
                ->where('busy.0', ['date' => $at->copy()->addDays(3)->toDateString(), 'time' => '14:00', 'duration' => 30]));
    }

    public function test_gewaehltes_fenster_ist_fuer_eltern_anderer_kinder_vergeben(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, self::choice($slot))->assertSessionHasNoErrors();
        try {
            app(ConversationAppointments::class)->book($this->second(), $slot);
            $this->fail('Vergebenes Fenster ist noch buchbar');
        } catch (ValidationException $e) {
            $this->assertSame([ConversationAppointments::TAKEN], $e->errors()['slot']);
        }
        $this->assertSame($this->student->id, ConversationAppointment::query()->sole()->transition_student_id);
        $this->assertTrue(ConversationSlotBooking::query()->sole()->by_teacher);
    }

    public function test_eigene_zeit_gibt_gewaehltes_fenster_frei_anderer_ort_nicht(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $this->signInTeacher();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $this->put($url, self::choice($slot))->assertSessionHasNoErrors();
        $own = fn (string $time): array => [
            'lock_version' => ConversationAppointment::query()->sole()->lock_version, 'appointment_id' => ConversationAppointment::query()->sole()->id,
            'date' => $slot->starts_at->toDateString(), 'time' => $time, 'duration' => 25, 'place' => 'Aula',
        ];
        $this->put($url, $own('14:00'))->assertSessionHasNoErrors();
        $this->assertTrue(ConversationSlotBooking::query()->sole()->by_teacher);
        $this->put($url, $own('16:00'))->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.in_slot', false)->where('students.0.time', '16:00')->where('slots.0.id', $slot->id));
    }

    public function test_klp_verlegt_buchung_der_eltern_in_ein_anderes_fenster(): void
    {
        $booked = $this->slot(now()->addDays(10)->setTime(14, 0));
        $other = $this->slot(now()->addDays(11)->setTime(14, 0));
        $appointment = app(ConversationAppointments::class)->book($this->student, $booked);
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, self::choice($other, $appointment->refresh()->lock_version))->assertSessionHasNoErrors();
        $booking = ConversationSlotBooking::query()->sole();
        $this->assertSame([$other->id, true], [$booking->conversation_slot_id, $booking->by_teacher]);
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.booked_online', false)->has('slots', 1)->where('slots.0.id', $booked->id));
    }

    public function test_fenster_nach_ablauf_der_frist_und_unvollstaendige_eingaben(): void
    {
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $this->signInTeacher();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $this->put($url, ['lock_version' => 0])->assertSessionHasErrors([
            'date' => 'Bitte das Datum eintragen.', 'time' => 'Bitte die Zeit eintragen.',
        ]);
        $this->put($url, ['lock_version' => 0, 'slot' => 'kein-fenster'])->assertSessionHasErrors('slot');
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->put($url, self::choice($slot))->assertSessionHasErrors('appointment');
        $this->assertSame(0, ConversationAppointment::query()->count());
        $this->assertSame(0, ConversationSlotBooking::query()->count());
    }

    public function test_versandstand_nach_wechsel_des_fensters_ueberholt(): void
    {
        $this->createGuardians();
        $this->prepareAccess();
        $slot = $this->slot(now()->addDays(10)->setTime(14, 0));
        $other = $this->slot(now()->addDays(11)->setTime(14, 0));
        $this->signInTeacher();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $state = fn (string $expected) => $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.confirmation', $expected)->where('students.0.mailable', 1)->where('students.0.letters', 1));
        $state('none');
        $this->put($url, self::choice($slot))->assertSessionHasNoErrors();
        $state('open');
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        $state('sent');
        $this->put($url, self::choice($other, ConversationAppointment::query()->sole()->lock_version))->assertSessionHasNoErrors();
        $state('changed');
    }

    /** #696: Bestätigt die zweite Person ihre Adresse später, ist die Bestätigung für sie wieder offen, und nur sie erhält die Mail */
    public function test_spaeter_bestaetigte_zweite_person_macht_bestaetigung_wieder_offen(): void
    {
        $this->createGuardians();
        $this->prepareAccess();
        $this->signInTeacher();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, self::choice($this->slot(now()->addDays(10)->setTime(14, 0))))->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        $state = fn (string $expected, int $mailable) => $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.confirmation', $expected)->where('students.0.mailable', $mailable));
        $state('sent', 1);
        Mail::assertSent(ParentAppointmentMail::class, 1);

        $access = (new ParentAccessService)->accessFor($this->father);
        $access->forceFill(['email_hash' => ParentAccessService::emailHash((string) $this->father->email), 'email_confirmed_at' => now()])->save();
        $state('open', 2);
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        $state('sent', 2);
        Mail::assertSent(ParentAppointmentMail::class, 2);
        Mail::assertSent(ParentAppointmentMail::class, fn (ParentAppointmentMail $mail): bool => $mail->hasTo((string) $this->father->email));

        // Neue Adresse: Die Bestätigung ging an die alte, also nochmals an die neue
        $this->father->forceFill(['email' => 'neu.vaterteil@eltern.example'])->save();
        $this->travel(2)->minutes();
        $this->confirmAddress($this->father);
        $state('open', 2);
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentAppointmentMail::class, 3);
        Mail::assertSent(ParentAppointmentMail::class, fn (ParentAppointmentMail $mail): bool => $mail->hasTo('neu.vaterteil@eltern.example'));

        // Nach dem Gespräch ist nichts mehr zu senden
        $access->refresh()->forceFill(['appointment_mail_at' => null, 'appointment_mail_key' => null])->save();
        $state('open', 2);
        $this->travelTo(now()->addDays(11), fn () => $this->assertSame('sent', AppointmentConfirmations::state(
            $this->student->fresh(['guardians', 'conversationAppointment']) ?? $this->student,
            ParentAccess::query()->where('transition_student_id', $this->student->id)->get()->keyBy('transition_guardian_id'),
        )));

        // Wer keinen Zugang mehr hat, hält den Stand nicht offen
        (new ParentAccessService)->revoke($access->refresh());
        $state('sent', 1);
    }

    /** #697: Absage und neue Buchung beginnen wieder bei Stand 1; ein altes Formular überschreibt die neue Buchung nicht */
    public function test_neue_buchung_nach_absage_wird_nicht_ueberschrieben(): void
    {
        $appointments = new ConversationAppointments;
        $old = $appointments->book($this->student, $this->slot(now()->addDays(10)->setTime(14, 0)));
        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.lock_version', 1)->where('students.0.appointment_id', $old->id));
        $appointments->cancelBooking($this->student);
        $new = $appointments->book($this->student, $this->slot(now()->addDays(12)->setTime(9, 0)));
        $this->assertSame($old->lock_version, $new->lock_version);

        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $own = ['lock_version' => 1, 'date' => now()->addDays(10)->toDateString(), 'time' => '15:00', 'place' => 'Aula'];
        $free = $this->slot(now()->addDays(20)->setTime(9, 0));
        foreach ([['appointment_id' => $old->id], []] as $known) {
            $this->put($url, $own + $known)->assertSessionHasErrors(['lock_version' => ConversationAppointments::STALE]);
            $this->put($url, ['lock_version' => 1, 'slot' => $free->id] + $known)->assertSessionHasErrors('lock_version');
            $this->delete($url, ['lock_version' => 1] + $known)->assertSessionHasErrors('lock_version');
        }
        $this->assertTrue(ConversationAppointment::query()->sole()->scheduled_at->equalTo($new->scheduled_at));
        $this->put($url, $own + ['appointment_id' => $new->id])->assertSessionHasNoErrors();
    }

    /** «Brief nötig»: Personen mit Vermerk erhalten keinen Brief (#327, ParentInvitations::needsLetter) */
    public function test_kein_brief_fuer_person_mit_vermerk_keine_zustellung(): void
    {
        $this->createGuardians();
        $this->prepareAccess();
        $this->father->forceFill(['no_delivery_at' => now()])->save();
        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.mailable', 1)->where('students.0.letters', 0));
    }
}
