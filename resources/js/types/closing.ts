/** Seite «Abschluss und Datenübernahme» (RoundExportController). */
export type ClosingRound = {
    id: string;
    name: string;
    school_year: string;
    status: string;
    status_label: string;
    /** gesperrt nach dem Zurückspielen einer Sicherung */
    held: boolean;
    closed_at: string | null;
    lock_version: number;
};

/** Zahlen der eingeteilten Lernenden (#116), ohne Namen */
export type ExportCounts = {
    /** mit massgebender Abteilung, in allen drei Dateien */
    exportable: number;
    not_entering: number;
    without_placement: number;
    /** davon noch ohne Sek-Schulhaus bzw. ohne Sek-Klasse */
    without_house: number;
    without_class: number;
    /** mit Sek-Klasse, aber ohne erfasste Klassenlehrperson (#736) */
    without_teacher: number;
};

export type FileKind = 'list' | 'cmi' | 'escola';

export type Transfer = {
    /** letzter Download je Datei */
    downloads: Record<
        FileKind,
        { at: string; count: number; number: boolean | null } | null
    >;
    state: 'no_download' | 'open' | 'outdated' | 'confirmed';
    confirmed_at: string | null;
};

export type FileField = { name: string; sensitive: boolean; empty: boolean };

export type ChecklistPoint = {
    key:
        | 'placement'
        | 'house'
        | 'class'
        | 'signatures'
        | 'proceedings'
        | 'parent_reports'
        | 'transfer';
    /** none: Bereich ausgeschaltet; hidden: kein Recht auf die Angabe */
    state: 'done' | 'open' | 'none' | 'hidden';
    open: number;
};

/** Was der Abschluss auslöst (#645) */
export type ClosingEffects = {
    open_students_count: number;
    running_signatures_count: number;
    work_deleted_on: string;
    /** Klassenlehrpersonen der Sek: erfasst, nie erfasst oder am `work_deleted_on` gelöscht (#870) */
    class_teachers: 'present' | 'none' | 'deleted';
    special_needs_deleted_on: string;
    personal_deleted_on: string;
    primary_access_ends_on: string;
    /** so lange sehen Eltern die Klassenzuteilung noch (#739) */
    class_announcement_until: string | null;
};
