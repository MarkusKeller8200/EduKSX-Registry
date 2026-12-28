<?php

namespace Tests\Feature;

use App\Jobs\SendParentMail;
use App\Mail\ParentAppointmentMail;
use App\Mail\ParentInvitationMail;
use App\Models\ClassParentInfo;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationWaiver;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Support\RegistrySettings;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Lehrpersonen-Menü, Teil Eltern (#291 L5, #292 L6, #294 L8; Entscheide F1, F4, F5; Auflagen 1110–1112, 1120–1122,
 * 1130–1132): Text der Einladung, Freigabe der provisorischen Zuteilung (Schalter UND Freigabe), Terminbestätigung
 * mit ICS und Verzicht auf einen Termin. Nur erfundene Daten.
 */
final class KlpParentInfoTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->round->forceFill(['divisions' => 'A,B,C', 'level_subjects' => 'mathematics,english', 'levels' => 'I,II,III'])->save();
    }

    private function systemSwitch(bool $on): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_PROVISIONAL => $on ? 'true' : 'false'], null);
    }

    private function appointment(Carbon $at, ?string $place = 'Schulzimmer 12'): ConversationAppointment
    {
        return ConversationAppointment::factory()->create([
            'transition_student_id' => $this->student->id,
            'scheduled_at' => $at,
            'place' => $place,
        ]);
    }

    public function test_text_der_einladung_mit_festem_rahmen(): void
    {
        $this->prepareAccess();
        $this->signInTeacher();
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'Entwurf Einladung', 'intro' => 'Entwurf'])
            ->assertSessionHasNoErrors();
        $info = ClassParentInfo::query()->sole();
        // Freitext verschlüsselt in der Datenbank
        $raw = DB::table('class_parent_infos')->first();
        $this->assertNotSame('Entwurf Einladung', $raw->subject);
        $this->assertSame(0, $info->lock_version);
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'Einladung Gespräch 6. Klasse', 'intro' => "Liebe Eltern\nWir freuen uns auf das Gespräch."])
            ->assertSessionHasNoErrors();
        // veralteter Stand und Zeilenumbruch im Betreff werden abgewiesen
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'X', 'intro' => ''])->assertSessionHasErrors('lock_version');
        $this->put('/uebertritt/eltern/text', ['lock_version' => 1, 'subject' => "A\nB", 'intro' => ''])->assertSessionHasErrors('subject');

        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('info.subject', 'Einladung Gespräch 6. Klasse')
            ->where('info.provisional_allowed', false));

        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();
        $mail = Mail::sent(ParentInvitationMail::class)->last();
        $this->assertSame('Einladung Gespräch 6. Klasse', $mail->envelope()->subject);
        $text = $mail->render();
        $this->assertStringContainsString('Wir freuen uns auf das Gespräch.', $text);
        // fester Rahmen bleibt
        $this->assertStringContainsString('/eltern#t=registry_par_', $text);
        $this->assertStringContainsString('Bitte leiten Sie diese E-Mail nicht weiter.', $text);
        $this->assertStringNotContainsString('provisorische Zuteilung', $text);
    }

    public function test_provisorische_zuteilung_nur_mit_schalter_und_freigabe(): void
    {
        ProvisionalPlacement::query()->forceCreate([
            'organization_id' => $this->student->organization_id,
            'transition_round_id' => $this->round->id,
            'transition_student_id' => $this->student->id,
            'division' => 'B',
            'levels' => ['mathematics' => 'II'],
        ]);
        $this->signInParent();
        $teacher = fn () => $this->signInTeacher();

        // 1. Schalter aus, keine Freigabe: nichts
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('provisional', null));
        // KLP kann ohne Schalter nicht freigeben
        $teacher();
        $this->put('/uebertritt/eltern/freigabe', ['lock_version' => 0, 'released' => true])->assertSessionHasErrors('released');

        // 2. Schalter an, keine Freigabe: nichts
        $this->systemSwitch(true);
        $this->signInParentAgain();
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('provisional', null));

        // 3. Schalter an UND Freigabe: Abteilung und Stufen
        $teacher();
        $this->put('/uebertritt/eltern/freigabe', ['lock_version' => 0, 'released' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('security_events', ['action' => 'class_parent_info.provisional_released']);
        $this->signInParentAgain();
        $response = $this->get('/eltern/uebersicht');
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('provisional.division', 'B')
            ->where('provisional.levels', fn (string $levels): bool => str_contains($levels, 'II')));

        // 4. Freigabe besteht, Schalter wieder aus: nichts
        $this->systemSwitch(false);
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('provisional', null));

        // nach erfasstem ZE1 mit Abteilung nie mehr (Vorschlag gelöscht)
        $this->systemSwitch(true);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'division' => 'A']);
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('provisional', null));
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_bestaetigung_an_alle_mit_ics_und_ort(): void
    {
        $this->prepareAccess();
        $appointment = $this->appointment(Carbon::parse(now()->addDays(10)->format('Y-m-d').' 16:30', 'Europe/Zurich'));
        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parents', true)
            ->where('students.0.confirmation', 'open')
            ->where('students.0.mailable', 1));
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();

        Mail::assertSent(ParentAppointmentMail::class, 1);
        $mail = Mail::sent(ParentAppointmentMail::class)->last();
        $this->assertTrue($mail->hasTo('erika.elternteil@eltern.example'));
        $text = $mail->render();
        $this->assertStringContainsString('16:30 Uhr, Schulzimmer 12', $text);
        foreach (['Zoë', 'Bärtschi', '6a', 'Emil', 'registry_par_'] as $value) {
            $this->assertStringNotContainsString($value, $text, $value);
        }
        // ICS: fester Titel, Ort, Beginn in UTC; nichts weiter
        $ics = $mail->ics;
        $this->assertStringContainsString('SUMMARY:'.AppointmentIcs::TITLE, $ics);
        $this->assertStringContainsString('LOCATION:Schulzimmer 12', $ics);
        $this->assertStringContainsString('DTSTART:'.$appointment->scheduled_at->copy()->setTimezone('UTC')->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString('METHOD:PUBLISH', $ics);
        foreach (['DESCRIPTION', 'ATTENDEE', 'ORGANIZER', 'URL', 'Zoë', 'Bärtschi', 'Erika', $this->student->id] as $value) {
            $this->assertStringNotContainsString($value, $ics, $value);
        }
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'parent_appointment')->where('status', 'sent')->count());
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.confirmation', 'sent'));

        // zweites Mal ohne Änderung: keine weitere Mail
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentAppointmentMail::class, 1);

        // nur der Ort geändert: Stand «changed», erneut eine Mail; gleiche UID, höhere SEQUENCE (ersetzt den Eintrag)
        preg_match('/^UID:(.+)$/m', $ics, $uid);
        preg_match('/^SEQUENCE:(\d+)/m', $ics, $sequence);
        $appointment->forceFill(['place' => 'Singsaal'])->save();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.confirmation', 'changed'));
        $this->travel(2)->minutes();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentAppointmentMail::class, 2);
        $second = Mail::sent(ParentAppointmentMail::class)->last()->ics;
        $this->assertStringContainsString('LOCATION:Singsaal', $second);
        $this->assertStringContainsString('UID:'.trim($uid[1]), $second);
        preg_match('/^SEQUENCE:(\d+)/m', $second, $sequence2);
        $this->assertGreaterThan((int) $sequence[1], (int) $sequence2[1]);
        // keine ID im Klartext in der UID
        $this->assertStringNotContainsString(ParentAccess::query()->sole()->id, $second);
    }

    public function test_ics_maskiert_und_faltet(): void
    {
        $ics = AppointmentIcs::build(Carbon::parse('2027-01-18 16:30', 'Europe/Zurich'), 30, "Haus B; Zimmer 3, \\Süd\n".str_repeat('Ä', 60), 'abc', 1);
        $this->assertStringContainsString('DTSTART:20270118T153000Z', $ics);
        $this->assertStringContainsString('DTEND:20270118T160000Z', $ics);
        $this->assertStringContainsString('LOCATION:Haus B\\; Zimmer 3\\, \\\\Süd\\n', $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
    }

    public function test_bestaetigung_uebersprungen_wenn_termin_inzwischen_geaendert(): void
    {
        $this->prepareAccess();
        $appointment = $this->appointment(now()->addDays(10));
        $this->signInTeacher();
        $this->travel(2)->minutes();
        // Versand erst nach der Änderung (Warteschlange): nichts senden
        Queue::fake();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertSessionHasNoErrors();
        $job = Queue::pushed(SendParentMail::class)->sole();
        $appointment->forceFill(['place' => 'Anderer Raum'])->save();
        $job->handle();
        Mail::assertNotSent(ParentAppointmentMail::class);
        $this->assertSame('skipped_stale', EmailDispatch::query()->where('message_type', 'parent_appointment')->sole()->error_code);
    }

    public function test_systemschalter_aus_nimmt_freigaben_zurueck(): void
    {
        $this->systemSwitch(true);
        $this->signInTeacher();
        $this->put('/uebertritt/eltern/freigabe', ['lock_version' => 0, 'released' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(ClassParentInfo::query()->sole()->provisional_released_at);
        $this->signIn('admin');
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::PARENT_PROVISIONAL => 'false']])->assertSessionHasNoErrors();
        $this->assertNull(ClassParentInfo::query()->sole()->provisional_released_at);
        $this->assertDatabaseHas('security_events', ['action' => 'class_parent_info.provisional_withdrawn_all']);
    }

    public function test_bestaetigung_nur_mit_elternzugang(): void
    {
        config(['registry.parents.enabled' => false]);
        $this->signInTeacher();
        $this->post('/uebertritt/gespraeche-bestaetigen')->assertNotFound();
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'X'])->assertNotFound();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parents', false)
            ->where('students.0.confirmation', null));
    }

    public function test_verzicht_auf_termin(): void
    {
        $this->signInParent();
        $this->post('/eltern/termin/verzicht', [])->assertSessionHasErrors('confirm');
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $waiver = ConversationWaiver::query()->sole();
        $this->assertSame($this->student->id, $waiver->transition_student_id);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page->where('waived', true));
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.booking.waived', true));

        // KLP sieht den Verzicht
        $this->signInTeacher();
        $this->get('/uebertritt/gespraeche')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.waived', true));

        // zurücknehmen
        $this->signInParentAgain();
        $this->delete('/eltern/termin/verzicht')->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationWaiver::query()->count());

        // mit Termin kein Verzicht
        $appointment = $this->appointment(now()->addDays(5));
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasErrors('waiver');
        $this->assertSame(0, ConversationWaiver::query()->count());

        // eine Buchung hebt einen Verzicht auf
        $appointment->delete();
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays(6)->setTime(14, 0), 'duration_minutes' => 20, 'released_at' => now()])->save();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationWaiver::query()->count());

        // «nicht eintretend» löscht einen Verzicht
        ConversationWaivers::forgetStudent($this->student);
        $this->assertSame(0, ConversationWaiver::query()->count());
    }

    public function test_verzicht_in_auskunft_und_geloescht_bei_abschluss(): void
    {
        $this->signInParent();
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHasNoErrors();
        $this->signInTeacher();
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'Einladung', 'intro' => 'Text'])->assertSessionHasNoErrors();

        $admin = $this->signIn('admin');
        $report = SubjectAccessReport::forStudent($admin, $this->student->fresh(), SubjectAccessReport::REQUESTER_STUDENT, 'AK-2027-2', false);
        $waiver = collect($report['categories'])->firstWhere('key', 'waiver');
        $this->assertSame('data', $waiver['status']);
        $this->assertCount(1, $waiver['entries']);

        // Abschluss der Einschulung löscht Verzicht und Elterninfo
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['lock_version' => $this->round->fresh()->lock_version, 'confirm' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ConversationWaiver::query()->count());
        $this->assertSame(0, ClassParentInfo::query()->count());
    }
}
