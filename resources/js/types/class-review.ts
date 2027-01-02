import type { AccessClass, AccessTeacher } from '@/types/class-access';

/** Prüfstatus einer Schulgemeinde vom Server (`ClassReviewController`) */
export type ReviewStatus = 'open' | 'error' | 'changed' | 'checked';

export type ReviewClass = AccessClass & {
    /** seit der Bestätigung geändert */
    changed: boolean;
    teachers_count: number;
    /** leer ohne invitations.write */
    teachers: AccessTeacher[];
};

export type ReviewMunicipality = {
    id: string;
    name: string;
    classes_count: number;
    teachers_count: number;
    /** eintretende Kinder ohne Klasse */
    unassigned_count: number;
    status: ReviewStatus;
    review: {
        reviewed_at: string | null;
        reviewer: string | null;
        stale: boolean;
        valid: boolean;
    };
    /** was sich seit der Bestätigung geändert hat, je Zeile ein Satz */
    changes: string[];
    /** false: Bestätigung von vor #690, die Änderungen sind nicht vollständig bekannt */
    changes_complete: boolean;
    /** Kennung des angezeigten Stands, geht beim Bestätigen mit */
    seen: string;
    classes: ReviewClass[];
    /** nicht freigegebene Domains, je Domain einmal; leer ohne invitations.write */
    domains: {
        domain: string;
        teachers: number;
        /** warum sich die Domain nicht freigeben lässt */ blocked:
            | string
            | null;
    }[];
    allowed_domains: string[];
    classes_without_teacher: { id: string; name: string; school: string }[];
    /** Name und Adresse nur mit invitations.write, sonst null (nur Klassen) */
    address_issues: {
        id: string;
        name: string | null;
        email: string | null;
        classes: string;
        issue: string;
    }[];
    duplicates: { key: string; subject: string; hint: string }[];
    /** Elternadressen (#327): Zahl der Kinder; Namen nur mit read_personal, nie Adressen */
    parent_address_count: number;
    parent_address_issues: {
        id: string;
        name: string;
        class: string;
        issues: string[];
    }[];
};

export type ExclusionReason =
    | 'not_reviewed'
    | 'no_teacher'
    | 'departed'
    | 'invalid_email'
    | 'active_link';

export type BulkInvitations = {
    count: number;
    /** `via_ident`: Vorschlag oder Zugang über EduKSX-Ident, nur als Zahl */
    skipped: Record<ExclusionReason | 'via_ident', number>;
    recipients: {
        key: string;
        name: string;
        email: string;
        class: string;
        school: string;
        municipality: string;
    }[];
    excluded: {
        key: string;
        name: string | null;
        class: string;
        school: string;
        municipality: string;
        reason: ExclusionReason;
    }[];
};

/** Was auf der Seite direkt korrigiert werden darf; nicht Erlaubtes fehlt. */
export type ReviewActions = {
    canReview: boolean;
    onConfirm: (m: ReviewMunicipality) => void;
    onWithdraw: (m: ReviewMunicipality) => void;
    onAddress?: (klass: ReviewClass, teacher: AccessTeacher) => void;
    onAssign?: (klass: ReviewClass) => void;
    onStudents?: (klass: ReviewClass, m: ReviewMunicipality) => void;
    onDomain?: (domain: string, m: ReviewMunicipality) => void;
};
