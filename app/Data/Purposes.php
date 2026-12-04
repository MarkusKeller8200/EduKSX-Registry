<?php

namespace App\Data;

/**
 * Zweck, Rechtsgrundlage und Löschfrist je Tabelle (DB-Standard B2/B9, IDG Kanton Zürich). Die Fristen sind ein
 * VORSCHLAG aus dem Datenmodell- und Architekturplan vom 2026-12-04 (ZU PRÜFEN, Konzept registry R9) – ein Lösch-Job
 * folgt in Etappe 2; heute löscht nur registry:import-aufraeumen den Zwischenstand.
 */
final class Purposes
{
    private const LEGAL_BASIS = '§ 32 VSG, § 39 VSV';

    private const TRANSITION = 'Übertrittsverfahren Primar → Sek und Grundlage der Klasseneinteilung';

    /** @return array<string, array{purpose: string, legal_basis: string, retention: string, proposal: bool}> */
    public static function all(): array
    {
        return [
            'users' => [
                'purpose' => 'Anmeldung der Verwaltung Sek (Notfall- und Verwaltungskonten, Entscheid U6)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis zur Umstellung auf Entra-OIDC bzw. Austritt der Person',
                'proposal' => true,
            ],
            'transition_rounds' => [
                'purpose' => self::TRANSITION,
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit den Übertrittsdaten der Runde (Archivpflicht ZU PRÜFEN)',
                'proposal' => true,
            ],
            'sending_municipalities' => [
                'purpose' => 'Abgebende Kreisgemeinden und Importprofil',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange die Gemeinde zum Schulkreis gehört',
                'proposal' => true,
            ],
            'sending_schools' => [
                'purpose' => 'Abgebende Schulen und Schulhäuser',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange die Schule zur Gemeinde gehört',
                'proposal' => true,
            ],
            'transition_teachers' => [
                'purpose' => 'Zugang und Kontakt der Primar-Klassenlehrpersonen',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => '3 Monate nach Abschluss der Runde',
                'proposal' => true,
            ],
            'transition_classes' => [
                'purpose' => self::TRANSITION,
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Runde',
                'proposal' => true,
            ],
            'transition_students' => [
                'purpose' => self::TRANSITION,
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Übernahme in die Schullaufbahn, danach löschen; ohne Eintritt 6 Monate nach Rundenende',
                'proposal' => true,
            ],
            'import_runs' => [
                'purpose' => 'Nachvollziehbarkeit der Importe (ohne Dateiinhalt)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Runde',
                'proposal' => true,
            ],
            'import_rows' => [
                'purpose' => 'Vorschau, Fehler und Dubletten eines Imports',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'bei Übernahme oder Verwerfen, spätestens nach 24 Stunden',
                'proposal' => false,
            ],
            'access_links' => [
                'purpose' => 'Zugang der Klassenlehrperson zu ihrer Klasse',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => '30 Tage nach Ablauf bzw. Widerruf',
                'proposal' => true,
            ],
            'one_time_codes' => [
                'purpose' => 'Zweiter Schritt beim Zugang (Einmalcode)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => '24 Stunden',
                'proposal' => true,
            ],
            'placement_decisions' => [
                'purpose' => 'Zuteilungsentscheid 1 und 2 nach VSA-Vorlage',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'nach Archivpflicht (ZU PRÜFEN, R9)',
                'proposal' => true,
            ],
            'email_dispatches' => [
                'purpose' => 'Nachweis des Versands von Zugang und Code (ohne Inhalt)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'mit der Runde plus 30 Tage',
                'proposal' => true,
            ],
        ];
    }
}
