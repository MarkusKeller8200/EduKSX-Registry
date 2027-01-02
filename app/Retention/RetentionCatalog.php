<?php

namespace App\Retention;

use App\Retention\Categories\AccessLinkCategory;
use App\Retention\Categories\CareerCategory;
use App\Retention\Categories\ChildCategory;
use App\Retention\Categories\ContractPeopleCategory;
use App\Retention\Categories\EmailCategory;
use App\Retention\Categories\FormTemplateDraftCategory;
use App\Retention\Categories\FormTemplateVersionCategory;
use App\Retention\Categories\HandoverCategory;
use App\Retention\Categories\ImportRunCategory;
use App\Retention\Categories\PersonalCategory;
use App\Retention\Categories\PrimaryAccountCategory;
use App\Retention\Categories\QueueCategory;
use App\Retention\Categories\RoundWorkCategory;
use App\Retention\Categories\SchoolHeadCategory;
use App\Retention\Categories\SecondTalkRequestsCategory;
use App\Retention\Categories\SecondTalkTeacherCategory;
use App\Retention\Categories\SignatureProofCategory;
use App\Retention\Categories\SpecialNeedsCategory;
use App\Retention\Categories\TeacherCategory;
use App\Retention\Categories\TemplateHistoryCategory;
use App\Retention\Categories\UnusedStaffAccountCategory;
use App\Retention\Categories\WishesCategory;

/**
 * Fristenkatalog des Lösch-Jobs (#22): Kategorie, Bezeichnung, Tabellen, Frist, Status und Auflage. Dieselben
 * Bezeichnungen stehen in DATENSCHUTZ § 2 «Frist je Datenkategorie»; die Tabellen nennen in App\Data\Purposes den
 * Befehl registry:loeschfristen (Test RetentionTest). Status: «beschlossen» (mit Entscheid), «vorschlag»
 * (vorläufig angewendet, Entscheid offen) oder «zu_pruefen» (nur zählen).
 */
final class RetentionCatalog
{
    /** @return array<string, array{label: string, tables: list<string>, retention: string, status: string, source: string}> */
    public static function all(): array
    {
        return [
            'personal' => [
                'label' => 'Personalien, AHV-Nummer, Erziehungsberechtigte, weitere und besondere Angaben (K2, K3, K5)',
                'tables' => ['transition_students', 'transition_guardians', 'transition_student_details', 'parent_accesses', 'parent_report_items', 'parent_person_invitations', 'parent_preliminary_responses', 'parent_pending_submissions', 'delivered_students', 'provisional_placements', 'conversation_waivers'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'A3, Story 22-3, Entscheid 26.12.2026',
            ],
            'child' => [
                'label' => 'Kind mit allen Übertrittsdaten, auch Zuteilungsentscheide, Stufe 3 und Rekurs',
                'tables' => ['transition_students', 'placement_decisions', 'escola_transfers'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'Entscheid 26.12.2026, #255, #611, Auflage 1628',
            ],
            'handover' => [
                'label' => 'Weitere Angaben ohne Einwilligung der Eltern: Bemerkungen, Aktennotiz, Beilage «Fördermassnahmen» samt Scans und PDF, besondere Angaben, Werdegang',
                'tables' => ['transition_students', 'transition_forms', 'placement_decisions', 'transition_measures', 'transition_special_needs', 'transition_student_details', 'document_codes', 'onsite_signatures', 'paper_scans', 'signed_originals', 'signature_requests', 'signed_documents', 'second_talk_requests', 'delivered_students'],
                'retention' => 'bei einem Nein sofort, ohne Ja am Tag nach dem Abschluss der Klasse; während eines Rekurses gesperrt und danach gelöscht',
                'status' => 'beschlossen',
                'source' => 'Entscheid 02.01.2027, #1081, EduKSX-Architektur UT13',
            ],
            'special_needs' => [
                'label' => 'Beilage «Fördermassnahmen» (K4) mit Massnahmen, Codes, Unterschriften vor Ort, Scans, PDF, Grund des Wiederöffnens',
                'tables' => ['transition_forms', 'transition_measures', 'transition_special_needs', 'document_codes', 'onsite_signatures', 'paper_scans', 'signed_originals', 'signature_requests', 'signed_documents'],
                'retention' => '31. Oktober des ersten Sek-Jahres, 00:00',
                'status' => 'beschlossen',
                'source' => 'U14 (2026-12-04), A2',
            ],
            'round_work' => [
                'label' => 'Planung Zweitgespräch, Termine, geplantes Standortgespräch, Prüfstand, Quittungen, Hinweise je Termin, verantwortliche und freigebende Personen, vorgesehene Klassenlehrpersonen und Varianten der Klasseneinteilung',
                'tables' => ['second_talk_plans', 'conversation_appointments', 'transition_forms', 'transition_municipality_reviews', 'transition_rounds', 'transition_planning_confirmations', 'round_legal_bases', 'secondary_classes', 'class_assignment_variants', 'class_assignment_variant_places'],
                'retention' => 'Stichtag + 30 Tage',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, Auflagen 247, 268, 1570, 1577, 1923, 2056, 2443',
            ],
            'wishes' => [
                'label' => 'Zuteilungswünsche',
                'tables' => ['placement_wishes'],
                'retention' => 'Stichtag + 30 Tage; Namen ohne Zuordnung 30 Tage nach der Frist «Einteilungsgesuche bis»',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, Auflagen 268, 644, 1998',
            ],
            'second_talk_requests' => [
                'label' => 'Anfragen zum Zweitgespräch',
                'tables' => ['second_talk_requests'],
                'retention' => '30 Tage nach «erledigt», spätestens Stichtag + 30 Tage',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, A6, Auflage 721',
            ],
            'email' => [
                'label' => 'Versandprotokoll',
                'tables' => ['email_dispatches'],
                'retention' => 'Stichtag + 30 Tage; PDF an die Eltern und Einladung zur Anhörung 30 Tage nach Versand',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, A5, Auflagen 89, 143, 187, 628, 649',
            ],
            'signature_proof' => [
                'label' => 'Nachweis der digitalen Unterschrift',
                'tables' => ['signature_requests', 'signature_signees'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'A8, Auflagen 155, 198, Entscheid 26.12.2026',
            ],
            'access_links' => [
                'label' => 'Zugangslinks der Klassenlehrpersonen mit Einmalcodes und Kalenderabo',
                'tables' => ['access_links', 'one_time_codes', 'teacher_calendar_subscriptions'],
                'retention' => '30 Tage nach Ablauf bzw. Widerruf',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, Story 22-9, Auflagen 962, 963',
            ],
            'teachers' => [
                'label' => 'Klassenlehrpersonen der Primarschule',
                'tables' => ['transition_teachers', 'transition_class_teachers'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, A7, Story 22-9, Auflagen 146, 962, 964',
            ],
            'school_heads' => [
                'label' => 'Schulleitungen der Primarschule',
                'tables' => ['sending_school_heads'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'Auflage 1595',
            ],
            'second_talk_teachers' => [
                'label' => 'Lehrpersonen der Sekundarschule für Zweitgespräche',
                'tables' => ['second_talk_teachers'],
                'retention' => 'Stichtag + 3 Monate',
                'status' => 'beschlossen',
                'source' => 'Entscheid 26.12.2026, Auflage 1628',
            ],
            'import_runs' => [
                'label' => 'Import-Läufe mit Spaltennamen der Datei',
                'tables' => ['import_runs'],
                'retention' => 'Stichtag + 30 Tage',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, Auflagen 136, 965',
            ],
            'primary_accounts' => [
                'label' => 'Konten der Primar-Verwaltung löschen',
                'tables' => ['users', 'primary_office_profiles'],
                'retention' => 'persönliche Konten am angekündigten Ende (Stichtag + 3 Monate) oder nach 12 Monaten ohne Anmeldung; ausgesetzter Zugang der Schulgemeinde 12 Monate nach dem Aussetzen',
                'status' => 'beschlossen',
                'source' => 'Entscheid 26.12.2026, Auflagen 961, 1630',
            ],
            'primary_lock' => [
                'label' => 'Zugänge der Schulgemeinden aussetzen',
                'tables' => ['users', 'primary_office_profiles'],
                'retention' => 'am angekündigten Ende (Stichtag + 3 Monate); Angaben zur Person, Passwort und zweiter Faktor sofort',
                'status' => 'beschlossen',
                'source' => 'Entscheid 26.12.2026, Auflagen 960, 1630',
            ],
            'primary_notice' => [
                'label' => 'Ende der Zugänge der Primarschulen ankündigen',
                'tables' => ['users'],
                'retention' => '30 Tage vor dem Ende per E-Mail',
                'status' => 'beschlossen',
                'source' => 'Entscheid 26.12.2026, Auflage 1630',
            ],
            'staff_lock' => [
                'label' => 'Ungenutzte Konten der Verwaltung Sek sperren',
                'tables' => ['users'],
                'retention' => '12 Monate ohne Anmeldung und ohne wirksame Zuweisung, auch mit EduKSX-Ident verknüpft',
                'status' => 'beschlossen',
                'source' => 'Auflagen 1314, 1448, #432',
            ],
            'queue' => [
                'label' => 'Nutzlast nicht ausgeführter Aufträge der Warteschlange',
                'tables' => [],
                'retention' => '30 Tage nach Fälligkeit, nie laufende Aufträge',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, Auflagen 172, 966',
            ],
            'career' => [
                'label' => 'Schullaufbahn ausgetretener Personen (Löschvorschlag, nur zählen)',
                'tables' => ['learners', 'career_events', 'career_class_assignments', 'career_measures'],
                'retention' => 'Beginn des Schuljahrs nach dem Austritt + 30 Tage, Löschen auf Knopfdruck',
                'status' => 'beschlossen',
                'source' => 'R9, Story 22-8, Auflagen 128, 970',
            ],
            'template_history' => [
                'label' => 'Texte der Vorlagen, Signaturen und Schulangaben in der Historie',
                'tables' => [],
                'retention' => '30 Tage nach der Änderung, danach nur noch «changed»',
                'status' => 'beschlossen',
                'source' => 'Entscheid 27.12.2026, #649, #971, #983, Auflagen 1757, 2402, 2404',
            ],
            'contract_people' => [
                'label' => 'Unterzeichnende und Kontakte im Betriebsvertrag',
                'tables' => ['operating_contract_people', 'operating_contracts'],
                'retention' => '30 Tage nach dem Vertragsende',
                'status' => 'beschlossen',
                'source' => 'Entscheid 02.01.2027, #1061, Auflage 2663',
            ],
            'form_template_drafts' => [
                'label' => 'Liegen gebliebene Entwürfe der Übertrittsformulare',
                'tables' => ['form_templates'],
                'retention' => '90 Tage nach der letzten Änderung',
                'status' => 'vorschlag',
                'source' => '#933, Auflage 2339',
            ],
            'form_template_versions' => [
                'label' => 'Frühere Fassungen der Übertrittsformulare ohne Blatt',
                'tables' => ['form_templates'],
                'retention' => 'ausserhalb der letzten 10 Fassungen, sobald kein Blatt mehr darauf verweist',
                'status' => 'vorschlag',
                'source' => '#956, Auflage 2341',
            ],
            'history' => [
                'label' => 'Historie gelöschter Datensätze',
                'tables' => [],
                'retention' => '30 Tage nach der Löschung',
                'status' => 'beschlossen',
                'source' => 'Entscheid 28.12.2026, U58, Auflagen 128, 917',
            ],
        ];
    }

    /**
     * Kategorien je Einschulung in der Reihenfolge des Laufs (Kind nach seinen übrigen Kategorien, danach die Lehrpersonen).
     *
     * @return list<RetentionCategory>
     */
    public static function roundCategories(): array
    {
        return [
            new HandoverCategory,
            new SpecialNeedsCategory,
            new PersonalCategory,
            new RoundWorkCategory,
            new WishesCategory,
            new SecondTalkRequestsCategory,
            new EmailCategory,
            new SignatureProofCategory,
            new ChildCategory,
            new AccessLinkCategory,
            new TeacherCategory,
            new SchoolHeadCategory,
            new SecondTalkTeacherCategory,
            new ImportRunCategory,
        ];
    }

    /**
     * Kategorien ohne Einschulung (#257), nach den Einschulungen und vor der Historie.
     *
     * @return list<OrganizationRetentionCategory>
     */
    public static function organizationCategories(): array
    {
        return [
            new PrimaryAccountCategory('primary_accounts'),
            new PrimaryAccountCategory('primary_lock'),
            new PrimaryAccountCategory('primary_notice'),
            new UnusedStaffAccountCategory,
            new QueueCategory,
            new CareerCategory,
            new TemplateHistoryCategory,
            new ContractPeopleCategory,
            new FormTemplateDraftCategory,
            new FormTemplateVersionCategory,
        ];
    }

    /** Kategorie löscht (true) oder zählt nur (false); «career» (Knopf, R9) zählt immer nur. */
    public static function active(string $key): bool
    {
        return $key !== 'career' && (bool) config("registry.retention.categories.{$key}.active", false);
    }
}
