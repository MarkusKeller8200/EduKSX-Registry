<?php

namespace App\Standards;

use App\Documents\DocumentTemplates;
use App\Documents\TemplateStore;
use App\Mail\MailSettingsChangedMail;
use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Übersicht aller Standardwerte und Zurückstellen auf den Standard (#960).
 *
 * @phpstan-import-type StandardItem from StandardCatalog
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

    /** @return list<array{key: string, label: string, hint: string, items: list<array{id: string, group: string, label: string, href: string, state: string, approval: bool, standard: string|null, own: string|null}>}> */
    public function overview(): array
    {
        $items = [];
        foreach (StandardCatalog::items() as $item) {
            $state = $this->state($item);
            $key = $item['keys'][0];
            $items[$item['section']][] = [
                'id' => $item['id'], 'group' => $item['group'], 'label' => $item['label'], 'href' => $item['href'], 'state' => $state,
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
        $documents = [];
        foreach ($items as $item) {
            foreach ($item['keys'] as $key) {
                if ($item['document'] !== null) {
                    $documents[$item['document']] = (string) $this->settings->definition($key)->defaultValue();
                } else {
                    $values[$key] = $this->settings->definition($key)->defaultValue();
                }
            }
        }
        $changed = [];
        try {
            $changed = DB::transaction(function () use ($values, $actorId): array {
                $changed = $this->standards->set($values, $actorId);
                foreach ($changed as $key) {
                    if ($this->settings->definition($key)->type === 'text' && ! in_array($key, RegistrySettings::DAY_KEYS, true)) {
                        TemplateStore::withoutText($key);
                    }
                }

                return $changed;
            });
            foreach ($documents as $document => $text) {
                if ($this->documents->save($document, $text, null, $actorId)) {
                    $changed[] = DocumentTemplates::key($document);
                }
            }
        } finally {
            // auch wenn eine Dokumentvorlage scheitert: Was davor lag, ist zurückgestellt (Auflage 2353)
            self::report($changed);
        }

        return $changed;
    }

    /** @param  list<string>  $changed */
    private static function report(array $changed): void
    {
        if ($changed === []) {
            return;
        }
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'standard_restored' => true]);
        if (array_any($changed, fn (string $key): bool => preg_match('/^(mail|document|invitation)\./', $key) === 1)) {
            MailSettingsChangedMail::notify();
        }
    }

    /** @param  StandardItem  $item */
    private function state(array $item): string
    {
        return match (true) {
            array_any($item['keys'], fn (string $key): bool => $this->settings->locked($key) !== null) => self::LOCKED,
            array_any($item['keys'], $this->standards->customized(...)) => self::CUSTOMIZED,
            default => self::STANDARD,
        };
    }

    /** Kurzer Wert zum Anzeigen; null bei Texten, die nur auf ihrer eigenen Seite stehen. */
    private function display(string $key, mixed $value): ?string
    {
        $definition = $this->settings->definition($key);
        if (in_array($key, RegistrySettings::DAY_KEYS, true)) {
            return $value === '' ? 'kein Vorschlag' : RegistrySettings::displayDay((string) $value);
        }

        return match ($definition->type) {
            'bool' => $value ? 'Ein' : 'Aus',
            'choice' => $definition->options[(string) $value] ?? (string) $value,
            'int' => trim($value.' '.($definition->unit ?? '')),
            default => null,
        };
    }
}
