/** Einheitlicher Stand einer Aufgabe (`App\Transition\Assistant\TaskStatus`) */
export type AllocationStatus =
    | 'pending'
    | 'running'
    | 'attention'
    | 'overdue'
    | 'done';

/** Aufgabe der Zuteilung (`Assistant::cockpit`), nur Zahlen */
export type AllocationTask = {
    /** Nummer im ganzen Ablauf */
    number: number;
    key: string;
    label: string;
    office: string;
    status: AllocationStatus;
    status_label: string;
    /** warum «Handlungsbedarf» besteht */
    reason: string | null;
    /** null: keine Zahl, z. B. ohne Recht dazu */
    measure: { done: number; total: number; text: string } | null;
    progress: string | null;
    /** Das Konto sieht den Stand; sonst steht der Schritt neutral da */
    known: boolean;
    deadline: string | null;
    links: { href: string; label: string }[];
    note: string | null;
    current: boolean;
};

export type SignatureClass = {
    id: string;
    name: string;
    school: string;
    /** alle Kinder der Klasse, auch ohne nötige Unterschrift */
    students: number;
    signed: number;
    missing: number;
    /** Kinder, die eine Unterschrift brauchen */
    total: number;
    /** null: niemand braucht eine Unterschrift */
    status: AllocationStatus | null;
    status_label: string | null;
};

export type Signatures = {
    /** ob zusätzlich der Papierausdruck nötig ist (`DigitalSignature::paperHint`) */
    paper_hint: string;
    due_on: string | null;
    /** warum zurzeit keine Erinnerung möglich ist, oder null */
    blocked: string | null;
    missing: number;
    classes: SignatureClass[];
};

/** Vorschau der Erinnerung (`Reminders::signaturePreview`) */
export type SignatureReminderPreview = {
    /** Kennung des gezeigten Stands, geht beim Versand mit */
    key: string;
    recipients: {
        key: string;
        class: string;
        school: string;
        name: string;
        email: string;
        missing: number;
    }[];
    excluded: {
        key: string;
        class: string;
        school: string;
        name: string | null;
        missing: number;
        reason: 'no_link' | 'reminded';
    }[];
    mail: { subject: string; body: string } | null;
};

export type AllocationPage = {
    round: { id: string; name: string; status: string; status_label: string };
    /** Einschulung, deren Übertrittsdaten gelöscht werden (#669); dann ist `round` null */
    archived: string | null;
    rounds: { id: string; school_year: string }[];
    tasks: AllocationTask[];
    /** Anzahl geplanter Zuteilungsgespräche, ohne Namen und Termine */
    planned_talks: number | null;
    signatures: Signatures;
    can_remind: boolean;
};
