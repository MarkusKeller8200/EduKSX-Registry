import type { ParentAccessStatus } from '@/types/parent-access';

/** Seite «Elterninfo» der Klassenlehrperson (App\Http\Controllers\Uebertritt\ParentAccessController). */
export type Guardian = ParentAccessStatus & {
    id: string;
    position: number;
    name: string;
    /** ganze Adresse, nur wenn sich die Anmeldung ohne Brief einrichten lässt (#745) */
    without_letter_email: string | null;
    /** Die Verwaltung hat zuletzt auf Brief zurückgestellt */
    login_reset_on: string | null;
};

export type ParentStudent = {
    id: string;
    family_name: string;
    given_name: string;
    has_appointment: boolean;
    /** Angaben (#225 E2, O8): nur «bestätigt am» und «Korrektur offen» */
    reports: {
        open: boolean;
        confirmed_on: string | null;
        /** nur Namen und Kontaktangaben, Anmeldung ohne Brief */
        partial: boolean;
    };
    /** Vorinformation (#228 E5): Stand je Kind, ohne wer; bei Widerspruch «discuss» */
    preinfo: 'none' | 'agreed' | 'discuss';
    /** Einladung (#226 E3) */
    invitation: {
        state: 'not_invited' | 'invited' | 'changed';
        invited_on: string | null;
        mails: number;
        /** Briefe ohne Code */
        letters: number;
        /** noch nicht gedruckte Briefe mit Code */
        code_letters: number;
    };
    guardians: Guardian[];
};

/** Summen der Klasse, gleiche Regel wie Versand und PDF */
export type InvitationPreview = {
    children: number;
    mails: number;
    letters: number;
    code_letters: number;
    codes_printed: number;
};

/** Text der Einladung und Freigabe der provisorischen Zuteilung (#291 L5, #294 L8) */
export type ParentInfo = {
    subject: string;
    intro: string;
    lock_version: number;
    /** Elternzugang und Systemschalter in den Haupteinstellungen an */
    provisional_allowed: boolean;
    provisional_released: boolean;
    max_subject: number;
    max_intro: number;
    /** Mail wie versendet; `subject` und `intro` gelten bei leeren Feldern */
    preview: {
        subject: string;
        intro: string;
        blocks: {
            type: string;
            runs: {
                text: string;
                bold: boolean;
                link: boolean;
                /** Stelle der Einleitung */
                intro: boolean;
            }[];
        }[];
    };
};
