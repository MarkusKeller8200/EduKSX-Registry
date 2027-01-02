<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\BookingController;
use App\Http\Controllers\Eltern\DetailsController;
use App\Http\Controllers\Eltern\ResponseController;
use App\Mail\ParentAccessMail;
use App\Models\ConversationSlot;
use App\Models\ParentAccess;
use App\Models\TransitionTeacher;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentConfirmations;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Elternzugang (#838–#840, U120, Auflagen 2210–2212): Kopf, Kontakt, Kalenderdatei und Stand der Rückmeldung. Nur erfundene Daten. */
final class ParentPortalTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        TransitionTeacher::query()->where('given_name', 'Klara')->sole()->forceFill(['phone' => '+41 79 111 22 33', 'note' => 'nur intern'])->save();
    }

    private function book(int $hours = 120): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addHours($hours)->startOfMinute(), 'duration_minutes' => 30, 'place' => 'Schulzimmer 12', 'released_at' => now()])->save();
        app(ConversationAppointments::class)->book($this->student->refresh(), $slot, ConversationSlots::shownAs($slot),
            ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->first());

        return $slot;
    }

    public function test_kopf_und_kontakt_ohne_telefon_notiz_nachname_und_klasse(): void
    {
        $this->signInParent();
        $portal = ['given_name' => 'Zoë', 'school_year' => $this->round->schoolYearLabel('lang')];
        foreach (['termin' => BookingController::PROPS, 'rueckmeldung' => ResponseController::PROPS, 'angaben' => DetailsController::PROPS] as $page => $allowed) {
            $props = $this->assertParentProps($this->get('/eltern/'.$page)->assertOk(), $allowed);
            $this->assertSame($portal, $props['portal'], $page);
        }
        foreach (['uebersicht', 'termin'] as $page) {
            $props = $this->get('/eltern/'.$page)->viewData('page')['props'];
            $this->assertSame([['name' => 'Klara Lehrperson', 'email' => 'klp.6a@example.org']], $props['teachers']);
            $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
            foreach (['111 22 33', 'nur intern', 'Bärtschi', '"6a"'] as $value) {
                $this->assertStringNotContainsString($value, $json, $page.': '.$value);
            }
        }
    }

    public function test_kalenderdatei_nur_mit_termin_und_mit_gleicher_uid_wie_die_mail(): void
    {
        $this->get('/eltern/termin/kalender')->assertRedirect('/eltern/abgemeldet');
        $this->signInParent();
        $this->get('/eltern/termin/kalender')->assertNotFound();

        $slot = $this->book();
        $response = $this->get('/eltern/termin/kalender')->assertOk()->assertDownload('gespraech-uebertritt.ics');
        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $ics = (string) $response->getContent();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertStringContainsString('UID:'.AppointmentConfirmations::uid($access).'@', $ics);
        $this->assertStringContainsString('DTSTART:'.$slot->starts_at->copy()->setTimezone('UTC')->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString('LOCATION:Schulzimmer 12', $ics);
        foreach (['Zoë', 'Bärtschi', 'Klara', '6a@', 'Erika'] as $value) {
            $this->assertStringNotContainsString($value, $ics, $value);
        }

        // verschiebt die Klassenlehrperson den Termin, steigt SEQUENCE auch ohne neue Bestätigung
        $this->travel(5)->minutes();
        $this->student->refresh()->conversationAppointment->forceFill(['place' => 'Schulzimmer 14'])->save();
        $moved = (string) $this->get('/eltern/termin/kalender')->assertOk()->getContent();
        $number = fn (string $file): int => (int) (preg_match('/SEQUENCE:(\d+)/', $file, $m) === 1 ? $m[1] : 0);
        $this->assertGreaterThan($number($ics), $number($moved));
    }

    /** Geschützte Kontaktangaben (#884, Auflage 2242): weder Klassenlehrperson noch Ort, ohne den Schutz zu verraten. */
    public function test_geschuetzte_kontaktangaben_ohne_klassenlehrperson_und_ort(): void
    {
        $this->signInParent();
        $slot = $this->book();
        $free = new ConversationSlot;
        $free->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addHours(200)->startOfMinute(), 'duration_minutes' => 30, 'place' => 'Schulzimmer 12', 'released_at' => now()])->save();
        $this->assertStringContainsString('Schulzimmer 12', (string) ParentInvitations::appointmentText($this->student->refresh(), $this->student->guardians()->firstOrFail(), true));
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        foreach (['uebersicht', 'termin', 'angaben'] as $page) {
            $json = (string) json_encode($this->get('/eltern/'.$page)->assertOk()->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            foreach (['Klara', 'klp.6a', 'Schulzimmer', 'schützt'] as $value) {
                $this->assertStringNotContainsString($value, $json, $page.': '.$value);
            }
        }
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('teachers', [])->has('slots', 1)
            ->where('appointment.date', $slot->starts_at->copy()->setTimezone('Europe/Zurich')->toDateString())->where('appointment.place', null)->where('slots.0.place', null));
        $this->assertStringNotContainsString('LOCATION', (string) $this->get('/eltern/termin/kalender')->assertOk()->getContent());
        $this->assertStringNotContainsString('Schulzimmer', (string) ParentInvitations::appointmentText($this->student->refresh(), $this->student->guardians()->firstOrFail(), true));
    }

    public function test_ohne_brief_mit_kontakt_und_neutraler_kalenderdatei(): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_LOGIN_WITHOUT_LETTER => true], null);
        $this->confirmAddress($this->mother);
        app(LoginWithoutLetter::class)->enable($this->mother->refresh(), false, app(ParentAccessService::class));
        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $token = self::fragmentToken(Mail::sent(ParentAccessMail::class)->last()->link);
        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code/anfordern')->assertRedirect('/eltern/einmalcode');
        $this->post('/eltern/einmalcode', ['code' => $this->lastOneTimeCode()])->assertRedirect('/eltern/uebersicht');
        $this->book();

        foreach (['uebersicht', 'termin'] as $page) {
            $this->get('/eltern/'.$page)->assertInertia(fn (AssertableInertia $p) => $p->where('teachers.0.email', 'klp.6a@example.org')->where('appointment.past', false));
        }
        $ics = (string) $this->get('/eltern/termin/kalender')->assertDownload('gespraech.ics')->getContent();
        $this->assertStringContainsString("SUMMARY:Gespräch\r\n", $ics);
        $this->assertStringNotContainsString('Übertritt', $ics);
    }

    public function test_rueckmeldung_gesendet_und_erst_mit_anderer_antwort_geaendert(): void
    {
        $this->signInParent();
        $state = fn (?string $response, bool $changed, ?string $on) => $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('response', $response)->where('changed', $changed)->where('sent_on', $on));
        $today = now('Europe/Zurich')->toDateString();

        $state(null, false, null);
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $state('agreed', false, $today);
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $state('agreed', false, $today);
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasNoErrors();
        $state('discuss', true, $today);

        // die andere Person erfährt weder Antwort noch Stand
        $this->signInParent($this->father);
        $state(null, false, null);
    }

    public function test_vergangener_termin_gilt_als_vorbei(): void
    {
        $this->signInParent();
        $this->book();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('appointment.past', false));
        $this->travel(121)->hours();
        $this->signInParentAgain();
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $p) => $p->where('appointment.past', true));
    }
}
