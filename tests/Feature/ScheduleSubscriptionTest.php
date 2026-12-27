<?php

namespace Tests\Feature;

use App\Access\AccountDeletion;
use App\Access\AccountDisclosure;
use App\Auth\TwoFactor;
use App\Models\CalendarSubscription;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\SchoolHolidays;
use App\Transition\Calendar\ScheduleSubscriptions;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Kalenderabo des Terminplans (#667, Auflagen 1803–1806). Nur erfundene Daten. */
class ScheduleSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 09:00', 'Europe/Zurich'));
        app(Settings::class)->set([SchoolHolidays::SETTING => 'Frühlingsferien 26.04.2027–07.05.2027']);
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-04-02', 'links_valid_until_on' => '2027-06-30',
            'placement_from_on' => '2027-05-10', 'placement_to_on' => '2027-05-14', 'schedule_notes' => ['submission_due_on' => 'Nur intern'],
        ]);
    }

    private function subscriber(string $role = 'reader'): User
    {
        return $this->signIn($role);
    }

    private function create(): string
    {
        $url = $this->from('/verwaltung/terminplan')->post('/verwaltung/terminplan/abo')->assertRedirect('/verwaltung/terminplan')->getSession()->get('calendar_subscription_url');
        $this->assertIsString($url);

        return (string) parse_url($url, PHP_URL_PATH);
    }

    public function test_adresse_nur_einmal_sichtbar_und_nur_als_pruefwert_gespeichert(): void
    {
        $this->subscriber();
        $path = $this->create();
        $this->assertMatchesRegularExpression('#^/kalender/[A-Za-z0-9]{48}\.ics$#', $path);
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('subscription.url', url($path))->has('subscription.created_at'));
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('subscription.url', null)->has('subscription.created_at'));

        $token = substr($path, 10, 48);
        $this->assertSame(hash('sha256', $token), CalendarSubscription::query()->sole()->token_hash);
        $this->assertDatabaseMissing('calendar_subscriptions', ['token_hash' => $token]);
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('security_events')->get()));
    }

    public function test_kalender_nur_mit_bezeichnung_und_datum(): void
    {
        $this->subscriber('editor');
        $path = $this->create();
        TransitionRound::factory()->create(['school_year_start' => 2026, 'name' => 'Alte Einschulung', 'status' => 'closed', 'closed_at' => now()]);

        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $ics = str_replace("\r\n ", '', (string) $response->getContent());
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270402\r\nDTEND;VALUE=DATE:20270403\r\nSUMMARY:Frist Zuteilungsentscheid 1", $ics);
        // Zeitraum und Ferien bis und mit letztem Tag
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270510\r\nDTEND;VALUE=DATE:20270515", $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270426\r\nDTEND;VALUE=DATE:20270508\r\nSUMMARY:Frühlingsferien", $ics);
        foreach (['Nur intern', 'Alte Einschulung', $this->round->id, '/verwaltung', 'ATTENDEE', 'ORGANIZER'] as $never) {
            $this->assertStringNotContainsString($never, $ics);
        }
        $this->assertSame(substr_count($ics, 'BEGIN:VEVENT'), preg_match_all('/^UID:[0-9a-f]{32}@registry\.invalid\r$/m', $ics));
    }

    public function test_neue_adresse_ersetzt_die_alte_und_beenden_wirkt_sofort(): void
    {
        $this->subscriber();
        $old = $this->create();
        $new = $this->create();
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();
        $this->assertSame(1, CalendarSubscription::query()->count());
        $this->delete('/verwaltung/terminplan/abo')->assertRedirect();
        $this->get($new)->assertNotFound();
        $this->assertSame(['calendar_subscription.created', 'calendar_subscription.created', 'calendar_subscription.ended'],
            DB::table('security_events')->where('action', 'like', 'calendar_subscription.%')->orderBy('sequence')->pluck('action')->all());
    }

    public function test_abruf_folgt_dem_stand_des_kontos(): void
    {
        $user = $this->subscriber();
        $path = $this->create();
        $change = function (array $values) use ($user, $path): int {
            $before = DB::table('users')->where('id', $user->id)->first(array_keys($values));
            DB::table('users')->where('id', $user->id)->update($values);
            $status = $this->get($path)->getStatusCode();
            DB::table('users')->where('id', $user->id)->update((array) $before);

            return $status;
        };
        $this->assertSame(404, $change(['disabled_at' => now()]));
        $this->assertSame(404, $change(['email_unconfirmed_since' => now()]));
        // Rolle ohne Leserecht auf die Einschulungen
        $this->assertSame(404, $change(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id]));
        $seen = fn (int $days) => CalendarSubscription::query()->update(['last_seen_on' => today()->subDays($days)->toDateString()]);
        $seen(90);
        $this->get($path)->assertOk();
        $seen(91);
        $this->get($path)->assertNotFound();
        // die nächste Anmeldung mit Leserecht nimmt das Abo wieder auf
        $this->flushSession();
        $this->actingAs($user->refresh())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()])->get('/verwaltung/terminplan')->assertOk();
        $this->assertSame(200, $this->get($path)->getStatusCode());
        $this->get('/kalender/'.str_repeat('a', 48).'.ics')->assertNotFound();
    }

    public function test_ohne_leserecht_kein_abo(): void
    {
        $this->post('/verwaltung/terminplan/abo')->assertRedirect('/anmelden');
        $user = User::factory()->role('admin')->withTwoFactor()->create();
        $user->forceFill(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/verwaltung/terminplan/abo')->assertForbidden();
        $this->assertSame(0, CalendarSubscription::query()->count());
    }

    public function test_ohne_leserecht_laeuft_die_frist_weiter(): void
    {
        $user = $this->subscriber();
        $this->create();
        CalendarSubscription::query()->update(['last_seen_on' => '2027-01-01']);
        DB::table('users')->where('id', $user->id)->update(['disabled_at' => now()]);
        ScheduleSubscriptions::renew($user->refresh());
        $this->assertSame('2027-01-01', CalendarSubscription::query()->sole()->last_seen_on->toDateString());
        DB::table('users')->where('id', $user->id)->update(['disabled_at' => null]);
        ScheduleSubscriptions::renew($user->refresh());
        $this->assertSame('2027-01-15', CalendarSubscription::query()->sole()->last_seen_on->toDateString());
    }

    public function test_auskunft_und_loeschung_mit_dem_konto(): void
    {
        $user = $this->subscriber();
        $path = $this->create();
        $this->assertStringContainsString('Kalenderabo des Terminplans seit', (string) json_encode(AccountDisclosure::of($user), JSON_UNESCAPED_UNICODE));
        AccountDeletion::delete($user, 'account.deleted');
        $this->assertSame(0, CalendarSubscription::query()->count());
        $this->get($path)->assertNotFound();
    }
}
