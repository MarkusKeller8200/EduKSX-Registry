<?php

namespace App\Support;

use App\Models\SendingMunicipality;
use Illuminate\Support\Facades\DB;

/**
 * Gemeinden des Kantons Zürich zum Auswählen (#967): nur Nummer, Name und Bezirk aus öffentlichen Angaben, ohne den Zusatz «(ZH)».
 * Nichts entsteht von selbst, und nur der Name wird übernommen: E-Mail-Domains und Kontakte erfasst die Schule (Auflage 2369).
 * Eine Schulgemeinde mit eigenem Namen («Unteres Furttal») steht nicht im Verzeichnis; das ist kein Fehler.
 */
final class MunicipalityDirectory
{
    /** Quelle: Gebietsstammdaten Kanton Zürich, Statistisches Amt, freie Nutzung (Stand 08.12.2025) */
    public const SOURCE = 'https://opendata.swiss/de/dataset/gebietsstammdaten-kanton-zurich';

    /** @var array<int, array{number: int, name: string, district: string}>|null */
    private static ?array $all = null;

    /** @return array<int, array{number: int, name: string, district: string}> nach Nummer, alphabetisch */
    public static function all(): array
    {
        if (self::$all === null) {
            $all = [];
            foreach (file(resource_path('lists/gemeinden.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                [$number, $name, $district] = explode(';', $line);
                $all[(int) $number] = ['number' => (int) $number, 'name' => $name, 'district' => $district];
            }
            self::$all = $all;
        }

        return self::$all;
    }

    /**
     * Verzeichnis mit den schon erfassten Schulgemeinden, dazu Namen, die vom Verzeichnis abweichen.
     *
     * @return array{entries: list<array{number: int, name: string, district: string, known: string|null}>, differences: list<array{id: string, name: string, directory: string}>, source: string}
     */
    public static function compare(): array
    {
        $known = self::known();
        $entries = array_map(fn (array $entry): array => $entry + ['known' => $known[self::key($entry['name'])]['name'] ?? null], array_values(self::all()));
        $names = array_column(self::all(), 'name');
        $differences = [];
        foreach ($known as $key => $municipality) {
            $plain = self::plain($municipality['name']);
            $match = array_find($names, fn (string $name): bool => self::key($name) === $key)
                ?? array_find($names, fn (string $name): bool => mb_strlen($name) > 5 && levenshtein(self::key($name), $key) === 1);
            if ($match !== null && $match !== $plain) {
                $differences[] = $municipality + ['directory' => $match];
            }
        }

        return ['entries' => $entries, 'differences' => $differences, 'source' => self::SOURCE];
    }

    /**
     * Gewählte Gemeinden anlegen, nur mit dem Namen; schon erfasste bleiben unverändert.
     *
     * @param  list<int>  $numbers
     * @return int Anzahl neue
     */
    public static function add(array $numbers): int
    {
        return DB::transaction(function () use ($numbers): int {
            $known = self::known();
            $added = 0;
            foreach (array_intersect_key(self::all(), array_flip($numbers)) as $entry) {
                if (! isset($known[self::key($entry['name'])])) {
                    SendingMunicipality::query()->create(['name' => $entry['name']]);
                    $added++;
                }
            }

            return $added;
        });
    }

    /** @return array<string, array{id: string, name: string}> erfasste Schulgemeinden, auch archivierte */
    private static function known(): array
    {
        $known = [];
        foreach (SendingMunicipality::query()->orderBy('name')->get(['id', 'name']) as $municipality) {
            $known[self::key($municipality->name)] ??= ['id' => $municipality->id, 'name' => $municipality->name];
        }

        return $known;
    }

    /** Name ohne «Primarschulgemeinde», «Schule» usw. und ohne «(ZH)» */
    private static function plain(string $name): string
    {
        $name = (string) preg_replace('/^((primar|volks)?schul(e|en|gemeinde|verwaltung|pflege)|psg?|politische gemeinde|gemeinde|stadt)\s+/iu', '', trim($name));

        return trim((string) preg_replace('/\s+(\(ZH\)|ZH)$/u', '', $name));
    }

    /** Vergleichsform: Gross- und Kleinschreibung, Umlaute, Leer- und Satzzeichen zählen nicht */
    private static function key(string $name): string
    {
        $name = str_replace(['ä', 'ö', 'ü', 'é', 'è'], ['ae', 'oe', 'ue', 'e', 'e'], mb_strtolower(self::plain($name)));
        // «a.A.», «a/A», «a.d.L.», «a. S.»
        $name = (string) preg_replace(['~\ba[./]?\s*d[./]?\s*l\.?$~u', '~\ba[./]?\s*d[./]?\s*th?\.?$~u', '~\ba[./]?\s*a\.?$~u', '~\ba[./]?\s*s\.?$~u', '~\ba[./]\s*~u'], ['an der limmat', 'an der thur', 'am albis', 'am see', 'am '], $name);

        return (string) preg_replace('/[^\p{L}\p{N}]/u', '', $name);
    }
}
