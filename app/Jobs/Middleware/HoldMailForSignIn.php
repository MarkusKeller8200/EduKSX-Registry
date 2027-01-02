<?php

namespace App\Jobs\Middleware;

use App\Mail\MailWaiting;
use Closure;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Mails warten, solange sich das Versandkonto erneut bei Microsoft anmelden muss (#1071, Entscheid Projektverantwortliche:r vom
 * 02.01.2027). Gilt für jeden Auftrag, der {@see MailWaiting} auslöst (`Bus::pipeThrough`, AppServiceProvider): Der unveränderte
 * Auftrag kommt neu in die Warteschlange, ohne einen Versuch zu verbrauchen. Was vor dem Senden zu prüfen ist (Zugang widerrufen, Link
 * ersetzt), prüft er beim nächsten Mal wieder. Wie lange gewartet wird, begrenzt `MailRouting::holdForSignIn()`.
 */
final class HoldMailForSignIn
{
    /** Sekunden bis zum nächsten Nachsehen */
    public const WAIT = 600;

    public function handle(object $command, Closure $next): mixed
    {
        try {
            return $next($command);
        } catch (MailWaiting $e) {
            $job = $command->job ?? null;
            // ohne Warteschlange gäbe es kein Warten, nur eine Endlosschleife
            if (! $job instanceof Job || $job instanceof SyncJob || ($fresh = self::original($job)) === null) {
                throw $e;
            }
            app(QueueingDispatcher::class)->dispatchToQueue($fresh);

            return null;
        }
    }

    /** Auftrag aus dem Payload, nicht das beim Versuch veränderte Objekt; mit Wartezeit. */
    private static function original(Job $job): ?object
    {
        $command = $job->payload()['data']['command'] ?? null;
        if (! is_string($command)) {
            return null;
        }
        $fresh = unserialize(str_starts_with($command, 'O:') ? $command : app(Encrypter::class)->decrypt($command));

        if (! is_object($fresh) || ! property_exists($fresh, 'delay')) {
            return null;
        }
        $fresh->delay = self::WAIT;

        return $fresh;
    }
}
