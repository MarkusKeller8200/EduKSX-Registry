<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\ConversationAppointment;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TeacherCalendarSubscription;
use App\Models\TransitionStudent;
use App\Testing\TestMode;
use App\Transition\Access\InvitationService;
use App\Transition\RoundClosing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Kalenderabo der Klassenlehrperson (#677, Auflagen 1811–1813). Nur erfundene Daten. */
final class TeacherScheduleSubscriptionTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private AccessLink $link;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-11 08:00', 'Europe/Zurich'));
        $this->createClassWithStudents();
        $this->link = $this->signInTeacher();
    }

    private function create(): string
    {
        $url = $this->from('/uebertritt/terminplan')->post('/uebertritt/terminplan/abo')->assertRedirect('/uebertritt/terminplan')
            ->getSession()->get('teacher_calendar_subscription_url');
        $this->assertIsString($url);

        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function ics(string $path): string
    {
        return str_replace("\r\n ", '', (string) $this->get($path)->assertOk()->getContent());
    }

    public function test_adresse_nur_einmal_sichtbar_und_nur_als_pruefwert_gespeichert(): void
    {
        $path = $this->create();
        $this->assertMatchesRegularExpression('#^/kalender/[A-Za-z0-9]{48}\.ics$#', $path);
        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('subscription.offered', true)->where('subscription.url', url($path)));
        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('subscription.url', null)->has('subscription.created_at'));

        $token = substr($path, 10, 48);
        $this->assertSame(hash('sha256', $token), TeacherCalendarSubscription::query()->sole()->token_hash);
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('security_events')->get()));
        $event = DB::table('security_events')->where('action', 'teacher_calendar_subscription.created')->sole();
        $this->assertSame(['access_link_id' => $this->link->id], json_decode((string) $event->details, true));
    }

    public function test_gespraeche_nur_als_belegte_zeit(): void
    {
        $first = ConversationAppointment::query()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => Carbon::parse('2027-01-20 16:30', 'Europe/Zurich'), 'duration_minutes' => 45, 'place' => 'Zimmer 12']);
        $other = TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->firstOrFail();
        PlacementDecision::factory()->create(['transition_student_id' => $other->id, 'stage' => 1, 'parent_consent' => 'disagreed']);
        $second = SecondTalkPlan::factory()->create(['transition_student_id' => $other->id, 'scheduled_at' => Carbon::parse('2027-02-02 15:00', 'Europe/Zurich'), 'place' => 'Zimmer 7']);

        $ics = $this->ics($this->create());
        $this->assertStringContainsString("DTSTART:20270120T153000Z\r\nDTEND:20270120T161500Z\r\nSUMMARY:Übertrittsgespräch\r\nTRANSP:OPAQUE\r\nEND:VEVENT", $ics);
        $this->assertStringContainsString("DTSTART:20270202T140000Z\r\nDTEND:20270202T143000Z\r\nSUMMARY:Übertrittsgespräch\r\nTRANSP:OPAQUE\r\nEND:VEVENT", $ics);
        $this->assertSame(2, substr_count($ics, 'SUMMARY:Übertrittsgespräch'));
        $never = ['Zimmer', 'Klasse', ' 6a', '(6a', 'LOCATION', 'URL', 'ATTENDEE', 'ORGANIZER', 'STATUS', $first->id, $second->id, $this->class->id, $this->link->id, $this->teacher->family_name];
        foreach ([$this->student, $other] as $student) {
            array_push($never, $student->given_name, $student->family_name, $student->id);
        }
        foreach ($never as $text) {
            $this->assertStringNotContainsString($text, $ics, $text);
        }
        // verschobene und abgesagte Gespräche beim nächsten Abruf
        $path = $this->create();
        $uid = fn (string $ics): string => preg_match('/UID:(\S+)\r\nDTSTAMP:\S+\r\nDTSTART:202701/', $ics, $m) === 1 ? $m[1] : '';
        $before = $uid($ics);
        $first->update(['scheduled_at' => Carbon::parse('2027-01-21 10:00', 'Europe/Zurich')]);
        $moved = $this->ics($path);
        $this->assertStringContainsString('DTSTART:20270121T090000Z', $moved);
        $this->assertNotSame('', $before);
        $this->assertSame($before, $uid($moved));
        // am Tag selbst noch im Abo, danach nicht mehr (#708)
        $this->travelTo(Carbon::parse('2027-01-21 23:30', 'Europe/Zurich'));
        $this->assertStringContainsString('DTSTART:20270121T090000Z', $this->ics($path));
        $this->travelTo(Carbon::parse('2027-01-22 00:10', 'Europe/Zurich'));
        $this->assertStringNotContainsString('DTSTART:20270121', $this->ics($path));
        $this->assertSame(1, substr_count($this->ics($path), 'SUMMARY:Übertrittsgespräch'));
        $this->travelTo(Carbon::parse('2027-01-11 08:00', 'Europe/Zurich'));
        $first->delete();
        $this->assertSame(1, substr_count($this->ics($path), 'SUMMARY:Übertrittsgespräch'));
        $this->travelTo(Carbon::parse('2027-02-03 08:00', 'Europe/Zurich'));
        $this->assertStringNotContainsString('SUMMARY:Übertrittsgespräch', $this->ics($path));
    }

    public function test_neue_adresse_ersetzt_die_alte_und_beenden_wirkt_sofort(): void
    {
        $old = $this->create();
        $new = $this->create();
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();
        $this->delete('/uebertritt/terminplan/abo')->assertRedirect();
        $this->get($new)->assertNotFound();
        $this->assertSame(0, TeacherCalendarSubscription::query()->count());
    }

    public function test_abruf_folgt_dem_stand_des_zugangs(): void
    {
        $path = $this->create();
        foreach (['locked_at' => now(), 'expires_at' => now()->subMinute()] as $column => $value) {
            $before = DB::table('access_links')->where('id', $this->link->id)->value($column);
            DB::table('access_links')->where('id', $this->link->id)->update([$column => $value]);
            $this->get($path)->assertNotFound();
            DB::table('access_links')->where('id', $this->link->id)->update([$column => $before]);
            $this->get($path)->assertOk();
        }
        DB::table('transition_class_teachers')->where('transition_class_id', $this->class->id)->delete();
        $this->get($path)->assertNotFound();
    }

    public function test_widerruf_neuer_link_und_neue_adresse_loeschen_das_abo(): void
    {
        $service = app(InvitationService::class);
        $end = function (callable $change): void {
            $link = AccessLink::query()->where('transition_class_id', $this->class->id)->whereNull('revoked_at')->sole();
            TeacherCalendarSubscription::query()->create(['access_link_id' => $link->id, 'token_hash' => hash('sha256', str_repeat('a', 48))]);
            $this->get('/kalender/'.str_repeat('a', 48).'.ics')->assertOk();
            $change($link);
            $this->assertSame(0, TeacherCalendarSubscription::query()->count());
            $this->get('/kalender/'.str_repeat('a', 48).'.ics')->assertNotFound();
        };
        $end(fn () => $service->issue($this->class->refresh(), $this->teacher));
        $end(fn () => $service->changeEmail($this->teacher->refresh(), 'neu@schule.example'));
        $end(fn (AccessLink $link) => $service->revoke($link));
        $service->issue($this->class->refresh(), $this->teacher);
        $end(fn () => app(RoundClosing::class)->close($this->round->refresh()));
    }

    public function test_nicht_im_testmodus_und_ende_mit_allen_sitzungen(): void
    {
        $this->create();
        $this->withSession([TestMode::SESSION_TRANSITION => true])->post('/uebertritt/terminplan/abo')->assertNotFound();
        $this->delete('/uebertritt/terminplan/abo')->assertNotFound();
        $this->get('/uebertritt/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('subscription.offered', false));
        $this->assertSame(1, TeacherCalendarSubscription::query()->count());
        config(['session.driver' => 'database']);
        $this->assertSame(0, Artisan::call('registry:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Vorfall 2027-01']));
        $this->assertStringContainsString('1 Kalenderabos beendet', Artisan::output());
        $this->assertSame(0, TeacherCalendarSubscription::query()->count());
    }

    public function test_ohne_zugang_kein_abo(): void
    {
        $this->flushSession();
        $this->post('/uebertritt/terminplan/abo')->assertRedirect();
        $this->assertSame(0, TeacherCalendarSubscription::query()->count());
    }
}
