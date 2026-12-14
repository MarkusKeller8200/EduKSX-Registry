<?php

namespace App\Transition\Delivery;

use App\Support\RegistrySettings;

/**
 * Einladungstext an die Schulverwaltung einer Primarschulgemeinde (#157): Vorlage aus Administration › Mail -
 * Kommunikation › Vorlagen (#315),
 * vor dem Versand bearbeitbar. Platzhalter in geschweiften Klammern werden beim Versand ersetzt. Den Zugang (Link,
 * Gültigkeit, Hinweis «nicht weiterleiten») setzt Registry immer selbst ein: an der Stelle von {zugang} oder, fehlt
 * der Platzhalter, am Schluss. So lässt sich der Link weder entfernen noch durch einen anderen ersetzen.
 * Der bearbeitete Text wird nicht gespeichert; er steht nur in der verschlüsselten Mail in der Warteschlange.
 */
final class InvitationText
{
    public const MAX_SUBJECT = 150;

    public const MAX_TEXT = 4000;

    /** {kontakt} … {email_schule} aus «Kontakt und Anschrift Sekundarschule» (#314); ohne {website} (Auflage 1203). */
    public const PLACEHOLDERS = ['name', 'gemeinde', 'schule', 'einschulung', 'frist', 'kontakt', 'kontaktstelle', 'strasse', 'plz_ort', 'adresse', 'telefon', 'email_schule', 'zugang', 'signatur'];

    public const DEFAULT_SUBJECT = 'Einladung: Liste der 6. Klassen bis {frist} ({gemeinde})';

    public const DEFAULT_TEXT = <<<'TXT'
Guten Tag {name}

Die Schulverwaltung der {schule} bereitet den Übertritt in die Sekundarschule vor. Wir bitten Sie, für «{einschulung}» die Liste der 6. Klassen der Primarschulgemeinde {gemeinde} bis {frist} hochzuladen (Schülerinnen und Schüler, Erziehungsberechtigte, Klassenlehrpersonen mit E-Mail-Adresse und Klassenbezeichnung).

Sie arbeiten dafür mit einem persönlichen Konto. Es bleibt bestehen, so liefern Sie die Liste auch in den kommenden Jahren.

{zugang}

Bei Fragen: {kontakt}

Freundliche Grüsse
{signatur}
TXT;

    /**
     * Vorlage aus den Einstellungen: [Betreff, Text].
     *
     * @return array{0: string, 1: string}
     */
    public static function template(): array
    {
        return RegistrySettings::invitationTemplate();
    }

    /**
     * Platzhalter ersetzen. Unbekannte Klammern bleiben stehen; `$access` ersetzt {zugang} bzw. folgt am Schluss.
     *
     * @param  array<string, string>  $values  ohne «zugang»
     */
    public static function render(string $text, array $values, string $access): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (! str_contains($text, '{zugang}')) {
            $text = rtrim($text)."\n\n{zugang}";
        }
        // Zugang zuerst durch eine Marke ersetzen: ein Wert mit «{zugang}» (z. B. im Namen) kann den Link nicht verschieben
        $mark = "\u{E000}";
        $text = str_replace([$mark, '{zugang}'], ['', $mark], $text);
        $replace = [];
        foreach ($values as $key => $value) {
            $replace['{'.$key.'}'] = str_replace($mark, '', $value);
        }
        $parts = explode($mark, strtr($text, $replace));
        $first = array_shift($parts);

        return trim($first.$access.implode('', $parts));
    }

    /**
     * Betreff: eine Zeile, Platzhalter ersetzt, ohne Zugang.
     *
     * @param  array<string, string>  $values
     */
    public static function subject(string $subject, array $values): string
    {
        $subject = trim((string) preg_replace('/\s+/', ' ', $subject));
        $replace = [];
        foreach ($values as $key => $value) {
            $replace['{'.$key.'}'] = $value;
        }
        $replace['{zugang}'] = '';

        return mb_substr(trim(strtr($subject, $replace)), 0, 200);
    }
}
