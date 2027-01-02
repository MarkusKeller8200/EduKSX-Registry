<?php

namespace App\Transition\Parents\Details;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ContactProtection;
use App\Transition\SocialSecurityNumbers;

/**
 * Wer sieht und meldet was unter «Angaben» (#841, U121, Auflagen 737, 738, 751, 2213, 2214)? Einzige Stelle für Anzeige und Meldung:
 *
 * - Personalien des Kindes: jede erziehungsberechtigte Person mit Brief; die AHV-Nummer nie, nur nachtragen, wenn sie fehlt.
 * - Adresse, Kontakt, Notfallkontakte und Schulort des Kindes: nur bei gleicher Adresse laut Gemeindeliste oder nach Prüfung durch
 *   das Sekretariat, nie bei Schutz. «Sorgeberechtigt» öffnet nichts.
 * - Strasse, PLZ und Ort allein: nur zum Lesen mit dem Haken der Schulverwaltung Primar ({@see AddressRelease}). Fehlt die Adresse des
 *   Kindes, darf die Person ihre eigene vorschlagen.
 * - Schule und Unterricht: nur Anzeige, das prüft die Klassenlehrperson (#874).
 * - Eigene Angaben: nur die Person selbst.
 * - Andere Person: Vorname, Name und E-Mail-Adresse, wenn sie es freigibt oder am gleichen Ort wohnt, nie bei Schutz.
 * - Ohne Brief (#1046): gleiche Sicht; Adresse, Telefon, E-Mail und Notfallkontakte lassen sich nicht melden ({@see LoginWithoutLetter::FIXED}).
 */
final class DetailRights
{
    public const ADDRESS = ['street_address', 'postal_code', 'locality'];

    /** ohne Brief: gleiche Sicht, aber Kontaktangaben nur zum Lesen */
    public readonly bool $limited;

    /** Adresse, Kontakt, Notfallkontakte und Schulort des Kindes sichtbar */
    public readonly bool $home;

    /** Haken der Schulverwaltung Primar (#874, Auflage 2229): nur Strasse, PLZ und Ort des Kindes, nur lesen */
    public readonly bool $released;

    /** Adresse des Kindes fehlt, die eigene ist erfasst: Die Person darf sie vorschlagen */
    public readonly bool $address;

    /** nur informationsberechtigt (#877): sieht das Gleiche, meldet aber nichts */
    public readonly bool $readOnly;

    /** geschützte Kontaktangaben (Auflagen 2214, 2242) */
    public readonly bool $protected;

    public function __construct(private readonly ParentAccess $access)
    {
        $this->readOnly = ! $access->guardian->parental();
        $this->limited = LoginWithoutLetter::applies($access);
        $this->protected = ContactProtection::applies($access->student);
        $this->home = ! $this->protected && ChildAddress::visibleTo($access->guardian, $access->student);
        $this->address = ! $this->limited && ! $this->protected && ! $this->home && ChildAddress::missing($access->guardian, $access->student);
        $this->released = ! $this->protected && ! $this->home && ! $this->address && $access->guardian->address_released_at !== null;
    }

    /** Darf die Person zu diesem Feld etwas melden (und sieht sie es darum)? */
    public function allows(string $target, string $field): bool
    {
        return ! $this->readOnly && $this->visible($target, $field) && ! ($this->limited && self::contact($target, $field));
    }

    /** Kontaktangaben der Person oder Bereiche «Adresse und Kontakt» und «Notfallkontakte» des Kindes */
    private static function contact(string $target, string $field): bool
    {
        return $target === DetailFields::GUARDIAN ? in_array($field, LoginWithoutLetter::FIXED, true)
            : in_array(DetailFields::area($target, $field), [DetailFields::CONTACT, DetailFields::EMERGENCY], true);
    }

    private function visible(string $target, string $field): bool
    {
        return match (DetailFields::area($target, $field)) {
            null => false,
            // Schule und Unterricht prüft die Klassenlehrperson
            DetailFields::SCHOOL => false,
            DetailFields::CONTACT, DetailFields::EMERGENCY => $this->home,
            default => $field !== DetailFields::SOCIAL_SECURITY_NUMBER || (SocialSecurityNumbers::enabled() && ! SocialSecurityNumbers::answered($this->access->student)),
        };
    }

    /** Zeigt die Seite dieses Feld, auch wenn die Person nichts dazu melden darf? */
    public function shows(string $target, string $field): bool
    {
        return $this->visible($target, $field)
            || ($target === DetailFields::STUDENT && ($this->released || $this->address) && in_array($field, self::ADDRESS, true));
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
