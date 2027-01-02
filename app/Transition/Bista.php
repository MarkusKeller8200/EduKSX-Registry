<?php

namespace App\Transition;

use App\Models\TransitionStudent;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Support\Facades\DB;

/**
 * BISTA-Pflichtfelder je Kind (#159 Teil B, Plan 3.3b, Entscheid Markus 09.12.2026) als Bitmaske
 * transition_students.bista_missing_mask: gesetztes Bit = Feld fehlt. 0 = vollständig. Berechnet bei jedem Schreiben
 * des Kindes bzw. seiner Details (Variante A des Plans), nie aus der Anfrage.
 *
 * - AHV-Nummer mit falscher Prüfziffer zählt als fehlend (bleibt bis zur Korrektur offen).
 * - Geschlecht, Nationalität und Erstsprache zählen nur mit Code (Wortlaut ohne Code = fehlt).
 * - ISR «nein» zählt als gefüllt; es ersetzt keine anderen Felder (Entscheid 1). Leer = fehlt.
 */
final class Bista
{
    /** Feld → Bit; Reihenfolge wie in ImportFields::BISTA. */
    public const BITS = [
        'social_security_number' => 1,
        'family_name' => 2,
        'given_name' => 4,
        'gender' => 8,
        'born_on' => 16,
        'nationality_code' => 32,
        'first_language_code' => 64,
        'isr' => 128,
    ];

    public const ALL = 255;

    /**
     * @param  array<string, string|null>  $values  Werte im Klartext (fehlende Schlüssel = leer)
     */
    public static function mask(array $values): int
    {
        $mask = 0;
        foreach (self::BITS as $field => $bit) {
            $value = $values[$field] ?? null;
            $filled = $value !== null && trim($value) !== '';
            if ($filled && $field === 'social_security_number') {
                $filled = SocialSecurityNumber::isValid($value);
            }
            if (! $filled) {
                $mask |= $bit;
            }
        }

        return $mask;
    }

    /**
     * Maske des Kindes aus seinen Spalten und den Details. Geschlecht und ISR zählen als gefüllt, wenn die
     * (verschlüsselte) Spalte nicht leer ist – der Import und die Eingabe speichern nur gültige Werte; so wird für die
     * Ampel nichts aus K5 entschlüsselt.
     */
    public static function forStudent(TransitionStudent $student): int
    {
        $details = $student->exists
            ? DB::table('transition_student_details')->where('transition_student_id', $student->id)->first(['gender', 'isr'])
            : null;

        return self::mask([
            'social_security_number' => $student->social_security_number,
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => $student->getAttribute('born_on') !== null ? 'gesetzt' : null,
            'nationality_code' => $student->nationality_code,
            'first_language_code' => $student->first_language_code,
            'gender' => $details?->gender !== null ? 'gesetzt' : null,
            // ohne Ja der Eltern gelöscht (#1081): Die Angabe fehlt dann nicht, die neue Schule erhebt sie selbst
            'isr' => $details?->isr !== null || $student->handover_erased_at !== null ? 'gesetzt' : null,
        ]);
    }

    /** Maske eines gespeicherten Kindes neu berechnen und ohne Modell-Ereignisse schreiben (nach Änderung der Details). */
    public static function refresh(string $studentId): void
    {
        $student = TransitionStudent::query()->find($studentId);
        if ($student instanceof TransitionStudent) {
            $mask = self::forStudent($student);
            if ($mask !== $student->bista_missing_mask) {
                TransitionStudent::query()->whereKey($studentId)->toBase()->update(['bista_missing_mask' => $mask]);
            }
        }
    }

    /**
     * Fehlende Felder, zu denen etwas erfasst ist, das nicht zählt (#904): eine AHV-Nummer mit falscher Prüfziffer. Liest nur, ob die
     * verschlüsselte Spalte gefüllt ist, und entschlüsselt nichts.
     *
     * @return list<string>
     */
    public static function invalid(TransitionStudent $student): array
    {
        return ($student->bista_missing_mask & self::BITS['social_security_number']) !== 0
            && ($student->getRawOriginal('social_security_number') ?? '') !== '' ? ['social_security_number'] : [];
    }

    /** @return list<string> fehlende Felder (Schlüssel wie ImportFields::BISTA) */
    public static function missing(int $mask): array
    {
        return array_keys(array_filter(self::BITS, fn (int $bit): bool => ($mask & $bit) !== 0));
    }
}
