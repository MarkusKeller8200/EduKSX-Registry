<?php

namespace Tests\Feature;

use App\Mail\ParentBookingMail;
use App\Mail\Templates\MailTemplates;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationWaiver;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission as Pending;
use App\Models\ParentPreliminaryResponse;
use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Eingaben ohne Brief gelten erst nach der Bestätigung durch die Schule (#1046, RO21 c). */
final class ParentPendingSubmissionsTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const WISH = ['kind' => 'not_with_student', 'named_person' => 'Max Muster'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        app(Settings::class)->set([RegistrySettings::PARENT_LOGIN_WITHOUT_LETTER => true, RegistrySettings::PARENT_WISHES => true], null);
        $this->round->forceFill(['placement_requests_due_on' => now()->addDays(5)])->save();
        $this->signInParent();
        // Sitzung behalten und nur die Art der Anmeldung wechseln: Der Weg mit dem Einmalcode steht in ParentLoginWithoutLetterTest
        $this->mail();
    }

    private function mail(): void
    {
        $this->access()->forceFill(['login_mode' => LoginWithoutLetter::MAIL, 'login_mode_confirmed_at' => now(), 'code_expires_at' => null])->save();
    }

    private function access(): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
    }

    private function decide(Pending $pending, string $verb = 'bestaetigen', string $base = '/verwaltung/elternmeldungen/unbestaetigt'): TestResponse
    {
        return $this->post("{$base}/{$pending->id}/{$verb}", ['statement' => true]);
    }

    public function test_gesuch_gilt_erst_nach_bestaetigung_mit_dem_tag_des_eingangs(): void
    {
        $this->post('/eltern/gesuch', ['kind' => 'with_teacher', 'teacher_name' => 'Frau Beispiel', 'reason_code' => 'other', 'reason_note' => 'Geheimer Hinweis'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->assertSame(0, PlacementWish::query()->count());
        $pending = Pending::query()->sole();
        $this->assertStringNotContainsString('Hinweis', (string) DB::table('parent_pending_submissions')->value('payload'));
        $received = now()->toDateString();
        $page = $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $p) => $p->where('wishes.0.pending', true)->where('wishes.0.detail', 'Frau Beispiel')
            ->where('parentPending.0.label', 'Einteilungsgesuch'));
        $this->assertStringNotContainsString('Geheimer Hinweis', (string) $page->getContent());

        $this->flushSession();
        // ohne das Recht, Gesuche mit Grund zu lesen: nur «Einteilungsgesuch», nicht bestätigbar
        $this->signIn('secretariat');
        $list = $this->get("/verwaltung/einschulungen/{$this->round->id}/elternmeldungen")->assertOk();
        $list->assertInertia(fn (AssertableInertia $p) => $p->where('pending.0.label', 'Einteilungsgesuch')->where('pending.0.lines', [])->where('pending.0.blocked', fn ($b): bool => $b !== null));
        $this->assertStringNotContainsString('Beispiel', (string) json_encode($list->viewData('page')['props']['pending']));
        $this->decide($pending)->assertNotFound();
        $this->decide($pending, 'verwerfen')->assertNotFound();

        $this->flushSession();
        $this->signIn('admin');
        // die Frist zählt beim Eingang
        $this->round->forceFill(['placement_requests_due_on' => now()->subDay()])->save();
        $this->post("/verwaltung/elternmeldungen/unbestaetigt/{$pending->id}/bestaetigen")->assertSessionHasErrors('statement');
        $this->decide($pending)->assertSessionHasNoErrors();
        $wish = PlacementWish::query()->sole();
        $this->assertSame(['Frau Beispiel', 'Geheimer Hinweis', $received, PlacementWish::SOURCE_PARENT], [$wish->teacher_name, $wish->reason_note, $wish->received_on?->toDateString(), $wish->source]);
        $this->assertSame(0, Pending::query()->count());
        $this->decide($pending)->assertNotFound();
        $log = (string) DB::table('security_events')->where('action', 'parent_submission.confirmed')->value('details');
        $this->assertStringContainsString('"kind":"wish"', str_replace(' ', '', $log));
        $this->assertStringNotContainsString('Beispiel', $log);
    }

    public function test_grund_und_hinweis_erscheinen_auch_mit_brief_nach_dem_senden_nicht_mehr(): void
    {
        $this->access()->forceFill(['login_mode' => LoginWithoutLetter::LETTER, 'code_expires_at' => now()->addMonth()])->save();
        $this->post('/eltern/gesuch', ['kind' => 'with_teacher', 'teacher_name' => 'Frau Beispiel', 'reason_code' => 'other', 'reason_note' => 'Geheimer Hinweis'])->assertSessionHasNoErrors();
        $this->assertSame(1, PlacementWish::query()->count());
        $props = $this->get('/eltern/gesuch')->viewData('page')['props'];
        $this->assertSame(['id', 'kind', 'kind_label', 'detail', 'received_on', 'pending', 'withdrawing', 'replaced'], array_keys($props['wishes'][0]));
        $this->assertStringNotContainsString('Geheimer', (string) json_encode($props));
    }

    public function test_rueckzug_gilt_erst_nach_bestaetigung_ein_unbestaetigtes_gesuch_ist_sofort_weg(): void
    {
        $this->post('/eltern/gesuch', self::WISH)->assertSessionHasNoErrors();
        $this->delete('/eltern/gesuch/'.Pending::query()->sole()->id)->assertSessionHasNoErrors();
        $this->assertSame(0, Pending::query()->count());

        $wish = new PlacementWish;
        $wish->forceFill(['transition_student_id' => $this->student->id, 'kind' => 'not_with_student', 'named_person' => 'Max Muster', 'source' => PlacementWish::SOURCE_PARENT,
            'submitted_by_guardian_id' => $this->mother->id, 'received_on' => now()->toDateString()])->save();
        $this->delete("/eltern/gesuch/{$wish->id}")->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->assertSame(1, PlacementWish::query()->count());
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $p) => $p->where('wishes.0.withdrawing', true));
        $this->signIn('admin');
        $this->decide(Pending::query()->sole())->assertSessionHasNoErrors();
        $this->assertSame(0, PlacementWish::query()->count());
    }

    public function test_nein_zu_bildern_sofort_ja_erst_bestaetigt(): void
    {
        $put = fn (bool $recording, bool $sharing) => $this->put('/eltern/angaben/bildverwendung', ['recording' => $recording, 'sharing' => $sharing])->assertSessionHasNoErrors();
        $put(true, false);
        $this->mother->refresh();
        $this->assertSame([null, false], [$this->mother->image_recording, $this->mother->image_sharing]);
        $this->assertSame(ImageConsent::OPEN, ImageConsent::summary($this->student->fresh())['recording']);
        $this->assertStringNotContainsString('Ja', (string) ImageConsent::text($this->student->fresh()));
        $this->assertSame(['recording' => true, 'sharing' => false], Pending::query()->sole()->payload);

        // ein Nein hebt das unbestätigte Ja auf, auch ein wiederholtes
        $put(false, false);
        $this->assertSame([false, false], [$this->mother->refresh()->image_recording, $this->mother->image_sharing]);
        $this->assertSame(0, Pending::query()->count());
        $put(true, true);
        $this->assertSame([false, false], [$this->mother->refresh()->image_recording, $this->mother->image_sharing]);
        $put(false, false);
        $this->assertSame(0, Pending::query()->count());
        $put(true, true);
        ImageConsent::withdraw($this->mother, true);
        $this->assertSame(0, Pending::query()->count());

        $put(true, true);
        $this->signIn('secretariat');
        $this->decide(Pending::query()->sole())->assertSessionHasNoErrors();
        $this->assertSame([true, true], [$this->mother->refresh()->image_recording, $this->mother->image_sharing]);
        // ein bestätigtes Ja bleibt, wenn nur die andere Antwort auf Nein wechselt
        $put(true, false);
        $this->assertSame([true, false], [$this->mother->refresh()->image_recording, $this->mother->image_sharing]);
        $this->assertSame(0, Pending::query()->count());
    }

    public function test_klassenlehrperson_bestaetigt_rueckmeldung_und_verzicht_nur_in_der_eigenen_klasse(): void
    {
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->post('/eltern/termin/verzicht', ['confirm' => true])->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $p) => $p->where('response', 'agreed'));
        $this->assertSame([0, 0], [ParentPreliminaryResponse::query()->count(), ConversationWaiver::query()->count()]);
        $response = Pending::query()->where('kind', Pending::RESPONSE)->sole();
        $waiver = Pending::query()->where('kind', Pending::WAIVER)->sole();
        $base = '/uebertritt/eltern/eingaben';

        // das Sekretariat sieht und bestätigt sie nicht
        $this->signIn('secretariat');
        $this->get("/verwaltung/einschulungen/{$this->round->id}/elternmeldungen")->assertInertia(fn (AssertableInertia $p) => $p->where('pending', []));
        $this->decide($response)->assertNotFound();

        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $p) => $p->has('pending', 2)->where('students', fn ($all): bool => collect($all)->every(fn ($s): bool => $s['preinfo'] === 'none')));
        $this->decide($response, base: $base)->assertSessionHasNoErrors();
        $this->decide($waiver, 'verwerfen', $base)->assertSessionHasNoErrors();
        $this->assertSame([1, 0, 0], [ParentPreliminaryResponse::query()->count(), ConversationWaiver::query()->count(), Pending::query()->count()]);

        // fremde Klasse und Arten des Sekretariats: 404
        $foreign = new Pending;
        $foreign->forceFill(['transition_round_id' => $this->foreignGuardian->student->transition_round_id, 'transition_student_id' => $this->foreignGuardian->transition_student_id,
            'parent_access_id' => $this->access()->id, 'kind' => Pending::RESPONSE, 'payload' => ['response' => 'agreed'], 'received_at' => now()])->save();
        $this->decide($foreign, base: $base)->assertNotFound();
        $foreign->delete();
        PendingSubmissions::submit($this->access(), Pending::SHARE);
        $this->decide(Pending::query()->sole(), base: $base)->assertNotFound();
    }

    public function test_freigabe_und_angaben_erst_bestaetigt(): void
    {
        $this->put('/eltern/angaben/freigabe', ['share' => true])->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->post('/eltern/angaben/bestaetigen')->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->assertSame([null, null], [$this->access()->contact_shared_at, $this->access()->personal_data_confirmed_at]);
        $at = now()->startOfSecond();
        $this->signIn('secretariat');
        $this->travel(1)->days();
        foreach (Pending::query()->get() as $pending) {
            $this->decide($pending)->assertSessionHasNoErrors();
        }
        $this->assertNotNull($this->access()->contact_shared_at);
        $this->assertEqualsWithDelta($at->getTimestamp(), $this->access()->personal_data_confirmed_at?->getTimestamp(), 2);
        $this->assertNotNull($this->access()->confirmed_areas['child'] ?? null);
    }

    public function test_freigabe_endet_sofort(): void
    {
        $this->access()->forceFill(['contact_shared_at' => now()])->save();
        $this->put('/eltern/angaben/freigabe', ['share' => false])->assertSessionHasNoErrors();
        $this->assertNull($this->access()->contact_shared_at);
        $this->assertSame(0, Pending::query()->count());
    }

    public function test_andere_person_erfaehrt_nichts(): void
    {
        $this->post('/eltern/gesuch', self::WISH);
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss']);
        $this->flushSession();
        $this->father->forceFill(['email' => 'vater@eltern.example'])->save();
        $this->signInParent($this->father);
        foreach (['uebersicht', 'angaben', 'gesuch', 'rueckmeldung'] as $page) {
            $props = $this->get('/eltern/'.$page)->assertOk()->viewData('page')['props'];
            $this->assertEmpty($props['parentPending'] ?? [], $page);
            $this->assertFalse($props['parentLimited'] ?? false, $page);
        }
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $p) => $p->where('wishes', []));
    }

    /** @return array<string, array{string}> */
    public static function endings(): array
    {
        return ['auf Brief' => ['letter'], 'widerrufen' => ['revoke'], 'kein Elternzugang' => ['no_access'], 'Schutzvermerk' => ['protected'], '30 Tage' => ['old']];
    }

    #[DataProvider('endings')]
    public function test_unbestaetigtes_gilt_nie_wenn_der_weg_endet(string $way): void
    {
        $this->post('/eltern/gesuch', self::WISH);
        $pending = Pending::query()->sole();
        $service = app(ParentAccessService::class);
        if ($way === 'protected') {
            $this->student->forceFill(['contact_protected_at' => now()])->save();
            $this->signIn('admin');
            $this->decide($pending)->assertSessionHasErrors('submission');
            $this->assertSame(0, PlacementWish::query()->count());
        }
        match ($way) {
            'letter' => app(LoginWithoutLetter::class)->disable($this->access(), false, $service),
            'revoke' => $service->revoke($this->access()),
            'no_access' => $service->setNoAccess($this->mother, true),
            'old' => $this->travel(PendingSubmissions::KEEP_DAYS + 1)->days(),
            default => null,
        };
        if (in_array($way, ['protected', 'old'], true)) {
            $this->artisan('registry:elternmeldungen-aufraeumen')->assertSuccessful();
        }
        $this->assertSame(0, Pending::query()->count());
    }

    public function test_abgelaufener_link_verhindert_das_bestaetigen_nicht(): void
    {
        $this->post('/eltern/gesuch', self::WISH);
        $this->access()->forceFill(['link_expires_at' => now()->subMinute()])->save();
        $this->artisan('registry:elternmeldungen-aufraeumen')->assertSuccessful();
        $this->signIn('admin');
        $this->decide(Pending::query()->sole())->assertSessionHasNoErrors();
        $this->assertSame(1, PlacementWish::query()->count());
    }

    /** Die Schule bestätigt ein früheres Ja, während die Seite der Person noch den alten Stand hat. */
    public function test_nein_und_ende_der_freigabe_gelten_auch_mit_veraltetem_stand(): void
    {
        $this->access()->guardian->forceFill(['image_recording' => false, 'image_sharing' => false, 'image_answered_at' => now()])->save();
        $stale = $this->access();
        $stale->load('guardian');
        $this->assertFalse($stale->guardian->image_recording);
        ImageConsent::answer($this->access(), true, true);
        PendingSubmissions::submit($this->access(), Pending::SHARE);
        foreach (Pending::query()->get() as $pending) {
            app(PendingSubmissions::class)->confirm($pending);
        }
        $this->assertSame([true, true], [$this->mother->refresh()->image_recording, $this->access()->contact_shared_at !== null]);

        ImageConsent::answer($stale, false, false);
        app(ParentReports::class)->share($stale, false);
        $this->assertSame([false, false, null], [$this->mother->refresh()->image_recording, $this->mother->image_sharing, $this->access()->contact_shared_at]);
    }

    public function test_name_oder_berechtigung_geaendert_loescht_alles_unbestaetigte(): void
    {
        foreach ([['first_name' => 'Ganz', 'last_name' => 'Anders'], ['authority' => 'information']] as $change) {
            $this->post('/eltern/gesuch', self::WISH)->assertSessionHasNoErrors();
            $this->assertSame(1, Pending::query()->count());
            $this->mother->refresh()->forceFill($change)->save();
            $this->assertSame(0, Pending::query()->count());
        }
    }

    public function test_verzicht_frist_zaehlt_beim_eingang_und_ein_termin_geht_vor(): void
    {
        $this->post('/eltern/termin/verzicht', ['confirm' => true]);
        $waiver = Pending::query()->sole();
        $appointment = new ConversationAppointment;
        $appointment->forceFill(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addDays(5), 'lock_version' => 1])->save();
        $confirm = fn () => app(PendingSubmissions::class)->confirm($waiver);
        try {
            $confirm();
            $this->fail('Verzicht trotz Termin bestätigt.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bereits ein Termin geplant', $e->errors()['submission'][0]);
        }
        $appointment->delete();
        $this->round->forceFill(['submission_due_on' => now()->subDay()])->save();
        $confirm();
        $this->assertSame([1, 0], [ConversationWaiver::query()->count(), Pending::query()->count()]);
    }

    public function test_eigener_unbestaetigter_verzicht_ist_sofort_weg(): void
    {
        $this->delete('/eltern/termin/verzicht')->assertSessionHas('status', 'Der Verzicht ist zurückgenommen.');
        $this->assertSame(0, Pending::query()->count());
        $this->post('/eltern/termin/verzicht', ['confirm' => true]);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('waived', false)->where('waiver_pending', Pending::WAIVER));
        $this->delete('/eltern/termin/verzicht')->assertSessionHas('status', 'Der Verzicht ist zurückgenommen.');
        $this->assertSame(0, Pending::query()->count());
    }

    public function test_buchung_hebt_verzicht_und_unbestaetigtes_des_kindes_auf(): void
    {
        $waiver = new ConversationWaiver;
        $waiver->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'waived_at' => now()])->save();
        $this->delete('/eltern/termin/verzicht')->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $other = (new ParentAccess)->forceFill(['transition_student_id' => $this->student->id, 'transition_guardian_id' => $this->father->id]);
        $other->save();
        (new Pending)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $other->id,
            'kind' => Pending::WAIVER, 'subject' => '', 'payload' => [], 'received_at' => now()])->save();
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays(10)->setTime(14, 0), 'duration_minutes' => 20, 'released_at' => now()])->save();
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => ConversationSlots::shownAs($slot)])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 1], [ConversationWaiver::query()->count(), Pending::query()->count(), ConversationAppointment::query()->count()]);
        $this->assertStringContainsString('"by":"booking"', str_replace(' ', '', (string) DB::table('security_events')->where('action', 'conversation.waiver_withdrawn')->value('details')));
        // Hinweis im Elternzugang, in der Mail und in der Terminplanung, ohne Person (RO21 c)
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->where('booking.waiver_lifted', true));
        $mail = Mail::sent(ParentBookingMail::class)->last();
        $this->assertInstanceOf(ParentBookingMail::class, $mail);
        $this->assertStringContainsString(ParentBookingMail::WAIVER_LIFTED, $mail->render());
        $this->assertSame('Gesprächstermin', $mail->envelope()->subject);
        $this->assertSame(['parent_access_id' => $this->access()->id, 'login' => LoginWithoutLetter::MAIL, 'waiver_lifted' => true],
            array_intersect_key($this->details('conversation_slot.booked'), array_flip(['parent_access_id', 'login', 'waiver_lifted'])));
        // in einer angepassten Vorlage ohne den Platzhalter steht der Hinweis vor dem Schluss
        app(Settings::class)->set([MailTemplates::keys('eltern-buchung', 'booked_ohne_brief')[1] => "{anrede}\n\nDer Termin ist gebucht.\n\nFreundliche Grüsse\n{signatur}"], null);
        $this->assertMatchesRegularExpression('/gebucht.*'.preg_quote(ParentBookingMail::WAIVER_LIFTED, '/').'.*Freundliche/s', $mail->render());
        // Umbuchen behält den Hinweis, die Absage nennt ihn nicht mehr und stellt keinen Verzicht wieder her
        $later = $this->slot(12);
        $this->post('/eltern/termin', ['slot' => $later->id, 'shown' => ConversationSlots::shownAs($later)])->assertSessionHasNoErrors();
        $this->assertTrue(ConversationAppointment::query()->sole()->waiver_lifted);
        $this->delete('/eltern/termin')->assertSessionHasNoErrors();
        $this->assertSame($this->access()->id, $this->details('conversation_slot.cancelled')['parent_access_id']);
        $this->assertSame(0, ConversationWaiver::query()->count());
        $this->assertStringNotContainsString(ParentBookingMail::WAIVER_LIFTED, Mail::sent(ParentBookingMail::class)->last()->render());
    }

    public function test_geschuetzte_kontaktangaben_sperren_die_online_buchung_ohne_brief(): void
    {
        $slot = $this->slot(10);
        $shown = ConversationSlots::shownAs($slot);
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $p) => $p->has('slots', 1));
        // der Schutz kommt während der Anfrage dazu: dieselbe Meldung wie bei einem nicht mehr freien Fenster
        $armed = true;
        ConversationSlot::retrieved(function () use (&$armed): void {
            if ($armed) {
                $armed = false;
                DB::table('transition_students')->where('id', $this->student->id)->update(['contact_protected_at' => now()]);
            }
        });
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => $shown])->assertSessionHasErrors(['slot' => ConversationAppointments::UNAVAILABLE]);
        $this->assertFalse($armed);
        $this->assertStringNotContainsString('chutz', ConversationAppointments::UNAVAILABLE);
        $this->assertTrue(LoginWithoutLetter::bookingLocked($this->access()));
        // bei der nächsten Anfrage ist der Zugang ohne Brief zu Ende
        $this->post('/eltern/termin', ['slot' => $slot->id, 'shown' => $shown])->assertRedirect('/eltern/abgemeldet');
        $this->assertSame(0, ConversationAppointment::query()->count());
        // mit Brief bleibt die Buchung offen
        $letter = $this->access();
        $letter->login_mode = LoginWithoutLetter::LETTER;
        $this->assertFalse(LoginWithoutLetter::bookingLocked($letter));
    }

    private function slot(int $days): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays($days)->setTime(14, 0), 'duration_minutes' => 20, 'released_at' => now()])->save();

        return $slot;
    }

    /** @return array<string, mixed> */
    private function details(string $action): array
    {
        return (array) json_decode((string) DB::table('security_events')->where('action', $action)->value('details'), true);
    }

    public function test_bisheriges_gesuch_laesst_sich_nicht_zurueckziehen_solange_ein_neues_wartet(): void
    {
        $this->post('/eltern/gesuch', self::WISH);
        $this->signIn('admin');
        $this->decide(Pending::query()->sole())->assertSessionHasNoErrors();
        $old = PlacementWish::query()->sole();
        $this->flushSession();
        $this->access()->forceFill(['login_mode' => 'letter', 'login_mode_confirmed_at' => null])->save();
        $this->signInParentAgain();
        $this->mail();
        $this->post('/eltern/gesuch', ['named_person' => 'Mia Muster'] + self::WISH)->assertSessionHas('status', PendingSubmissions::RECEIVED);
        $this->get('/eltern/gesuch')->assertInertia(fn (AssertableInertia $p) => $p->where('wishes.0.replaced', true)->where('wishes.1.pending', true));
        $this->delete("/eltern/gesuch/{$old->id}")->assertSessionHasErrors('kind');
        $this->delete('/eltern/gesuch/'.Pending::query()->sole()->id)->assertSessionHas('status', 'Ihr Gesuch ist zurückgezogen und gelöscht.');
        $this->assertSame([1, 0], [PlacementWish::query()->count(), Pending::query()->count()]);
    }

    public function test_entscheid_mit_erklaerung_loescht_die_unbestaetigte_rueckmeldung(): void
    {
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed']);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'parent_consent' => 'agreed']);
        $this->assertSame(0, Pending::query()->count());
    }

    public function test_auskunft_nennt_das_andere_kind_und_den_hinweis_nicht(): void
    {
        $this->post('/eltern/gesuch', self::WISH + ['reason_code' => 'friendship', 'reason_note' => 'Max und sie streiten oft.'])->assertSessionHasNoErrors();
        $this->signIn('admin');
        $admin = User::query()->whereKey(auth()->id())->sole();
        $text = json_encode(SubjectAccessReport::forGuardian($admin, $this->student->refresh(), $this->mother->refresh(), 'TEST-1'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('ein anderes Kind', (string) $text);
        $this->assertStringNotContainsString('Max', (string) $text);
    }

    public function test_migration_stellt_bisherige_zugaenge_auf_brief_zurueck(): void
    {
        $migration = require database_path('migrations/2027_01_02_200000_create_parent_pending_submissions_table.php');
        try {
            $migration->down();
            $this->fail('Rückbau trotz Zugang ohne Brief.');
        } catch (\RuntimeException) {
        }
        $version = $this->access()->session_version;
        DB::table('parent_accesses')->update(['login_mode' => 'letter', 'login_mode_confirmed_at' => null]);
        $migration->down();
        $this->mail();
        $item = (new ParentReportItem)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'transition_guardian_id' => $this->mother->id,
            'parent_access_id' => $this->access()->id, 'target' => 'guardian', 'field' => 'mobile_phone', 'new_value' => '+41 79 000 00 03', 'status' => 'open']);
        $item->save();
        $migration->up();
        $this->assertTrue($item->refresh()->without_letter);
        $access = $this->access();
        $this->assertSame([LoginWithoutLetter::LETTER, null, null, $version + 1], [$access->login_mode, $access->login_mode_confirmed_at, $access->link_token_hash, $access->session_version]);
    }
}
