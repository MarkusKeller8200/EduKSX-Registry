<?php

namespace App\Retention;

use App\Retention\Categories\EmailCategory;
use App\Retention\Categories\PersonalCategory;
use App\Retention\Categories\PlacementCategory;
use App\Retention\Categories\RoundWorkCategory;
use App\Retention\Categories\SecondTalkRequestsCategory;
use App\Retention\Categories\SignatureProofCategory;
use App\Retention\Categories\SpecialNeedsCategory;
use App\Retention\Categories\UnplacedK1Category;
use App\Retention\Categories\WishesCategory;

/**
 * Fristenkatalog des Lösch-Jobs (#22): Kategorie, Bezeichnung, Tabellen, Frist, Status und Auflage. Dieselben
 * Bezeichnungen stehen in DATENSCHUTZ § 2 «Frist je Datenkategorie»; die Tabellen nennen in App\Data\Purposes den
 * Befehl registry:loeschfristen (Test RetentionTest). Status: «beschlossen» (mit Entscheid), «vorschlag»
 * (Vorschlag – Bestätigung Markus vor Echtbetrieb, vorläufig angewendet) oder «zu_pruefen» (nur zählen).
 */
final class RetentionCatalog
{
    /** @return array<string, array{label: string, tables: list<string>, retention: string, status: string, source: string}> */
    public static function all(): array
    {
        return [
            'personal' => [
                'label' => 'Personalien, AHV-Nummer, Erziehungsberechtigte, weitere und besondere Angaben (K2, K3, K5)',
                'tables' => ['transition_students', 'transition_guardians', 'transition_student_details', 'parent_accesses', 'parent_report_items', 'parent_preliminary_responses'],
                'retention' => 'Stichtag + 6 Monate',
                'status' => 'vorschlag',
                'source' => 'A3, Story 22-3',
            ],
            'unplaced_k1' => [
                'label' => 'Kind nicht übernommen (K1 mit allen abhängigen Daten)',
                'tables' => ['transition_students'],
                'retention' => 'Stichtag + 6 Monate, nur ohne Zuteilungsentscheid',
                'status' => 'vorschlag',
                'source' => 'A3, U59, Auflage 228',
            ],
            'special_needs' => [
                'label' => 'Rückseite (K4) mit Massnahmen, Codes, Unterschriften vor Ort, Scans, PDF, Grund des Wiederöffnens',
                'tables' => ['transition_forms', 'transition_measures', 'document_codes', 'onsite_signatures', 'paper_scans', 'signature_requests', 'signed_documents'],
                'retention' => '31. Oktober des ersten Sek-Jahres, 00:00',
                'status' => 'beschlossen',
                'source' => 'U14 (2026-12-04), A2',
            ],
            'round_work' => [
                'label' => 'Planung Zweitgespräch, Termine, Prüfstand und Quittungen',
                'tables' => ['second_talk_plans', 'conversation_appointments', 'transition_forms', 'transition_municipality_reviews'],
                'retention' => 'Stichtag + 30 Tage',
                'status' => 'vorschlag',
                'source' => 'Auflagen 247, 268',
            ],
            'wishes' => [
                'label' => 'Zuteilungswünsche',
                'tables' => ['placement_wishes'],
                'retention' => 'Stichtag + 30 Tage',
                'status' => 'vorschlag',
                'source' => 'Auflagen 268, 644',
            ],
            'second_talk_requests' => [
                'label' => 'Anfragen zum Zweitgespräch',
                'tables' => ['second_talk_requests'],
                'retention' => '30 Tage nach «erledigt», spätestens Stichtag + 30 Tage',
                'status' => 'vorschlag',
                'source' => 'A6, Auflage 721',
            ],
            'email' => [
                'label' => 'Versandprotokoll',
                'tables' => ['email_dispatches'],
                'retention' => 'Stichtag + 30 Tage; PDF an die Eltern und Einladung zur Anhörung 30 Tage nach Versand',
                'status' => 'vorschlag',
                'source' => 'A5, Auflagen 89, 143, 187, 628, 649',
            ],
            'signature_proof' => [
                'label' => 'Nachweis der digitalen Unterschrift',
                'tables' => ['signature_requests', 'signature_signees'],
                'retention' => 'Stichtag + 6 Monate + 12 Monate',
                'status' => 'vorschlag',
                'source' => 'A8, Auflagen 155, 198',
            ],
            'history' => [
                'label' => 'Historie gelöschter Datensätze',
                'tables' => [],
                'retention' => '30 Tage nach der Löschung',
                'status' => 'vorschlag',
                'source' => 'U58, Auflagen 128, 917',
            ],
            'placement' => [
                'label' => 'Zuteilungsentscheide, Stufe 3 und Rekurs (nur zählen)',
                'tables' => ['placement_decisions'],
                'retention' => 'nach Archivpflicht',
                'status' => 'zu_pruefen',
                'source' => 'A4, Auflagen 198, 204, 324',
            ],
        ];
    }

    /**
     * Kategorien je Einschulung in der Reihenfolge des Laufs (K1 nach den übrigen Kategorien des Kindes).
     *
     * @return list<RetentionCategory>
     */
    public static function roundCategories(): array
    {
        return [
            new SpecialNeedsCategory,
            new PersonalCategory,
            new RoundWorkCategory,
            new WishesCategory,
            new SecondTalkRequestsCategory,
            new EmailCategory,
            new SignatureProofCategory,
            new UnplacedK1Category,
            new PlacementCategory,
        ];
    }

    /** Kategorie löscht (true) oder zählt nur (false); «placement» zählt immer nur. */
    public static function active(string $key): bool
    {
        return $key !== 'placement' && (bool) config("registry.retention.categories.{$key}.active", false);
    }
}
