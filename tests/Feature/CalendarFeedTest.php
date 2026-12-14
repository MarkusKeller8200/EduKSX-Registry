<?php

namespace Tests\Feature;

use App\Models\TransitionTeacher;
use App\Transition\Calendar\CalendarFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Kalender-Abo der Klassenlehrperson (#290, Paket L4, Entscheid F2, Auflage 1142): nur erlaubte Anbieter über https,
 * Adresse verschlüsselt und nie zurück an die Oberfläche, abgeholt nur auf Anfrage, weitergegeben nur Zeitangaben.
 */
class CalendarFeedTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const URL = 'https://outlook.office365.com/owa/calendar/erfunden/GEHEIM123/calendar.ics';

    private const ICS = "BEGIN:VCALENDAR\r\nBEGIN:VTIMEZONE\r\nTZID:W. Europe Standard Time\r\nEND:VTIMEZONE\r\nBEGIN:VEVENT\r\nUID:merk-uid-1\r\nSUMMARY:MERKTITEL Elterngespräch\r\nDESCRIPTION:MERKBESCHREIBUNG\r\n mit Fortsetzung\r\nLOCATION:MERKORT\r\nATTENDEE;CN=Erika:mailto:merk@eltern.example\r\nDTSTART;TZID=W. Europe Standard Time:20270118T080000\r\nDTEND;TZID=W. Europe Standard Time:20270118T090000\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\nBEGIN:VALARM\r\nDURATION:PT15M\r\nDESCRIPTION:MERKERINNERUNG\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
    }

    public function test_abo_hinterlegen_abholen_und_entfernen(): void
    {
        Http::fake(['outlook.office365.com/*' => Http::response(self::ICS, 200, ['Content-Type' => 'text/calendar'])]);
        $this->signInTeacher();

        $this->put('/uebertritt/terminfenster/kalender', ['calendar_feed_url' => 'webcal://outlook.office365.com/owa/calendar/erfunden/GEHEIM123/calendar.ics'])
            ->assertSessionHasNoErrors();
        $teacher = $this->teacher->fresh();
        $this->assertSame(self::URL, $teacher->calendar_feed_url);
        // verschlüsselt gespeichert, nie im Klartext zurück
        $this->assertStringNotContainsString('GEHEIM123', (string) DB::table('transition_teachers')->where('id', $teacher->id)->value('calendar_feed_url'));
        $this->get('/uebertritt/terminfenster')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('calendar_feed.enabled', true)
            ->where('calendar_feed.provider', 'outlook.office365.com'));
        $this->assertStringNotContainsString('GEHEIM123', (string) $this->get('/uebertritt/terminfenster')->getContent());
        $this->assertStringNotContainsString('GEHEIM123', (string) DB::table('security_events')->pluck('details')->implode(' '));

        $response = $this->get('/uebertritt/terminfenster/kalender/belegt')->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $body = (string) $response->getContent();
        $this->assertStringContainsString('DTSTART;TZID=W. Europe Standard Time:20270118T080000', $body);
        $this->assertStringContainsString('RRULE:FREQ=WEEKLY;COUNT=3', $body);
        foreach (['MERKTITEL', 'MERKBESCHREIBUNG', 'Fortsetzung', 'MERKORT', 'merk@eltern.example', 'MERKERINNERUNG', 'PT15M', 'merk-uid-1', 'VTIMEZONE'] as $secret) {
            $this->assertStringNotContainsString($secret, $body, $secret);
        }
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::URL);

        $this->delete('/uebertritt/terminfenster/kalender')->assertSessionHasNoErrors();
        $this->assertNull($this->teacher->fresh()->calendar_feed_url);
        $this->get('/uebertritt/terminfenster/kalender/belegt', ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_nur_erlaubte_anbieter_und_https(): void
    {
        $this->signInTeacher();
        foreach (['http://outlook.office365.com/x.ics', 'https://intern.example/x.ics', 'https://outlook.office365.com.boese.example/x.ics',
            'https://127.0.0.1/x.ics', 'https://user:pw@outlook.office365.com/x.ics', 'https://outlook.office365.com:8443/x.ics', 'file:///etc/passwd'] as $url) {
            $this->put('/uebertritt/terminfenster/kalender', ['calendar_feed_url' => $url])->assertSessionHasErrors('calendar_feed_url');
            // Die (womöglich geheime) Adresse landet nie als «alte Eingabe» in der Sitzung (Auflage 1142)
            $this->assertNull(session()->getOldInput('calendar_feed_url'));
        }
        $this->assertNull($this->teacher->fresh()->calendar_feed_url);
        // Google erst nach Klärung (geheime iCal-Adresse enthält alle Details): in der Vorgabe nicht erlaubt
        $this->assertNotNull(CalendarFeed::problem('https://calendar.google.com/calendar/ical/erfunden/basic.ics'));
    }

    public function test_fehler_des_abrufs_ohne_adresse(): void
    {
        $this->teacher->forceFill(['calendar_feed_url' => self::URL])->save();
        Http::fake(fn () => throw new \RuntimeException('cURL error 6 for '.self::URL));
        $this->signInTeacher();
        $response = $this->get('/uebertritt/terminfenster/kalender/belegt', ['Accept' => 'application/json']);
        $response->assertStatus(422);
        $this->assertStringNotContainsString(self::URL, $response->getContent());
        $this->assertStringContainsString('nicht erreichbar', $response->getContent());
    }

    public function test_keine_weiterleitung_und_fehler_ohne_inhalt(): void
    {
        Http::fake(['outlook.office365.com/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/intern'])]);
        $this->signInTeacher();
        $this->put('/uebertritt/terminfenster/kalender', ['calendar_feed_url' => self::URL])->assertSessionHasNoErrors();
        $this->get('/uebertritt/terminfenster/kalender/belegt', ['Accept' => 'application/json'])->assertStatus(422)
            ->assertJsonPath('errors.calendar_feed_url.0', 'Unter dieser Adresse ist kein Kalender veröffentlicht. Bitte die Adresse prüfen.');
        Http::assertSentCount(1);
    }

    public function test_abschluss_loescht_und_schalter_aus_404(): void
    {
        $this->teacher->forceFill(['calendar_feed_url' => self::URL])->save();
        $this->signInTeacher();
        config(['registry.parents.enabled' => false]);
        $this->get('/uebertritt/terminfenster/kalender/belegt')->assertNotFound();
        $this->put('/uebertritt/terminfenster/kalender', ['calendar_feed_url' => self::URL])->assertNotFound();
        config(['registry.parents.enabled' => true]);

        $this->flushSession();
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertNull(TransitionTeacher::query()->findOrFail($this->teacher->id)->calendar_feed_url);
    }
}
