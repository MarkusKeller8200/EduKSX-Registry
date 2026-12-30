<?php

namespace App\Transition;

use App\Models\TransitionGuardian;
use App\Transition\Delivery\DeliveryFields;
use Illuminate\Validation\ValidationException;

/**
 * Dieselbe Person steht bei einem Kind nur einmal (#937, Auflage 2238): Ein zweiter Eintrag hätte eigene Rechte, und Vermerke am ersten gälten
 * für ihn nicht. Verglichen werden Name und Vorname ohne Schreibweise und Reihenfolge, bei einer eingeschränkten Person auch die E-Mail-Adresse.
 */
final class GuardianTwins
{
    /** Ohne Hinweis auf eine Einschränkung: Die Primarschule sieht Angaben der Sekundarschule nicht. */
    public const MESSAGE = 'Diese Person ist bei diesem Kind schon erfasst. Ändern Sie den bestehenden Eintrag; ist er hier nicht sichtbar, hilft die Schulverwaltung der Sekundarschule.';

    /**
     * Nach dem Speichern in derselben Transaktion aufrufen.
     *
     * @param  list<string>  $touched  IDs der eben angelegten oder umbenannten Personen; ein älterer Bestand sperrt das Speichern nicht
     * @param  bool  $ownOnly  Primarschule: Kontaktangaben, die sie nicht sieht, nicht vergleichen
     *
     * @throws ValidationException
     */
    public static function assertNone(string $studentId, array $touched, string $key, bool $ownOnly = false): void
    {
        if ($touched === []) {
            return;
        }
        $all = TransitionGuardian::query()->with('student')->where('transition_student_id', $studentId)->get();
        foreach ($all as $new) {
            foreach ($all as $other) {
                if (in_array($new->id, $touched, true) && $new->id !== $other->id && (self::name($new) === self::name($other) || self::restrictedEmail($new, $other, $ownOnly))) {
                    throw ValidationException::withMessages([$key => self::MESSAGE]);
                }
            }
        }
    }

    private static function name(TransitionGuardian $guardian): string
    {
        $parts = [NameKey::normalize($guardian->last_name), NameKey::normalize((string) $guardian->first_name)];
        sort($parts);

        return implode('|', $parts);
    }

    private static function restrictedEmail(TransitionGuardian $new, TransitionGuardian $other, bool $ownOnly): bool
    {
        $email = mb_strtolower(trim((string) $new->email));

        return $email !== '' && ! $other->parental() && $email === mb_strtolower(trim((string) $other->email))
            && ! ($ownOnly && array_intersect(['email', 'authority'], DeliveryFields::hidden($other)) !== []);
    }
}
