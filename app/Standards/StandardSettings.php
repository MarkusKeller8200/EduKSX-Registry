<?php

namespace App\Standards;

use App\Documents\TemplateStore;
use App\Models\StandardBase;
use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Security\SecurityLog;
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
        foreach ($values as $key => $value) {
            $values[$key] = StandardRules::canonical($key, $value);
        }
        try {
            return DB::transaction(function () use ($values, $actorId): array {
                $keys = array_values(array_intersect(array_keys($values), StandardCatalog::keys()));
                $before = array_combine($keys, array_map($this->customized(...), $keys));
                $changed = $this->settings->set($values, $actorId);
                foreach (array_intersect($changed, $keys) as $key) {
                    $this->remember($key, $before[$key]);
                }
                foreach ($changed as $key) {
                    // eigener Text nicht in die Historie (Auflagen 1757, 2366, 2402, 2404)
                    if (in_array($key, RegistrySettings::FREE_TEXTS, true)
                        || (in_array($key, $keys, true) && Standards::isText($key, $this->settings->definition($key)->type))) {
                        TemplateStore::withoutText($key);
                    }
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
     * als gesehen). Dokumente aus `StandardCatalog::HELD` behalten den bisherigen Standard, bis die Schule den neuen übernimmt.
     * Hat der Standard einen angepassten Wert eingeholt, ist er keine Anpassung mehr und folgt wieder den Updates.
     * Beliebig oft ausführbar.
     *
     * @return int neue Vermerke
     */
    public function adopt(): int
    {
        $this->settings->flush();

        $keys = array_values(array_filter(StandardCatalog::keys(), fn (string $key): bool => $this->settings->locked($key) === null));
        $held = array_values(array_filter($keys, StandardCatalog::held(...)));
        // für sich: ein Fehler beim Rest macht das Festhalten nicht rückgängig
        DB::transaction(fn () => $this->hold($held));

        return DB::transaction(function () use ($keys, $held): int {
            // gleich wie eine Eildatei, aber nicht wie der mitgelieferte Standard: bleibt gespeichert, weil die Eildatei wieder wegfällt (#969)
            $shipped = app(StandardPackages::class)->shipped(fn (): array => array_combine($keys, array_map(fn (string $key): mixed => $this->settings->definition($key)->defaultValue(), $keys)));
            $standard = array_values(array_filter($keys, fn (string $key): bool => ! $this->customized($key)
                && ($this->settings->source($key) === SettingSource::Default || $this->settings->get($key) === $shipped[$key])));
            // der geltende Wert ändert sich nicht, darum ohne Eintrag in der Historie
            DB::table('settings')->whereIn('key', $standard)->delete();
            StandardBase::query()->where('kind', StandardBase::SETTING)->whereIn('item_key', array_diff($standard, $held))->delete();
            $this->settings->flush();
            array_map(fn (string $key) => $this->rebase($key, create: true), array_intersect($standard, $held));
            $known = StandardBase::query()->where('kind', StandardBase::SETTING)->pluck('item_key')->all();
            $missing = array_filter(array_diff($keys, $known), $this->customized(...));
            foreach ($missing as $key) {
                $this->remember($key, true);
            }

            return count($missing);
        });
    }

    /**
     * Gibt es zu diesem angepassten Wert einen Standard, den die Schule noch nicht gesehen hat?
     *
     * @param  array<string, StandardBase>  $bases  {@see bases()}
     */
    public function news(string $key, array $bases): bool
    {
        return isset($bases[$key]) && $this->customized($key)
            && ! hash_equals($bases[$key]->seen_sha256, self::hash($this->settings->definition($key)->defaultValue()));
    }

    /** @return array<string, StandardBase> nach Schlüssel */
    public static function bases(): array
    {
        return StandardBase::query()->where('kind', StandardBase::SETTING)->get()->keyBy('item_key')->all();
    }

    /**
     * Die Schule hat diese Werte mit dem heutigen Standard verglichen: Er ist die neue Grundlage.
     *
     * @param  list<string>  $keys
     */
    public function seen(array $keys): void
    {
        DB::transaction(fn () => array_map(fn (string $key) => $this->rebase($key), $keys));
    }

    /** Wert der Grundlage; null = unbekannt */
    public static function baseValue(?StandardBase $base): mixed
    {
        return $base?->base_value === null ? null : json_decode($base->base_value, true, flags: JSON_THROW_ON_ERROR);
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
            if (StandardCatalog::held($key)) {
                $this->rebase($key, create: true);

                return;
            }
            StandardBase::query()->where($item)->delete();

            return;
        }
        if ($before) {
            StandardBase::query()->firstOrCreate($item, ['seen_sha256' => self::hash($this->settings->definition($key)->defaultValue())]);
        } else {
            $this->rebase($key, create: true);
        }
    }

    /** Heutigen Standard als Grundlage festhalten. */
    private function rebase(string $key, bool $create = false): void
    {
        $item = ['kind' => StandardBase::SETTING, 'item_key' => $key];
        $standard = $this->settings->definition($key)->defaultValue();
        $hash = self::hash($standard);
        $values = ['base_sha256' => $hash, 'base_value' => self::encode($standard), 'seen_sha256' => $hash];
        if (StandardCatalog::held($key) && ! $this->customized($key)) {
            // Einstellungen gelten für die ganze Installation: Die Übernahme gilt für alle Schulen, sonst hielte eine andere sie zurück
            StandardBase::query()->acrossOrganizations()->where($item)->update($values);
        }
        if ($create) {
            StandardBase::query()->updateOrCreate($item, $values);
        } else {
            StandardBase::query()->where($item)->first()?->fill($values)->save();
        }
    }

    /**
     * Bisheriger Standard eines Dokuments aus `StandardCatalog::HELD`, solange ihn nach einem Update noch niemand festgeschrieben hat,
     * z. B. weil das Nachtragen gescheitert ist (Auflage 2354); sonst null.
     */
    public function pendingHold(string $key): ?string
    {
        if (! StandardCatalog::held($key) || $this->settings->source($key) !== SettingSource::Default) {
            return null;
        }
        $previous = self::baseValue(StandardBase::query()->where('kind', StandardBase::SETTING)->where('item_key', $key)->first());

        return is_string($previous) && $previous !== $this->settings->definition($key)->defaultValue() ? $previous : null;
    }

    /**
     * Dokumente, die dem Standard folgten: Hat er sich geändert, den bisherigen Text festschreiben.
     *
     * @param  list<string>  $keys
     */
    private function hold(array $keys): void
    {
        $held = [];
        foreach ($keys as $key) {
            $previous = $this->pendingHold($key);
            if ($previous !== null) {
                $this->settings->set([$key => $previous]);
                TemplateStore::withoutText($key);
                $held[] = $key;
            }
        }
        if ($held !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $held, 'standard_held' => true]);
        }
    }
}
