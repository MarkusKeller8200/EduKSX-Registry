<?php

namespace App\Transition\Import;

/**
 * Namen → Codes für Nationalität (ISO 3166 Alpha-2) und Erstsprache (ISO 639) beim Import (#159 Teil B, BISTA). Die
 * Gemeindelisten liefern Namen auf Deutsch («Schweiz», «Deutsch»); ein Name ohne Eintrag bleibt als Text erhalten und
 * wird mit «Code nicht erkannt» gemeldet. Vergleich mit normalisierten Namen (ImportFields::normalize). Keine Werte aus
 * echten Listen: die Einträge sind allgemeine Länder- und Sprachnamen.
 */
final class CodeLists
{
    /** Länder und Nationalitäten (Land, Adjektiv, englisch). */
    private const COUNTRIES = [
        'CH' => ['schweiz', 'schweizer', 'schweizerin', 'switzerland', 'ch', 'swiss'],
        'DE' => ['deutschland', 'deutsch', 'deutsche', 'germany'],
        'AT' => ['oesterreich', 'oesterreichisch', 'austria'],
        'IT' => ['italien', 'italienisch', 'italy'],
        'FR' => ['frankreich', 'franzoesisch', 'france'],
        'LI' => ['liechtenstein'],
        'PT' => ['portugal', 'portugiesisch'],
        'ES' => ['spanien', 'spanisch', 'spain'],
        'XK' => ['kosovo', 'kosovarisch'],
        'AL' => ['albanien', 'albanisch', 'albania'],
        'MK' => ['nordmazedonien', 'mazedonien', 'nordmazedonisch', 'mazedonisch'],
        'RS' => ['serbien', 'serbisch', 'serbia'],
        'BA' => ['bosnienundherzegowina', 'bosnienherzegowina', 'bosnien', 'bosnisch'],
        'HR' => ['kroatien', 'kroatisch', 'croatia'],
        'ME' => ['montenegro', 'montenegrinisch'],
        'SI' => ['slowenien', 'slowenisch'],
        'TR' => ['tuerkei', 'tuerkisch', 'turkey', 'tuerkiye'],
        'GR' => ['griechenland', 'griechisch'],
        'GB' => ['vereinigtekoenigreich', 'grossbritannien', 'britisch', 'unitedkingdom', 'england'],
        'IE' => ['irland', 'irisch'],
        'NL' => ['niederlande', 'niederlaendisch', 'holland'],
        'BE' => ['belgien', 'belgisch'],
        'LU' => ['luxemburg', 'luxemburgisch'],
        'DK' => ['daenemark', 'daenisch'],
        'SE' => ['schweden', 'schwedisch'],
        'NO' => ['norwegen', 'norwegisch'],
        'FI' => ['finnland', 'finnisch'],
        'PL' => ['polen', 'polnisch'],
        'CZ' => ['tschechien', 'tschechisch', 'tschechischerepublik'],
        'SK' => ['slowakei', 'slowakisch'],
        'HU' => ['ungarn', 'ungarisch'],
        'RO' => ['rumaenien', 'rumaenisch'],
        'BG' => ['bulgarien', 'bulgarisch'],
        'UA' => ['ukraine', 'ukrainisch'],
        'RU' => ['russland', 'russisch', 'russischefoederation'],
        'BY' => ['belarus', 'weissrussland', 'belarussisch'],
        'MD' => ['moldau', 'moldawien', 'moldauisch'],
        'GE' => ['georgien', 'georgisch'],
        'AM' => ['armenien', 'armenisch'],
        'SY' => ['syrien', 'syrisch'],
        'IQ' => ['irak', 'irakisch'],
        'IR' => ['iran', 'iranisch'],
        'AF' => ['afghanistan', 'afghanisch'],
        'LB' => ['libanon', 'libanesisch'],
        'IL' => ['israel', 'israelisch'],
        'EG' => ['aegypten', 'aegyptisch'],
        'MA' => ['marokko', 'marokkanisch'],
        'DZ' => ['algerien', 'algerisch'],
        'TN' => ['tunesien', 'tunesisch'],
        'ER' => ['eritrea', 'eritreisch'],
        'ET' => ['aethiopien', 'aethiopisch'],
        'SO' => ['somalia', 'somalisch'],
        'NG' => ['nigeria', 'nigerianisch'],
        'CM' => ['kamerun', 'kamerunisch'],
        'CD' => ['kongo', 'demokratischerepublikkongo', 'kongolesisch'],
        'AO' => ['angola', 'angolanisch'],
        'ZA' => ['suedafrika', 'suedafrikanisch'],
        'IN' => ['indien', 'indisch'],
        'PK' => ['pakistan', 'pakistanisch'],
        'LK' => ['srilanka', 'srilankisch'],
        'BD' => ['bangladesch'],
        'NP' => ['nepal', 'nepalesisch'],
        'TH' => ['thailand', 'thailaendisch'],
        'VN' => ['vietnam', 'vietnamesisch'],
        'PH' => ['philippinen', 'philippinisch'],
        'CN' => ['china', 'chinesisch'],
        'JP' => ['japan', 'japanisch'],
        'KR' => ['suedkorea', 'koreanisch', 'korea'],
        'US' => ['vereinigtestaaten', 'usa', 'amerikanisch', 'unitedstates'],
        'CA' => ['kanada', 'kanadisch'],
        'BR' => ['brasilien', 'brasilianisch'],
        'AR' => ['argentinien', 'argentinisch'],
        'CL' => ['chile', 'chilenisch'],
        'CO' => ['kolumbien', 'kolumbianisch'],
        'PE' => ['peru', 'peruanisch'],
        'EC' => ['ecuador', 'ecuadorianisch'],
        'DO' => ['dominikanischerepublik', 'dominikanisch'],
        'CU' => ['kuba', 'kubanisch'],
        'MX' => ['mexiko', 'mexikanisch'],
        'AU' => ['australien', 'australisch'],
    ];

    /** Sprachen (deutscher Name, Adjektiv). */
    private const LANGUAGES = [
        'de' => ['deutsch', 'schweizerdeutsch', 'mundart', 'hochdeutsch', 'german'],
        'fr' => ['franzoesisch', 'french'],
        'it' => ['italienisch', 'italian'],
        'rm' => ['raetoromanisch', 'romanisch', 'rumantsch'],
        'en' => ['englisch', 'english'],
        'pt' => ['portugiesisch'],
        'es' => ['spanisch'],
        'sq' => ['albanisch'],
        'sr' => ['serbisch'],
        'hr' => ['kroatisch'],
        'bs' => ['bosnisch'],
        'sh' => ['serbokroatisch', 'bosnischkroatischserbisch', 'bks'],
        'mk' => ['mazedonisch', 'nordmazedonisch'],
        'sl' => ['slowenisch'],
        'tr' => ['tuerkisch'],
        'ku' => ['kurdisch'],
        'el' => ['griechisch'],
        'nl' => ['niederlaendisch', 'hollaendisch'],
        'da' => ['daenisch'],
        'sv' => ['schwedisch'],
        'no' => ['norwegisch'],
        'fi' => ['finnisch'],
        'pl' => ['polnisch'],
        'cs' => ['tschechisch'],
        'sk' => ['slowakisch'],
        'hu' => ['ungarisch'],
        'ro' => ['rumaenisch'],
        'bg' => ['bulgarisch'],
        'uk' => ['ukrainisch'],
        'ru' => ['russisch'],
        'ka' => ['georgisch'],
        'hy' => ['armenisch'],
        'ar' => ['arabisch'],
        'fa' => ['persisch', 'farsi', 'dari'],
        'ps' => ['paschtu', 'paschto', 'pashto'],
        'he' => ['hebraeisch'],
        'ti' => ['tigrinya', 'tigrinisch'],
        'am' => ['amharisch'],
        'so' => ['somali', 'somalisch'],
        'sw' => ['swahili', 'suaheli'],
        'ta' => ['tamil', 'tamilisch'],
        'hi' => ['hindi'],
        'ur' => ['urdu'],
        'bn' => ['bengali', 'bengalisch'],
        'ne' => ['nepali', 'nepalesisch'],
        'th' => ['thai', 'thailaendisch'],
        'vi' => ['vietnamesisch'],
        'tl' => ['tagalog', 'filipino'],
        'zh' => ['chinesisch', 'mandarin', 'kantonesisch'],
        'ja' => ['japanisch'],
        'ko' => ['koreanisch'],
    ];

    public static function country(string $value): ?string
    {
        if (preg_match('/^[A-Za-z]{2}$/', trim($value)) === 1) {
            return strtoupper(trim($value));
        }

        return self::lookup(self::COUNTRIES, $value);
    }

    public static function language(string $value): ?string
    {
        if (preg_match('/^[A-Za-z]{2,3}$/', trim($value)) === 1 && self::lookup(self::LANGUAGES, $value) === null) {
            return strtolower(trim($value));
        }

        return self::lookup(self::LANGUAGES, $value);
    }

    /** @param  array<string, list<string>>  $list */
    private static function lookup(array $list, string $value): ?string
    {
        $normalized = ImportFields::normalize($value);
        if ($normalized === '') {
            return null;
        }
        foreach ($list as $code => $names) {
            if (in_array($normalized, $names, true)) {
                return $code;
            }
        }

        return null;
    }
}
