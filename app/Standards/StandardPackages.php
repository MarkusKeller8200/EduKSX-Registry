<?php

namespace App\Standards;

use App\Models\StandardPackage;
use App\Models\StandardPackageItem;
use App\Support\Organization;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\StandardForms;
use Closure;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\SettingDefinition;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Eildatei von EduKSX (#969): legt sich zwischen den mitgelieferten Standard und die Anpassungen der Schule. Sie ersetzt die Vorgabe der
 * Einstellungen, darum gelten für Folgen, Festhalten (2354), Vergleich und Zurückstellen dieselben Wege wie nach einem Update.
 * Sie gilt nur, solange ihre Signatur stimmt und ihre Fassung neuer ist als jene des Images.
 *
 * @phpstan-import-type StandardItem from StandardCatalog
 * @phpstan-import-type Package from PackageFile
 * @phpstan-import-type Manifest from PackageFile
 *
 * @phpstan-type FormFile array{edition: int, background: string, layout: string}
 * @phpstan-type Active array{id: string, version: int, imported_at: string, items: list<string>, values: array<string, mixed>, manifest: Manifest}
 * @phpstan-type PreviewEntry array{id: string, section: string, group: string, label: string, status: string, fields: list<array{label: string, file: string, own: string|null}>}
 */
final class StandardPackages
{
    /** nicht angepasst, folgt sofort */
    public const FOLLOWS = 'follows';

    /** angepasst, bleibt */
    public const CUSTOMIZED = 'customized';

    /** gilt erst, wenn die Schule den neuen Standard übernimmt */
    public const HELD = 'held';

    /** Übertrittsformular: gilt erst nach Übernahme als Entwurf und Freigabe */
    public const FORM = 'form';

    public const SAME = 'same';

    /** der Server gibt den Wert vor */
    public const LOCKED = 'locked';

    /** nur in der bisherigen Eildatei: zurück zum mitgelieferten Standard */
    public const REMOVED = 'removed';

    private const FORM_PREFIX = 'form:';

    /** @var Active|null|false false = noch nicht gelesen */
    private array|null|false $active = false;

    /** @var array<string, FormFile|null> schon gelesene Formulare nach Dokument */
    private array $forms = [];

    private bool $shipped = false;

    /** Vorgaben der Einstellungen durch jene der Eildatei ersetzen; ausgeschlossene Schlüssel nie (Auflage 2351). */
    public static function define(Settings $settings): void
    {
        foreach ($settings->definitions() as $key => $definition) {
            if ($definition->type === 'secret' || StandardCatalog::excluded($key)) {
                continue;
            }
            $default = $definition->default;
            $settings->define($key, new SettingDefinition(...['default' => fn (): mixed => app(self::class)->values()[$key] ?? ($default instanceof Closure ? $default() : $default)] + get_object_vars($definition)));
        }
    }

    /**
     * Mit dem mitgelieferten Standard rechnen, ohne die Eildatei.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function shipped(Closure $callback): mixed
    {
        [$before, $this->shipped] = [$this->shipped, true];
        try {
            return $callback();
        } finally {
            $this->shipped = $before;
        }
    }

    /** @return array<string, mixed> Werte der geltenden Eildatei nach Schlüssel */
    public function values(): array
    {
        return $this->active()['values'] ?? [];
    }

    /**
     * Formular der geltenden Eildatei; erst hier geladen, weil ein PDF gross ist und jede Anfrage die Werte liest.
     *
     * @return FormFile|null
     */
    public function form(string $document): ?array
    {
        $active = $this->active();
        $id = self::FORM_PREFIX.$document;
        if (! isset($active['manifest']['items'][$id])) {
            return null;
        }
        if (! array_key_exists($document, $this->forms)) {
            $content = StandardPackageItem::query()->where('standard_package_id', $active['id'])->where('item_key', $id)->value('content');
            $this->forms[$document] = is_string($content) && PackageFile::intact($active['manifest'], $id, $content) ? self::formFile($content) : null;
        }

        return $this->forms[$document];
    }

    /** @return array{version: string, imported_at: string, count: int}|null geltende Eildatei für die Oberfläche */
    public function summary(): ?array
    {
        $active = $this->active();

        return $active === null ? null : ['version' => StandardVersion::label($active['version']), 'imported_at' => $active['imported_at'], 'count' => count($active['items'])];
    }

    public function flush(): void
    {
        $this->active = false;
        $this->forms = [];
    }

    /** Eine Eildatei löschen, die ein Update abgelöst hat oder deren Schlüssel gesperrt ist. */
    public function prune(): void
    {
        $this->flush();
        $id = $this->active()['id'] ?? null;
        // ohne geltende Datei alle: PostgreSQL vergleicht eine UUID nicht mit einem leeren Text
        StandardPackage::query()->when($id !== null, fn (Builder $query) => $query->whereKeyNot($id))->delete();
    }

    /**
     * Was die Datei hier bewirkt; speichert nichts.
     *
     * @return array{version: string, created_on: string, release: string, items: list<PreviewEntry>}
     *
     * @throws ValidationException
     */
    public function preview(string $content): array
    {
        $package = $this->checked($content);
        [$values, $forms] = self::split($package['items']);
        $settings = app(Settings::class);
        $standards = app(Standards::class);
        $catalog = StandardCatalog::items();
        $entries = [];
        foreach (array_keys($package['items']) as $id) {
            $entries[] = isset($catalog[$id])
                ? $this->entry($catalog[$id], $standards, fn (string $key): mixed => $values[$key])
                : $this->formEntry(substr($id, strlen(self::FORM_PREFIX)), $forms);
        }
        // auch das bewirkt die neue Datei: Sie ersetzt die bisherige ganz
        foreach (array_diff($this->active()['items'] ?? [], array_keys($package['items'])) as $id) {
            if (isset($catalog[$id])) {
                $entry = $this->entry($catalog[$id], $standards, fn (string $key): mixed => $this->shipped(fn (): mixed => $settings->definition($key)->defaultValue()));
                $entries[] = $entry['status'] === self::FOLLOWS ? ['status' => self::REMOVED] + $entry : $entry;
            } elseif (($form = $this->form($document = substr($id, strlen(self::FORM_PREFIX)))) !== null) {
                $entries[] = [
                    'id' => $id, 'section' => StandardTransfer::FORMS, 'group' => "Ausgabe {$form['edition']}", 'label' => FormCatalog::TITLES[$document][0],
                    'status' => self::REMOVED, 'fields' => [],
                ];
            }
        }

        return [
            'version' => StandardVersion::label($package['manifest']['version']), 'created_on' => $package['manifest']['created_on'],
            'release' => $package['manifest']['release'], 'items' => $entries,
        ];
    }

    /**
     * Eildatei einspielen; ersetzt eine bisherige. Anpassungen bleiben, Schreiben nach 2354 behalten den bisherigen Standard.
     *
     * @return int Anzahl Einträge
     *
     * @throws ValidationException
     */
    public function import(string $content): int
    {
        // zwei gleichzeitige Dateien nacheinander: Die Fassung wird unter der Sperre geprüft
        try {
            return Cache::lock('standard-package', 60)->block(10, fn (): int => $this->replace($content));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['content' => 'Gerade spielt jemand anderes eine Eildatei ein. Bitte versuchen Sie es nochmals.']);
        }
    }

    private function replace(string $content): int
    {
        $settings = app(Settings::class);
        $count = 0;
        $changed = [];
        try {
            DB::transaction(function () use ($content, $settings, &$count, &$changed): void {
                $this->flush();
                $package = $this->checked($content);
                // der bisherige Standard muss festgehalten sein, bevor ein neuer gilt
                self::adopt();
                $before = $this->defaults();
                StandardPackage::query()->delete();
                $stored = StandardPackage::query()->create([
                    'version' => $package['manifest']['version'], 'key_id' => $package['key'], 'manifest' => $package['signed'], 'signature' => $package['signature'],
                ]);
                foreach ($package['items'] as $id => $item) {
                    $stored->items()->create(['item_key' => $id, 'content' => $item]);
                }
                $this->flush();
                $settings->flush();
                self::adopt();
                $after = $this->defaults();
                $count = count($package['items']);
                SecurityLog::record('standards.package_imported', Organization::id(), [
                    'version' => $package['manifest']['version'], 'key' => $package['key'], 'items' => array_keys($package['items']), 'sha256' => hash('sha256', $content),
                ]);
                $changed = array_keys(array_filter($after, fn (mixed $value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));
            });
        } finally {
            $this->flush();
            $settings->flush();
        }
        // erst wenn alles gespeichert ist
        Standards::notify($changed);

        return $count;
    }

    /**
     * Einträge aus dem mitgelieferten Standard für eine Eildatei. Ihr Inhalt stammt so immer aus dem geprüften Code.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    public function shippedItems(array $ids): array
    {
        return $this->shipped(function () use ($ids): array {
            $catalog = StandardCatalog::items();
            $items = [];
            foreach ($ids as $id) {
                if (isset($catalog[$id])) {
                    $items[$id] = ['values' => array_combine($catalog[$id]['keys'], array_map(fn (string $key): mixed => app(Settings::class)->definition($key)->defaultValue(), $catalog[$id]['keys']))];

                    continue;
                }
                $document = str_starts_with($id, self::FORM_PREFIX) ? substr($id, strlen(self::FORM_PREFIX)) : '';
                $edition = in_array($document, StandardForms::DOCUMENTS, true) ? StandardForms::latest($document) : null;
                if ($edition === null) {
                    throw new InvalidArgumentException("«{$id}» gibt es im Standard nicht.");
                }
                [$background, $layout] = StandardForms::files($document, $edition) ?? throw new InvalidArgumentException("«{$id}» ist unvollständig.");
                try {
                    $missing = FormLayout::missingLabels($document, FormLayout::clean($document, json_decode($layout, true)));
                } catch (ValidationException $e) {
                    throw new InvalidArgumentException("«{$id}»: {$e->getMessage()}");
                }
                if ($missing !== []) {
                    throw new InvalidArgumentException("«{$id}» nennt nicht alle Beschriftungen: ".implode(', ', $missing).'.');
                }
                $items[$id] = ['edition' => $edition, 'background' => base64_encode($background), 'layout' => $layout];
            }

            return $items;
        });
    }

    private static function adopt(): void
    {
        Organization::eachTenant(fn () => app(StandardSettings::class)->adopt());
    }

    /** @return array<string, mixed> geltende Vorgabe je Schlüssel */
    private function defaults(): array
    {
        $keys = StandardCatalog::keys();

        return array_combine($keys, array_map(fn (string $key): mixed => app(Settings::class)->definition($key)->defaultValue(), $keys));
    }

    /**
     * Signatur, Fassung und jeder Eintrag geprüft; ein ungültiger Eintrag lehnt die ganze Datei ab.
     *
     * @return Package
     *
     * @throws ValidationException
     */
    private function checked(string $content): array
    {
        try {
            $package = PackageFile::decode($content);
            $version = $package['manifest']['version'];
            if ($version <= StandardVersion::current()) {
                throw new InvalidArgumentException('Diese Installation hat schon den gleichen oder einen neueren Standard ('.StandardVersion::label(StandardVersion::current()).').');
            }
            if ($version <= ($this->active()['version'] ?? 0)) {
                throw new InvalidArgumentException('Es ist schon die gleiche oder eine neuere Eildatei eingespielt.');
            }
            $catalog = StandardCatalog::items();
            foreach ($package['items'] as $id => $item) {
                $this->assertItem($id, $catalog[$id] ?? null, $item);
            }
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['content' => $e->getMessage()]);
        }

        return $package;
    }

    /**
     * @param  StandardItem|null  $item
     *
     * @throws InvalidArgumentException
     */
    private function assertItem(string $id, ?array $item, string $content): void
    {
        $unknown = 'Die Datei passt nicht zu dieser Version von EduKSX-Registry. Bitte aktualisieren Sie zuerst die Installation.';
        if ($item !== null) {
            $values = json_decode($content, true)['values'] ?? null;
            if (! is_array($values) || array_diff_key($values, array_flip($item['keys'])) !== [] || count($values) !== count($item['keys'])) {
                throw new InvalidArgumentException($unknown);
            }
            foreach ($values as $key => $value) {
                try {
                    $clean = StandardRules::check($item, $key, $value);
                } catch (InvalidArgumentException $e) {
                    throw new InvalidArgumentException("{$unknown} ({$item['label']}: {$e->getMessage()})");
                }
                if ($clean !== $value) {
                    throw new InvalidArgumentException($unknown);
                }
            }

            return;
        }
        $document = str_starts_with($id, self::FORM_PREFIX) ? substr($id, strlen(self::FORM_PREFIX)) : '';
        $form = in_array($document, StandardForms::DOCUMENTS, true) ? self::formFile($content) : null;
        if ($form === null || $form['edition'] < 2) {
            throw new InvalidArgumentException($unknown);
        }
        try {
            FormLayout::clean($document, json_decode($form['layout'], true));
            FormBackground::normalize($form['background']);
        } catch (ValidationException|InvalidArgumentException $e) {
            throw new InvalidArgumentException("{$unknown} (".FormCatalog::TITLES[$document][0].": {$e->getMessage()})");
        }
    }

    /**
     * @param  StandardItem  $item
     * @param  Closure(string): mixed  $value
     * @return PreviewEntry
     */
    private function entry(array $item, Standards $standards, Closure $value): array
    {
        $settings = app(Settings::class);
        $state = $standards->state($item);

        return [
            'id' => $item['id'], 'section' => $item['section'], 'group' => $item['group'], 'label' => $item['label'],
            'status' => match (true) {
                array_all($item['keys'], fn (string $key): bool => $settings->get($key) === $value($key)) => self::SAME,
                $state === Standards::LOCKED => self::LOCKED,
                $item['held'] => self::HELD,
                $state !== Standards::STANDARD => self::CUSTOMIZED,
                default => self::FOLLOWS,
            },
            'fields' => array_map(fn (string $key): array => [
                'label' => $standards->fieldLabel($item, $key), 'file' => $standards->show($key, $value($key)), 'own' => $standards->show($key, $settings->get($key)),
            ], $item['keys']),
        ];
    }

    /**
     * @param  array<string, string>  $forms
     * @return PreviewEntry
     */
    private function formEntry(string $document, array $forms): array
    {
        $edition = self::formFile($forms[$document])['edition'] ?? 0;

        return [
            'id' => self::FORM_PREFIX.$document, 'section' => StandardTransfer::FORMS, 'group' => "Ausgabe {$edition}", 'label' => FormCatalog::TITLES[$document][0],
            'status' => $edition <= (int) StandardForms::latest($document) ? self::SAME : self::FORM, 'fields' => [],
        ];
    }

    /** @return Active|null */
    private function active(): ?array
    {
        if ($this->shipped) {
            return null;
        }
        if ($this->active === false) {
            $this->active = null;   // auch während des Lesens
            $this->active = $this->read();
        }

        return $this->active;
    }

    /** @return Active|null */
    private function read(): ?array
    {
        // vor der Migration (erster Start) gilt der mitgelieferte Standard
        try {
            $stored = StandardPackage::query()->orderByDesc('version')->first();
        } catch (QueryException) {
            return null;
        }
        if ($stored === null || $stored->version <= StandardVersion::current()) {
            return null;
        }
        $manifest = PackageFile::verified($stored->manifest, $stored->signature, $stored->key_id);
        $items = $manifest === null ? [] : $stored->items()->whereNotLike('item_key', self::FORM_PREFIX.'%')->pluck('content', 'item_key')->all();
        $expected = array_filter(array_keys($manifest['items'] ?? []), fn (string $id): bool => ! str_starts_with($id, self::FORM_PREFIX));
        if ($manifest === null || $manifest['version'] !== $stored->version || count($items) !== count($expected)
            || array_any($items, fn (string $content, string $id): bool => ! PackageFile::intact($manifest, $id, $content))) {
            Log::warning('Eildatei ungültig oder Schlüssel gesperrt, der mitgelieferte Standard gilt', ['version' => $stored->version, 'key' => $stored->key_id]);

            return null;
        }

        return ['id' => $stored->id, 'version' => $stored->version, 'imported_at' => $stored->created_at->toDateString(), 'items' => array_keys($manifest['items']), 'values' => self::split($items)[0], 'manifest' => $manifest];
    }

    /**
     * @param  array<string, string>  $items
     * @return array{0: array<string, mixed>, 1: array<string, string>} Werte nach Schlüssel, Formulare ungelesen nach Dokument
     */
    private static function split(array $items): array
    {
        [$values, $forms] = [[], []];
        foreach ($items as $id => $content) {
            if (str_starts_with($id, self::FORM_PREFIX)) {
                $forms[substr($id, strlen(self::FORM_PREFIX))] = $content;
            } else {
                $values += (array) (json_decode($content, true)['values'] ?? []);
            }
        }

        return [$values, $forms];
    }

    /** @return FormFile|null */
    private static function formFile(string $content): ?array
    {
        $form = json_decode($content, true);
        $background = is_array($form) && is_string($form['background'] ?? null) ? base64_decode($form['background'], true) : false;

        return $background !== false && is_int($form['edition'] ?? null) && is_string($form['layout'] ?? null)
            ? ['edition' => $form['edition'], 'background' => $background, 'layout' => $form['layout']] : null;
    }
}
