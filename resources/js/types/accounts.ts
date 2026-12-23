/** Angaben der Seiten Administration › Benutzer (#43). */
export type Account = {
    id: string;
    name: string;
    email: string;
    role: string;
    role_label: string;
    role_fixed: boolean;
    /** Rolle gilt seit dem Rückweg nicht, lässt sich gleich wieder vergeben (#322) */
    role_dormant: boolean;
    two_factor: boolean;
    /** Ohne eigenes Passwort: Anmeldung nur über EduKSX-Ident (#432) */
    ident_only: boolean;
    /** Gesperrt, bis sich die Person mit gültiger Funktion über EduKSX-Ident anmeldet (#432) */
    returns_by_login: boolean;
    /** davon jene, die auch die Administration öffnen kann, mit neuer Frist (#432) */
    reopenable: boolean;
    /** Bis dann ist eine Anmeldung über EduKSX-Ident mit passender Funktion nötig, sonst folgt die Sperre (#432) */
    ident_login_due_on: string | null;
    disabled: boolean;
    /** Aus EduKSX-Ident gemeldete, zurückgehaltene Löschung oder Sperre (#430) */
    ident_held: 'delete' | 'lock' | null;
    /** Zugang ruht nach dem Bestandsabgleich mit EduKSX-Ident (#431) */
    ident_paused: 'unknown' | 'unassigned' | null;
    /** Zusatzrolle «Auskunft» wirksam (#261) */
    subject_access: boolean;
    /** Seit der Frist gesperrt: löschen oder entsperren (#436) */
    deletion_due: boolean;
    last_login_on: string | null;
};

/** Zusatzrolle «Auskunft» auf der Kontoseite (#261). */
export type SubjectAccessState = {
    since: string | null;
    effective: boolean;
    denial: string | null;
    pending_request: boolean;
};

/** Verknüpfung mit EduKSX-Ident (#442), ohne Kennung; `problem` = warum lösen und freigeben hier nicht geht. */
export type IdentLinkState = {
    linked_at: string | null;
    blocked_at: string | null;
    released_until: string | null;
    problem: string | null;
    release_problem: string | null;
};

export type RoleRequestRow = {
    id: string;
    target_id: string;
    target_name: string;
    role_label: string;
    mandate_reference: string;
    requester_name: string;
    status: 'pending' | 'approved' | 'rejected' | 'expired';
    expires_at: string | null;
    can_approve: boolean;
    can_reject: boolean;
};

export type Option = { value: string; label: string };

export const REQUEST_STATUS: Record<RoleRequestRow['status'], string> = {
    pending: 'offen',
    approved: 'bestätigt',
    rejected: 'abgelehnt',
    expired: 'verfallen',
};

/** Offener Antrag auf Löschung eines geschützten Kontos (#436). */
export type DeletionRequestRow = {
    id: string;
    name: string;
    role_label: string;
    reference: string;
    requester_name: string;
    expires_at: string | null;
    /** letztes Konto mit der Verwaltung der Zuweisungen */
    last_org_admin: boolean;
    /** weshalb diese Person nicht bestätigen kann */
    block_reason: string | null;
    can_confirm: boolean;
    is_own: boolean;
    can_reject: boolean;
};

/** Löschung eines gesperrten Kontos auf der Kontoseite (#436). */
export type DeletionState = {
    due_on: string;
    block_reason: string | null;
    second_person: boolean;
    last_org_admin: boolean;
    request: DeletionRequestRow | null;
};
