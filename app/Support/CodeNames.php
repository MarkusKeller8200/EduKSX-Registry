<?php

namespace App\Support;

/**
 * Deutsche Namen zu den Kürzeln von Nationalität (ISO 3166-1) und Erstsprache (ISO 639) auf gedruckten Blättern (#825). PHP läuft
 * ohne die Erweiterung intl; darum eine kurze Liste der häufigen Werte. Unbekannte Kürzel bleiben, wie sie erfasst sind.
 */
final class CodeNames
{
    private const COUNTRIES = [
        'AF' => 'Afghanistan', 'AL' => 'Albanien', 'AR' => 'Argentinien', 'AT' => 'Österreich', 'AU' => 'Australien', 'BA' => 'Bosnien und Herzegowina',
        'BD' => 'Bangladesch', 'BE' => 'Belgien', 'BG' => 'Bulgarien', 'BR' => 'Brasilien', 'BY' => 'Belarus', 'CA' => 'Kanada', 'CD' => 'DR Kongo',
        'CH' => 'Schweiz', 'CL' => 'Chile', 'CM' => 'Kamerun', 'CN' => 'China', 'CO' => 'Kolumbien', 'CU' => 'Kuba', 'CZ' => 'Tschechien',
        'DE' => 'Deutschland', 'DK' => 'Dänemark', 'DO' => 'Dominikanische Republik', 'DZ' => 'Algerien', 'EC' => 'Ecuador', 'EE' => 'Estland',
        'EG' => 'Ägypten', 'ER' => 'Eritrea', 'ES' => 'Spanien', 'ET' => 'Äthiopien', 'FI' => 'Finnland', 'FR' => 'Frankreich', 'GB' => 'Vereinigtes Königreich',
        'GE' => 'Georgien', 'GH' => 'Ghana', 'GR' => 'Griechenland', 'HR' => 'Kroatien', 'HU' => 'Ungarn', 'ID' => 'Indonesien', 'IE' => 'Irland',
        'IL' => 'Israel', 'IN' => 'Indien', 'IQ' => 'Irak', 'IR' => 'Iran', 'IS' => 'Island', 'IT' => 'Italien', 'JO' => 'Jordanien', 'JP' => 'Japan',
        'KE' => 'Kenia', 'KH' => 'Kambodscha', 'KR' => 'Südkorea', 'KZ' => 'Kasachstan', 'LB' => 'Libanon', 'LI' => 'Liechtenstein', 'LK' => 'Sri Lanka',
        'LT' => 'Litauen', 'LU' => 'Luxemburg', 'LV' => 'Lettland', 'LY' => 'Libyen', 'MA' => 'Marokko', 'MD' => 'Moldau', 'ME' => 'Montenegro',
        'MK' => 'Nordmazedonien', 'MN' => 'Mongolei', 'MX' => 'Mexiko', 'MY' => 'Malaysia', 'NG' => 'Nigeria', 'NL' => 'Niederlande', 'NO' => 'Norwegen',
        'NP' => 'Nepal', 'NZ' => 'Neuseeland', 'PE' => 'Peru', 'PH' => 'Philippinen', 'PK' => 'Pakistan', 'PL' => 'Polen', 'PS' => 'Palästina',
        'PT' => 'Portugal', 'RO' => 'Rumänien', 'RS' => 'Serbien', 'RU' => 'Russland', 'SA' => 'Saudi-Arabien', 'SD' => 'Sudan', 'SE' => 'Schweden',
        'SI' => 'Slowenien', 'SK' => 'Slowakei', 'SN' => 'Senegal', 'SO' => 'Somalia', 'SY' => 'Syrien', 'TH' => 'Thailand', 'TN' => 'Tunesien',
        'TR' => 'Türkei', 'UA' => 'Ukraine', 'US' => 'Vereinigte Staaten', 'VE' => 'Venezuela', 'VN' => 'Vietnam', 'XK' => 'Kosovo', 'ZA' => 'Südafrika',
    ];

    private const LANGUAGES = [
        'am' => 'Amharisch', 'ar' => 'Arabisch', 'bg' => 'Bulgarisch', 'bn' => 'Bengalisch', 'bs' => 'Bosnisch', 'ca' => 'Katalanisch', 'cs' => 'Tschechisch',
        'da' => 'Dänisch', 'de' => 'Deutsch', 'gsw' => 'Schweizerdeutsch', 'el' => 'Griechisch', 'en' => 'Englisch', 'es' => 'Spanisch', 'et' => 'Estnisch',
        'fa' => 'Persisch', 'fi' => 'Finnisch', 'fr' => 'Französisch', 'he' => 'Hebräisch', 'hi' => 'Hindi', 'hr' => 'Kroatisch', 'hu' => 'Ungarisch',
        'id' => 'Indonesisch', 'it' => 'Italienisch', 'ja' => 'Japanisch', 'ka' => 'Georgisch', 'km' => 'Khmer', 'ko' => 'Koreanisch', 'ku' => 'Kurdisch',
        'lt' => 'Litauisch', 'lv' => 'Lettisch', 'mk' => 'Mazedonisch', 'mn' => 'Mongolisch', 'nl' => 'Niederländisch', 'no' => 'Norwegisch', 'pl' => 'Polnisch',
        'ps' => 'Paschtu', 'pt' => 'Portugiesisch', 'rm' => 'Rätoromanisch', 'ro' => 'Rumänisch', 'ru' => 'Russisch', 'si' => 'Singhalesisch', 'sk' => 'Slowakisch',
        'sl' => 'Slowenisch', 'so' => 'Somali', 'sq' => 'Albanisch', 'sr' => 'Serbisch', 'sv' => 'Schwedisch', 'sw' => 'Suaheli', 'ta' => 'Tamil',
        'th' => 'Thailändisch', 'ti' => 'Tigrinya', 'tl' => 'Tagalog', 'tr' => 'Türkisch', 'uk' => 'Ukrainisch', 'ur' => 'Urdu', 'vi' => 'Vietnamesisch', 'zh' => 'Chinesisch',
    ];

    /** @return list<string> Vorschläge für die Eingabe */
    public static function countries(): array
    {
        return array_values(self::COUNTRIES);
    }

    /** @return list<string> Vorschläge für die Eingabe */
    public static function languages(): array
    {
        return array_values(self::LANGUAGES);
    }

    public static function country(?string $code): ?string
    {
        return $code === null ? null : (self::COUNTRIES[strtoupper(trim($code))] ?? $code);
    }

    public static function language(?string $code): ?string
    {
        return $code === null ? null : (self::LANGUAGES[strtolower(trim($code))] ?? $code);
    }
}
