<?php

namespace App\Transition\Form\Templates;

use App\Transition\Division;
use App\Transition\Form\FormsV8;
use App\Transition\Form\OverlayPdf;
use App\Transition\Level;
use App\Transition\LevelSubject;
use Illuminate\Validation\ValidationException;

/**
 * Stellen der Felder eines Übertrittsformulars (#933, U146) in Millimetern ab der linken oberen Ecke. Vom Browser kommen nur Kennung,
 * Seite und Masse; Feldart, Schrift und Bezeichnung stehen immer im FormCatalog. Ein Eintrag ist platziert, bewusst weggelassen oder offen.
 *
 * @phpstan-import-type Layout from OverlayPdf
 * @phpstan-import-type Entry from FormCatalog
 *
 * @phpstan-type Spot array{page: int, x: float, y: float, w: float, h: float}
 * @phpstan-type Placement array{fields: array<string, Spot>, signatures: array<string, Spot>, code: array<int, array{x: float, y: float}>, omitted: list<string>, labels?: list<Label>}
 * @phpstan-type Label array{for: string, page: int, x: float, y: float, w: float, h: float}
 */
final class FormLayout
{
    public const WIDTH = 210.0;

    public const HEIGHT = 297.0;

    /** Fläche des Dokumentcodes: QR-Code mit Ruhezone, darunter die Zeichen. Feste Grösse, sonst liest der Scan ihn nicht mehr. */
    public const CODE_WIDTH = 25.5;

    public const CODE_HEIGHT = 25.7;

    private const CODE_QR = [2.8, 1.0];

    private const CODE_TEXT = [0.8, 22.1];

    /** @var array<string, array{0: float, 1: float}> kleinste Breite und Höhe je Art */
    public const MIN = ['text' => [5.0, 2.5], 'area' => [15.0, 4.0], 'box' => [2.0, 2.0], 'logo' => [10.0, 5.0], 'signature' => [30.0, 10.0]];

    private const MAX_BOX = 10.0;

    private const MAX_LABELS = 100;

    /**
     * Stellen des mitgelieferten Formulars.
     *
     * @return Placement
     */
    public static function standard(string $document): array
    {
        $placement = ['fields' => [], 'signatures' => [], 'code' => [], 'omitted' => []];
        foreach (FormCatalog::entries($document) as $id => $entry) {
            $field = $entry['field'];
            $size = (float) ($field['size'] ?? 3);
            $placement['fields'][$id] = [
                'page' => $entry['page'], 'x' => (float) $field['x'], 'y' => (float) $field['y'],
                'w' => $entry['kind'] === 'box' ? $size : (float) ($field['w'] ?? 0), 'h' => $entry['kind'] === 'box' ? $size : (float) ($field['h'] ?? 4),
            ];
        }
        foreach (FormsV8::signatures($document) as $key => $box) {
            $placement['signatures'][$key] = ['page' => $box['page'], 'x' => (float) $box['x'], 'y' => (float) $box['y'], 'w' => (float) $box['width'], 'h' => (float) $box['height']];
        }
        foreach (FormsV8::layouts($document) as $layout) {
            $qr = $layout['code']['qr'] ?? ['x' => 177.3, 'y' => 22.5];
            $placement['code'][$layout['page']] = ['x' => round($qr['x'] - self::CODE_QR[0], 1), 'y' => round($qr['y'] - self::CODE_QR[1], 1)];
        }

        return $placement;
    }

    /**
     * Eingabe des Browsers prüfen und auf bekannte Einträge begrenzen.
     *
     * @return Placement
     *
     * @throws ValidationException
     */
    public static function clean(string $document, mixed $input): array
    {
        if (! is_array($input)) {
            self::fail('Die Angaben zu den Feldern fehlen.');
        }
        $placement = ['fields' => [], 'signatures' => [], 'code' => [], 'omitted' => []];
        $entries = FormCatalog::all($document);
        $seen = [];
        foreach (is_array($input['fields'] ?? null) ? $input['fields'] : [] as $id => $spot) {
            $entry = $entries[$id] ?? null;
            if ($entry === null) {
                self::fail('Das Formular enthält ein unbekanntes Feld. Bitte laden Sie die Seite neu.');
            }
            $clean = self::spot($spot, $entry['kind'], $entry['label']);
            if (isset($seen[$clean['page'].$entry['key']])) {
                self::fail("«{$entry['label']}» steht auf Seite {$clean['page']} zweimal. Lassen Sie eines der beiden Felder weg.");
            }
            $seen[$clean['page'].$entry['key']] = true;
            $placement['fields'][$id] = $clean;
        }
        foreach (FormsV8::signatures($document) as $key => $box) {
            // Pflicht: Unterschrift vor Ort und DeepSign brauchen jede Stelle
            $placement['signatures'][$key] = self::spot(is_array($input['signatures'] ?? null) ? $input['signatures'][$key] ?? null : null, 'signature', 'Unterschrift: '.$box['label']);
        }
        for ($page = 1; $page <= FormsV8::PAGES; $page++) {
            $spot = is_array($input['code'] ?? null) ? $input['code'][$page] ?? null : null;
            $spot = self::spot(is_array($spot) ? ['page' => $page, 'w' => self::CODE_WIDTH, 'h' => self::CODE_HEIGHT] + $spot : null, 'signature', 'Dokumentcode', false);
            $placement['code'][$page] = ['x' => $spot['x'], 'y' => $spot['y']];
        }
        foreach (is_array($input['omitted'] ?? null) ? array_unique(array_filter($input['omitted'], is_string(...))) : [] as $id) {
            $entry = $entries[$id] ?? null;
            if ($entry === null || isset($placement['fields'][$id])) {
                continue;
            }
            if ($entry['required']) {
                self::fail("«{$entry['label']}» lässt sich nicht weglassen.");
            }
            $placement['omitted'][] = $id;
        }
        $labels = is_array($input['labels'] ?? null) ? array_values($input['labels']) : [];
        if (count($labels) > self::MAX_LABELS) {
            self::fail('Das Formular nennt zu viele Beschriftungen.');
        }
        foreach ($labels as $label) {
            $for = is_array($label) ? $label['for'] ?? null : null;
            if (! is_string($for) || ! in_array($for, self::labels(), true)) {
                self::fail('Das Formular nennt eine unbekannte Beschriftung.');
            }
            // nur wenn vorhanden: Fassungen ohne sie bleiben gleich
            $placement['labels'][] = ['for' => $for] + self::spot($label, 'area', 'Beschriftung', false);
        }

        return $placement;
    }

    /**
     * Beschriftungen, die auf dem Hintergrund einer Ausgabe stehen können (#977): je Abteilung, Fach und Stufe, je Kästchen und `levels` für alles
     * zu den Anforderungsstufen. Abgedeckt wird, was die Schule nicht führt (FormsV8::offered).
     *
     * @return list<string>
     */
    public static function labels(): array
    {
        $divisions = array_map(fn (Division $division): string => 'division_'.strtolower($division->value), Division::cases());
        $subjects = array_map(fn (LevelSubject $subject): string => $subject->value, LevelSubject::cases());
        $levels = array_map(fn (Level $level): string => strtolower($level->value), Level::cases());
        $boxes = [];
        foreach ($subjects as $subject) {
            foreach ($levels as $level) {
                $boxes[] = "level_{$subject}_{$level}";
            }
        }

        return [...$divisions, ...$subjects, ...$levels, ...$boxes, 'levels'];
    }

    /**
     * Beschriftungen, die eine Ausgabe nennen muss, damit keine Schule Abteilungen, Fächer oder Stufen sieht, die sie nicht führt.
     *
     * @param  Placement  $placement
     * @return list<string>
     */
    public static function missingLabels(string $document, array $placement): array
    {
        $needed = [];
        foreach (FormCatalog::entries($document, false) as $id => $entry) {
            if (! isset($placement['fields'][$id]) || ! FormCatalog::decides($entry['key'])) {
                continue;
            }
            if (preg_match('/^level_([a-z]+)_(i{1,3})$/', $entry['key'], $part) === 1) {
                array_push($needed, $part[1], $part[2]);
            } else {
                $needed[] = $entry['key'];
            }
        }

        return array_values(array_diff(array_unique($needed), array_column($placement['labels'] ?? [], 'for')));
    }

    /**
     * Was vor der Freigabe fehlt oder sich überdeckt.
     *
     * @param  Placement  $placement
     * @return list<string>
     */
    public static function problems(string $document, array $placement): array
    {
        $problems = [];
        $entries = FormCatalog::all($document);
        $open = self::open($document, $placement);
        if ($open !== []) {
            $problems[] = count($open) === 1 ? '«'.$entries[$open[0]]['label'].'» ist noch nicht platziert.' : count($open).' Felder sind noch nicht platziert.';
        }
        foreach ($placement['omitted'] as $id) {
            // seit dem Weglassen Pflicht geworden, etwa weil die Schule neu eine Abteilung C führt (Auflage 2336)
            if ($entries[$id]['required'] ?? false) {
                $problems[] = "«{$entries[$id]['label']}» lässt sich nicht weglassen.";
            }
        }
        $guarded = [];
        foreach ($placement['code'] as $page => $spot) {
            $guarded[] = ['Dokumentcode', ['page' => $page, 'w' => self::CODE_WIDTH, 'h' => self::CODE_HEIGHT] + $spot];
        }
        $labels = FormsV8::signatures($document);
        foreach ($placement['signatures'] as $key => $spot) {
            $guarded[] = ['Unterschrift: '.$labels[$key]['label'], $spot];
        }
        foreach ($guarded as $index => [$label, $area]) {
            foreach (array_slice($guarded, $index + 1) as [$other, $spot]) {
                if (self::overlap($area, $spot)) {
                    $problems[] = "Seite {$area['page']}: «{$label}» und «{$other}» überdecken sich.";
                }
            }
            foreach ($placement['fields'] as $id => $spot) {
                if (self::overlap($area, $spot)) {
                    $problems[] = "Seite {$area['page']}: «{$entries[$id]['label']}» liegt auf «{$label}».";
                }
            }
        }

        return $problems;
    }

    /**
     * Einträge, die weder platziert noch weggelassen sind.
     *
     * @param  Placement  $placement
     * @return list<string>
     */
    public static function open(string $document, array $placement): array
    {
        return array_values(array_diff(array_keys(FormCatalog::entries($document)), array_keys($placement['fields']), $placement['omitted']));
    }

    /**
     * Layouts beider Seiten mit den eigenen Stellen, für OverlayPdf.
     *
     * @param  Placement  $placement
     * @return list<Layout>
     */
    public static function layouts(string $document, array $placement): array
    {
        $entries = FormCatalog::all($document, false);
        $labels = FormsV8::signatures($document);
        $layouts = [];
        foreach (FormsV8::layouts($document) as $layout) {
            $page = $layout['page'];
            // die Beschriftungen des mitgelieferten Hintergrunds bleiben, wo sie sind (FormsV8::offered)
            $layout['printed'] = $layout['fields'];
            $layout['fields'] = [];
            foreach ($placement['fields'] as $id => $spot) {
                // Eintrag aus einer späteren Version der Anwendung entfernt: weglassen
                if ($spot['page'] === $page && isset($entries[$id])) {
                    $layout['fields'][$entries[$id]['key']] = self::field($entries[$id], $spot);
                }
            }
            $layout['labels'] = array_values(array_filter($placement['labels'] ?? [], fn (array $label): bool => $label['page'] === $page));
            $layout['signatures'] = [];
            foreach ($placement['signatures'] as $key => $spot) {
                if ($spot['page'] === $page && isset($labels[$key])) {
                    $layout['signatures'][$key] = ['label' => $labels[$key]['label'], 'x' => $spot['x'], 'y' => $spot['y'], 'width' => $spot['w'], 'height' => $spot['h']];
                }
            }
            $code = $placement['code'][$page];
            $layout['code'] = [
                'qr' => ['x' => $code['x'] + self::CODE_QR[0], 'y' => $code['y'] + self::CODE_QR[1], 'size' => 20],
                'text' => ['x' => $code['x'] + self::CODE_TEXT[0], 'y' => $code['y'] + self::CODE_TEXT[1]],
            ] + ($layout['code'] ?? []);
            $layouts[] = $layout;
        }

        return $layouts;
    }

    /**
     * @param  Entry  $entry
     * @param  Spot  $spot
     * @return array{type: 'text'|'area'|'check'|'box'|'cover'|'coverarea'|'blank'|'image'|'logo'|'line', x: float|int, y: float|int, w?: float|int, h?: float|int, size?: float|int, align?: 'L'|'C'|'R', font?: string, style?: string, dash?: bool, color?: array{int, int, int}}
     */
    private static function field(array $entry, array $spot): array
    {
        $field = ['x' => $spot['x'], 'y' => $spot['y']] + $entry['field'];
        if ($entry['kind'] === 'box') {
            return ['size' => $spot['w']] + $field;
        }
        $field = ['w' => $spot['w'], 'h' => $spot['h']] + $field;
        if ($entry['kind'] === 'text') {
            // Schrift nie höher als das Feld
            $field['size'] = min((float) ($field['size'] ?? OverlayPdf::SIZE), round($spot['h'] / 25.4 * 72 / 1.15, 1));
        }

        return $field;
    }

    /** @return Spot */
    private static function spot(mixed $spot, string $kind, string $label, bool $minimum = true): array
    {
        $clean = [];
        foreach (['x', 'y', 'w', 'h'] as $key) {
            $value = is_array($spot) ? $spot[$key] ?? null : null;
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                self::fail("Die Stelle von «{$label}» fehlt.");
            }
            $clean[$key] = round((float) $value, 1);
        }
        $page = (int) ($spot['page'] ?? 0);
        if ($page < 1 || $page > FormsV8::PAGES) {
            self::fail("Die Seite von «{$label}» fehlt.");
        }
        if ($kind === 'box') {
            $clean['h'] = $clean['w'] = min($clean['w'], self::MAX_BOX);
        }
        if ($minimum && ($clean['w'] < self::MIN[$kind][0] || $clean['h'] < self::MIN[$kind][1])) {
            self::fail("«{$label}» ist zu klein.");
        }
        if ($clean['x'] < 0 || $clean['y'] < 0 || self::WIDTH + 0.05 < $clean['x'] + $clean['w'] || self::HEIGHT + 0.05 < $clean['y'] + $clean['h']) {
            self::fail("«{$label}» ragt über das Blatt hinaus.");
        }

        return ['page' => $page, 'x' => $clean['x'], 'y' => $clean['y'], 'w' => $clean['w'], 'h' => $clean['h']];
    }

    /**
     * @param  Spot  $a
     * @param  Spot  $b
     */
    private static function overlap(array $a, array $b): bool
    {
        // ein halber Millimeter Berührung stört nicht
        return $a['page'] === $b['page'] && min($a['x'] + $a['w'], $b['x'] + $b['w']) - max($a['x'], $b['x']) > 0.5
            && min($a['y'] + $a['h'], $b['y'] + $b['h']) - max($a['y'], $b['y']) > 0.5;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['layout' => $message]);
    }
}
