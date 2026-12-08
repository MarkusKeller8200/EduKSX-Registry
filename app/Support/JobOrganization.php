<?php

namespace App\Support;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\URL;

/**
 * Mandant während eines Jobs (KONZEPT-MANDANTEN, #123, Auflage 304): Der Payload trägt die Organisation, die den Job
 * eingereiht hat; vor der Ausführung gesetzt (vor SerializesModels), danach der vorherige Mandant wiederhergestellt –
 * auch nach einer Ausnahme mit Wiederholung (JobExceptionOccurred) und bei synchronen Jobs innerhalb einer Anfrage.
 * Links aus dem Job zeigen auf die Domain des Mandanten.
 */
final class JobOrganization
{
    /** @var list<array{job: int, previous: string|null, forced: bool}> */
    private static array $frames = [];

    /** @return array{organization_id: string} */
    public static function payload(): array
    {
        return ['organization_id' => Organization::id()];
    }

    public static function enter(Job $job): void
    {
        $id = $job->payload()['organization_id'] ?? null;
        $id = is_string($id) && $id !== '' ? $id : null;
        $host = $id !== null ? Organization::hostFor($id) : null;
        self::$frames[] = ['job' => spl_object_id($job), 'previous' => Organization::current(), 'forced' => $host !== null];
        Organization::set($id);
        if ($host !== null) {
            URL::forceRootUrl((string) parse_url((string) config('app.url'), PHP_URL_SCHEME).'://'.$host);
        }
    }

    /** Nach Abschluss, Fehler oder Ausnahme; ein zweites Ereignis zum selben Job (z. B. JobFailed nach JobExceptionOccurred) bleibt ohne Wirkung. */
    public static function leave(Job $job): void
    {
        $top = self::$frames[array_key_last(self::$frames) ?? -1] ?? null;
        if ($top === null || $top['job'] !== spl_object_id($job)) {
            return;
        }
        array_pop(self::$frames);
        Organization::set($top['previous']);
        if ($top['forced']) {
            URL::forceRootUrl(null);
        }
    }
}
