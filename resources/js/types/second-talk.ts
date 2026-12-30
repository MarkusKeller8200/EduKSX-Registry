/** Bearbeitungsstand eines Zweitgesprächs (App\Transition\Process\SecondTalkState) */
export type TalkState =
    | 'recorded'
    | 'requested'
    | 'assigned'
    | 'notified'
    | 'scheduled'
    | 'completed'
    | 'reviewed'
    | 'no_agreement'
    | 'cancelled';

export type TalkPlan = {
    lock_version: number;
    secondary_teacher_name: string;
    secondary_teacher_email: string;
    date: string | null;
    time: string | null;
    place: string | null;
    /** Termin von der Klassenlehrperson eingetragen (#215) */
    scheduled_by_teacher: boolean;
    notified_at: string | null;
    changed_since_notice: boolean;
};

export type TalkCase = {
    id: string;
    name: string;
    state: TalkState;
    /** Formular noch nicht abgeschlossen (Auflage 261) */
    draft: boolean;
    class: string;
    school: string;
    class_teachers: string[];
    /** ZE1 inzwischen «einverstanden»: Planung entfällt (Auflage 262) */
    cancelled: boolean;
    /** Antrag ZE1 und Abteilungswunsch der Eltern (#214) */
    division: string | null;
    parent_division: string | null;
    /** Einladung der Eltern (#230): nur Kinder des eigenen Schulhauses (Schulleitung) */
    can_invite: boolean;
    /** Empfänger:innen der Elternmail zur Auswahl (Auflage 729), Adresse gekürzt */
    guardians: { id: string; name: string; email: string | null }[];
    /** Kontaktangaben geschützt: ohne Einladungsbrief (#1012) */
    contacts_hidden: boolean;
    /** Schulleitung des Primarschulhauses; reachable = Adresse aus einer Domain der Schulgemeinde (#703) */
    primary_heads: { name: string; reachable: boolean }[];
    plan: TalkPlan | null;
};

/** Lehrperson zur Auswahl (#216): gemeldet durch die Schulleitung oder bereits von Hand verwendet */
export type TalkTeacher = {
    name: string;
    email: string;
    phone: string | null;
    availability: string | null;
    house: string | null;
    divisions: string[];
    /** übernimmt nach den Sommerferien eine 1. Klasse: nicht wählbar */
    takes_first_class: boolean;
    listed: boolean;
    talks: number;
    /** Schulleitung: nur Gespräche des eigenen Schulhauses gezählt (#439) */
    talks_partial: boolean;
};

/** Eintrag der Liste, die die Schulleitung pflegt; ohne Anzahl Gespräche (Auflage 683) */
export type ListedTeacher = {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    availability: string | null;
    house_id: string | null;
    house: string | null;
    divisions: string[];
    takes_first_class: boolean;
    /** auch für Standortgespräche freigegeben (#744) */
    joins_location_talks: boolean;
    lock_version: number;
};

export type RequestStatus = 'open' | 'planned' | 'done' | 'cancelled';

export type TalkRequest = {
    id: string;
    lock_version: number;
    student_id: string;
    name: string;
    class: string;
    school: string;
    class_teachers: string[];
    /** null = automatische Anfrage ohne Nachricht (#703) */
    message: string | null;
    requested_at: string;
    status: RequestStatus;
    /** Schulhaus der Sek und zuständige Schulleitung; leer = Verwaltung Sek */
    house: string | null;
    responsible: string[];
    /** Schulleitung des Primarschulhauses, nur Namen (Auflage 1913) */
    primary_heads: string[];
    plan: {
        secondary_teacher_name: string;
        date: string | null;
        time: string | null;
        place: string | null;
    } | null;
};

/** Handlungen an einem Fall; die Rückfragen dazu stehen einmal auf der Seite */
export type TalkActions = {
    /** laufende Einschulung */
    editable: boolean;
    parentMail: boolean;
    /** Fall mit nicht gespeicherter Planung: zuerst speichern, dann senden */
    edited: string | null;
    onNotify: (row: TalkCase) => void;
    onInvite: (row: TalkCase) => void;
};
