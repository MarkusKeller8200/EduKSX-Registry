import type { Handover } from '@/components/handover-consent';
import type { ImageConsent } from '@/components/image-consent-result';
import type { OnsiteProps } from '@/components/onsite-signature';
import type { ParentMailProps } from '@/components/parent-decision-mail';
import type { ParentWishes } from '@/components/parent-wishes';
import type { SchoolDetailValues } from '@/components/school-details';
import type { SecondTalkProps } from '@/components/second-talk-appointment';
import type { SecondTalkRequestProps } from '@/components/second-talk-request';
import type { SignatureSignee } from '@/components/signature-status';
import type { TalkMail } from '@/components/talk-date-mail';
import type { FormProgress } from '@/lib/form-steps';

export type Personal = {
    family_name: string;
    given_name: string;
    born_on: string;
    nationality_code: string;
    first_language_code: string;
    street_address: string;
    postal_code: string;
    locality: string;
    phone: string;
    reviewed: boolean;
};

export type Guardian = {
    /** erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877) */
    authority: string;
    relationship_type: string;
    last_name: string;
    first_name: string;
    email: string;
    mobile_phone: string;
};

export type Decision = {
    division: string;
    /** Anforderungsstufe je Niveaufach (#124), z. B. { mathematics: 'II' } */
    levels: Record<string, string>;
    decided_place: string;
    decided_on: string;
    conversation_held_on: string;
    conversation_place: string;
    conversation_remark: string;
    /** Positionen der Personen am Gespräch (#831), leer = nicht festgehalten */
    guardians_present: number[];
    /** Aktennotiz zum Zweitgespräch (#325), nur ZE2 */
    file_note?: string;
    parent_consent: string;
    parents_declared_place: string;
    parents_declared_on: string;
};

export type TransitionFormData = {
    /** Stand der Eingaben für die Konfliktprüfung (#26, #604) */
    lock_version: number;
    personal: Personal;
    /** «Schule und Unterricht» prüft die Klassenlehrperson (#874) */
    schooling: SchoolDetailValues;
    /** Vermerk «Mit den Eltern geprüft» im Schritt «Daten prüfen» (#193); gespeichert wird nur der Zeitpunkt */
    data_checked: boolean;
    /** Zusatzformular (Rückseite) erforderlich (Z7, #202); nur mit Rückseite in der Einschulung */
    special_needs_required: boolean;
    guardians: Record<'1' | '2', Guardian>;
    /** Gespräch voraussichtliche Zuteilung (#66, U34) */
    preliminary_talk_on: string;
    /** Standortgespräch (#744): geplantes Datum und Freigabe für den Elternzugang */
    preliminary_talk_planned_on: string;
    preliminary_talk_shared: boolean;
    /** Mit wem es vereinbart ist (#1080): Platz der Person oder leer */
    preliminary_talk_with: '' | '1' | '2';
    ze1: Decision & {
        /** in_person oder correspondence (#66, U35) */
        conversation_mode: string;
        /** Abteilungswunsch der Eltern bei «nicht einverstanden» (#214); sonst leer */
        parent_division: string;
        /** nur mit dem Formular der Sekundarschule (#124, M6) */
        is_registered_gymnasium?: boolean;
        is_registered_private_school?: boolean;
        is_registered_sport_school?: boolean;
        /** «Weitere Beilagen vorhanden», nur Formulare V8 (#825) */
        has_attachments?: boolean;
    };
    ze2: Decision & {
        secondary_teacher_name: string;
        school_head_name: string;
        secondary_teacher_email: string;
        school_head_email: string;
    };
    remarks: {
        remarks: string;
        remarks_signed_place: string;
        remarks_signed_on: string;
    };
};

export type Option = { value: string; label: string };

export type TeacherNumber = {
    /** received: nachgetragen, mismatch: als falsch gemeldet; beides prüft die Schulverwaltung */
    state: 'missing' | 'recorded' | 'received' | 'mismatch';
    editable: boolean;
    viewable: boolean;
    /** Blatt «Personaldaten» zur Unterschrift, auch ohne Nummer */
    printable: boolean;
};

export type TransitionFormProps = Omit<TransitionFormData, 'remarks'> & {
    relationships: { value: string; label: string }[];
    authorities: { value: string; label: string }[];
    municipality: string;
    /** Datum per E-Mail mitteilen (#744); null, solange der Schalter aus ist */
    talk_mail: TalkMail | null;
    /** Herkunft nur bis zum Abschluss der Klasse (RS10) */
    origin_visible: boolean;
    /** AHV-Nummer (RS11, #1081): nur der Stand, nie der Wert; zum Kontrollieren lädt ihn die Seite auf Knopfdruck */
    /** null: mit einem Zugang über EduKSX-Ident nie sichtbar (#510, Auflage 1540) */
    social_security_number: TeacherNumber | null;
    /** all: Zugang über EduKSX-Ident, ohne Rückseite und AHV-Nummer; special_needs: mit echten Daten ohne Konto, nur ohne Rückseite (#1044) */
    protected_elsewhere: 'all' | 'special_needs' | null;
    /** Beilage ohne Konto (#1044): derselbe Verweis bei jedem Kind */
    special_needs_link: boolean;
    /** ohne Formular der Sekundarschule null (#124, M6) */
    remarks: TransitionFormData['remarks'] | null;
    /** Datum des Vermerks «Mit den Eltern geprüft» (Y-m-d, Europe/Zurich), sonst null */
    data_checked_on: string | null;
    /** Lehrperson im ZE2 aus der Planung vorausgefüllt und noch nicht gespeichert (#598) */
    ze2_prefilled: boolean;
    /** Zum Schulhaus ist keine Schulleitung erfasst (#735) */
    school_head_missing: boolean;
    /** Provisorische Zuteilung der Klasse (#288, Auflage 1104): nur Angebot zum Übernehmen; null ohne Vorschlag */
    ze1_proposal: { division: string; levels: Record<string, string> } | null;
    /** Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer, Stufen */
    school_model: { divisions: Option[]; subjects: Option[]; levels: Option[] };
    /**
     * Formular der Sekundarschule (#124, M6); ohne: nur ZE1/ZE2, kein Gymnasium/Privatschule, keine Bemerkungen und
     * kein PDF des Formulars; digital unterschrieben werden dann die Zuteilungsentscheide
     */
    school_form: boolean;
    /** Formulare V8 (#825): je Dokument ein Blatt, dazu die Personaldaten */
    forms_v8: boolean;
    signature_placeholders: boolean;
    /** Erziehungsberechtigte mit eigenem Blatt der Personaldaten (Auflage 2192) */
    personal_sheets: { position: number; name: string }[];
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B), unabhängig vom Formular */
    special_needs_page: boolean;
    /** Für die Rückseite sind Angaben gespeichert (Rückfrage vor dem Ausschalten, Z7) */
    special_needs_has_data: boolean;
    student: {
        id: string;
        class: string;
        school: string;
        submitted: boolean;
        special_needs_completed: boolean;
        due_on: string;
        locked: boolean;
        locked_message: string | null;
        /** Terminplan: Gespräch voraussichtliche Zuteilung bis (#66) */
        preliminary_talk_due_on: string | null;
        /** Terminplan: Meldung Gespräche ohne Einigung bis (#213) */
        second_talk_report_due_on: string | null;
        /** Rückfrage der Verwaltung (#113): Grund aus fester Auswahl, sonst null */
        query_reason: string | null;
        /** Kontakt der Sekundarschule für Fragen zur Rückfrage (sie nennt bewusst nur einen festen Grund) */
        query_contact: string | null;
    };
    /** Termin des Zuteilungsgesprächs (#198), geplant auf «Gespräche planen»; Datum und Zeit in Europe/Zurich */
    conversation_appointment: {
        date: string | null;
        time: string | null;
        place: string | null;
    } | null;
    /** Planung des zweiten Gesprächs (#114); Termin und Ort legt die KLP fest (#215) */
    second_talk: SecondTalkProps | null;
    /** Anfrage Zweitgespräch (#229) */
    second_talk_request: SecondTalkRequestProps | null;
    /** Zuteilungswünsche der Eltern (#204): nur selbst erfasste und der Hinweis auf ein direktes Gesuch, Auswahl nur aus der eigenen Klasse */
    wishes: ParentWishes;
    /** Stand beim Laden; Speichern und Abschliessen melden einen Konflikt, wenn er nicht mehr aktuell ist (#26). */
    lock_version: number;
    /** Stand des eigenen Speicherns, nur gleich danach (#604) */
    saved_version: number | null;
    missing: Record<string, string>;
    /** Fortschritt je Schritt (#919): nur Ja/Nein, nur dieses Kind */
    progress: FormProgress;
    /** alle nötigen Unterschriften liegen vor, unabhängig vom Stand des Formulars */
    signed: boolean;
    /** eigene Klasse für «Lernende wechseln»: nur Namen, kein Stand (Auflage 2316) */
    classmates: { id: string; name: string }[];
    signature: {
        available: boolean;
        test_mode: boolean;
        documents: SignatureDocument[];
    };
    /** Unterschrift vor Ort (#201, U44): nach dem Abschluss, vor Ablauf der Frist */
    onsite: OnsiteProps;
    /** PDF ZE1/ZE2 per E-Mail an die Eltern (#205, Z6); null, solange die Funktion aus ist */
    parent_mail: ParentMailProps | null;
    /** Angaben der Eltern im Elternzugang (#225 E2, O8): nur Stand; null, solange der Elternzugang aus ist */
    parent_reports: {
        open: boolean;
        confirmed_on: string | null;
    } | null;
    /** Bildverwendung (#878): geltendes Ergebnis; null = Elternzugang aus */
    image_consent: ImageConsent | null;
    /** Einwilligung zu weiteren Angaben (#1081); collects: noch erfassbar */
    handover: Handover & { collects: boolean; editable: boolean };
    /** Eltern dürfen auf das Gespräch verzichten (#879) */
    talk_waiver_allowed: boolean;
    /** Vorinformation der Eltern (#228 E5): nur der Stand, ohne wer; null = Elternzugang aus */
    parent_preinfo: 'none' | 'agreed' | 'discuss' | null;
};

export type SignatureDocument = {
    kind: string;
    label: string;
    recipients: { role_label: string; name: string; email: string }[];
    problems: string[];
    includes_second_stage: boolean;
    /** alle Unterschriften liegen vor Ort vor (#858) */
    onsite_signed_on: string | null;
    status: string | null;
    status_label: string;
    failure: string | null;
    active: boolean;
    signees: SignatureSignee[];
};
