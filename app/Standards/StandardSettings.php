<?php

namespace App\Standards;

use App\Models\StandardBase;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Einstellungen speichern und dabei festhalten, auf welchem Standard eine Anpassung beruht (#960). Jeder Weg, der einen Wert aus
 * {@see StandardCatalog} ändert, geht hier durch statt direkt über `Settings::set()` (Test `StandardsTest`).
 */
final class StandardSettings
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Wie `Settings::set()`: gespeichert nur Abweichungen vom Standard.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> geänderte Schlüssel
     */
    public function set(array $values, ?string $actorId = null): array
    {
        try {
            return DB::transaction(function () use ($values, $actorId): array {
                $keys = array_values(array_intersect(array_keys($values), StandardCatalog::keys()));
                $before = array_combine($keys, array_map($this->customized(...), $keys));
                $changed = $this->settings->set($values, $actorId);
                foreach (array_intersect($changed, $keys) as $key) {
                    $this->remember($key, $before[$key]);
                }

                return $changed;
            });
        } catch (Throwable $e) {
            $this->settings->flush();   // zurückgerollt: Zwischenspeicher verwerfen
            throw $e;
        }
    }

    /** Weicht der gespeicherte Wert vom heutigen Standard ab? Ein Wert aus der Umgebung zählt nicht. */
    public function customized(string $key): bool
    {
        return $this->settings->source($key) === SettingSource::Administration
            && $this->settings->get($key) !== $this->settings->definition($key)->defaultValue();
    }

    /**
     * Nach einem Update: Anpassungen ohne Vermerk nachtragen, z. B. von vor #960 (Grundlage unbekannt, der heutige Standard gilt
     * als gesehen). Hat der Standard einen angepassten Wert eingeholt, ist er keine Anpassung mehr und folgt wieder den Updates.
     * Beliebig oft ausführbar.
     *
     * @return int neue Vermerke
     */
    public function adopt(): int
    {
        $this->settings->flush();

        return DB::transaction(function (): int {
            $keys = array_values(array_filter(StandardCatalog::keys(), fn (string $key): bool => $this->settings->locked($key) === null));
            $standard = array_values(array_filter($keys, fn (string $key): bool => ! $this->customized($key)));
            // der geltende Wert ändert sich nicht, darum ohne Eintrag in der Historie
            DB::table('settings')->whereIn('key', $standard)->delete();
            StandardBase::query()->where('kind', StandardBase::SETTING)->whereIn('item_key', $standard)->delete();
            $this->settings->flush();
            $known = StandardBase::query()->where('kind', StandardBase::SETTING)->pluck('item_key')->all();
            $missing = array_filter(array_diff($keys, $known), $this->customized(...));
            foreach ($missing as $key) {
                $this->remember($key, true);
            }

            return count($missing);
        });
    }

    /** Prüfwert eines Standards */
    public static function hash(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param  bool  $before  war der Wert schon vorher angepasst? Dann bleibt die bisherige Grundlage, auch eine unbekannte. */
    private function remember(string $key, bool $before): void
    {
        $item = ['kind' => StandardBase::SETTING, 'item_key' => $key];
        if (! $this->customized($key)) {
            StandardBase::query()->where($item)->delete();

            return;
        }
        $standard = $this->settings->definition($key)->defaultValue();
        $hash = self::hash($standard);
        if ($before) {
            StandardBase::query()->firstOrCreate($item, ['seen_sha256' => $hash]);
        } else {
            StandardBase::query()->updateOrCreate($item, ['base_sha256' => $hash, 'base_value' => self::encode($standard), 'seen_sha256' => $hash]);
        }
    }
}
