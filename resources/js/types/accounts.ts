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
    /** E-Mail-Adresse noch nicht bestätigt: Anmeldung erst danach (#593) */
    unconfirmed: boolean;
    /** Schulgemeinde eines Kontos der Schulverwaltung Primar */
    municipality: string | null;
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

/** Sperren und zweiter Faktor auf der Kontoseite (#532). */
export type AccountAccess = {
    can_lock: boolean;
    causes: { value: string; label: string }[];
    /** Grund der Sperre, nur für Personen, die sperren dürfen */
    cause: string | null;
    locked_by_ident: boolean;
    /** Warum gerade diese Person nicht entsperrt */
    unlock_problem: string | null;
    can_reset: boolean;
    /** Zurücksetzen geht nur auf dem Server */
    on_server: boolean;
    second_person: boolean;
    /** Geschütztes Konto: angeben, wie die Anfrage geprüft wurde (ZF11) */
    check_required: boolean;
    checks: { value: string; label: string }[];
    /** Zu zweit, weil die Kontoverwaltung die E-Mail-Adresse geändert hat */
    address_changed: boolean;
    /** Die Person weist sich beim Link nur mit einem Code aus */
    code_required: boolean;
    contact_missing: boolean;
    /** Zurückgesetzt, aber noch nicht neu eingerichtet */
    waiting: boolean;
    request: {
        requester_name: string;
        expires_at: string;
        is_own: boolean;
        block_reason: string | null;
    } | null;
    /** Code für die Person, nur für diese eine Anzeige */
    code: string | null;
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
    released_elsewhere: boolean;
    /** Name des anderen Kontos, für das die Freigabe gilt (#477) */
    target: string | null;
    decision: 'new_account' | 'other_account' | 'account' | null;
    decision_until: string | null;
    /** Warum diese Person nicht über ein neues oder anderes Konto entscheidet */
    decision_problem: string | null;
    /** Neue Konten aus Ident sind eingeschaltet */
    new_account: boolean;
    targets: { id: string; name: string; email: string }[];
};

/** Geprüfter Code der Person, nur für die nächste Anzeige (#477) */
export type IdentRequest = {
    previous: boolean;
    target: { id: string; name: string; email: string } | null;
    expires_at: string;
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
    /** Grund, warum die Person noch nicht bestätigen darf */
    approve_blocked: string | null;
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
    /** ohne Wartezeit beantragt: Konto einer lernenden Person */
    learner: boolean;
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

/** Öffnen nach Prüfung zu zweit (#484) */
export type ReopeningReview = {
    problem: string | null;
    reasons: { value: string; label: string }[];
    request: {
        reason: string;
        requester_name: string;
        expires_at: string;
        is_own: boolean;
        block_reason: string | null;
    } | null;
};

/** Löschung eines gesperrten Kontos auf der Kontoseite (#436). */
export type DeletionState = {
    due_on: string;
    block_reason: string | null;
    second_person: boolean;
    last_org_admin: boolean;
    request: DeletionRequestRow | null;
    /** Konto aus EduKSX-Ident: Löschung ohne Wartezeit, wenn es einer lernenden Person gehört (#488) */
    learner: { block_reason: string | null } | null;
    /** Gründe zum Behalten; null = Behalten steht nicht an */
    keep_reasons: Record<string, string> | null;
    /** Das letzte Öffnen von Hand ist gebraucht: danach nur noch nach Prüfung oder nie mehr */
    last_reopening: 'review' | 'never' | null;
};

/** Freigabe geschützter Angaben in den Listen einer Schulgemeinde (#1031) */
export type DeliveryReviewRow = {
    id: string;
    name: string;
    municipality?: string;
    /** Einschulung */
    round: string;
    groups: string[];
    reference: string;
    requester_name: string;
    status: 'pending' | 'approved' | 'rejected' | 'expired' | 'ended';
    expires_at: string;
    can_approve: boolean;
    approve_blocked: string | null;
    can_reject: boolean;
    can_end: boolean;
};
