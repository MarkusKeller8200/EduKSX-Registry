<?php

namespace App\Transition\Import;

use App\Access\AccountRights;
use App\Models\ImportRun;
use App\Models\User;

/**
 * Feldgruppen des Imports mit eigenem Schreibrecht (DB-Standard B2b RS8, #322, Auflagen 1352, 1420): Das Recht zum
 * Importieren allein öffnet sie nicht. Fehlt das Recht einer Gruppe, verwirft ImportStarter ihre Spalten vor dem ersten
 * Speichern. Der Lauf merkt sich die abgewiesenen Gruppen; weiterführen kann ihn nur, wer nicht weniger schreiben darf.
 * Für die Primarverwaltung gilt stattdessen die Ausnahme nach RS9: Sie liefert alle Gruppen.
 */
final class ImportGroups
{
    /** @var array<string, array{label: string, ability: string, elevated: bool, fields: list<string>}> */
    private const GROUPS = [
        'languages' => ['label' => 'Sprache', 'ability' => 'student_languages.write_protected', 'elevated' => true,
            'fields' => ['first_language_code', 'colloquial_language']],
        'origins' => ['label' => 'Herkunft', 'ability' => 'student_origins.write_protected', 'elevated' => true,
            'fields' => ['nationality_code', 'place_of_origin', 'origin_country']],
        'social_security_number' => ['label' => 'AHV-Nummer', 'ability' => 'transition_students.write_ahv_sensitive', 'elevated' => false,
            'fields' => ['social_security_number']],
        // K5: importieren dürfen Sekretariat und Administration, lesen nur das Sekretariat (1432), in der Liste der Schulgemeinde auch die Administration (U187)
        'special_details' => ['label' => 'Besondere Angaben', 'ability' => 'transition_students.write_special_details', 'elevated' => false,
            'fields' => ['isr', 'religion', 'complaints', 'allergies', 'medication', 'remarks', 'diet', 'no_pork', 'food_allergies', 'diet_remarks']],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::GROUPS);
    }

    /** @return list<string> Gruppen, die diese Person nicht schreiben darf (still, ohne Eintrag im Protokoll) */
    public static function denied(User $user): array
    {
        return array_keys(array_filter(self::GROUPS, fn (array $group): bool => ! AccountRights::has($user, $group['ability'])));
    }

    /**
     * @param  list<string>  $groups
     * @return list<string> Felder dieser Gruppen
     */
    public static function fields(array $groups): array
    {
        return array_merge(...array_values(array_map(fn (array $group): array => $group['fields'], array_intersect_key(self::GROUPS, array_flip($groups)))));
    }

    /**
     * @param  list<string>  $groups
     * @return list<string>
     */
    public static function labels(array $groups): array
    {
        return array_column(array_intersect_key(self::GROUPS, array_flip($groups)), 'label');
    }

    /**
     * Importiert diese Person besondere Angaben, ohne sie ansehen zu dürfen (1432)? Dann zeigt die Vorschau nichts, was je
     * Kind darauf schliessen lässt.
     */
    public static function blind(User $user): bool
    {
        return ! AccountRights::has($user, 'transition_students.read_special_details');
    }

    /**
     * Spalten, die nach ihrem Namen oder dem Profil der Gemeinde besondere Angaben enthalten.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $profile
     * @return list<int>
     */
    public static function specialColumns(array $headers, ?array $profile): array
    {
        $special = array_flip(self::fields(['special_details']));
        $known = array_map(ImportFields::normalize(...), array_values(array_intersect_key($profile ?? [], $special)));

        return array_keys(array_filter($headers, fn (string $header): bool => in_array(ImportFields::normalize($header), $known, true)
            || array_filter(array_intersect_key(ImportFields::suggest([$header], null), $special), fn (?int $match): bool => $match !== null) !== []));
    }

    /** Darf diese Person den Lauf weiterführen? Er kann Angaben einer Gruppe enthalten, die ihr fehlt. */
    public static function mayContinue(User $user, ImportRun $run): bool
    {
        return array_diff(self::denied($user), $run->denied_groups ?? []) === [];
    }

    /** @return list<string> Gruppen, für die der Lauf eine Spalte zugeordnet hat */
    public static function mapped(ImportRun $run): array
    {
        return array_keys(array_filter(self::GROUPS, fn (array $group): bool => array_intersect($group['fields'], array_keys($run->column_map ?? [])) !== []));
    }

    /**
     * Schreiben festhalten, bevor etwas übernommen wird: je zugeordnete Gruppe ein Zugriff mit dem Lauf als Datensatz (die
     * Kinder entstehen erst danach und tragen ihn). Lässt er sich nicht festhalten, wird nichts übernommen (1359).
     */
    public static function authorizeWrite(User $user, ImportRun $run): void
    {
        foreach (self::mapped($run) as $key) {
            $group = self::GROUPS[$key];
            abort_unless(AccountRights::grantedOrFail($user, $group['ability'], $group['elevated'] ? [$run->id] : null), 403);
        }
    }
}
