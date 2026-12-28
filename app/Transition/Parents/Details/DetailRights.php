<?php

namespace App\Transition\Parents\Details;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ContactProtection;

/**
 * Wer sieht und meldet was unter «Angaben» (#841, U121, Auflagen 737, 738, 751, 2213, 2214)? Einzige Stelle für Anzeige und Meldung:
 *
 * - Personalien des Kindes: jede erziehungsberechtigte Person mit Brief; die AHV-Nummer nie, nur nachtragen, wenn sie fehlt.
 * - Adresse, Kontakt, Notfallkontakte und Schulort des Kindes: nur bei gleicher Adresse laut Gemeindeliste oder nach Prüfung durch
 *   das Sekretariat, nie bei Schutz. «Sorgeberechtigt» öffnet nichts.
 * - Eigene Angaben: nur die Person selbst.
 * - Andere Person: Vorname, Name und E-Mail-Adresse, wenn sie es freigibt oder am gleichen Ort wohnt, nie bei Schutz.
 * - Ohne Brief (#745): nur die Felder aus {@see LoginWithoutLetter::FIELDS}.
 */
final class DetailRights
{
    public readonly bool $limited;

    /** Adresse, Kontakt, Notfallkontakte und Schulort des Kindes sichtbar */
    public readonly bool $home;

    private readonly bool $protected;

    public function __construct(private readonly ParentAccess $access)
    {
        $this->limited = LoginWithoutLetter::applies($access);
        $this->protected = $this->limited || ContactProtection::applies($access->student);
        $this->home = ! $this->protected && ChildAddress::visibleTo($access->guardian, $access->student);
    }

    /** Darf die Person zu diesem Feld etwas melden (und sieht sie es darum)? */
    public function allows(string $target, string $field): bool
    {
        if ($this->limited) {
            return in_array($field, LoginWithoutLetter::FIELDS[$target] ?? [], true);
        }

        return match (DetailFields::area($target, $field)) {
            null => false,
            DetailFields::CONTACT, DetailFields::EMERGENCY => $this->home,
            default => $field !== DetailFields::SOCIAL_SECURITY_NUMBER || $this->access->student->social_security_number === null,
        };
    }

    public function otherVisible(TransitionGuardian $other): bool
    {
        if ($this->protected) {
            return false;
        }

        return self::sameHome($this->access->guardian, $other)
            || ParentAccess::query()->where('transition_guardian_id', $other->id)->whereNotNull('contact_shared_at')->exists();
    }

    /** Wohnen beide laut Gemeindeliste an der gleichen Adresse (Entscheid Projektverantwortliche:r vom 28.12.2026)? */
    private static function sameHome(TransitionGuardian $one, TransitionGuardian $two): bool
    {
        $key = fn (TransitionGuardian $g): string => ChildAddress::key(((array) $g->details)['street_address'] ?? null, ((array) $g->details)['postal_code'] ?? null);

        return $key($one) !== '' && $key($one) === $key($two);
    }
}
