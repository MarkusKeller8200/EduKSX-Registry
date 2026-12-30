<?php

namespace App\Standards;

use App\Documents\DocumentTemplates;
use App\Documents\TemplateStore;
use App\Mail\MailSettingsChangedMail;
use App\Models\StandardBase;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Support\TitlePictures;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Übersicht aller Standardwerte, Zurückstellen auf den Standard (#960) und Vergleich mit dem aktuellen (#961).
 *
 * @phpstan-import-type StandardItem from StandardCatalog
 * @phpstan-import-type Chunk from ThreeWay
 *
 * @phpstan-type Field array{key: string, label: string, text: bool, base_known: bool, chunks: list<Chunk>}
 */
final class Standards
{
    public const STANDARD = 'standard';

    public const CUSTOMIZED = 'customized';

    /** Wert aus der Umgebung des Servers, hier nicht änderbar */
    public const LOCKED = 'locked';

    public function __construct(
        private readonly Settings $settings,
        private readonly StandardSettings $standards,
        private readonly TemplateStore $documents,
    ) {}

    /** @return list<array{key: string, label: string, hint: string, items: list<array{id: string, group: string, label: string, href: string, state: string, news: bool, held: bool, stamp: string|null, approval: bool, standard: string|null, own: string|null}>}> */
    public function overview(): array
    {
        $items = [];
        $bases = StandardSettings::bases();
        foreach (StandardCatalog::items() as $item) {
            $state = $this->state($item);
            $key = $item['keys'][0];
            $items[$item['section']][] = [
                'id' => $item['id'], 'group' => $item['group'], 'label' => $item['label'], 'href' => $item['href'], 'state' => $state,
                'news' => $news = $state === self::CUSTOMIZED && $this->news($item, $bases),
                'stamp' => $news ? $this->stamp($item, $bases) : null,
                // Dokument mit dem bisherigen Standard, nicht mit eigenem Text
                'held' => $state === self::CUSTOMIZED && $item['held'] && StandardSettings::baseValue($bases[$key] ?? null) === $this->settings->get($key),
                'approval' => $item['approval'],
                'standard' => $this->display($key, $this->settings->definition($key)->defaultValue()),
                'own' => $state === self::STANDARD ? null : $this->display($key, $this->settings->get($key)),
            ];
        }
        $sections = [];
        foreach (StandardCatalog::SECTIONS as $key => [$label, $hint]) {
            $sections[] = ['key' => $key, 'label' => $label, 'hint' => $hint, 'items' => $items[$key] ?? []];
        }

        return $sections;
    }

    /**
     * Gewählte Werte zurückstellen; was schon dem Standard entspricht oder der Server vorgibt, bleibt. Dokumentvorlagen einzeln
     * unter ihrer Sperre und mit Fassung wie beim Speichern. Hält Protokoll und Mitteilung selbst fest.
     *
     * @param  list<string>  $ids  bekannte IDs aus `StandardCatalog::items()`
     * @return list<string> zurückgestellte Schlüssel
     */
    public function reset(array $ids, ?string $actorId): array
    {
        $items = array_filter(array_intersect_key(StandardCatalog::items(), array_flip($ids)), fn (array $item): bool => $this->state($item) === self::CUSTOMIZED);
        $values = [];
        foreach ($items as $item) {
            foreach ($item['keys'] as $key) {
                $values[$key] = $this->settings->definition($key)->defaultValue();
            }
        }

        return $this->save($items, $values, $actorId, 'standard_restored');
    }

    /** Anzahl angepasster Werte, zu denen EduKSX einen neuen Standard geliefert hat */
    public function countNews(): int
    {
        $bases = StandardSettings::bases();

        return $bases === [] ? 0 : count(array_filter(StandardCatalog::items(), fn (array $item): bool => $this->state($item) === self::CUSTOMIZED && $this->news($item, $bases)));
    }

    /**
     * Vergleich eines Werts: bisheriger Standard, heutiger Standard und eigene Fassung, Texte je Absatz.
     *
     * @param  StandardItem  $item
     * @return array{state: string, news: bool, stamp: string, fields: list<Field>}
     */
    public function compare(array $item): array
    {
        $bases = StandardSettings::bases();
        $fields = [];
        foreach ($item['keys'] as $key) {
            $definition = $this->settings->definition($key);
            $base = StandardSettings::baseValue($bases[$key] ?? null);
            [$standard, $own] = [$definition->defaultValue(), $this->settings->get($key)];
            $text = self::isText($key, $definition->type);
            $show = fn (mixed $value): string => $text ? (string) $value : (string) $this->display($key, $value);
            // ohne eigene Fassung gibt es nichts zu vergleichen
            $base ??= $standard === $own ? $standard : null;
            $fields[] = [
                'key' => $key, 'label' => count($item['keys']) > 1 ? (string) preg_replace('/^.*: /', '', $definition->label) : $item['label'],
                'text' => $text, 'base_known' => $base !== null,
                'chunks' => self::chunks($key, $base === null ? null : $show($base), $show($standard), $show($own)),
            ];
        }
        $state = $this->state($item);

        return [
            'state' => $state, 'news' => $state === self::CUSTOMIZED && $this->news($item, $bases),
            'stamp' => $this->stamp($item, $bases), 'fields' => $fields,
        ];
    }

    /** @return list<Chunk> */
    private static function chunks(string $key, ?string $base, string $standard, string $own): array
    {
        $entry = StandardRules::entryKey($key);
        // ein unlesbarer eigener Text lässt sich nur als Ganzes vergleichen
        if ($entry === null || StandardRules::listProblem($key, $own, false) !== null) {
            return ThreeWay::compare($base, $standard, $own);
        }
        [$base, $standard, $own] = array_map(fn (?string $text): ?string => $text === null ? null : (string) StandardRules::canonical($key, $text), [$base, $standard, $own]);

        return ThreeWay::compareEntries($base, (string) $standard, (string) $own, $entry);
    }

    /**
     * Den Standard an den gewählten Stellen übernehmen, sonst die eigene Fassung behalten; beides gilt als verglichen.
     *
     * @param  StandardItem  $item
     * @param  array<string, list<int>>  $take  Stellen je Schlüssel
     * @return list<string> geänderte Schlüssel
     *
     * @throws ValidationException
     */
    public function take(array $item, array $take, string $stamp, ?string $actorId): array
    {
        $comparison = $this->compare($item);
        if ($comparison['state'] !== self::CUSTOMIZED || ! hash_equals($comparison['stamp'], $stamp)) {
            throw self::changed();
        }
        $values = [];
        foreach ($comparison['fields'] as $field) {
            $key = $field['key'];
            $different = array_keys(array_filter($field['chunks'], fn (array $chunk): bool => $chunk['kind'] !== ThreeWay::SAME));
            if (array_diff($take[$key] ?? [], $different) !== []) {
                throw self::changed();
            }
            $taken = array_values(array_intersect($different, $take[$key] ?? []));
            if ($taken === []) {
                continue;
            }
            $value = $taken === $different ? $this->settings->definition($key)->defaultValue() : ThreeWay::merge($field['chunks'], $taken);
            $values[$key] = $this->checked($item, $key, $value);
        }
        $changed = $values === [] ? [] : $this->save([$item], $values, $actorId, 'standard_merged', array_combine($item['keys'], array_map($this->settings->get(...), $item['keys'])));
        $this->standards->seen($item['keys']);
        if ($changed === []) {
            self::reportKept($item['keys']);
        }

        return $changed;
    }

    /**
     * Eigene Fassungen behalten: Der Hinweis auf den neuen Standard verschwindet bis zur nächsten Änderung.
     *
     * @param  array<string, string>  $stamps  Prüfwert, den die Seite gezeigt hat, je bekannter ID
     * @return int Anzahl Werte mit einem neuen Standard
     *
     * @throws ValidationException
     */
    public function keep(array $stamps): int
    {
        $bases = StandardSettings::bases();
        $items = array_filter(array_intersect_key(StandardCatalog::items(), $stamps), fn (array $item): bool => $this->state($item) === self::CUSTOMIZED && $this->news($item, $bases));
        foreach ($items as $id => $item) {
            if (! hash_equals($this->stamp($item, $bases), $stamps[$id])) {
                throw self::changed();
            }
        }
        $keys = array_merge(...array_column($items, 'keys'));
        if ($keys !== []) {
            $this->standards->seen($keys);
            self::reportKept($keys);
        }

        return count($items);
    }

    /**
     * @param  StandardItem  $item
     *
     * @throws ValidationException
     */
    private function checked(array $item, string $key, mixed $value): mixed
    {
        try {
            return StandardRules::check($item, $key, $value);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['take' => $e->getMessage()]);
        }
    }

    /**
     * Werte aus einer Datei übernehmen (#963); sie zählen als Anpassung der Schule. Gilt die gezeigte Fassung nicht mehr, wird nichts gespeichert.
     *
     * @param  array<array-key, StandardItem>  $items
     * @param  array<string, mixed>  $values  geprüft mit `StandardRules::check()`
     * @param  array<string, mixed>  $expected
     * @return list<string> geänderte Schlüssel
     */
    public function import(array $items, array $values, array $expected, ?string $actorId): array
    {
        return $this->save($items, $values, $actorId, 'standard_file_imported', $expected);
    }

    /**
     * Einstellungen in einem Schritt, Dokumentvorlagen einzeln; hält Protokoll und Mitteilung fest.
     *
     * @param  array<array-key, StandardItem>  $items
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>|null  $expected  verglichene eigene Fassung je Schlüssel; gilt sie nicht mehr, wird nichts gespeichert
     * @return list<string> geänderte Schlüssel
     */
    private function save(array $items, array $values, ?string $actorId, string $event, ?array $expected = null): array
    {
        $documents = [];
        foreach ($items as $item) {
            $key = $item['keys'][0];
            if ($item['document'] !== null && array_key_exists($key, $values)) {
                $documents[$item['document']] = (string) $values[$key];
                unset($values[$key]);
            }
        }
        $changed = [];
        try {
            $changed = DB::transaction(function () use ($values, $actorId, $expected): array {
                if ($expected !== null && $values !== []) {
                    DB::table('settings')->whereIn('key', array_keys($expected))->lockForUpdate()->get();
                    $this->settings->flush();
                    if (array_any($expected, fn (mixed $value, string $key): bool => $this->settings->get($key) !== $value)) {
                        throw self::changed();
                    }
                }
                $changed = $this->standards->set($values, $actorId);
                foreach ($changed as $key) {
                    if (self::isText($key, $this->settings->definition($key)->type)) {
                        TemplateStore::withoutText($key);
                    }
                }

                return $changed;
            });
            foreach ($documents as $document => $text) {
                if ($this->documents->save($document, $text, $expected === null ? null : TemplateStore::stamp((string) $expected[DocumentTemplates::key($document)]), $actorId)) {
                    $changed[] = DocumentTemplates::key($document);
                }
            }
        } finally {
            // auch wenn eine Dokumentvorlage scheitert: Was davor lag, ist gespeichert (Auflage 2353)
            self::report($changed, $event);
        }

        return $changed;
    }

    /** @param  list<string>  $changed */
    private static function report(array $changed, string $event): void
    {
        if ($changed === []) {
            return;
        }
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, $event => true]);
        self::notify($changed);
    }

    /**
     * Mitteilung an Administration und Schulleitung, wenn sich Mail- oder Briefvorlagen geändert haben (1330)
     *
     * @param  list<string>  $changed
     */
    public static function notify(array $changed): void
    {
        if (array_any($changed, fn (string $key): bool => preg_match('/^(mail|document|invitation)\./', $key) === 1)) {
            MailSettingsChangedMail::notify();
        }
    }

    public static function changed(): ValidationException
    {
        return ValidationException::withMessages(['stamp' => 'Der Wert hat sich inzwischen geändert. Hier steht der neue Stand, bitte nochmals vergleichen.']);
    }

    /**
     * Prüfwert dessen, was der Vergleich zeigt
     *
     * @param  StandardItem  $item
     * @param  array<string, StandardBase>  $bases
     */
    private function stamp(array $item, array $bases): string
    {
        return StandardSettings::hash(array_map(fn (string $key): array => [
            StandardSettings::baseValue($bases[$key] ?? null), $this->settings->definition($key)->defaultValue(), $this->settings->get($key),
        ], $item['keys']));
    }

    /** @param  list<string>  $keys */
    private static function reportKept(array $keys): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $keys, 'standard_kept' => true]);
    }

    public static function isText(string $key, string $type): bool
    {
        return $type === 'text' && ! in_array($key, RegistrySettings::DAY_KEYS, true) && ! str_starts_with($key, TitlePictures::PREFIX);
    }

    /**
     * @param  StandardItem  $item
     * @param  array<string, StandardBase>  $bases
     */
    private function news(array $item, array $bases): bool
    {
        return array_any($item['keys'], fn (string $key): bool => $this->standards->news($key, $bases));
    }

    /** Hat die Schule diesen Wert angepasst? */
    public function customizedKey(string $key): bool
    {
        return $this->standards->customized($key) || $this->settings->locked($key) !== null;
    }

    /** @param  StandardItem  $item */
    public function state(array $item): string
    {
        return match (true) {
            array_any($item['keys'], fn (string $key): bool => $this->settings->locked($key) !== null) => self::LOCKED,
            array_any($item['keys'], $this->standards->customized(...)) => self::CUSTOMIZED,
            default => self::STANDARD,
        };
    }

    /**
     * Bezeichnung eines Felds neben jener des Eintrags
     *
     * @param  StandardItem  $item
     */
    public function fieldLabel(array $item, string $key): string
    {
        $definition = $this->settings->definition($key);

        return count($item['keys']) > 1 ? (string) preg_replace('/^.*: /', '', $definition->label) : (self::isText($key, $definition->type) ? 'Text' : 'Wert');
    }

    public function show(string $key, mixed $value): string
    {
        return self::isText($key, $this->settings->definition($key)->type) ? (string) $value : (string) $this->display($key, $value);
    }

    /** Kurzer Wert zum Anzeigen; null bei Texten, die nur auf ihrer eigenen Seite stehen. */
    public function display(string $key, mixed $value): ?string
    {
        $definition = $this->settings->definition($key);
        if (in_array($key, RegistrySettings::DAY_KEYS, true)) {
            return $value === '' ? 'kein Vorschlag' : RegistrySettings::displayDay((string) $value);
        }

        if (str_starts_with($key, TitlePictures::PREFIX)) {
            return TitlePictures::describe((string) $value);
        }

        return match ($definition->type) {
            'bool' => $value ? 'Ein' : 'Aus',
            'choice' => $definition->options[(string) $value] ?? (string) $value,
            'int' => trim($value.' '.($definition->unit ?? '')),
            default => null,
        };
    }
}
