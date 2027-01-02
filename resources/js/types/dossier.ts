import { DOCUMENT_PATH } from '@/lib/document-path';
import type { Handover } from '@/components/handover-consent';
import type { ImageConsent } from '@/components/image-consent-result';
import type { Option, Wish } from '@/components/placement-wishes';
import type { SignatureSignee } from '@/components/signature-status';
import type { SignedOriginal } from '@/components/signed-originals';
import type { ReviewQueue, ReviewStatus } from '@/types/form-review';

/** Angaben der Seite «Dossier» (`verwaltung/kinder/show`), gemeinsam für «Campus» und «Klassisch». */
export type ExitOutcomeProps = {
    value: string | null;
    label: string | null;
    recorded_at: string | null;
    recorded_by: string | null;
    editable: boolean;
    not_placed: boolean;
};

export type Guardian = {
    position: number;
    /** erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877) */
    authority: 'parental' | 'information' | 'none';
    relationship: string;
    last_name: string;
    first_name: string | null;
    email: string | null;
    mobile_phone: string | null;
    /** Vermerk «keine Zustellung» (#327) */
    no_delivery?: boolean;
    /** darf laut Schulverwaltung Primar die Adresse des Kindes sehen (#874) */
    address_released?: boolean;
};

export type StudentView = {
    id: string;
    family_name: string;
    given_name: string;
    born_on: string;
    class: string;
    personal?: {
        /** Kontaktangaben geschützt und für diese Rolle verborgen (#999): alle Kontaktfelder sind null */
        contacts_hidden: boolean;
        street_address: string | null;
        postal_code: string | null;
        locality: string | null;
        phone: string | null;
        reviewed_at: string | null;
        guardians: Guardian[];
        image_consent: ImageConsent;
        /** Antworten zu weiteren Angaben (#1081); null: nur wer sie erfasst, sieht sie */
        handover: Handover | null;
    };
    /** Sprache und Herkunft: je ein eigenes Recht (#322), ohne Recht fehlt der Schlüssel */
    first_language_code?: string | null;
    nationality_code?: string | null;
    social_security_number?: string;
    /** keine Einwilligung der Eltern (#1081); dann fehlt special_needs */
    handover_hint?: string;
    special_needs?: {
        measures: {
            type: string;
            detail: string | null;
            started_in: string | null;
            provider_name: string | null;
            recommendation: string | null;
        }[];
        disadvantage_compensation: boolean | null;
        disadvantage_compensation_note: string | null;
        special_attention: boolean | null;
        special_attention_note: string | null;
        records_access: string | null;
        /** Widersprüche zwischen mehreren Lehrpersonen, mit Herkunft (#1044) */
        conflicts: string[];
    } | null;
    /** solange special_needs null ist (#1044): wer noch nicht fertig ist und ob sich Angaben widersprechen, ohne Inhalt */
    special_needs_open?: { unfinished: string[]; conflict: boolean };
};

export type NumberNoteKind =
    | 'supplement'
    | 'supplement_ignored'
    | 'delivery_ignored'
    | 'mismatch';

export type SocialSecurityNumberProps = {
    editable: boolean;
    /** Die Schule führt die AHV-Nummer noch nicht: eine früher erfasste lässt sich nur löschen (#1081) */
    deletable: boolean;
    /** Steht sie auf dem Blatt «Personaldaten»? Nicht bei einer Sperre */
    printable: boolean;
    /** Stand des Kindes beim Laden, gegen Überschreiben */
    version: number;
    /** Nachtrag oder gemeldete Abweichung zum Prüfen, nur Sekretariat (#1081) */
    note: { kind: NumberNoteKind; at: string | null } | null;
    /** Fehler der gespeicherten Nummer, nur mit Leserecht */
    problem: string | null;
    /** andere Kinder derselben Einschulung mit derselben Nummer, nur mit Leserecht */
    duplicates: { id: string; name: string }[];
};

export type DossierProps = {
    student: StudentView;
    authorities: { value: string; label: string }[];
    /** null ohne Personalien */
    contact_protected: boolean | null;
    /** Personen, deren Adresse nur wenig von jener des Kindes abweicht (#874) */
    similar_addresses: string[];
    social_security_number: SocialSecurityNumberProps;
    round_id: string;
    /** Schuljahr des Eintritts, kurz */
    school_year: string;
    status_label: string;
    decisions:
        | {
              stage: number;
              division: string | null;
              /** Anforderungsstufen als Kurztext (#124), leer ohne Niveaus */
              levels: string;
              parent_consent: string | null;
              conversation_held_on: string | null;
              talk_waived: boolean;
              by_correspondence: boolean;
              /** Beziehung der Personen am Gespräch (#831), leer ohne Angabe oder Recht */
              present: string[];
              paper_received_on: string | null;
              /** Aktennotiz zum Zweitgespräch (#325), nur ZE2 */
              file_note?: string | null;
          }[]
        | null;
    /** Prozess nach VSA (#66), nur mit Recht «Zuteilung lesen» nach dem Abschluss */
    preliminary_talk_on: string | null;
    /** PDF der Zuteilungsentscheide nach VSA (mit Bemerkungen zum Gespräch) */
    decision_pdfs: boolean;
    /** massgebende Zuteilung samt Schulpflege und Rekurs sichtbar (#747) */
    effective_visible: boolean;
    board: Board | null;
    placement: string | null;
    gymnasium: boolean | null;
    private_school: boolean | null;
    sport_school?: boolean | null;
    /** Formular der Sekundarschule (#124, M6); ohne: kein Gymnasium/Privatschule und kein PDF Formular */
    school_form: boolean;
    /** Formulare V8 (#825) */
    forms_v8: boolean;
    has_attachments: boolean | null;
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B); ohne: keine Rückseite und keine Papierbestätigung */
    special_needs_page: boolean;
    special_needs_completed: boolean;
    paper_confirmed: boolean;
    form_paper_confirmed_on: string | null;
    personal_data_confirmed_on: string | null;
    /** Scans unterschriebener Blätter (#231), nur Dokumente mit Recht */
    scans: {
        document: string;
        label: string;
        pages: number;
        stored_on: string | null;
        delete_after: string;
        /** null: altes Formular, auf dem die AHV-Nummer stehen kann, ohne Recht darauf (#446) */
        url: string | null;
        /** Kontaktangaben geschützt (#999): nur für die Schulverwaltung zu öffnen */
        contacts_hidden: boolean;
    }[];
    /** Unterschriebene Blätter im Original, geltend und ersetzt (#833), nur Dokumente mit Recht */
    signed_originals: SignedOriginal[];
    /** Kontaktangaben geschützt: vor dem Weitergeben warnen */
    signed_originals_protected: boolean;
    submitted: boolean;
    reopened_at: string | null;
    reopen_reason: string | null;
    reopen_reasons: { value: string; label: string }[];
    /** Prüfstand der Sek-Verwaltung (#113) */
    review: {
        state: 'none' | ReviewStatus;
        state_label: string;
        reviewed_at: string | null;
        /** angezeigter Stand; «geprüft» gilt nur dafür */
        version: string;
        decisions_visible: boolean;
    };
    /** Prüfmodus aus der Prüfliste (#691), sonst null */
    review_queue: ReviewQueue | null;
    round_closed: boolean;
    due_on: string;
    deadline_passed: boolean;
    /** null ohne Klasse */
    class_id: string | null;
    /** Rückseite nur, wenn die Einschulung sie verwendet (#124, Auflage 338) */
    // ze2: Zuteilungsentscheid 2 als eigenes Dokument (ohne Formular der Sekundarschule, bei Nichteinigung, #124)
    signatures: { form: Signature; ze2?: Signature; special_needs?: Signature };
    signature_downloads: {
        form: boolean;
        ze2: boolean;
        special_needs: boolean;
    };
    /** Zurückziehen, erneut senden, Papier bestätigen je Dokument (Rückseite mit eigenem Recht, Z7, #202) */
    signature_control: {
        form: boolean;
        ze2: boolean;
        special_needs: boolean;
    };
    not_entering: NotEntering;
    /** Resultat nach dem Abschluss (#324): Wert nur mit Recht, sonst nur «nicht einzuteilen» */
    exit_outcome?: ExitOutcomeProps | null;
    exit_outcomes?: Option[];
    /** Einteilungswünsche (#115): null ohne Recht «Wünsche erfassen» */
    wishes: Wish[] | null;
    wish_kinds: Option[];
    /** Auswahl (#204): Sek-Schulhäuser und Kinder derselben Einschulung (ohne dieses Kind) */
    wish_houses: Option[];
    wish_students: Option[];
    wish_outcomes: Option[];
    wish_reasons: Option[];
    wish_hint: string;
    /** Klasseneinteilung (#31): null ohne «Einteilen» und «Zuteilung lesen» */
    class_assignment: {
        house: string | null;
        class: string | null;
        division_changed: boolean;
        changed_after_completion: boolean;
    } | null;
    /** Auskunft nach § 20 IDG (#23): nur mit der Zusatzrolle «Auskunft» */
    subject_access: boolean;
};

/** «Kind tritt nicht in die Sekundarschule ein» (#67, U31); Zahlen vom Server, ohne Inhalte */
export type NotEntering = {
    at: string | null;
    can_mark: boolean;
    /** die Liste der Primarschule bleibt bis zum Abschluss ihrer Lieferung (#1031) */
    delivery_copy: boolean;
    /** ohne das Recht: Hinweis, wer das Kind markieren kann */
    ask_others: boolean;
    preview: {
        signatures_running: number;
        signed_documents: number;
        escola_files: number;
        /** eingeteilt in Sek-Schulhaus bzw. Sek-Klasse (#31, Auflage 542) */
        class_assignment: boolean;
    } | null;
    escola_open: number;
    deepsign_open: number;
};

/** Stufe 3: Schulpflege der Sekundarstufe mit Rekurs (#66, U29, U38) */
export type Board = {
    /** nur mit board_write (Auflage 2240) */
    hearing_held_on?: string | null;
    hearing_absence?: string | null;
    lock_version: number;
    referred_on: string | null;
    referral_responsible: string | null;
    referral_responsible_label: string | null;
    decided_on: string | null;
    division: string | null;
    /** Anforderungsstufe je Niveaufach (#124), z. B. { mathematics: 'II' } */
    levels: Record<string, string>;
    /** Kurztext, z. B. «Mathematik II, Englisch I»; leer ohne Niveaus */
    levels_label: string;
    decision_reference: string | null;
    notified_on: string | null;
    appeal_filed_on: string | null;
    appeal_decided_on: string | null;
    appeal_outcome: string | null;
    appeal_outcome_label: string | null;
    appeal_division: string | null;
    appeal_levels: Record<string, string>;
    appeal_levels_label: string;
    appeal_reference: string | null;
    /** Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer, Stufen */
    school_model: {
        divisions: Option[];
        subjects: Option[];
        levels: Option[];
    };
};

export type Signature = {
    kind: 'form' | 'ze2' | 'special_needs';
    label: string;
    status: string | null;
    status_label: string;
    failure: string | null;
    sent_at: string | null;
    completed_at: string | null;
    stored: boolean;
    active: boolean;
    withdrawable: boolean;
    /** Unterschrift vor Ort (#201): nur das Datum, nie das Bild */
    onsite_signed_on: string | null;
    signees: SignatureSignee[];
};

/** Pfadteil je Dokument (Routen der Verwaltung) */
export const KIND_PATH: Record<Signature['kind'], string> = {
    form: 'formular',
    ze2: DOCUMENT_PATH.ze2,
    special_needs: 'rueckseite',
};

export const CONSENT: Record<string, string> = {
    agreed: 'einverstanden',
    disagreed: 'nicht einverstanden',
};
