<?php

namespace App\Support;

use App\Approvals\SchoolApprovals;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\MailGroup;
use App\Mail\Templates\MailTemplates;
use App\Signature\DigitalSignature;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Delivery\InvitationText;
use App\Transition\LevelSubject;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Process\RoundSchedule;
use App\Transition\SchoolModel;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Einstellungen der Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6) über den Baustein Settings von
 * eduksx/core: Vorrang Umgebung (sperrt) → Administration → Vorgabe; gespeichert nur Abweichungen, jede Änderung in der
 * Historie (`data_changes`). Die Definitionen stehen hier statt in config/eduksx.php, weil Vorgaben aus der
 * Konfiguration als Closure kommen und `php artisan optimize` keine Closures zwischenspeichert.
 *
 * Einstellbar (Entscheid Markus 2026-12-06): Schuljahr (Stichtag) sowie Termine und Fristen einer neuen Einschulung, die
 * vorgeschlagene Erinnerung (Ergänzung #20) sowie Absendername und -adresse der Mails. Dazu (Entscheid Markus
 * 2026-12-08) die Angaben der Sekundarschule im Übertrittsformular, damit es auch andere Schulen nutzen können.
 * Keine Personendaten (nur Funktionsadressen der Schule).
 */
final class RegistrySettings
{
    /** Vorgaben für ein neu angelegtes Schuljahr (#63); Rubrik «Stufenübertritt» (#313, vorher «Neue Einschulung»). */
    public const GROUP_ROUND = 'Stufenübertritt';

    public const GROUP_MAIL = 'Absender für die Server-Einstellung (Rückfall)';

    /** Versand nach Mailart (#131): eigener Abschnitt unter «E-Mail-Versand», nicht im allgemeinen Formular. */
    public const GROUP_MAIL_ROUTES = 'Versand nach Mailart';

    /**
     * Kontakt und Anschrift der Sekundarschule (#314): eine Stelle für Formular, Hilfe, Impressum, Info-Seiten und Mails
     * (früher «Sekundarschule (Formular)» und getrennt REGISTRY_CONTACT).
     */
    public const GROUP_SCHOOL = 'Kontakt und Anschrift Sekundarschule';

    /** Übertrittsformular (#314): Formular der Schule, Rückseite K4 und Leitfaden der Schule. */
    public const GROUP_FORM = 'Übertrittsformular';

    /** Sek-Modell der Schule (KONZEPT-MANDANTEN § 5, M4, #124): Vorgabe für neue Einschulungen. */
    public const GROUP_MODEL = 'Abteilungen und Niveaus';

    /** Rechtliche Bestätigung der Schule zur digitalen Unterschrift (#731) */
    public const GROUP_SIGNATURE = 'Digitale Unterschrift';

    /** Rubrik der Escola-Importdatei (#880) */
    public const GROUP_ESCOLA = 'Escola';

    /** Wert für «divers» beim Geschlecht in der Escola-Importdatei; leer = Feld bleibt leer */
    public const ESCOLA_DIVERSE = 'escola.gender_diverse';

    /** Einladung der Schulverwaltung einer Primarschulgemeinde (#157): Vorlage für Betreff und Text. */
    public const GROUP_INVITATION = 'Einladung Schulverwaltung Primar';

    /** Suchmaschinen (#238): öffentliche Seiten in Produktion indexierbar (config/eduksx.php › search_index). */
    public const GROUP_SEARCH = 'Suchmaschinen';

    public const SEARCH_INDEX = 'search_index.enabled';

    /**
     * Adressen und Domains der Sekundarschule (#320, Entscheid Markus 14.12.2026: aus der Umgebung in die Oberfläche,
     * früher REGISTRY_ALLOWED_EMAIL_DOMAINS, REGISTRY_TEACHER_EMAIL_DOMAINS, REGISTRY_OFFICE_EMAIL und
     * REGISTRY_SCHOOL_HEAD_EMAIL). Die Domains der Klassenlehrpersonen stehen je Gemeinde unter Übertritt › Schulgemeinde.
     */
    public const GROUP_ADDRESSES = 'Adressen und Domains';

    public const ALLOWED_DOMAINS = 'accounts.allowed_domains';

    public const SECONDARY_TEACHER_DOMAINS = 'teacher_email.secondary_domains';

    public const OFFICE_EMAIL = 'notifications.office_email';

    public const SCHOOL_HEAD_EMAIL = 'notifications.school_head_email';

    /** Primarschulgemeinden (#581): welche Angaben unter «Schulgemeinde» erscheinen. */
    public const GROUP_MUNICIPALITIES = 'Primarschulgemeinden';

    /** Abschnitt «Weitere Angaben» der Gemeinde (Plattform-ID, Reihenfolge), Vorgabe aus (AD45). */
    public const MUNICIPALITY_DETAILS = 'municipalities.show_details';

    /** Elternzugang (#224, #294): Systemschalter für Funktionen, die die KLP je Klasse freigibt. */
    public const GROUP_PARENTS = 'Elternzugang';

    /** Sprachen des Elternzugangs (#842), App\Transition\Parents\ParentLanguages */
    public const GROUP_PARENT_LANGUAGES = 'Sprachen des Elternzugangs';

    /** Provisorische Zuteilung im Elternzugang (#294, Entscheid F1, Auflage 1110): erst mit Freigabe der KLP sichtbar. */
    public const PARENT_PROVISIONAL = 'parents.show_provisional';

    public const PARENT_WISHES = 'parents.placement_requests';

    /** Anmeldung im Elternzugang ohne Brief (#745, U113) */
    public const PARENT_LOGIN_WITHOUT_LETTER = 'parents.login_without_letter';

    /** Zweite erziehungsberechtigte Person mit Link und Code einladen (#846, Auflage 2217) */
    public const PARENT_PERSON_INVITATIONS = 'parents.person_invitations';

    /** Datum des Standortgesprächs per E-Mail (#744, Auflage 2070) */
    public const TALK_DATE_MAILS = 'parents.talk_date_mails';

    public const PARENT_CLASS_ANNOUNCEMENT = 'parents.class_announcement';

    /** Für welche Wege die digitale Unterschrift das Papier ersetzt (#731), App\Signature\DigitalSignature */
    public const DIGITAL_SIGNATURE = 'signatures.digital_sufficient';

    public const INVITATION_SUBJECT = 'invitation.primary_subject';

    public const INVITATION_TEXT = 'invitation.primary_text';

    /** Platzhalter von DeepSign für das Hochladen von Hand (#825, Auflage 2196). */
    public const SIGNATURE_PLACEHOLDERS = 'signatures.placeholders';

    /** Formular der Sekundarschule verwenden (#124, M6). */
    public const SCHOOL_FORM = 'school_form.enabled';

    /** Rückseite «Sonderpädagogische Massnahmen» (K4) verwenden (#124, M6, Entscheid B), unabhängig vom Formular. */
    public const SPECIAL_NEEDS_PAGE = 'special_needs.enabled';

    /** Leitfaden der Schule für Gespräche ohne Einigung (#218, U54): Link, nur https (Auflage 689). */
    public const GUIDE_URL = 'school.guide_url';

    /** Datenschutzhinweis der Schule (#432 C2 N2): Link, nur https. Ohne ihn entsteht kein Konto aus EduKSX-Ident. */
    public const PRIVACY_URL = 'school.privacy_url';

    /** Funktionsadresse für Fragen zum Datenschutz (#397), öffentlich */
    public const PRIVACY_CONTACT = 'school.privacy_contact';

    /** Beigezogene Dritte mit Zweck und Ort (#585), für die Vereinbarung ({dritte}); je Zeile einer. */
    public const PROCESSORS = 'school.processors';

    /** Zuständiger Bezirksrat mit Adresse (#780), für die Rechtsmittelbelehrung im Entscheid der Schulpflege ({bezirksrat}). */
    public const DISTRICT_COUNCIL = 'school.district_council';

    /** Adresse der Demo (#579), für Briefe ({demo_adresse}); freiwillig. */
    public const DEMO_URL = 'school.demo_url';

    /** Schalter je Niveaufach: school_model.level_<fach>. */
    public const LEVEL_SUBJECT_PREFIX = 'school_model.level_';

    /** Angaben der Sekundarschule im Übertrittsformular: Schlüssel der Einstellung → Vorgabe in config/registry.php. */
    public const SCHOOL = [
        'school.name' => 'name',
        'school.office' => 'office',
        'school.street' => 'street',
        'school.locality' => 'locality',
        'school.phone' => 'phone',
        'school.email' => 'email',
        'school.website' => 'website',
    ];

    /** Termine und Fristen einer neuen Einschulung (#63, #562): Feld der Einschulung → Schlüssel der Einstellung. */
    public const DEADLINES = [
        'pre_information_on' => 'rounds.pre_information',
        'template_sent_on' => 'rounds.template_sent',
        'data_delivery_due_on' => 'rounds.data_delivery_due',
        'info_event_on' => 'rounds.info_event',
        'links_sent_on' => 'rounds.links_sent',
        'preliminary_talk_due_on' => 'rounds.preliminary_talk_due',
        'assessment_due_on' => 'rounds.assessment_due',
        'transfer_talks_from_on' => 'rounds.transfer_talks_from',
        'transfer_talks_to_on' => 'rounds.transfer_talks_to',
        'gymnasium_exam_on' => 'rounds.gymnasium_exam',
        'gymnasium_results_on' => 'rounds.gymnasium_results',
        'placement_requests_due_on' => 'rounds.placement_requests_due',
        'submission_due_on' => 'rounds.submission_due',
        'second_talk_report_due_on' => 'rounds.second_talk_report_due',
        'second_talks_from_on' => 'rounds.second_talks_from',
        'signatures_due_on' => 'rounds.signatures_due',
        'placement_from_on' => 'rounds.placement_from',
        'placement_to_on' => 'rounds.placement_to',
        'second_submission_due_on' => 'rounds.second_submission_due',
        'attachments_due_on' => 'rounds.attachments_due',
        'decision_letters_on' => 'rounds.decision_letters',
        'board_meeting_on' => 'rounds.board_meeting',
        'board_decision_due_on' => 'rounds.board_decision_due',
        'effective_on' => 'rounds.effective',
        'links_valid_until_on' => 'rounds.links_valid_until',
        'first_regrading_on' => 'rounds.first_regrading',
    ];

    /** Termine, deren Tag im Jahr vor dem Beginn des Schuljahrs liegt (#577); alle anderen im Jahr des Beginns. */
    private const PREVIOUS_YEAR = ['pre_information_on'];

    /** Vorgabe der «Ferien der Schule» (#562): Terminplan Schuljahr 2027/28. */
    private const DEFAULT_HOLIDAYS = "Sportferien 15.02.2027–26.02.2027\n"
        ."Ostern 26.03.2027–29.03.2027\n"
        ."Frühlingsferien 26.04.2027–07.05.2027\n"
        ."Pfingstmontag 17.05.2027–17.05.2027\n"
        .'Sommerferien 19.07.2027–20.08.2027';

    /**
     * Tage im Jahr: gespeichert und in der Umgebung als «MM-TT» (abwärtskompatibel, REGISTRY_SCHOOL_YEAR_CUTOFF), in der
     * Administration angezeigt und eingegeben als «TT.MM.» (#313, Schweizer Schreibweise).
     */
    private const DAY_PATTERN = '#^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$#';

    /** Eingabe «TT.MM.»; einstellige Zahlen und der Punkt am Ende sind freigestellt (1.8. = 01.08.). */
    private const DAY_INPUT_PATTERN = '#^(\d{1,2})\.(\d{1,2})\.?$#';

    /** Schlüssel der Tage im Jahr (Stichtag und Standardfristen). */
    public const DAY_KEYS = [
        'school_year.cutoff',
        'rounds.pre_information',
        'rounds.template_sent',
        'rounds.data_delivery_due',
        'rounds.info_event',
        'rounds.links_sent',
        'rounds.preliminary_talk_due',
        'rounds.assessment_due',
        'rounds.transfer_talks_from',
        'rounds.transfer_talks_to',
        'rounds.gymnasium_exam',
        'rounds.gymnasium_results',
        'rounds.placement_requests_due',
        'rounds.submission_due',
        'rounds.second_talk_report_due',
        'rounds.second_talks_from',
        'rounds.signatures_due',
        'rounds.placement_from',
        'rounds.placement_to',
        'rounds.second_submission_due',
        'rounds.attachments_due',
        'rounds.decision_letters',
        'rounds.board_meeting',
        'rounds.board_decision_due',
        'rounds.effective',
        'rounds.links_valid_until',
        'rounds.first_regrading',
    ];

    public static function define(Settings $settings): void
    {
        $day = fn (string $label, string $default, string $hint, ?string $env = null): array => [
            'type' => 'text', 'label' => $label, 'default' => $default, 'group' => self::GROUP_ROUND, 'hint' => $hint,
            'max' => 5, 'pattern' => self::DAY_PATTERN, 'pattern_hint' => 'kein gültiger Tag im Jahr (gespeichert als MM-TT).', 'env' => $env,
        ];

        // Vorgabe aus REGISTRY_SCHOOL_YEAR_CUTOFF (config/registry.php), ohne Sperre: .env.example setzt den Wert immer
        $settings->define('school_year.cutoff', ['default' => fn (): string => (string) config('registry.school_year.cutoff', '08-01')] + $day(
            'Stichtag Schuljahr', '08-01',
            'Beginn des Schuljahrs (TT.MM.); bestimmt das Schuljahr zu einem Datum und das vorgeschlagene Schuljahr beim Anlegen. Ab diesem Tag haben Schulgemeinden, Klassenlehrpersonen und Eltern keinen Zugang mehr zur Einschulung; bei schon eröffneten lässt sich das Ende nur vorverlegen. Vorgabe aus REGISTRY_SCHOOL_YEAR_CUTOFF (Form MM-TT).',
        ));
        $optional = 'Tag im Jahr des Schulbeginns (TT.MM.); leer = kein Vorschlag.';
        $settings->define('rounds.pre_information', $day(
            RoundSchedule::FIELDS['pre_information_on'], '12-15', 'Tag im Jahr vor dem Schulbeginn (TT.MM.); leer = kein Vorschlag.',
        ));
        $settings->define('rounds.template_sent', $day(
            RoundSchedule::FIELDS['template_sent_on'], '01-15', $optional,
        ));
        $settings->define('rounds.data_delivery_due', $day(
            RoundSchedule::FIELDS['data_delivery_due_on'], '01-27', $optional,
        ));
        $settings->define('rounds.info_event', $day(
            RoundSchedule::FIELDS['info_event_on'], '01-21', $optional,
        ));
        $settings->define('rounds.links_sent', $day(
            RoundSchedule::FIELDS['links_sent_on'], '02-05', $optional,
        ));
        $settings->define('rounds.preliminary_talk_due', $day(
            RoundSchedule::FIELDS['preliminary_talk_due_on'], '02-12', $optional,
        ));
        $settings->define('rounds.assessment_due', $day(
            RoundSchedule::FIELDS['assessment_due_on'], '03-02', $optional,
        ));
        $settings->define('rounds.transfer_talks_from', $day(
            RoundSchedule::FIELDS['transfer_talks_from_on'], '03-03', $optional,
        ));
        $settings->define('rounds.transfer_talks_to', $day(
            RoundSchedule::FIELDS['transfer_talks_to_on'], '03-24', $optional,
        ));
        $settings->define('rounds.gymnasium_exam', $day(
            RoundSchedule::FIELDS['gymnasium_exam_on'], '03-08', $optional,
        ));
        $settings->define('rounds.gymnasium_results', $day(
            RoundSchedule::FIELDS['gymnasium_results_on'], '03-31', $optional,
        ));
        $settings->define('rounds.placement_requests_due', $day(
            'Einteilungsgesuche bis', '03-12', $optional,
        ));
        $settings->define('rounds.submission_due', $day(
            'Zuteilungsentscheid 1 bis', '03-30', 'Tag im Jahr des Schulbeginns (TT.MM.).',
        ));
        $settings->define('rounds.second_talk_report_due', $day(
            RoundSchedule::FIELDS['second_talk_report_due_on'], '03-30', $optional,
        ));
        $settings->define('rounds.second_talks_from', $day(
            RoundSchedule::FIELDS['second_talks_from_on'], '04-05', $optional,
        ));
        $settings->define('rounds.signatures_due', $day(
            RoundSchedule::FIELDS['signatures_due_on'], '04-09', $optional,
        ));
        $settings->define('rounds.placement_from', $day(
            RoundSchedule::FIELDS['placement_from_on'], '04-26', $optional,
        ));
        $settings->define('rounds.placement_to', $day(
            RoundSchedule::FIELDS['placement_to_on'], '05-07', $optional,
        ));
        // § 34 Abs. 2 VSV (#568): Entscheide bis Ende April, sonst Akten an die Schulpflege
        $settings->define('rounds.second_submission_due', $day(
            'Zuteilungsentscheid 2 bis', '04-23', $optional.' Entscheide sind bis Ende April zu treffen (§ 34 VSV).',
        ));
        $settings->define('rounds.attachments_due', $day(
            RoundSchedule::FIELDS['attachments_due_on'], '05-24', $optional,
        ));
        $settings->define('rounds.decision_letters', $day(
            RoundSchedule::FIELDS['decision_letters_on'], '05-28', $optional,
        ));
        $settings->define('rounds.board_meeting', $day(
            RoundSchedule::FIELDS['board_meeting_on'], '06-10', $optional,
        ));
        $settings->define('rounds.board_decision_due', $day(
            RoundSchedule::FIELDS['board_decision_due_on'], '06-30', $optional,
        ));
        $settings->define('rounds.effective', $day(
            RoundSchedule::FIELDS['effective_on'], '08-23', $optional,
        ));
        $settings->define('rounds.links_valid_until', $day(
            'Zugänge gültig bis', '06-15', 'Tag im Jahr des Schulbeginns (TT.MM.).',
        ));
        $settings->define('rounds.first_regrading', $day(
            RoundSchedule::FIELDS['first_regrading_on'], '12-01', $optional,
        ));
        // Ferien der Schule (#329, U73): Warnung im Terminplan, wenn ein Termin in die Ferien fällt
        $settings->define(SchoolHolidays::SETTING, [
            'type' => 'text', 'label' => 'Ferien der Schule', 'max' => 2000, 'default' => self::DEFAULT_HOLIDAYS, 'group' => self::GROUP_ROUND,
            'pattern' => SchoolHolidays::PATTERN, 'pattern_hint' => 'Je Zeile «Name TT.MM.JJJJ–TT.MM.JJJJ», z. B. «Sportferien 15.02.2027–26.02.2027».',
            'hint' => 'Je Zeile ein Ferienabschnitt, z. B. «Sportferien 15.02.2027–26.02.2027». Fällt ein Termin des Terminplans in die Ferien oder auf ein Wochenende, zeigt der Terminplan einen Hinweis, der sich bestätigen lässt (gespeichert wird trotzdem). Leer = nur Wochenenden.',
        ]);
        $settings->define('reminders.default_days_before', [
            'type' => 'int', 'label' => 'Erinnerung vor der Frist', 'unit' => 'Tage', 'min' => 0, 'max' => 30,
            'default' => fn (): int => (int) config('registry.reminders.default_days_before', 5),
            'group' => self::GROUP_ROUND, 'hint' => 'Vorschlag beim Anlegen eines Schuljahrs; 0 = keine automatische Erinnerung.',
        ]);
        $settings->define('mail.from_name', [
            'type' => 'text', 'label' => 'Absendername', 'max' => 100,
            'default' => fn (): string => (string) config('mail.from.name'),
            'group' => self::GROUP_MAIL, 'hint' => 'Gilt nur, solange keine geprüfte Verbindung versendet. Vorgabe aus MAIL_FROM_NAME.',
        ]);
        $settings->define('mail.from_address', [
            'type' => 'email', 'label' => 'Absenderadresse',
            'default' => fn (): string => (string) config('mail.from.address'),
            'group' => self::GROUP_MAIL, 'hint' => 'Gilt nur, solange keine geprüfte Verbindung versendet. Funktionsadresse der Schule (nur erlaubte Domains); Vorgabe aus MAIL_FROM_ADDRESS. Der Mailserver muss sie zulassen.',
        ]);
        // Kontakt und Anschrift (#314): Formularkopf, Hilfe › Kontakt, Impressum, Datenschutz, Info-Seiten, Leitfaden,
        // Fristhinweise und Mails («Bei Fragen …», Platzhalter der Einladung). Nur Funktionsangaben, keine Personen.
        // Hinweis «öffentlich und auffindbar» in jedem Feld (Auflage 1170).
        $public = ' Öffentlich sichtbar, nur Funktionsangaben.';
        $school = [
            'school.name' => ['Name der Schule', 'Alle Angaben dieser Rubrik ausser «Beigezogene Dritte» und «Zuständiger Bezirksrat» erscheinen öffentlich (Hilfe, Impressum, Datenschutz, Info-Seiten, in Produktion auch in Suchmaschinen), im Formular und in allen Mails: nur Funktionsangaben, keine Namen, persönlichen Nummern oder Adressen von Personen.', 'text'],
            'school.office' => ['Kontaktstelle', 'Z. B. «Schulverwaltung»; steht vor dem Namen der Schule im Kontakt und als erste Zeile im Formularkopf. Funktion, keine Namen von Personen.', 'text'],
            'school.street' => ['Strasse und Nummer', 'Anschrift im Kontakt, im Impressum und im Formularkopf.', 'text'],
            'school.locality' => ['PLZ und Ort', 'Anschrift im Kontakt, im Impressum und im Formularkopf.', 'text'],
            'school.phone' => ['Telefon', 'Hauptnummer der Schule, keine persönliche Nummer; leer = ohne.', 'text'],
            'school.email' => ['E-Mail', 'Funktionsadresse der Schule (nur erlaubte Domains), keine persönliche Adresse; leer = ohne.', 'email'],
            'school.website' => ['Website', 'Ohne https://, z. B. www.schule.ch; leer = ohne.', 'text'],
        ];
        foreach ($school as $key => [$label, $hint, $type]) {
            $settings->define($key, [
                'type' => $type, 'label' => $label, 'max' => 100, 'group' => self::GROUP_SCHOOL, 'hint' => $hint.$public,
                'default' => fn (): string => (string) config('registry.school.'.self::SCHOOL[$key]),
            ]);
        }
        $settings->define('school.requests_address', [
            'type' => 'text', 'label' => 'Adresse für Einteilungsgesuche', 'max' => 150, 'default' => '',
            'group' => self::GROUP_SCHOOL, 'hint' => 'Leer = Name, Strasse und PLZ Ort der Schule; keine Namen von Personen.',
        ]);
        // Sek-Formular wählbar (#124, M6): Vorgabe an (config/registry.php), seit #320 ohne Umgebungsvariable
        $settings->define(self::SCHOOL_FORM, [
            'type' => 'bool', 'label' => 'Formular der Sekundarschule verwenden (Blätter vor V8)', 'group' => self::GROUP_FORM,
            'default' => fn (): bool => (bool) config('registry.school.form', true),
            'hint' => 'Nur für Einschulungen, die noch die Blätter vor V8 verwenden; neue Einschulungen haben immer Zuteilungsentscheid 1 und 2 als eigene Dokumente. An: Übertrittsformular der Schule mit Gymnasium/Privatschule und Bemerkungen; digital unterschrieben wird das Formular. Aus: nur Zuteilungsentscheid 1 und 2 (VSA); digital unterschrieben werden die Zuteilungsentscheide.',
        ]);
        // Rückseite K4 wählbar (#124, M6, Entscheid B), unabhängig vom Formular: Vorgabe an, seit #320 ohne Umgebungsvariable
        $settings->define(self::SPECIAL_NEEDS_PAGE, [
            'type' => 'bool', 'label' => 'Formular «Fördermassnahmen» verwenden', 'group' => self::GROUP_FORM,
            'default' => fn (): bool => (bool) config('registry.school.special_needs_page', true),
            'hint' => 'An: Die Klassenlehrperson füllt das Formular aus, wenn es für ein Kind nötig ist; es wird als eigenes Dokument von Klassenlehrperson und Eltern unterschrieben. Aus: kein Formular und keine sonderpädagogischen Angaben im Übertritt. Gilt für neue Einschulungen; laufende Einschulungen behalten ihren Stand.',
        ]);
        $settings->define('school_model.divisions', [
            'type' => 'choice', 'label' => 'Abteilungen', 'options' => SchoolModel::DIVISION_CHOICES, 'default' => 'A,B,C',
            'group' => self::GROUP_MODEL, 'hint' => 'Gilt für neue Einschulungen; laufende Einschulungen behalten ihren Stand.',
        ]);
        foreach (LevelSubject::cases() as $subject) {
            $settings->define(self::LEVEL_SUBJECT_PREFIX.$subject->value, [
                'type' => 'bool', 'label' => 'Niveaufach '.$subject->label(), 'default' => false, 'group' => self::GROUP_MODEL,
                'hint' => 'Anforderungsstufe im Zuteilungsentscheid erfassen und auf ZE1/ZE2 ankreuzen; aus = kein Niveau. Höchstens drei Fächer.',
            ]);
        }
        $settings->define('school_model.levels', [
            'type' => 'choice', 'label' => 'Anforderungsstufen', 'options' => SchoolModel::LEVEL_CHOICES, 'default' => 'I,II,III',
            'group' => self::GROUP_MODEL, 'hint' => 'Stufen der Niveaufächer; ohne Niveaufach ohne Wirkung.',
        ]);
        // Vorlage der Einladung an die Schulverwaltung Primar (#157); leer = Vorgabe. Platzhalter siehe InvitationText.
        $placeholders = 'Platzhalter: {name}, {gemeinde}, {schule}, {einschulung}, {frist}, {kontakt} (ganze Kontaktzeile), {kontaktstelle}, {strasse}, {plz_ort}, {adresse}, {telefon}, {email_schule}, {signatur} (aus «'.self::GROUP_SCHOOL.'»).';
        $settings->define(self::INVITATION_SUBJECT, [
            'type' => 'text', 'label' => 'Betreff', 'max' => InvitationText::MAX_SUBJECT, 'default' => InvitationText::DEFAULT_SUBJECT,
            'group' => self::GROUP_INVITATION, 'hint' => 'Vorschlag im Dialog «Einladen»; vor dem Versand änderbar. '.$placeholders,
        ]);
        $settings->define(self::INVITATION_TEXT, [
            'type' => 'text', 'label' => 'Text', 'max' => InvitationText::MAX_TEXT, 'default' => InvitationText::DEFAULT_TEXT,
            'group' => self::GROUP_INVITATION,
            'hint' => 'Vorschlag im Dialog «Einladen»; vor dem Versand änderbar. Keine Angaben zu Kindern oder weiteren Personen. '.$placeholders.' An der Stelle {zugang} setzt Registry den Link zum Konto und den Hinweis «nicht weiterleiten» ein; fehlt {zugang}, folgen sie am Schluss.',
        ]);
        // Versand nach Mailart (#131): ID einer Verbindung des E-Mail-Versands, leer = Standard-Verbindung
        foreach (MailGroup::assignable() as $group) {
            $settings->define((string) $group->settingKey(), [
                'type' => 'text', 'label' => $group->label(), 'max' => 36, 'default' => '',
                'group' => self::GROUP_MAIL_ROUTES, 'hint' => $group->hint(),
            ]);
        }
        $settings->define(self::GUIDE_URL, [
            'type' => 'text', 'label' => 'Leitfaden der Schule (Link)', 'max' => 300, 'default' => '',
            'pattern' => '#^https://[^\s<>"]+$#', 'pattern_hint' => 'Nur Adressen mit https://.',
            'group' => self::GROUP_FORM,
            'hint' => 'Vereinbarung mit den Primarschulen zu Gesprächen ohne Einigung (z. B. PDF auf der Website der Schule); erscheint im Leitfaden für Lehrpersonen. Leer = ohne. Keine Dokumente mit Personendaten verlinken.',
        ]);
        $settings->define(self::PRIVACY_CONTACT, [
            'type' => 'email', 'label' => 'E-Mail für Fragen zum Datenschutz', 'max' => 100, 'default' => '', 'group' => self::GROUP_SCHOOL,
            'hint' => 'Funktionsadresse der Schule (nur erlaubte Domains) für Fragen und Gesuche zum Datenschutz; erscheint öffentlich unter «Datenschutz» und «Impressum». Keine persönliche Adresse. Leer = es gilt der Kontakt der Schule.',
        ]);
        $settings->define(self::PRIVACY_URL, [
            'type' => 'text', 'label' => 'Datenschutzhinweis der Schule (Link)', 'max' => 300, 'default' => '',
            'pattern' => '#^https://[^\s<>"]+$#', 'pattern_hint' => 'Nur Adressen mit https://.', 'group' => self::GROUP_SCHOOL,
            'hint' => 'Erscheint unter «Datenschutz» und Mitarbeitenden, bevor bei der ersten Anmeldung über EduKSX-Ident ein Konto entsteht. Er muss die Registry nennen. Leer = es entstehen keine Konten aus EduKSX-Ident.',
        ]);
        $settings->define(self::PROCESSORS, [
            'type' => 'text', 'label' => 'Beigezogene Dritte', 'max' => 2000, 'default' => '', 'group' => self::GROUP_SCHOOL,
            'hint' => 'Je Zeile ein Dienstleister mit Zweck und Ort der Datenbearbeitung, z. B. «Muster Hosting AG, Betrieb der Server, Schweiz». Mindestens Hosting, Betrieb und E-Mail-Versand. Erscheint nur in der Vereinbarung mit den Primarschulgemeinden ({dritte}), nicht öffentlich. Leer = die Vereinbarung bleibt ein Entwurf. Keine Namen von Personen.',
        ]);
        $settings->define(self::DISTRICT_COUNCIL, [
            'type' => 'text', 'label' => 'Zuständiger Bezirksrat', 'max' => 200, 'default' => '', 'group' => self::GROUP_SCHOOL,
            'hint' => 'Name und Adresse in einer Zeile, z. B. «Musterbezirk, Musterplatz 1, 8888 Musterhausen»; das Wort «Bezirksrat» steht schon im Brief. Erscheint nur in der Rechtsmittelbelehrung im Entscheid der Schulpflege ({bezirksrat}), nicht öffentlich. Leer = der Brief bleibt ein Entwurf. Keine Namen von Personen.',
        ]);
        $settings->define(self::DEMO_URL, [
            'type' => 'text', 'label' => 'Adresse der Demo (Link)', 'max' => 300, 'default' => fn (): string => (string) config('registry.demo_address', ''),
            'pattern' => '#^https://[^\s<>"]+$#', 'pattern_hint' => 'Nur Adressen mit https://.', 'group' => self::GROUP_SCHOOL,
            'hint' => 'Erscheint in Briefen, die {demo_adresse} verwenden (Administration › Mail - Kommunikation › Dokumente), nie in Mails. Leer = ohne.',
        ]);
        // Suchmaschinen (#238, Wunsch Markus 12.12.2026: abschaltbar in der Oberfläche); Vorgabe aus REGISTRY_SUCHMASCHINEN
        $settings->define(self::SEARCH_INDEX, [
            'type' => 'bool', 'label' => 'Öffentliche Seiten in Suchmaschinen', 'group' => self::GROUP_SEARCH,
            'default' => fn (): bool => (bool) config('registry.search_index', true),
            'hint' => 'An: Startseite, Info-Seiten, Hilfe, Impressum, Datenschutz und die übrigen Seiten der Fusszeile dürfen in Suchmaschinen erscheinen (mit sitemap.xml); Name und Kontakt der Schule werden damit auffindbar. Aus: robots.txt sperrt alles, alle Seiten «noindex». Wirkt nur in der Produktion, nie auf dev, test oder in der Demo. Seiten mit Anmeldung oder Zugang erscheinen nie. Vorgabe aus REGISTRY_SUCHMASCHINEN.',
        ]);
        // Adressen und Domains (#320): früher Umgebung, Vorgabe nur noch aus config/registry.php (leer; Tests setzen sie)
        $domainHint = 'Kommagetrennt, z. B. schule-beispiel.ch, ohne «@» und ohne https://.';
        // Gleicher Schlüssel wie der Baustein AllowedDomains von eduksx/core (eine Liste für beide); registry definiert ihn
        // neu: eigene Rubrik, ohne Sperre durch EDUKSX_ALLOWED_EMAIL_DOMAINS
        $settings->define(self::ALLOWED_DOMAINS, [
            'type' => 'text', 'label' => 'Erlaubte Domains der Schule', 'max' => 1000, 'group' => self::GROUP_ADDRESSES,
            'default' => fn (): string => implode(', ', self::configList('registry.accounts.allowed_domains')),
            'pattern' => TeacherEmailDomains::LIST_PATTERN, 'pattern_hint' => 'Nur Domains, kommagetrennt (ohne «@», ohne https://).',
            'hint' => 'Konten der Sekundarschule, Absender und Antwortadresse der Mails und die E-Mail der Schule nur aus diesen Domains (genau diese Domain). Leer = alle Domains; in Produktion bitte setzen (die Benutzerliste warnt). '.$domainHint.' Früher REGISTRY_ALLOWED_EMAIL_DOMAINS.',
        ]);
        $settings->define(self::SECONDARY_TEACHER_DOMAINS, [
            'type' => 'text', 'label' => 'Domains der Sek-Lehrpersonen', 'max' => 1000, 'group' => self::GROUP_ADDRESSES,
            'default' => fn (): string => implode(', ', TeacherEmailDomains::configured()),
            'pattern' => TeacherEmailDomains::LIST_PATTERN, 'pattern_hint' => 'Nur Domains, kommagetrennt (ohne «@», ohne https://).',
            'hint' => 'Lehrpersonen der Sekundarschule erhalten Mitteilungen zum zweiten Gespräch und zur Anhörung der Schulpflege nur an Adressen dieser Domains (oder einer Subdomain). Die Domains der Klassenlehrpersonen der Primarschulen stehen je Schulgemeinde unter Übertritt › Schulgemeinde. '.$domainHint.' Früher REGISTRY_TEACHER_EMAIL_DOMAINS.',
        ]);
        $settings->define(self::OFFICE_EMAIL, [
            'type' => 'email', 'label' => 'Funktionsadresse der Schulverwaltung', 'group' => self::GROUP_ADDRESSES,
            'default' => fn (): string => (string) config('registry.teacher_email.office_email', ''),
            'hint' => 'Erhält Mitteilungen ohne Link, z. B. wenn sich die Adresse einer Klassenlehrperson ändert oder eine Schulverwaltung Primar ein Konto beantragt; dazu Anfragen für ein Zweitgespräch ohne zuständige Schulleitung (mit Link auf die Übersicht, ohne Personendaten). Nur Funktionsadresse, keine persönliche Adresse. Leer = keine Mitteilung (in Produktion bitte setzen). Früher REGISTRY_OFFICE_EMAIL.',
        ]);
        $settings->define(self::SCHOOL_HEAD_EMAIL, [
            'type' => 'email', 'label' => 'Funktionsadresse der Schulleitung', 'group' => self::GROUP_ADDRESSES,
            'default' => fn (): string => (string) config('registry.accounts.school_head_email', ''),
            'hint' => 'Erhält eine Mitteilung, wenn jemand eine sensible Rolle (z. B. Administration, Schulleitung) beantragt oder erhält; mit Rollen aus EduKSX-Ident auch Anfragen für ein Zweitgespräch, wenn niemand sonst sicher zuständig ist. Nur Funktionsadresse. Leer = nur die betroffene Person erhält eine Mail, die Oberfläche warnt. Früher REGISTRY_SCHOOL_HEAD_EMAIL.',
        ]);
        // «Weitere Angaben» der Gemeinde (#581, Wunsch Markus 26.12.2026): kommt erst in einer späteren Version zum Zug
        $settings->define(self::MUNICIPALITY_DETAILS, [
            'type' => 'bool', 'label' => '«Weitere Angaben» bei den Schulgemeinden anzeigen', 'group' => self::GROUP_MUNICIPALITIES,
            'default' => false,
            'hint' => 'An: Unter «Schulgemeinde» stehen je Schulgemeinde in «Stammdaten bearbeiten» auch Plattform-ID und Reihenfolge. Aus: Die zwei Felder fehlen, gespeicherte Werte bleiben unverändert und wirken weiter.',
        ]);
        // Digitale Unterschrift ohne Papier (#731, Entscheid E8): erst nach rechtlicher Bestätigung durch die Schule
        $settings->define(self::DIGITAL_SIGNATURE, [
            'type' => 'choice', 'label' => 'Digitale Unterschrift ersetzt das Papier', 'options' => DigitalSignature::CHOICES,
            'default' => DigitalSignature::NONE, 'group' => self::GROUP_SIGNATURE,
            'hint' => 'Zuerst im Reiter «Bestätigungen» festhalten, für welche Wege die digitale Unterschrift nach rechtlicher Prüfung genügt. Gilt für das Übertrittsformular und die Zuteilungsentscheide 1 und 2, nicht für die Beilage «Fördermassnahmen». Auf Papier unterschreiben bleibt immer möglich. Danach bitte den Terminplan und die Vorinformation der Klassenlehrpersonen unter «Korrespondenzvorlagen» und eigene Fassungen der Mail-Vorlage «Erinnerung fehlende Unterschriften» anpassen.',
        ]);
        // DeepSign von Hand (#825, Auflage 2196): erst nach Klärung von Vertrag, Ablage und Löschung
        $settings->define(self::SIGNATURE_PLACEHOLDERS, [
            'type' => 'bool', 'label' => 'Platzhalter von DeepSign in den Zuteilungsentscheiden', 'default' => false, 'group' => self::GROUP_SIGNATURE,
            'hint' => 'Nur für Schulen, die Dokumente von Hand bei DeepSign hochladen. An: Die Vorschau zeigt in jedem Unterschriftsfeld den Platzhalter #deepsign#, und beim Zuteilungsentscheid 1 und 2 gibt es zusätzlich eine Datei zum Hochladen, in der die Platzhalter unsichtbar sind. Ausdruck, Versand über die Schnittstelle und E-Mails an Eltern enthalten nie Platzhalter. Zuerst im Reiter «Bestätigungen» festhalten, dass Vertrag, Ablage und Löschung bei DeepSign geklärt sind.',
        ]);
        // Geschlecht «divers» in Escola (#880): Der Wert von Escola ist nicht öffentlich beschrieben, darum trägt ihn die Schule ein
        $settings->define(self::ESCOLA_DIVERSE, [
            'type' => 'text', 'label' => 'Wert für «divers» beim Geschlecht', 'max' => 30, 'default' => '', 'group' => self::GROUP_ESCOLA,
            'hint' => 'Steht in der Importdatei bei Kindern und Eltern mit Geschlecht «divers», genau wie Escola den Wert erwartet. Bitte zuerst bei Escola nachfragen. Leer = das Feld bleibt leer und wird in Escola von Hand ergänzt.',
        ]);
        // Provisorische Zuteilung für Eltern (#294, F1 Markus 14.12.2026): Systemschalter UND Freigabe der KLP je Klasse
        $settings->define(self::PARENT_PROVISIONAL, [
            'type' => 'bool', 'label' => 'Provisorische Zuteilung im Elternzugang erlauben', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'An: Die Klassenlehrperson kann unter «Elterninfo» für ihre Klasse freigeben, dass die Eltern die provisorische Zuteilung (Abteilung und Stufen) im Elternzugang sehen, mit dem Vermerk «provisorisch, massgebend ist der Zuteilungsentscheid». Aus: Eltern sehen sie nie. Wirkt nur mit eingeschaltetem Elternzugang. Nie in Briefen oder E-Mails.',
        ]);
        // Einteilungsgesuch im Elternzugang (#746, E7): erst nach der Ergänzung der Datenschutz-Folgenabschätzung (Auflage 1996)
        $settings->define(self::PARENT_WISHES, [
            'type' => 'bool', 'label' => 'Einteilungsgesuche im Elternzugang erlauben', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'Erst einschalten, wenn die Schule die Datenschutz-Folgenabschätzung um dieses Formular ergänzt hat. An: Eltern stellen ihr Gesuch (Schulhaus, mit oder nicht mit einem Kind, Lehrperson) im Elternzugang bis zur Frist «Einteilungsgesuche bis» im Terminplan; ohne Frist ist die Eingabe geschlossen. Aus: Eltern sehen die Seite nicht, eingegangene Gesuche bleiben unter «Zuteilungswünsche», zurückziehen lassen sie sich dann nur über die Verwaltung. Wirkt nur mit eingeschaltetem Elternzugang.',
        ]);
        // Anmeldung ohne Brief (#745, U113): erst nach der Ergänzung der Datenschutz-Folgenabschätzung (Auflage 2184)
        $settings->define(self::PARENT_LOGIN_WITHOUT_LETTER, [
            'type' => 'bool', 'label' => 'Anmeldung im Elternzugang ohne Brief erlauben', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'Erst einschalten, wenn die Schule die Datenschutz-Folgenabschätzung um diesen Weg ergänzt hat. An: Die Klassenlehrperson kann einzelne Personen mit bestätigter E-Mail-Adresse, die das wünschen, auf «ohne Brief» stellen. Sie fordern auf der Anmeldeseite einen Code per E-Mail an und sehen weniger: Namen, eigene Kontaktangaben und den Gesprächstermin. Aus: Diese Zugänge gelten sofort nicht mehr, auch laufende Anmeldungen enden. Wirkt nur mit eingeschaltetem Elternzugang.',
        ]);
        // Zweite Person einladen (#846, U122): erst nach der Ergänzung der Datenschutz-Folgenabschätzung (Auflage 2217)
        $settings->define(self::PARENT_PERSON_INVITATIONS, [
            'type' => 'bool', 'label' => 'Einladung einer zweiten Person im Elternzugang erlauben', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'Erst einschalten, wenn die Schule die Datenschutz-Folgenabschätzung um diese Einladung ergänzt hat. An: Ist nur eine erziehungsberechtigte Person erfasst, kann sie die zweite mit Vorname, Name und E-Mail-Adresse einladen. Diese erhält einen Link per E-Mail und den Code von der ersten Person, trägt ihre eigenen Angaben ein und sieht nichts zum Kind. Das Sekretariat prüft die Erziehungsberechtigung und übernimmt oder lehnt ab. Aus: Offene Einladungen gelten sofort nicht mehr, die erste Person meldet die zweite wie bisher selbst. Wirkt nur mit eingeschaltetem Elternzugang.',
        ]);
        // Klassenzuteilung im Elternzugang (#739, U105): erst nach der Ergänzung der Datenschutz-Folgenabschätzung (Auflage 2044)
        $settings->define(self::PARENT_CLASS_ANNOUNCEMENT, [
            'type' => 'bool', 'label' => 'Klassenzuteilung im Elternzugang erlauben', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'Erst einschalten, wenn die Schule die Datenschutz-Folgenabschätzung um diese Mitteilung ergänzt hat, und nur, wenn sie nicht über ein anderes System läuft, z. B. Escola. An: Nach dem Abschluss der Einteilung sehen die Eltern 14 Tage lang nur Klasse, Schulhaus und Klassenlehrperson ihres Kindes. Den Termin und die E-Mails löst die Verwaltung unter «Lernende einteilen» aus. Wirkt nur mit eingeschaltetem Elternzugang und eingeschalteter Klasseneinteilung.',
        ]);
        // Datum des Standortgesprächs per E-Mail (#744, U103): erst nach der Ergänzung der Datenschutz-Folgenabschätzung (Auflage 2070)
        $settings->define(self::TALK_DATE_MAILS, [
            'type' => 'bool', 'label' => 'Datum des Standortgesprächs per E-Mail mitteilen', 'group' => self::GROUP_PARENTS,
            'default' => false,
            'hint' => 'Erst einschalten, wenn die Schule die Datenschutz-Folgenabschätzung um diese E-Mails ergänzt sowie Rechtsgrundlage und Vertrag mit dem Mailanbieter geprüft hat. An: Die Klassenlehrperson teilt das geplante Datum auf der Seite des Kindes per Knopf mit, nie automatisch. Eltern erhalten es nur mit eingeschaltetem Elternzugang und bestätigter Adresse. An der Sekundarschule sind nur Lehrpersonen wählbar, die die Schulleitung unter «Zweitgespräche & ZE2», Register «Lehrpersonen», dafür freigegeben und vorher informiert hat. Die E-Mails nennen weder Kind noch Klasse.',
        ]);
        // Sprachen des Elternzugangs (#842, U123): Vorgabe an, je Sprache ausschaltbar (#888, Auflage 2224)
        ParentLanguages::define($settings);
        // Erscheinungsbild (#251, #785, DS11): Vorgaben und wählbare Themes der Schule
        Appearance::define($settings);
        // Mail-Vorlagen und Signatur der Sek (#315): unter Administration › Mail - Kommunikation
        MailTemplates::define($settings);
        // Dokumentvorlagen (#585): ebenfalls dort, Reiter «Dokumente»
        DocumentTemplates::define($settings);
        Letterhead::define($settings);
    }

    /** Ort der Schule für «Ort, Datum» in Briefen: aus «PLZ Ort», ohne PLZ. */
    public static function schoolPlace(): string
    {
        return trim((string) preg_replace('/^\s*(?:[A-Z]{1,2}-)?\d{4,5}\s+/', '', self::school()['locality']));
    }

    /**
     * Angaben der Sekundarschule für das Formular (Platzhalter); bei unlesbaren Einstellungen die Vorgaben.
     *
     * @return array{name: string, office: string, street: string, locality: string, phone: string, email: string, website: string, requests_address: string}
     */
    public static function school(): array
    {
        $values = [];
        try {
            $settings = app(Settings::class);
            foreach (self::SCHOOL as $key => $field) {
                $values[$field] = trim($settings->string($key));
            }
            $requests = trim($settings->string('school.requests_address'));
        } catch (Throwable $e) {
            Log::warning('Angaben der Schule aus den Einstellungen nicht lesbar.', ['exception' => $e::class]);
            foreach (self::SCHOOL as $field) {
                $values[$field] = (string) config('registry.school.'.$field);
            }
            $requests = '';
        }
        $values['requests_address'] = $requests !== ''
            ? $requests
            : implode(', ', array_filter([$values['name'], $values['street'], $values['locality']]));

        /** @var array{name: string, office: string, street: string, locality: string, phone: string, email: string, website: string, requests_address: string} */
        return $values;
    }

    /**
     * Kontaktzeile der Schule (#314, ersetzt REGISTRY_CONTACT): «Kontaktstelle Name, Strasse, PLZ Ort, Tel. …, E-Mail»
     * aus «Kontakt und Anschrift Sekundarschule». Für Mails, Fristhinweise und Seiten mit einer Zeile Kontakt.
     */
    public static function contact(): string
    {
        $school = self::school();

        return implode(', ', array_filter([
            trim($school['office'].' '.$school['name']),
            $school['street'],
            $school['locality'],
            $school['phone'] !== '' ? 'Tel. '.$school['phone'] : '',
            $school['email'],
        ], fn (string $part): bool => $part !== ''));
    }

    /**
     * Angaben für Seiten (Kontaktblock, Impressum): nur Funktionsangaben der Schule, ohne Adresse für Gesuche.
     *
     * @return array{name: string, office: string, street: string, locality: string, phone: string, email: string, website: string}
     */
    public static function schoolContact(): array
    {
        $school = self::school();
        unset($school['requests_address']);

        return $school;
    }

    /** Sprungmarke einer Rubrik auf der Seite «Einstellungen», z. B. für «Kontakt und Anschrift Sekundarschule». */
    public static function groupAnchor(string $group): string
    {
        return 'rubrik-'.Str::slug($group, language: 'de');
    }

    /**
     * Platzhalter der Anschrift für Mailvorlagen (#314, abgestimmt mit Mail - Kommunikation #315): {schule}, {kontakt}
     * (ganze Kontaktzeile), {kontaktstelle}, {strasse}, {plz_ort}, {adresse} (Strasse, PLZ Ort), {telefon},
     * {email_schule} (nicht die Adresse der Empfänger:in), {website}.
     *
     * @return array{schule: string, kontakt: string, kontaktstelle: string, strasse: string, plz_ort: string, adresse: string, telefon: string, email_schule: string, website: string}
     */
    public static function contactPlaceholders(): array
    {
        $school = self::school();

        return [
            'schule' => $school['name'],
            'kontakt' => self::contact(),
            'kontaktstelle' => $school['office'],
            'strasse' => $school['street'],
            'plz_ort' => $school['locality'],
            'adresse' => implode(', ', array_filter([$school['street'], $school['locality']], fn (string $part): bool => $part !== '')),
            'telefon' => $school['phone'],
            'email_schule' => $school['email'],
            'website' => $school['website'],
        ];
    }

    /** Link zum Leitfaden der Schule (#218, Auflage 689): nur gültige https-Adresse, sonst null. */
    public static function guideUrl(): ?string
    {
        return self::link(self::GUIDE_URL);
    }

    /** Datenschutzhinweis der Schule (#432 C2 N2): nur gültige https-Adresse, sonst null. */
    public static function privacyUrl(): ?string
    {
        return self::link(self::PRIVACY_URL);
    }

    /** Adresse für Fragen zum Datenschutz (#397); '' = es gilt der Kontakt der Schule. */
    public static function privacyContact(): string
    {
        try {
            return trim(app(Settings::class)->string(self::PRIVACY_CONTACT));
        } catch (Throwable) {
            return '';
        }
    }

    /** Beigezogene Dritte für die Vereinbarung (#585); '' = nicht erfasst. */
    public static function processors(): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", app(Settings::class)->string(self::PROCESSORS)));
    }

    /** Bezirksrat für die Rechtsmittelbelehrung (#780), leer = nicht erfasst. */
    public static function districtCouncil(): string
    {
        return trim(app(Settings::class)->string(self::DISTRICT_COUNCIL));
    }

    /** Adresse der Demo für Briefe (#579): nur gültige https-Adresse, sonst null. */
    public static function demoAddress(): ?string
    {
        return self::link(self::DEMO_URL);
    }

    private static function link(string $key): ?string
    {
        try {
            $url = trim(app(Settings::class)->string($key));
        } catch (Throwable) {
            return null;
        }

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /**
     * Domains der Sek-Lehrpersonen (#320); unlesbar = Vorgabe aus der Konfiguration.
     *
     * @return list<string>
     */
    public static function secondaryTeacherDomains(): array
    {
        try {
            return TeacherEmailDomains::split(app(Settings::class)->string(self::SECONDARY_TEACHER_DOMAINS));
        } catch (Throwable) {
            return TeacherEmailDomains::configured();
        }
    }

    /**
     * Erlaubte Domains der Schule (#320, früher REGISTRY_ALLOWED_EMAIL_DOMAINS); leer = alle.
     *
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        try {
            return TeacherEmailDomains::split(app(Settings::class)->string(self::ALLOWED_DOMAINS));
        } catch (Throwable) {
            return self::configList('registry.accounts.allowed_domains');
        }
    }

    /** Funktionsadresse der Schulverwaltung für Mitteilungen (#320, früher REGISTRY_OFFICE_EMAIL); '' = keine. */
    public static function officeEmail(): string
    {
        return self::address(self::OFFICE_EMAIL, 'registry.teacher_email.office_email');
    }

    /** Funktionsadresse der Schulleitung (#320, früher REGISTRY_SCHOOL_HEAD_EMAIL); '' = keine. */
    public static function schoolHeadEmail(): string
    {
        return self::address(self::SCHOOL_HEAD_EMAIL, 'registry.accounts.school_head_email');
    }

    private static function address(string $key, string $config): string
    {
        try {
            return trim(app(Settings::class)->string($key));
        } catch (Throwable) {
            return trim((string) config($config, ''));
        }
    }

    /** @return list<string> */
    private static function configList(string $key): array
    {
        $value = config($key, []);

        return TeacherEmailDomains::split(implode(',', array_map(fn (mixed $d): string => is_string($d) ? $d : '', is_array($value) ? $value : [])));
    }

    /** Platzhalter von DeepSign (#825): nur eingeschaltet und mit Bestätigung von Vertrag, Ablage und Löschung (#847, Auflage 2196). */
    public static function signaturePlaceholders(): bool
    {
        return self::signaturePlaceholdersChosen() && SchoolApprovals::valid(SchoolApprovals::SIGNATURE_UPLOAD) !== null;
    }

    /** Einstellung allein, ohne Bestätigung; unlesbar zählt als aus. */
    public static function signaturePlaceholdersChosen(): bool
    {
        try {
            return app(Settings::class)->bool(self::SIGNATURE_PLACEHOLDERS);
        } catch (Throwable) {
            return false;
        }
    }

    /** Für welche Wege die digitale Unterschrift das Papier ersetzt (#731); unlesbar oder unbekannt = keiner. */
    public static function digitalSignature(): string
    {
        try {
            $value = app(Settings::class)->string(self::DIGITAL_SIGNATURE);
        } catch (Throwable) {
            return DigitalSignature::NONE;
        }

        return array_key_exists($value, DigitalSignature::CHOICES) ? $value : DigitalSignature::NONE;
    }

    /** Systemschalter «Provisorische Zuteilung im Elternzugang» (#294, Auflage 1110); unlesbar = aus. */
    public static function parentProvisional(): bool
    {
        try {
            return app(Settings::class)->bool(self::PARENT_PROVISIONAL);
        } catch (Throwable) {
            return false;
        }
    }

    /** Systemschalter «Einteilungsgesuche im Elternzugang» (#746, Auflage 1996); unlesbar = aus. */
    public static function parentWishes(): bool
    {
        try {
            return app(Settings::class)->bool(self::PARENT_WISHES);
        } catch (Throwable) {
            return false;
        }
    }

    /** Systemschalter «Anmeldung im Elternzugang ohne Brief» (#745); unlesbar = aus. */
    public static function parentLoginWithoutLetter(): bool
    {
        try {
            return app(Settings::class)->bool(self::PARENT_LOGIN_WITHOUT_LETTER);
        } catch (Throwable) {
            return false;
        }
    }

    /** Systemschalter «Einladung einer zweiten Person» (#846, Auflage 2217); unlesbar = aus. */
    public static function parentPersonInvitations(): bool
    {
        try {
            return app(Settings::class)->bool(self::PARENT_PERSON_INVITATIONS);
        } catch (Throwable) {
            return false;
        }
    }

    /** Systemschalter «Datum des Standortgesprächs per E-Mail» (#744, Auflage 2070); unlesbar = aus. */
    public static function talkDateMails(): bool
    {
        try {
            return app(Settings::class)->bool(self::TALK_DATE_MAILS);
        } catch (Throwable) {
            return false;
        }
    }

    /** Systemschalter «Klassenzuteilung im Elternzugang» (#739, Auflage 2044); unlesbar = aus. */
    public static function parentClassAnnouncement(): bool
    {
        try {
            return app(Settings::class)->bool(self::PARENT_CLASS_ANNOUNCEMENT);
        } catch (Throwable) {
            return false;
        }
    }

    /** Wert für «divers» in der Escola-Importdatei (#880). */
    public static function escolaDiverse(): string
    {
        try {
            return trim((string) app(Settings::class)->get(self::ESCOLA_DIVERSE));
        } catch (Throwable) {
            return '';
        }
    }

    /** «Weitere Angaben» der Gemeinde anzeigen und speichern (#581). */
    public static function municipalityDetails(): bool
    {
        try {
            return app(Settings::class)->bool(self::MUNICIPALITY_DETAILS);
        } catch (Throwable) {
            return false;
        }
    }

    /** Mehrzeilige Felder (Textfeld statt Eingabezeile). */
    public static function multiline(string $key): bool
    {
        return $key === self::INVITATION_TEXT || $key === SchoolHolidays::SETTING || $key === self::PROCESSORS;
    }

    /**
     * Vorlage der Einladung an die Schulverwaltung Primar (#157): [Betreff, Text]; leer oder unlesbar → Vorgabe.
     *
     * @return array{0: string, 1: string}
     */
    public static function invitationTemplate(): array
    {
        try {
            $settings = app(Settings::class);
            $subject = trim($settings->string(self::INVITATION_SUBJECT)) ?: trim((string) $settings->definition(self::INVITATION_SUBJECT)->defaultValue());
            $text = trim($settings->string(self::INVITATION_TEXT)) ?: trim((string) $settings->definition(self::INVITATION_TEXT)->defaultValue());
        } catch (Throwable $e) {
            Log::warning('Vorlage der Einladung aus den Einstellungen nicht lesbar.', ['exception' => $e::class]);
            $subject = $text = '';
        }

        return [$subject !== '' ? $subject : InvitationText::DEFAULT_SUBJECT, $text !== '' ? $text : InvitationText::DEFAULT_TEXT];
    }

    /** Pflichtfelder ohne «leer»: Stichtag, ZE1, Gültigkeit der Zugänge und Absenderadresse. */
    public static function required(string $key): bool
    {
        return in_array($key, ['school_year.cutoff', 'rounds.submission_due', 'rounds.links_valid_until', 'mail.from_address', 'school.name', 'school.street', 'school.locality'], true);
    }

    /** Gespeicherten Tag «MM-TT» als «TT.MM.» anzeigen; anderes (leer, ungültig) unverändert. */
    public static function displayDay(string $value): string
    {
        return preg_match(self::DAY_PATTERN, $value, $m) === 1 ? $m[2].'.'.$m[1].'.' : $value;
    }

    /** Eingabe «TT.MM.» als gespeicherte Form «MM-TT»; leer bleibt leer, keine gültige Eingabe → null. */
    public static function parseDay(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }
        if (preg_match(self::DAY_INPUT_PATTERN, $input, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[1], 2000)) {
            return null;
        }

        return sprintf('%02d-%02d', (int) $m[2], (int) $m[1]);
    }

    /** Gültiger Kalendertag MM-TT (29. Februar erlaubt). */
    public static function validDay(string $value): bool
    {
        if (preg_match(self::DAY_PATTERN, $value, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[1], (int) $m[2], 2000);
    }

    /**
     * Vorgeschlagene Termine und Fristen einer neuen Einschulung (Y-m-d) im Jahr des Schulbeginns; ungültige oder leere → null.
     *
     * @return array<string, string|null>
     */
    public static function roundDefaults(int $schoolYearStart): array
    {
        $settings = app(Settings::class);
        $result = [];
        foreach (self::DEADLINES as $field => $key) {
            $value = $settings->string($key);
            $year = in_array($field, self::PREVIOUS_YEAR, true) ? $schoolYearStart - 1 : $schoolYearStart;
            $result[$field] = self::validDay($value) && checkdate((int) substr($value, 0, 2), (int) substr($value, 3, 2), $year)
                ? $year.'-'.$value
                : null;
        }

        return $result;
    }

    /** Vorgeschlagene Erinnerung in Tagen; null = keine. */
    public static function reminderDays(): ?int
    {
        $days = app(Settings::class)->int('reminders.default_days_before');

        return $days > 0 ? $days : null;
    }

    /**
     * Gilt der Absender aus den Einstellungen (`mail.from_*`)? Ja, solange registry nicht über eine Standard-Verbindung
     * des E-Mail-Versands versendet – also ohne geprüfte Standard-Verbindung oder wenn der Versand über die Umgebung
     * gesperrt ist (#107, Entscheid 3, Auflage 283, `MailRouting`). Sonst ist der Absender der Standard-Verbindung
     * massgebend und die Felder sind schreibgeschützt.
     */
    public static function senderFromSettings(): bool
    {
        return MailConnections::locked() || MailRouting::activeConnection() === null;
    }

    /** Standard-Verbindung des E-Mail-Versands; null ohne Verbindung oder vor der Migration. */
    public static function defaultConnection(): ?MailConnection
    {
        try {
            // Tabelle zuerst prüfen: eine fehlgeschlagene Abfrage bricht in PostgreSQL die laufende Transaktion ab
            if (! Schema::hasTable((new MailConnection)->getTable())) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        return MailConnections::default();
    }

    /**
     * Absender, wenn in der Administration abweichend von der Vorgabe gespeichert; sonst null (dann gilt config/mail.php).
     *
     * @return array{address: string, name: string}|null
     */
    public static function mailFrom(): ?array
    {
        try {
            $settings = app(Settings::class);
            $address = $settings->string('mail.from_address');
            if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                return null;
            }
            if ($address === (string) config('mail.from.address') && $settings->string('mail.from_name') === (string) config('mail.from.name')) {
                return null;
            }

            return ['address' => $address, 'name' => $settings->string('mail.from_name')];
        } catch (Throwable $e) {
            Log::warning('Absender aus den Einstellungen nicht lesbar.', ['exception' => $e::class]);

            return null;
        }
    }
}
