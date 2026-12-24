<?php

namespace App\Transition\Calendar;

use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Support\Organization;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Kalender-Abo der Klassenlehrperson (#290, Paket L4, Entscheid F2, Auflage 1142):
 *
 * - Die KLP hinterlegt die Adresse ihres veröffentlichten Kalenders (ICS). Nur https und nur Anbieter aus
 *   `registry.calendar_feed.hosts` (Schutz vor Abrufen ins interne Netz), keine Weiterleitungen, Zeitlimit, Grösse ≤ 5 MB.
 * - Abgerufen wird nur auf Anfrage der KLP auf der Seite «Terminfenster». Weitergegeben wird nur, was für «belegt» nötig
 *   ist (Zeiten, Wiederholung, Status); Titel, Beschreibung, Ort, Teilnehmende usw. verlassen den Server nicht. Vom
 *   Inhalt wird nichts gespeichert, nichts zwischengespeichert, nichts protokolliert.
 * - Die Adresse ist geheim: verschlüsselt, nie im Klartext zurück an die Oberfläche (nur der Anbieter), Sicherheitsprotokoll
 *   ohne Adresse; gelöscht mit «Entfernen» und beim Abschluss der Einschulung.
 */
final class CalendarFeed
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Eigenschaften, die an den Browser gehen (alles andere wird verworfen) */
    private const KEEP = ['BEGIN', 'END', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'EXDATE', 'RECURRENCE-ID', 'UID', 'TRANSP', 'STATUS', 'FREEBUSY'];

    /** Komponenten, deren Inhalt ganz wegfällt (Zeitzonen-Definitionen, Erinnerungen) */
    private const DROP_COMPONENTS = ['VTIMEZONE', 'VALARM'];

    /** Zulässige Adresse? Liefert die Meldung oder null. */
    public static function problem(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return 'Bitte die https-Adresse des veröffentlichten Kalenders (ICS) eintragen.';
        }
        $host = strtolower($parts['host']);
        foreach ((array) config('registry.calendar_feed.hosts', []) as $allowed) {
            $allowed = strtolower((string) $allowed);
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return null;
            }
        }

        return 'Dieser Kalenderanbieter ist nicht freigegeben. Möglich sind: '.implode(', ', (array) config('registry.calendar_feed.hosts', [])).'.';
    }

    /** Adresse speichern (webcal:// wird zu https://). */
    public static function save(TransitionTeacher $teacher, string $url): void
    {
        $url = trim($url);
        if (str_starts_with(strtolower($url), 'webcal://')) {
            $url = 'https://'.substr($url, 9);
        }
        if (strlen($url) > 2000 || ($problem = self::problem($url)) !== null) {
            throw ValidationException::withMessages(['calendar_feed_url' => $problem ?? 'Die Adresse ist zu lang.']);
        }
        DB::transaction(function () use ($teacher, $url): void {
            RoundLock::assertAccessible($teacher->transition_round_id, 'calendar_feed_url');
            $teacher->forceFill(['calendar_feed_url' => $url])->save();
        });
        SecurityLog::record('calendar_feed.saved', Organization::id(), ['teacher_id' => $teacher->id]);
    }

    public static function forget(TransitionTeacher $teacher): void
    {
        if ($teacher->calendar_feed_url === null) {
            return;
        }
        $teacher->forceFill(['calendar_feed_url' => null])->save();
        SecurityLog::record('calendar_feed.deleted', Organization::id(), ['teacher_id' => $teacher->id]);
    }

    /** Abos aller Lehrpersonen einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $count = 0;
        foreach (TransitionTeacher::query()->where('transition_round_id', $round->id)->whereNotNull('calendar_feed_url')->get() as $teacher) {
            $teacher->forceFill(['calendar_feed_url' => null])->save();
            $count++;
        }
        if ($count > 0) {
            // Sammelprotokoll ohne Adressen (Auflage 1142)
            SecurityLog::record('calendar_feed.deleted_round', Organization::id(), ['round_id' => $round->id, 'count' => $count]);
        }

        return $count;
    }

    /** Anbieter (Host) zur Anzeige, ohne geheimen Teil der Adresse. */
    public static function provider(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $host : null;
    }

    /**
     * Kalender abholen und auf die Zeitangaben kürzen (ICS-Text ohne Titel usw.).
     *
     * @throws ValidationException
     */
    public function fetch(TransitionTeacher $teacher): string
    {
        $url = $teacher->calendar_feed_url;
        if ($url === null || self::problem($url) !== null) {
            throw ValidationException::withMessages(['calendar_feed_url' => 'Es ist kein Kalender hinterlegt.']);
        }
        // Grösse schon beim Herunterladen begrenzen (Auflage 1142): Content-Length prüfen und während des Ladens abbrechen
        $tooLarge = static function (int|float $size): void {
            if ($size > self::MAX_BYTES) {
                throw new RuntimeException('calendar feed too large');
            }
        };
        try {
            $response = Http::timeout((int) config('registry.calendar_feed.timeout_seconds', 10))
                ->withOptions([
                    'allow_redirects' => false,
                    'on_headers' => static fn (ResponseInterface $head) => $tooLarge((int) $head->getHeaderLine('Content-Length')),
                    'progress' => static fn (int $total, int $downloaded) => $tooLarge(max($total, $downloaded)),
                ])
                ->accept('text/calendar')
                ->get($url);
        } catch (Throwable $e) {
            // Fehlermeldungen des HTTP-Clients enthalten die geheime Adresse: nie weitergeben oder protokollieren (Auflage 1142)
            $large = str_contains($e->getMessage(), 'calendar feed too large')
                || ($e->getPrevious() !== null && str_contains($e->getPrevious()->getMessage(), 'calendar feed too large'));
            throw ValidationException::withMessages(['calendar_feed_url' => $large
                ? 'Der Kalender ist zu gross (höchstens 5 MB).'
                : 'Der Kalender ist nicht erreichbar. Bitte später nochmals versuchen.']);
        }
        $body = $response->body();
        if (! $response->successful() || ! str_contains($body, 'BEGIN:VCALENDAR')) {
            throw ValidationException::withMessages(['calendar_feed_url' => 'Unter dieser Adresse ist kein Kalender veröffentlicht. Bitte die Adresse prüfen.']);
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['calendar_feed_url' => 'Der Kalender ist zu gross (höchstens 5 MB).']);
        }

        return self::reduce($body);
    }

    /** Nur die Zeitangaben behalten (Auflage 1142). */
    public static function reduce(string $ics): string
    {
        $lines = explode("\n", (string) preg_replace("/\n[ \t]/", '', str_replace(["\r\n", "\r"], "\n", $ics)));
        $out = [];
        $skip = 0;
        foreach ($lines as $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = strtoupper(explode(';', substr($line, 0, $colon), 2)[0]);
            $value = strtoupper(trim(substr($line, $colon + 1)));
            if ($name === 'BEGIN' && in_array($value, self::DROP_COMPONENTS, true)) {
                $skip++;

                continue;
            }
            if ($name === 'END' && in_array($value, self::DROP_COMPONENTS, true)) {
                $skip = max(0, $skip - 1);

                continue;
            }
            if ($skip > 0 || ! in_array($name, self::KEEP, true)) {
                continue;
            }
            if ($name === 'UID') {
                // nur zum Zuordnen geänderter Einzeltermine; als Prüfsumme statt Klartext
                $line = 'UID:'.substr(hash('sha256', substr($line, $colon + 1)), 0, 16);
            }
            $out[] = $line;
        }

        return implode("\r\n", $out)."\r\n";
    }
}
