<?php

namespace App\Transition\Form\Templates;

use App\Models\TransitionStudent;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ContactProtection;
use Closure;
use RuntimeException;

/**
 * Felder neuer Ausgaben der Standardformulare, die es im V8 nicht gibt (#977), aus resources/forms/standard/felder.php. Sie sind freiwillig: Ein
 * Formular ohne sie bleibt vollständig. Jedes Feld nennt mit `needs` die Rechte, ohne die es leer bleibt (Auflage 2372).
 *
 * @phpstan-type Added array{type: 'text'|'area'|'box', label: string, group: string, needs: list<string>, page: int, size?: float|int, align?: 'L'|'C'|'R', style?: string, dash?: bool, example?: string|bool, value?: Closure(TransitionStudent): (string|bool|null)}
 */
final class AddedFields
{
    /** Rechte wie in FormView; `guardian`: darf auf das Blatt einer erziehungsberechtigten Person, `location`: verrät, wo das Kind lebt oder zur Schule geht */
    public const NEEDS = ['personal', 'remarks', 'nationality', 'language', 'office', 'guardian', 'location'];

    private const GROUPS = ['Kind', 'Eltern', 'Schule', 'Zuteilung', 'Massnahmen'];

    /** @return array<string, Added> */
    public static function of(string $document): array
    {
        $file = StandardForms::folder().'/felder.php';
        $fields = is_file($file) ? (require $file)[$document] ?? [] : [];
        if ($fields === []) {
            return [];
        }
        $known = array_merge(...array_map(fn (array $layout): array => array_keys($layout['fields']), FormsV8::layouts($document)));
        foreach ($fields as $key => $field) {
            $valid = is_string($key) && preg_match('/^[a-z][a-z0-9_]*$/', $key) === 1 && ! in_array($key, $known, true) && $key !== 'social_security_number'
                && ! str_starts_with($key, 'header_') && ! str_starts_with($key, 'blank_') && ! FormCatalog::decides($key)
                && in_array($field['type'] ?? null, ['text', 'area', 'box'], true) && is_string($field['label'] ?? null)
                && in_array($field['group'] ?? null, self::GROUPS, true) && is_array($field['needs'] ?? null) && array_diff($field['needs'], self::NEEDS) === []
                // Entscheide und Fördermassnahmen sind ein Blatt für alle, auch für die Eltern; Herkunft und Sprache stehen dort nie (Auflage 1359)
                && ($document === DocumentCodes::PERSONAL_DATA || (in_array('guardian', $field['needs'], true) && array_intersect($field['needs'], ['nationality', 'language', 'office']) === []));
            if (! $valid) {
                throw new RuntimeException("Feld {$document}.{$key} in felder.php ist nicht gültig.");
            }
            $fields[$key] = ['page' => $field['page'] ?? 1] + $field;
        }

        return $fields;
    }

    /**
     * Angaben, die FormsV8::values() nicht kennt. Zum Stand eines Blatts zählen sie nur, wenn dessen Fassung sie zeigt (Auflage 2373).
     *
     * @return array<string, string|bool|null>
     */
    public static function values(TransitionStudent $student, string $document): array
    {
        $values = [];
        foreach (self::of($document) as $key => $field) {
            if (isset($field['value'])) {
                $values[$key] = ($field['value'])($student);
            }
        }

        return $values;
    }

    /**
     * Ohne Felder, welche diese Ausgabe nicht enthalten darf.
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    public static function limit(TransitionStudent $student, string $document, array $values, FormView $view): array
    {
        foreach (self::of($document) as $key => $field) {
            $needs = $field['needs'];
            $allowed = ($view->guardian === null || in_array('guardian', $needs, true))
                && ($view->personal || ! in_array('personal', $needs, true))
                && ($view->remarks || ! in_array('remarks', $needs, true))
                && ($view->nationality || ! in_array('nationality', $needs, true))
                && ($view->language || ! in_array('language', $needs, true))
                && ($view->office || ! in_array('office', $needs, true))
                && (! in_array('location', $needs, true) || self::locates($student, $view));
            if (! $allowed) {
                unset($values[$key]);
            }
        }

        return $values;
    }

    /** Darf diese Ausgabe verraten, wo das Kind lebt? Für eine erziehungsberechtigte Person nur bei gleicher Adresse (Auflage 751). */
    private static function locates(TransitionStudent $student, FormView $view): bool
    {
        if (ContactProtection::applies($student)) {
            return false;
        }
        if ($view->guardian === null) {
            return true;
        }
        $guardian = $student->guardians->firstWhere('position', $view->guardian);

        return $guardian !== null && ChildAddress::visibleTo($guardian, $student);
    }
}
