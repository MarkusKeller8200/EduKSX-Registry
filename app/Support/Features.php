<?php

namespace App\Support;

/**
 * Bereiche, die in der Januar-Fassung ruhen (Inventar vom Dezember 2026, Abschnitt 6, Entscheid 8): Der Code bleibt,
 * der Bereich ist über einen Schalter fest abgeschaltet (Vorgabe aus) und für niemanden erreichbar – Adressen 404,
 * kein Menüpunkt, kein Schritt im Ablauf. Daten werden weder gelöscht noch verändert; Auskunft und Löschfristen lesen
 * die Tabellen weiter. Einschalten: Variable in der Server-Umgebung setzen.
 *
 * - class_assignment (`REGISTRY_CLASS_ASSIGNMENT`, #344): Kinder in Klassen der Sek einteilen, Stand der Einteilung,
 *   Klassenlisten. Schulhäuser, Schulleitungen, Klassen und die Regel Schulhäuser bleiben, weil Zweitgespräche und
 *   Wünsche sie brauchen.
 * - career (`REGISTRY_CAREER`, #345): Schullaufbahn mit Übernahme, Massnahmen und Löschvorschlag. Die Auskunft nach
 *   § 20 IDG liest die Tabellen weiter und bleibt erreichbar.
 * - escola_transfer (`REGISTRY_ESCOLA_TRANSFER`, #346): direkte Übertragung ins Escola-Dossier und Sammellauf. Die
 *   CSV-Dateien für CMI und Escola bleiben.
 * - escola_lists (`REGISTRY_ESCOLA_LISTS`, #896): Klassenlisten aus der Escola der Primarschule laden. Auch in der Demo aus,
 *   damit dort niemand sein echtes Escola-Passwort eingibt.
 * - delivery_lists (`REGISTRY_DELIVERY_LISTS`, #1031): Listen «Lernende» und «Personal» der Primarschulgemeinde. Aus, bis Rechtsgrundlage und
 *   Folgenabschätzung geklärt sind (#22, #45, Auflage 2707); ausgeschaltet löscht der tägliche Lauf den gelieferten Stand.
 * - delivery_lists_protected (`REGISTRY_DELIVERY_LISTS_PROTECTED`, #1031): in diesen Listen zusätzlich AHV-Nummer, Herkunft, Sprache und besondere
 *   Angaben sowie Excel-Dateien, je Konto zu zweit freigegeben. Wirkt nur mit delivery_lists; aus, bis #22 und #45 geklärt sind (Auflage 2733).
 *
 * Wege der Unterschrift (#347, Entscheid 1): Die Unterschrift auf Papier (Dokumentcode und Scan) gilt immer und lässt
 * sich nicht abschalten. Die beiden anderen Wege sind Optionen, einzeln einstellbar, Vorgabe aus:
 *
 * - deepsign (`REGISTRY_SIGNATURE_DEEPSIGN`): digitale Unterschrift über Deepsign versenden. Aus: kein Abschnitt, kein
 *   Versand, kein Hinweis; laufende Aufträge lassen sich weiterhin zurückziehen, signierte PDF bleiben lesbar.
 * - onsite_signature (`REGISTRY_SIGNATURE_ONSITE`): Unterschriftsfeld in der Anwendung (vor Ort am Gerät).
 */
final class Features
{
    public const CLASS_ASSIGNMENT = 'class_assignment';

    public const CAREER = 'career';

    public const ESCOLA_TRANSFER = 'escola_transfer';

    public const ESCOLA_LISTS = 'escola_lists';

    public const DELIVERY_LISTS = 'delivery_lists';

    public const DELIVERY_LISTS_PROTECTED = 'delivery_lists_protected';

    public const DEEPSIGN = 'deepsign';

    public const ONSITE_SIGNATURE = 'onsite_signature';

    /**
     * Rechte, die die Oberfläche bei ausgeschaltetem Bereich als «nein» erhält (kein Menüpunkt, keine Schaltfläche).
     * Das Gate bleibt unverändert, damit die Auskunft weiterhin alle Kategorien enthält.
     *
     * @var array<string, list<string>>
     */
    public const HIDDEN_ABILITIES = [
        self::CAREER => ['career_events.read', 'career_events.read_sensitive', 'career_events.write', 'career_events.admin', 'career_measures.read', 'career_measures.write', 'learners.delete'],
        self::ESCOLA_TRANSFER => ['escola_transfers.write'],
    ];

    public static function enabled(string $feature): bool
    {
        return config('registry.features.'.$feature) === true;
    }

    public static function classAssignment(): bool
    {
        return self::enabled(self::CLASS_ASSIGNMENT);
    }

    public static function career(): bool
    {
        return self::enabled(self::CAREER);
    }

    public static function escolaTransfer(): bool
    {
        return self::enabled(self::ESCOLA_TRANSFER);
    }

    public static function deliveryLists(): bool
    {
        return self::enabled(self::DELIVERY_LISTS);
    }

    /** Nur zusammen mit den Listen selbst (Auflage 2733). */
    public static function deliveryListsProtected(): bool
    {
        return self::deliveryLists() && self::enabled(self::DELIVERY_LISTS_PROTECTED);
    }

    public static function deepsign(): bool
    {
        return self::enabled(self::DEEPSIGN);
    }

    public static function onsiteSignature(): bool
    {
        return self::enabled(self::ONSITE_SIGNATURE);
    }

    /**
     * Rechte für die Oberfläche: bei ausgeschaltetem Bereich «nein».
     *
     * @param  array<string, bool>  $can
     * @return array<string, bool>
     */
    public static function hide(array $can): array
    {
        foreach (self::HIDDEN_ABILITIES as $feature => $abilities) {
            if (! self::enabled($feature)) {
                foreach ($abilities as $ability) {
                    $can[$ability] = false;
                }
            }
        }

        return $can;
    }

    /**
     * Stand aller Schalter für die Oberfläche (Menü, Schaltflächen); keine Personendaten.
     *
     * @return array<string, bool>
     */
    public static function all(): array
    {
        $features = [];
        foreach (array_keys((array) config('registry.features', [])) as $feature) {
            $features[(string) $feature] = self::enabled((string) $feature);
        }

        return $features;
    }
}
