import type { WorkState } from '@/components/class-state';

/** Einschulung, soweit «Klassen und Zugänge» sie braucht */
export type AccessRound = {
    id: string;
    name: string;
    status: string;
    /** Links gehen nur bei zugänglicher Einschulung hinaus */
    accessible: boolean;
    reopened: boolean;
    held: boolean;
    submission_due_on: string;
    links_valid_until_on: string;
};

export type AccessTeacher = {
    id: string;
    name: string;
    /** nur mit dem Recht für die Zugänge (Auflage 1721) */
    email: string | null;
    /** dienstliche Notiz der Primar (#180), nur mit Verwaltungsrecht */
    note: string | null;
    /** Klassen, für die eine neue Adresse sofort einen neuen Link erhält */
    new_link_classes: string[];
    link: {
        id: string | null;
        sent_at: string | null;
        expires_at: string;
        revoked: boolean;
        locked: boolean;
        state: 'sent' | 'queued' | 'failed' | 'expired' | 'revoked' | 'locked';
        last_reminder_at: string | null;
    } | null;
};

/** Klasse, wie sie die Detailansichten brauchen */
export type AccessClass = {
    id: string;
    name: string;
    school: string;
    municipality_id: string;
    deadline_extended_until: string | null;
};

/** Klasse in der Übersicht «Klassen und Zugänge» */
export type ListedClass = AccessClass & {
    school_id: string;
    municipality: string;
    /** ohne Kinder «nicht eintretend» (#67) */
    students: number;
    submitted: number;
    not_entering: number;
    due_on: string;
    state: WorkState;
    teachers: AccessTeacher[];
};
