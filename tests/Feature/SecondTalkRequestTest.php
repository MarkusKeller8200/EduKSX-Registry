<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Uebertritt\SecondTalkRequestController;
use App\Jobs\SendSecondTalkRequestNotice;
use App\Mail\SecondTalkRequestMail;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\SecondTalkRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Anfrage Zweitgespräch durch die Klassenlehrperson und Weiterleitung an die zuständige Schulleitung (#229,
 * Kontrollpunkte 22 und 23, Auflagen 715–720). Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkRequestTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MESSAGE = 'Mögliche Zeiten: Dienstag oder Donnerstag nach 16 Uhr.';

    private SecondarySchoolHouse $house;

    private SecondarySchoolHouse $otherHouse;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn', 'sort_order' => 1]);
        $this->otherHouse = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke', 'sort_order' => 2]);
    }

    private function disagreed(TransitionStudent $student): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => 'disagreed',
        ]);
    }

    private function rule(TransitionStudent $student, SecondarySchoolHouse $house): void
    {
        $student->loadMissing('transitionClass');
        (new SecondaryHouseRule)->forceFill([
            'transition_round_id' => $this->round->id,
            'sending_school_id' => $student->transitionClass->sending_school_id,
            'secondary_school_house_id' => $house->id,
        ])->save();
    }

    private function houseHead(SecondarySchoolHouse $house, string $name): User
    {
        $user = User::factory()->role('school_head')->withTwoFactor()->create(['name' => $name, 'email' => mb_strtolower(str_replace(' ', '.', $name)).'@example.org']);
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();

        return $user;
    }

    private function request(TransitionStudent $student): SecondTalkRequest
    {
        $request = new SecondTalkRequest;
        $request->forceFill([
            'transition_round_id' => $this->round->id, 'transition_student_id' => $student->id,
            'message' => self::MESSAGE, 'requested_at' => now(), 'lock_version' => 1,
        ])->save();

        return $request;
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function url(): string
    {
        return '/uebertritt/kinder/'.$this->student->id.'/zweitgespraech-anfrage';
    }

    public function test_klp_nur_eigenes_kind(): void
    {
        $this->disagreed($this->foreignStudent);
        $this->signInTeacher();
        // fremde Klasse: 404 (Auflage 716)
        $this->post('/uebertritt/kinder/'.$this->foreignStudent->id.'/zweitgespraech-anfrage', ['lock_version' => 0, 'message' => self::MESSAGE])->assertNotFound();
        // ohne «nicht einverstanden»
        $this->post($this->url(), ['lock_version' => 0, 'message' => self::MESSAGE])
            ->assertSessionHasErrors(['second_talk_request' => SecondTalkRequests::NOT_ELIGIBLE]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('second_talk_request', null));

        $this->disagreed($this->student);
        $this->post($this->url(), ['lock_version' => 0, 'message' => '  '])->assertSessionHasErrors('message');
        $this->post($this->url(), ['lock_version' => 0, 'message' => str_repeat('x', 1001)])->assertSessionHasErrors('message');
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk_request.status', 'none')
            ->where('second_talk_request.responsible', 'Verwaltung der Sekundarschule'));

        Queue::fake();
        $this->post($this->url(), ['lock_version' => 0, 'message' => self::MESSAGE])->assertSessionHasNoErrors();
        $request = SecondTalkRequest::query()->sole();
        $this->assertSame(self::MESSAGE, $request->message);
        // verschlüsselt gespeichert
        $this->assertStringNotContainsString('Dienstag', (string) DB::table('second_talk_requests')->value('message'));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk_request.status', 'open')
            ->where('second_talk_request.message', self::MESSAGE));

        // Nachricht ändern: keine zweite Mitteilung, veralteter Stand abgewiesen
        $pushed = Queue::pushed(SendSecondTalkRequestNotice::class)->count();
        $this->post($this->url(), ['lock_version' => 0, 'message' => 'Neu'])->assertSessionHasErrors('lock_version');
        $this->post($this->url(), ['lock_version' => 1, 'message' => 'Bitte am Mittwoch.'])->assertSessionHasNoErrors();
        $this->assertSame('Bitte am Mittwoch.', $request->fresh()?->message);
        Queue::assertPushed(SendSecondTalkRequestNotice::class, $pushed);

        // Protokoll nur mit IDs (Auflage 720)
        $events = DB::table('security_events')->where('action', 'like', 'second_talk_request.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Mittwoch', $events);
        $this->assertStringNotContainsString('Dienstag', $events);
    }

    public function test_weiterleitung_an_schulleitung(): void
    {
        $this->disagreed($this->student);
        $this->rule($this->student, $this->house);
        $head = $this->houseHead($this->house, 'Erfundene Leitung Ahorn');
        $this->houseHead($this->otherHouse, 'Erfundene Leitung Birke');
        User::factory()->role('admin')->create();

        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk_request.responsible', 'Schulleitung Erfundene Leitung Ahorn'));
        Queue::fake();
        $this->post($this->url(), ['lock_version' => 0, 'message' => self::MESSAGE])->assertSessionHasNoErrors();
        Queue::assertPushed(SendSecondTalkRequestNotice::class, 1);
        $job = Queue::pushed(SendSecondTalkRequestNotice::class)->sole();
        $this->assertSame($head->id, $job->userId);

        $job->handle();
        Mail::assertSent(SecondTalkRequestMail::class, function (SecondTalkRequestMail $mail) use ($head): bool {
            $text = $mail->render();

            return $mail->hasTo($head->email)
                && str_contains($text, '/verwaltung/zuteilung/ze2-anfragen')
                && ! str_contains($text, 'Zoë') && ! str_contains($text, 'Bärtschi') && ! str_contains($text, '6a')
                && ! str_contains($text, 'Dienstag');
        });
        $dispatch = EmailDispatch::query()->where('message_type', 'second_talk_request')->sole();
        $this->assertSame('sent', $dispatch->status);
        $this->assertSame($head->email, $dispatch->recipient_email);
    }

    public function test_mitteilung_ohne_personendaten(): void
    {
        $this->disagreed($this->student);
        $this->rule($this->student, $this->house);
        $head = $this->houseHead($this->house, 'Erfundene Leitung Ahorn');
        $request = $this->request($this->student);

        // Anfrage erledigt: nichts senden
        $request->forceFill(['done_at' => now()])->save();
        (new SendSecondTalkRequestNotice($request->id, $request->organization_id, $head->id))->handle();
        Mail::assertNothingSent();
        // Rolle entzogen: nichts senden
        $request->forceFill(['done_at' => null])->save();
        $head->forceFill(['role' => 'editor'])->save();
        (new SendSecondTalkRequestNotice($request->id, $request->organization_id, $head->id))->handle();
        Mail::assertNothingSent();
        $this->assertSame(2, DB::table('security_events')->where('action', 'second_talk_request.notice_skipped')->count());
    }

    public function test_rueckfall_auf_verwaltung(): void
    {
        $this->disagreed($this->student);
        $admin = User::factory()->role('admin')->create();
        $unassigned = User::factory()->role('school_head')->create();
        $editor = User::factory()->role('editor')->create();
        // Schulhaus ohne Schulleitung: ebenfalls Verwaltung
        $this->rule($this->student, $this->house);

        $this->signInTeacher();
        Queue::fake();
        $this->post($this->url(), ['lock_version' => 0, 'message' => self::MESSAGE])->assertSessionHasNoErrors();
        $users = Queue::pushed(SendSecondTalkRequestNotice::class)->map(fn (SendSecondTalkRequestNotice $job): string => $job->userId)->all();
        $this->assertContains($admin->id, $users);
        $this->assertContains($unassigned->id, $users);
        $this->assertNotContains($editor->id, $users);
    }

    public function test_schulleitung_sieht_nur_ihr_schulhaus(): void
    {
        $this->disagreed($this->student);
        $this->disagreed($this->foreignStudent);
        $this->rule($this->student, $this->house);
        $this->rule($this->foreignStudent, $this->otherHouse);
        $headA = $this->houseHead($this->house, 'Erfundene Leitung Ahorn');
        $headB = $this->houseHead($this->otherHouse, 'Erfundene Leitung Birke');
        $mine = $this->request($this->student);
        $foreign = $this->request($this->foreignStudent);
        $index = '/verwaltung/einschulungen/'.$this->round->id.'/ze2';

        $this->actAs($headA);
        $this->get($index)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/ze2')
            ->has('requests', 1)
            ->where('requests.0.id', $mine->id)
            ->where('requests.0.status', 'open')
            ->where('requests.0.house', 'Schulhaus Ahorn')
            // fremde Anfrage: auch der Bearbeitungsstand verrät sie nicht (Auflage 1911)
            ->where('students', fn (Collection $rows): bool => $rows->firstWhere('id', $this->foreignStudent->id)['state'] === 'recorded'
                && $rows->firstWhere('id', $this->student->id)['state'] === 'requested'));
        $this->put('/verwaltung/ze2-anfragen/'.$foreign->id.'/erledigt', ['lock_version' => 1, 'done' => true])->assertNotFound();
        $this->put('/verwaltung/ze2-anfragen/'.$mine->id.'/erledigt', ['lock_version' => 1, 'done' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($mine->fresh()?->done_at);
        $this->put('/verwaltung/ze2-anfragen/'.$mine->id.'/erledigt', ['lock_version' => 1, 'done' => false])->assertSessionHasErrors('lock_version');

        $this->actAs($headB);
        $this->get($index)->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 1)->where('requests.0.id', $foreign->id));

        // Schulleitung ohne Schulhaus: sieht nur Anfragen ohne zuständige Schulleitung
        $this->signIn('school_head');
        $this->get($index)->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 0));
        SecondaryHouseRule::query()->where('secondary_school_house_id', $this->otherHouse->id)->delete();
        $this->get($index)->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 1)->where('requests.0.id', $foreign->id));

        // Verwaltung sieht alle
        $this->signIn('admin');
        $this->get($index)->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 2));
        // ohne Recht
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($index)->assertForbidden();
        }
        // Menüadresse
        $this->signIn('admin');
        $this->get('/verwaltung/zuteilung/ze2-anfragen')->assertRedirect($index.'?reiter=anfragen');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2-anfragen')->assertRedirect($index.'?reiter=anfragen');
    }

    public function test_nicht_eintretend_loescht_anfrage(): void
    {
        $this->disagreed($this->student);
        $this->request($this->student);
        $this->signIn('admin');
        app(NotEnteringService::class)->mark($this->student->fresh() ?? $this->student);
        $this->assertSame(0, SecondTalkRequest::query()->count());
    }

    public function test_ohne_empfaenger_eigene_meldung(): void
    {
        $this->disagreed($this->student);
        $this->signInTeacher();
        Queue::fake();
        $this->post($this->url(), ['lock_version' => 0, 'message' => self::MESSAGE])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', SecondTalkRequestController::NO_RECIPIENTS);
        Queue::assertNothingPushed();
        $this->assertNull(SecondTalkRequest::query()->sole()->notified_at);
    }

    public function test_geplant_nicht_mehr_aenderbar(): void
    {
        $this->disagreed($this->student);
        $this->request($this->student);
        (new SecondTalkPlan)->forceFill([
            'transition_student_id' => $this->student->id,
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => 'sek.beispiel@example.org',
            'lock_version' => 1,
        ])->save();
        $this->signInTeacher();
        $this->post($this->url(), ['lock_version' => 1, 'message' => 'Neu'])
            ->assertSessionHasErrors(['second_talk_request' => SecondTalkRequests::PLANNED]);
        $this->assertSame(self::MESSAGE, SecondTalkRequest::query()->sole()->message);
    }

    public function test_regel_auf_archiviertes_schulhaus_zaehlt_nicht(): void
    {
        $this->disagreed($this->student);
        $this->rule($this->student, $this->house);
        $this->houseHead($this->house, 'Erfundene Leitung Ahorn');
        $this->assertSame($this->house->id, SecondTalkRequests::houseOf($this->student->fresh() ?? $this->student)?->id);
        $this->house->forceFill(['archived_at' => now()])->save();
        $student = $this->student->fresh() ?? $this->student;
        $this->assertNull(SecondTalkRequests::houseOf($student));
        $this->assertTrue(SecondTalkRequests::heads($student)->isEmpty());
    }
}
