<?php

namespace App\Outbox;

use App\Models\OutboxEvent;
use EduKSX\Core\Events\CloudEvent;
use EduKSX\Core\Events\Signer;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Zustellung der Outbox an connect (#82): CloudEvents 1.0 (strukturiert, JSON) per HTTP POST mit Signatur
 * EduKSX-Signature (Plattform S4, eduksx/core Signer). Reihenfolge je Person: das älteste offene Ereignis zuerst; scheitert
 * es, warten die späteren derselben Person. Endgültig fehlgeschlagene Ereignisse halten die späteren nicht auf.
 * Protokolle enthalten nie Body oder URL, nur IDs, Anzahlen und feste Fehlercodes (Auflage 220).
 */
final class OutboxDelivery
{
    /** @return array{delivered: int, retried: int, failed: int, skipped: bool} */
    public function run(): array
    {
        $result = ['delivered' => 0, 'retried' => 0, 'failed' => 0, 'skipped' => false];
        $url = (string) config('outbox.target_url');
        /** @var list<string> $keys */
        $keys = (array) config('outbox.signing_keys');
        if ($url === '' || $keys === []) {
            $result['skipped'] = true;

            return $result;
        }
        if (! str_starts_with($url, 'https://') && ! app()->environment('testing')) {
            $result['skipped'] = true;

            return $result;
        }

        $blocked = [];
        $now = now();
        // offene Ereignisse von Personen, bei denen kein Ereignis auf den nächsten Versuch wartet (sonst bliebe die
        // Reihenfolge nicht gewahrt; wartende füllen so auch nie den ganzen Stapel)
        $due = OutboxEvent::query()
            ->whereNull('delivered_at')->whereNull('failed_at')
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('outbox_events as waiting')
                ->whereColumn('waiting.subject_id', 'outbox_events.subject_id')
                ->whereNull('waiting.delivered_at')->whereNull('waiting.failed_at')
                ->where('waiting.next_attempt_at', '>', $now))
            ->orderBy('occurred_at')->orderBy('id')
            ->limit((int) config('outbox.batch_size', 100))->get();

        foreach ($due as $event) {
            if (isset($blocked[$event->subject_id])) {
                continue;
            }
            $error = $this->send($event, $url, $keys);
            if ($error === null) {
                $event->forceFill(['delivered_at' => now(), 'last_error' => null])->save();
                $result['delivered']++;

                continue;
            }
            $attempts = $event->attempts + 1;
            if ($attempts >= self::maxAttempts()) {
                $event->forceFill(['attempts' => $attempts, 'failed_at' => now(), 'last_error' => $error])->save();
                SecurityLog::record('outbox.delivery_failed', $event->organization_id, [
                    'event_id' => $event->id, 'type' => $event->type, 'error' => $error, 'attempts' => $attempts,
                ]);
                $result['failed']++;

                continue;
            }
            $minutes = min((int) config('outbox.max_backoff_minutes', 360), 2 ** ($attempts - 1));
            $event->forceFill([
                'attempts' => $attempts,
                'next_attempt_at' => now()->addMinutes($minutes),
                'last_error' => $error,
            ])->save();
            $blocked[$event->subject_id] = true;
            $result['retried']++;
        }

        return $result;
    }

    /** Höchstens 12 Versuche (CHECK in der Datenbank). */
    public static function maxAttempts(): int
    {
        return max(1, min(12, (int) config('outbox.max_attempts', 12)));
    }

    /**
     * CloudEvent zu einem Outbox-Eintrag (geprüft gegen das Schema von eduksx/core).
     *
     * @return array<string, mixed>
     */
    public static function cloudEvent(OutboxEvent $event): array
    {
        return CloudEvent::make(
            (string) config('outbox.source'),
            $event->type,
            $event->data(),
            $event->subject_id,
            $event->id,
            $event->occurred_at,
        );
    }

    /**
     * @param  list<string>  $keys
     * @return string|null fester Fehlercode oder null bei Erfolg
     */
    private function send(OutboxEvent $event, string $url, array $keys): ?string
    {
        try {
            $body = CloudEvent::encode(self::cloudEvent($event));
            $signature = Signer::header($body, $keys);
        } catch (\Throwable) {
            return 'config';
        }
        try {
            $response = Http::timeout((int) config('outbox.timeout_seconds', 10))
                ->withHeaders([Signer::HEADER => $signature, 'Accept' => 'application/json'])
                ->withBody($body, 'application/cloudevents+json')
                ->withoutRedirecting()
                ->post($url);
        } catch (ConnectionException $e) {
            return str_contains(strtolower($e->getMessage()), 'timed out') ? 'timeout' : 'connection';
        }
        if ($response->successful()) {
            return null;
        }

        return $response->serverError() ? 'http_5xx' : 'http_4xx';
    }
}
