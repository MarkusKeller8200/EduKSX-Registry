<?php

namespace Tests\Feature;

use App\Models\CareerEvent;
use App\Models\Learner;
use App\Models\OutboxEvent;
use App\Outbox\Outbox;
use EduKSX\Core\Events\Signer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ereignisse registry.* nach aussen (#82): Outbox in derselben Transaktion, nur IDs (Auflage 216), Zustellung mit
 * Signatur und Wiederholung (Auflage 220), Reihenfolge je Person, Löschfrist, Steckbrief. Nur erfundene Daten.
 */
final class CareerOutboxTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'nur-fuer-tests-outbox-schluessel-32-zeichen';

    private const URL = 'https://connect.schule.example/api/v1/platform-events';

    private function configure(): void
    {
        config(['outbox.target_url' => self::URL, 'outbox.signing_keys' => [self::KEY], 'outbox.source' => 'https://registry.schule.example']);
    }

    public function test_erfassen_schreibt_ereignis_ohne_personendaten(): void
    {
        $this->signIn('admin');
        $this->post('/verwaltung/schullaufbahn', [
            'family_name' => 'Testkind', 'given_name' => 'Erfunden', 'born_on' => '2014-05-12',
            'occurred_on' => '2027-08-16', 'school_level' => 'secondary', 'grade' => 1, 'division' => 'B',
            'origin_school' => 'Primarschule Erfunden', 'note' => 'Erfundene Bemerkung',
        ])->assertRedirect();
        $learner = Learner::query()->firstOrFail();
        $event = $learner->events()->firstOrFail();

        $outbox = OutboxEvent::query()->sole();
        $this->assertSame('registry.learner.enrolled', $outbox->type);
        $this->assertSame($learner->id, $outbox->subject_id);
        $this->assertSame(['organization_id', 'learner_id', 'career_event_id'], array_keys($outbox->data()));
        $this->assertSame($event->id, $outbox->data()['career_event_id']);
        foreach (['Testkind', 'Erfunden', '2014', 'secondary', '"B"', 'entry', 'Bemerkung'] as $needle) {
            $this->assertStringNotContainsString($needle, $outbox->payload);
        }

        // ändern, Personalien, löschen
        $this->post("/verwaltung/schullaufbahn/{$learner->id}/ereignisse", [
            'event_type' => 'promotion', 'occurred_on' => '2028-08-14', 'school_level' => 'secondary', 'grade' => 2,
        ])->assertSessionHasNoErrors();
        $promotion = $learner->events()->where('event_type', 'promotion')->firstOrFail();
        $this->put("/verwaltung/schullaufbahn/{$learner->id}/ereignisse/{$promotion->id}", [
            'event_type' => 'promotion', 'occurred_on' => '2028-08-15', 'school_level' => 'secondary', 'grade' => 2,
            'lock_version' => $promotion->lock_version,
        ])->assertSessionHasNoErrors();
        $this->put("/verwaltung/schullaufbahn/{$learner->id}", [
            'family_name' => 'Testkind', 'given_name' => 'Erfundena', 'born_on' => '2014-05-12', 'lock_version' => $learner->lock_version,
        ])->assertSessionHasNoErrors();
        $this->delete("/verwaltung/schullaufbahn/{$learner->id}/ereignisse/{$promotion->id}", [
            'lock_version' => $promotion->refresh()->lock_version,
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            'registry.learner.enrolled', 'registry.career_event.created', 'registry.career_event.updated',
            'registry.learner.updated', 'registry.career_event.deleted',
        ], OutboxEvent::query()->orderBy('occurred_at')->orderBy('id')->pluck('type')->all());
        foreach (OutboxEvent::query()->get() as $row) {
            $this->assertSame([], array_diff(array_keys($row->data()), Outbox::DATA_KEYS));
        }
    }

    public function test_ohne_aenderung_kein_ereignis(): void
    {
        $learner = CareerEvent::factory()->create()->learner;
        $this->signIn('admin');
        $this->put("/verwaltung/schullaufbahn/{$learner->id}", [
            'family_name' => $learner->family_name, 'given_name' => $learner->given_name,
            'born_on' => $learner->born_on->toDateString(), 'lock_version' => $learner->lock_version,
        ]);
        $this->assertSame(0, OutboxEvent::query()->count());
    }

    public function test_zustellung_signiert_und_wiederholt(): void
    {
        $this->configure();
        $learner = CareerEvent::factory()->create()->learner;
        DB::transaction(fn () => Outbox::learner('registry.learner.updated', $learner));
        $calls = 0;
        Http::fake(function (ClientRequest $request) use (&$calls) {
            $calls++;

            return $calls === 1 ? Http::response('', 503) : Http::response('', 202);
        });

        $this->artisan('registry:ereignisse-zustellen')->assertSuccessful();
        $row = OutboxEvent::query()->sole();
        $this->assertNull($row->delivered_at);
        $this->assertSame(1, $row->attempts);
        $this->assertSame('http_5xx', $row->last_error);
        $this->assertTrue($row->next_attempt_at->isFuture());

        // noch nicht fällig: nichts senden
        $this->artisan('registry:ereignisse-zustellen')->assertSuccessful();
        $this->assertSame(1, $calls);

        $this->travel(2)->minutes();
        $this->artisan('registry:ereignisse-zustellen')->assertSuccessful();
        $this->assertNotNull($row->refresh()->delivered_at);
        Http::assertSent(function (ClientRequest $request) use ($row): bool {
            $body = $request->body();
            Signer::verify($request->header(Signer::HEADER)[0] ?? null, $body, [self::KEY]);
            $event = json_decode($body, true);

            return $request->url() === self::URL
                && $request->header('Content-Type')[0] === 'application/cloudevents+json'
                && $event['id'] === $row->id && $event['type'] === 'registry.learner.updated'
                && $event['subject'] === $row->subject_id && $event['specversion'] === '1.0';
        });
    }

    public function test_reihenfolge_je_person_und_endgueltiger_fehler(): void
    {
        $this->configure();
        config(['outbox.max_attempts' => 2]);
        $a = CareerEvent::factory()->create()->learner;
        $b = CareerEvent::factory()->create()->learner;
        DB::transaction(function () use ($a, $b): void {
            Outbox::learner('registry.learner.updated', $a);
            Outbox::learner('registry.learner.updated', $a);
            Outbox::learner('registry.learner.updated', $b);
        });
        Http::fake(fn (ClientRequest $request) => str_contains($request->body(), $a->id) ? Http::response('', 400) : Http::response('', 200));

        $this->artisan('registry:ereignisse-zustellen');
        // a: erstes scheitert, zweites wartet; b zugestellt
        $this->assertSame(1, OutboxEvent::query()->where('subject_id', $a->id)->where('attempts', 1)->count());
        $this->assertSame(1, OutboxEvent::query()->where('subject_id', $a->id)->where('attempts', 0)->count());
        $this->assertNotNull(OutboxEvent::query()->where('subject_id', $b->id)->sole()->delivered_at);

        $this->travel(5)->minutes();
        $this->artisan('registry:ereignisse-zustellen');
        $failed = OutboxEvent::query()->whereNotNull('failed_at')->sole();
        $this->assertSame('http_4xx', $failed->last_error);
        $this->assertTrue(DB::table('security_events')->where('action', 'outbox.delivery_failed')->exists());
        $log = (string) DB::table('security_events')->where('action', 'outbox.delivery_failed')->value('details');
        $this->assertStringNotContainsString('connect.schule.example', $log);
    }

    public function test_ohne_empfaenger_wird_nichts_gesendet_und_nur_https(): void
    {
        $learner = CareerEvent::factory()->create()->learner;
        DB::transaction(fn () => Outbox::learner('registry.learner.updated', $learner));
        Http::fake();
        config(['outbox.target_url' => '', 'outbox.signing_keys' => [self::KEY]]);
        $this->artisan('registry:ereignisse-zustellen')->expectsOutputToContain('nichts gesendet');
        Http::assertNothingSent();
        $this->assertSame(0, OutboxEvent::query()->sole()->attempts);
    }

    public function test_loeschfrist(): void
    {
        $learner = CareerEvent::factory()->create()->learner;
        DB::transaction(function () use ($learner): void {
            Outbox::learner('registry.learner.updated', $learner)->forceFill(['delivered_at' => now()->subDays(31)])->save();
            Outbox::learner('registry.learner.updated', $learner)->forceFill(['delivered_at' => now()->subDays(5)])->save();
            Outbox::learner('registry.learner.updated', $learner)->forceFill(['created_at' => now()->subDays(91)])->save();
            Outbox::learner('registry.learner.updated', $learner);
        });
        $this->artisan('registry:ereignisse-aufraeumen')->assertSuccessful();
        $this->assertSame(2, OutboxEvent::query()->count());
    }

    public function test_steckbrief_nennt_die_ereignisse(): void
    {
        $manifest = $this->getJson('/.well-known/eduksx-module.json')->assertOk()->json();
        $this->assertSame(Outbox::TYPES, $manifest['events_emitted']);
    }
}
