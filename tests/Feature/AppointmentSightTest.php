<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Jobs\SendParentMail;
use App\Mail\ParentAppointmentMail;
use App\Mail\ParentBookingMail;
use App\Mail\ParentInvitationMail;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Form\ProcessFields;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\TalkDateMails;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Gesprächstermin bei geschützten Kontaktangaben (#1074, EduKSX-Architektur RO21 d, Auflagen 2734–2741): Nur die buchende, sonst die
 * vereinbarte Person erfährt vom Termin, in jeder Ausgabe und auch nach dem Ende des Schutzes.
 */
final class AppointmentSightTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    /** @var array<string, array{token: string, code: string}> */
    private array $logins = [];

    private ConversationSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        foreach ([$this->mother, $this->father] as $guardian) {
            $this->logins[$guardian->id] = $this->prepareAccess($guardian);
        }
        $this->slot = $this->slot(120);
    }

    private function slot(int $hours): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addHours($hours)->startOfMinute(), 'duration_minutes' => 30, 'place' => 'Schulzimmer 12', 'released_at' => now()])->save();

        return $slot;
    }

    private function as(TransitionGuardian $guardian): void
    {
        $this->loginParent(...$this->logins[$guardian->id]);
    }

    private function access(TransitionGuardian $guardian): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $guardian->id)->sole();
    }

    private function book(?ConversationSlot $slot = null): TestResponse
    {
        $slot ??= $this->slot;

        return $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)]);
    }

    private function slotError(): string
    {
        return (string) session('errors')->first('slot');
    }

    private function protect(bool $on = true): void
    {
        $this->student->refresh()->forceFill(['contact_protected_at' => $on ? now() : null])->save();
    }

    private function appointment(): ConversationAppointment
    {
        return ConversationAppointment::query()->where('transition_student_id', $this->student->id)->sole();
    }

    /** Prüft jede Ausgabe an diese Person. */
    private function assertSight(TransitionGuardian $guardian, bool $sees): void
    {
        $student = $this->student->fresh();
        $this->assertNotNull($student);
        $at = $this->appointment()->scheduled_at->copy()->setTimezone('Europe/Zurich');
        $this->assertSame($sees, ParentInvitations::appointmentText($student, $guardian, true) !== null);
        $this->assertSame($sees, ParentLetterPdf::appointment($student, $guardian) !== null);
        $this->assertSame($sees, AppointmentConfirmations::ics($this->access($guardian)) !== null);
        $this->as($guardian);
        foreach (['uebersicht', 'termin', 'rueckmeldung'] as $page) {
            $json = (string) json_encode($this->get('/eltern/'.$page)->assertOk()->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            foreach ($sees ? [] : [$at->toDateString(), $at->format('d.m.Y'), 'Schutz', 'schützt', $guardian->is($this->mother) ? 'Emil' : 'Erika'] as $value) {
                $this->assertStringNotContainsString($value, $json, $page.': '.$value);
            }
        }
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p
            ->when($sees, fn (AssertableInertia $p) => $p->where('appointment.date', $at->toDateString()))
            ->when(! $sees, fn (AssertableInertia $p) => $p->where('appointment', null)->where('booking', ['online' => false, 'changeable' => false, 'waiver_lifted' => false])->where('slots', [])));
        $this->assertSame($sees ? 200 : 404, $this->get('/eltern/termin/kalender')->getStatusCode());
    }

    public function test_ohne_schutz_sehen_beide_den_termin(): void
    {
        $this->as($this->mother);
        $this->book()->assertSessionHasNoErrors();
        $this->assertSame([$this->mother->id, null, false], [$this->appointment()->booked_by_guardian_id, $this->appointment()->agreed_with_guardian_id, (bool) $this->appointment()->restricted]);
        Mail::assertSent(ParentBookingMail::class, 2);
        $this->assertSight($this->mother, true);
        $this->assertSight($this->father, true);
    }

    /** @return array<string, array{bool}> */
    public static function order(): array
    {
        return ['Schutz vor der Buchung' => [true], 'Schutz nach der Buchung' => [false]];
    }

    #[DataProvider('order')]
    public function test_mit_schutz_nur_die_buchende_person_auch_nach_dem_ende(bool $before): void
    {
        if ($before) {
            $this->protect();
        }
        $this->as($this->mother);
        $this->book()->assertSessionHasNoErrors();
        Mail::assertSent(ParentBookingMail::class, $before ? 1 : 2);
        $this->protect();
        $this->assertSight($this->mother, true);
        $this->assertSight($this->father, false);

        // Ende des Schutzes: der bestehende Termin bleibt bei der einen Person
        $this->protect(false);
        $this->assertSight($this->mother, true);
        $this->assertSight($this->father, false);

        // die andere Person kann weder buchen noch absagen und erfährt den Grund nicht
        $other = $this->slot(150);
        $this->book($other)->assertSessionHasErrors(['slot' => ConversationAppointments::UNAVAILABLE]);
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
        $cancel = $this->slotError();
        $this->assertStringNotContainsStringIgnoringCase('schutz', $cancel);
        $this->assertSame($this->mother->id, $this->appointment()->booked_by_guardian_id);

        // Absage nur an die Person, die gebucht hat
        Mail::fake();
        $this->as($this->mother);
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        Mail::assertSent(ParentBookingMail::class, 1);
        Mail::assertSent(ParentBookingMail::class, fn (ParentBookingMail $m): bool => $m->cancelled && $m->hasTo('erika.elternteil@eltern.example'));
    }

    public function test_absage_einer_person_ohne_termin_ist_gleich_wie_ohne_buchung(): void
    {
        $this->as($this->father);
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
        $none = $this->slotError();
        $this->protect();
        $this->as($this->mother);
        $this->book();
        $this->as($this->father);
        $this->delete('/eltern/termin')->assertSessionHasErrors('slot');
        $this->assertSame($none, $this->slotError());
    }

    public function test_termin_der_klassenlehrperson_nur_fuer_die_vereinbarte_person(): void
    {
        $this->protect();
        $this->signInTeacher();
        $url = '/uebertritt/gespraeche/'.$this->student->id;
        $data = ['date' => now()->addDays(8)->toDateString(), 'time' => '16:00', 'place' => 'Zimmer 3', 'lock_version' => 0];
        // Person eines anderen Kindes: abgelehnt
        $this->put($url, $data + ['agreed_with' => $this->foreignGuardian->id])->assertSessionHasErrors('agreed_with');
        // ohne Angabe sieht ihn niemand
        $this->put($url, $data + ['agreed_with' => null])->assertSessionHasNoErrors();
        $this->assertSight($this->mother, false);
        $this->assertSight($this->father, false);

        $this->travel(2)->minutes();
        $this->flushSession();
        $this->signInTeacher();
        $known = ['appointment_id' => $this->appointment()->id, 'lock_version' => $this->appointment()->lock_version];
        $this->put($url, array_merge($data, $known, ['agreed_with' => $this->father->id]))->assertSessionHasNoErrors();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('students', fn ($all): bool => collect($all)->contains(fn ($s): bool => $s['id'] === $this->student->id && $s['agreed_with'] === $this->father->id && ! $s['agreed_fixed'] && count($s['persons']) === 2)));
        // Bestätigung nur an diese Person
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentAppointmentMail::class, 1);
        Mail::assertSent(ParentAppointmentMail::class, fn (ParentAppointmentMail $m): bool => $m->hasTo('emil.vaterteil@eltern.example'));
        // ohne das Feld bleibt die Angabe
        $this->put($url, ['time' => '17:00', 'appointment_id' => $this->appointment()->id, 'lock_version' => $this->appointment()->lock_version] + $data)->assertSessionHasNoErrors();
        $this->assertSight($this->mother, false);
        $this->assertSight($this->father, true);
    }

    public function test_verschieben_durch_die_klassenlehrperson_aendert_die_buchende_person_nicht(): void
    {
        $this->protect();
        $this->as($this->mother);
        $this->book()->assertSessionHasNoErrors();
        $this->flushSession();
        Mail::fake();
        $this->signInTeacher();
        $appointment = $this->appointment();
        $this->put('/uebertritt/gespraeche/'.$this->student->id, ['date' => now()->addDays(9)->toDateString(), 'time' => '15:00', 'appointment_id' => $appointment->id, 'lock_version' => $appointment->lock_version, 'agreed_with' => $this->father->id]);
        $this->assertSight($this->mother, true);
        $this->assertSight($this->father, false);
    }

    public function test_neue_person_oder_geloeschte_person_sieht_den_termin_nicht(): void
    {
        $this->protect();
        $this->as($this->mother);
        $this->book();
        $this->mother->refresh()->forceFill(['last_name' => 'Andersson', 'first_name' => 'Anna'])->save();
        $this->assertNull($this->appointment()->knownTo());
        $this->assertFalse(AppointmentSight::sees($this->appointment(), $this->mother, $this->student->refresh()));

        $this->appointment()->forceFill(['booked_by_guardian_id' => $this->father->id])->save();
        $this->father->delete();
        $this->assertNull($this->appointment()->booked_by_guardian_id);
    }

    public function test_bereits_eingereihte_mails_pruefen_beim_versand(): void
    {
        $this->as($this->mother);
        Queue::fake();
        $this->book()->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        $invited = app(ParentInvitations::class)->invite($this->student->refresh());
        $this->assertSame(2, $invited);
        $jobs = Queue::pushed(SendParentMail::class);
        $this->assertCount(4, $jobs);
        $this->protect();
        Mail::fake();
        foreach ($jobs as $job) {
            $job->handle();
        }
        Mail::assertSent(ParentBookingMail::class, 1);
        Mail::assertSent(ParentBookingMail::class, fn (ParentBookingMail $m): bool => $m->hasTo('erika.elternteil@eltern.example'));
        Mail::assertSent(ParentInvitationMail::class, 2);
        Mail::assertSent(ParentInvitationMail::class, fn (ParentInvitationMail $m): bool => $m->hasTo('emil.vaterteil@eltern.example') && $m->appointment === null);
    }

    public function test_vor_dem_update_eingereihte_absage_ohne_kennzeichen(): void
    {
        $this->as($this->mother);
        $this->book();
        Queue::fake();
        $this->delete('/eltern/termin');
        $job = Queue::pushed(SendParentMail::class)->firstOrFail();
        // ein alter Auftrag kennt das Kennzeichen nicht
        $old = unserialize((string) preg_replace('/s:3:"own";b:[01];/', '', preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn (array $m): string => $m[1].((int) $m[2] - 1), serialize($job)) ?? ''));
        $this->assertInstanceOf(SendParentMail::class, $old);
        $this->assertFalse($old->own);
        $this->protect();
        Mail::fake();
        $old->handle();
        Mail::assertNothingSent();
    }

    public function test_verzicht_bei_schutz_nur_je_person(): void
    {
        $this->protect();
        // Vater verzichtet, Mutter erfährt es nicht und bucht
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->as($this->mother);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', false));
        $this->book()->assertSessionHasNoErrors();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('booking.waiver_lifted', false));
        Mail::assertSent(ParentBookingMail::class, fn (ParentBookingMail $m): bool => ! $m->waiverLifted);
        // er sieht weiter seinen Verzicht, auch nach der Absage und dem Ende des Schutzes
        $this->as($this->father);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', true)->where('appointment', null));
        $this->assertTeacherSees(false, ['Emil Vaterteil']);
        $this->as($this->mother);
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        $this->protect(false);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', false));
        // der überholte Verzicht lebt nicht wieder auf
        $this->assertTeacherSees(false, ['Emil Vaterteil']);
        $this->as($this->father);
        $this->delete('/eltern/termin/verzicht')->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationWaiver::query()->count());
    }

    public function test_verzicht_neben_verdecktem_termin_wird_wie_sonst_angenommen(): void
    {
        $this->protect();
        $this->as($this->mother);
        $this->book();
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasErrors('waiver');
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, ConversationAppointment::query()->count());
        $this->assertTeacherSees(false, ['Emil Vaterteil']);
    }

    public function test_ohne_schutz_hebt_die_buchung_jeden_verzicht_auf(): void
    {
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertTeacherSees(true, []);
        $this->as($this->mother);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', true));
        $this->book()->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationWaiver::query()->count());
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('booking.waiver_lifted', true));
    }

    public function test_verzicht_aus_der_schutzzeit_bleibt_danach_verborgen(): void
    {
        $this->protect();
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->protect(false);
        $this->as($this->mother);
        $this->book()->assertSessionHasNoErrors();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('booking.waiver_lifted', false));
        Mail::assertSent(ParentBookingMail::class, 1);
        Mail::assertSent(ParentBookingMail::class, fn (ParentBookingMail $m): bool => ! $m->waiverLifted && $m->hasTo('erika.elternteil@eltern.example'));
        $this->assertSight($this->father, false);
    }

    public function test_verzicht_neben_termin_aus_der_schutzzeit_bleibt_nach_der_absage_verborgen(): void
    {
        $this->protect();
        $this->as($this->mother);
        $this->book();
        $this->protect(false);
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertTeacherSees(false, ['Emil Vaterteil']);
        $this->as($this->mother);
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', false));
    }

    public function test_einzige_person_mit_elterlicher_sorge_sieht_den_termin_ohne_angabe(): void
    {
        $this->father->delete();
        $this->protect();
        app(ConversationAppointments::class)->save($this->student->refresh(), now()->addDays(8), null, 0);
        $this->assertSight($this->mother, true);
    }

    public function test_faellt_die_vereinbarte_person_weg_rueckt_niemand_nach(): void
    {
        $this->protect();
        $appointment = app(ConversationAppointments::class)->save($this->student->refresh(), now()->addDays(8), null, 0, agreedWith: $this->father->id);
        $this->father->delete();
        app(ConversationAppointments::class)->save($this->student->refresh(), now()->addDays(9), null, $appointment->refresh()->lock_version, known: $appointment->id);
        $this->assertSight($this->mother, false);
    }

    public function test_offene_terminplanung_traegt_eine_ersetzte_person_nicht_wieder_ein(): void
    {
        $appointment = app(ConversationAppointments::class)->save($this->student->refresh(), now()->addDays(8), null, 0, agreedWith: $this->father->id);
        $this->father->refresh()->forceFill(['last_name' => 'Andersson', 'first_name' => 'Anton'])->save();
        $this->expectException(ValidationException::class);
        app(ConversationAppointments::class)->save($this->student->refresh(), now()->addDays(9), null, $appointment->lock_version, known: $appointment->id, agreedWith: $this->father->id);
    }

    public function test_standortgespraech_bei_schutz_nur_fuer_die_vereinbarte_person_auch_danach(): void
    {
        $this->talk(null);
        $this->assertTalk(true, true);
        $this->protect();
        $this->assertTalk(false, false);
        $this->talk($this->father);
        $this->assertTalk(false, true);
        $this->protect(false);
        $this->assertTalk(false, true);

        // E-Mail nur an diese Person, auch eine früher eingereihte
        app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => true], null);
        $this->travel(2)->minutes();
        $this->assertSame(['bitte selbst informieren', null], array_column(TalkDateMails::props($this->student->refresh())['parents'] ?? [], 'reason'));

        // ohne Datum bleibt nichts zurück
        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->sole();
        $form->forceFill(['preliminary_talk_planned_on' => null, 'preliminary_talk_shared_at' => null])->save();
        $this->assertSame([null, false], [$form->refresh()->preliminary_talk_guardian_id, $form->preliminary_talk_restricted]);
    }

    public function test_standortgespraech_neue_person_sieht_das_datum_nicht(): void
    {
        $this->protect();
        $this->talk($this->mother);
        $this->mother->refresh()->forceFill(['last_name' => 'Andersson', 'first_name' => 'Anna'])->save();
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->sole()->preliminary_talk_guardian_id);
    }

    public function test_klassenlehrperson_gibt_an_mit_wem_das_standortgespraech_vereinbart_ist(): void
    {
        $form = new TransitionForm;
        $form->forceFill(['transition_student_id' => $this->student->id]);
        ProcessFields::applyForm($form, ['preliminary_talk_planned_on' => now()->addDays(5)->toDateString(), 'preliminary_talk_with' => '2']);
        $this->assertSame($this->father->id, $form->preliminary_talk_guardian_id);
        ProcessFields::applyForm($form, []);
        $this->assertSame($this->father->id, $form->preliminary_talk_guardian_id);
        ProcessFields::applyForm($form, ['preliminary_talk_with' => null]);
        $this->assertNull($form->preliminary_talk_guardian_id);
        $this->father->delete();
        $form->forceFill(['preliminary_talk_guardian_id' => $this->father->id])->syncOriginal();
        ProcessFields::applyForm($form, []);
        // niemand rückt nach; erst ein neues Datum gilt als mit der einzigen Person vereinbart
        $this->assertNull($form->preliminary_talk_guardian_id);
        ProcessFields::applyForm($form, ['preliminary_talk_planned_on' => now()->addDays(6)->toDateString()]);
        $this->assertSame([$this->mother->id, false], [$form->preliminary_talk_guardian_id, $form->preliminary_talk_restricted]);
        $this->protect();
        ProcessFields::applyForm($form, []);
        $this->assertTrue($form->preliminary_talk_restricted);
    }

    private function talk(?TransitionGuardian $with): void
    {
        $form = TransitionForm::query()->firstOrNew(['transition_student_id' => $this->student->id]);
        $form->forceFill(['transition_student_id' => $this->student->id, 'preliminary_talk_planned_on' => now()->addDays(5)->toDateString(), 'preliminary_talk_shared_at' => now(), 'preliminary_talk_guardian_id' => $with?->id])->save();
    }

    private function assertTalk(bool $mother, bool $father): void
    {
        foreach ([[$this->mother, $mother], [$this->father, $father]] as [$guardian, $sees]) {
            $this->as($guardian);
            $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $p) => $p->where('preliminary_talk', $sees ? now()->addDays(5)->toDateString() : null));
        }
    }

    /** @param  list<string>  $open */
    private function assertTeacherSees(bool $waived, array $open): void
    {
        $this->assertSame(['waived' => $waived, 'waiver_open' => $open], ConversationWaivers::forTeacher(
            ConversationWaiver::query()->where('transition_student_id', $this->student->id)->with('guardian')->get(),
            ConversationAppointment::query()->where('transition_student_id', $this->student->id)->first(),
        ));
    }

    public function test_auskunft_nennt_die_andere_person_nicht_und_warnt(): void
    {
        $this->protect();
        $this->as($this->mother);
        $this->book();
        $this->as($this->father);
        $this->post('/eltern/termin/verzicht', ['confirm' => true]);
        $this->protect(false);
        $this->flushSession();
        $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get('/verwaltung/kinder/'.$this->student->id.'/auskunft')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('student.contact_protected', false)->where('student.appointment_restricted', true));
        $report = SubjectAccessReport::forGuardian($user, $this->student->refresh(), $this->father->refresh(), 'G-1');
        $json = (string) json_encode($report, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Erika', $json);
    }
}
