<?php

namespace App\Mail\Templates;

use App\Models\SendingMunicipality;
use Throwable;

/**
 * Signaturen der Mails (#315, Entscheid Markus 14.12.2026): Die Schulverwaltung Sek signiert ihre Einladungen an die
 * Schulverwaltungen Primar und alle Mails ohne Schulgemeinde. Mails zu einer Schulgemeinde (an Klassenlehrpersonen und
 * Eltern) tragen die Signatur der Schulverwaltung Primar dieser Gemeinde (`sending_municipalities.mail_signature`,
 * gepflegt unter Primar › Gemeinde). Fehlt sie, gilt die Signatur der Sek.
 *
 * Eine Signatur enthält nur Funktionsangaben (Stelle, Adresse, Telefon, Funktionsadresse), keine Angaben zu Kindern.
 */
final class MailSignatures
{
    public const MAX = 1000;

    /**
     * Gemeinde, deren eigene Signatur eine Vorlage mit Signatur «municipality» trägt; null = die Sek unterschreibt. Ihr gehört
     * auch das Logo unter der Signatur (#812).
     */
    public static function signer(SendingMunicipality|string|null $municipality, string $templateKey): ?SendingMunicipality
    {
        if ((MailTemplateCatalog::get($templateKey)['signature'] ?? null) !== 'municipality' || $municipality === null || $municipality === '') {
            return null;
        }
        if (is_string($municipality)) {
            try {
                // ID stammt aus dem Datensatz der Mail (gleiche Organisation); in Aufträgen ohne Kontext der Organisation
                $municipality = SendingMunicipality::query()->acrossOrganizations()->find($municipality);
            } catch (Throwable) {
                return null;   // ohne Gemeinde: Signatur der Sek
            }
        }

        return $municipality instanceof SendingMunicipality && trim((string) $municipality->mail_signature) !== '' ? $municipality : null;
    }

    /** Signatur bereinigen: Zeilenenden, Leerzeichen am Zeilenende, höchstens eine Leerzeile, Länge. */
    public static function clean(?string $signature): ?string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $signature));
        $text = (string) preg_replace("/[ \t]+\n/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return $text === '' ? null : mb_substr($text, 0, self::MAX);
    }
}
