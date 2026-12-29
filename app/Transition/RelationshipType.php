<?php

namespace App\Transition;

/** Beziehung einer erfassten Person zum Kind; ob sie erziehungsberechtigt ist, sagt {@see GuardianAuthority} (#877). */
enum RelationshipType: string
{
    case Mother = 'mother';
    case Father = 'father';
    case FosterMother = 'foster_mother';
    case FosterFather = 'foster_father';
    case FathersPartnerFemale = 'fathers_partner_f';
    case MothersPartnerMale = 'mothers_partner_m';
    case MothersPartnerFemale = 'mothers_partner_f';
    case FathersPartnerMale = 'fathers_partner_m';
    /** andere Beziehung, zum Beispiel eine Beistandschaft: erfassen Verwaltung und Import, Eltern wählen sie nicht */
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::Mother => 'Mutter',
            self::Father => 'Vater',
            self::FosterMother => 'Pflegemutter',
            self::FosterFather => 'Pflegevater',
            self::FathersPartnerFemale => 'Partnerin des Vaters',
            self::MothersPartnerMale => 'Partner der Mutter',
            self::MothersPartnerFemale => 'Partnerin der Mutter',
            self::FathersPartnerMale => 'Partner des Vaters',
            self::Guardian => 'Erziehungsberechtigte Person',
        };
    }

    /** Für die Anrede, wenn das Geschlecht nicht erfasst ist */
    public function gender(): ?string
    {
        return match ($this) {
            self::Mother, self::FosterMother, self::FathersPartnerFemale, self::MothersPartnerFemale => 'female',
            self::Father, self::FosterFather, self::MothersPartnerMale, self::FathersPartnerMale => 'male',
            self::Guardian => null,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }

    /** @return list<array{value: string, label: string}> Auswahl der Eltern */
    public static function parentOptions(): array
    {
        return array_values(array_filter(self::options(), fn (array $option): bool => $option['value'] !== self::Guardian->value));
    }
}
