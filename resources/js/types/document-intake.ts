/** Status eines Blatts im Dokumenteneingang (App\Signature\IntakeState) */
export type IntakeState =
    | 'recognized'
    | 'paper_only'
    | 'unknown'
    | 'existing'
    | 'invalid'
    | 'processed';

/** Ergebnis der Prüfung eines einzelnen Blatts */
export type PaperResult = {
    student: {
        id: string;
        name: string;
        class: string | null;
        school: string;
        round: string;
    };
    document: string;
    document_label: string;
    printed_on: string | null;
    current: boolean;
    state: IntakeState;
    /** eine digitale Unterschrift läuft und wird mit dem Bestätigen zurückgezogen */
    signature_running: boolean;
    /** ohne Recht für die Rückseite bleibt offen, ob eine digitale Unterschrift läuft (Auflage 1948) */
    signature_hidden: boolean;
    /** Kennung dieser Prüfung; bestätigt wird nur das angezeigte Blatt */
    check: string | null;
    note: string | null;
};

/** Blatt eines Stapels, wie es der Server erkannt hat */
export type StackEntry = {
    index: number;
    pages: number[];
    status:
        | 'ready'
        | 'confirmed'
        | 'scan_missing'
        | 'paper_only'
        | 'stale'
        | 'not_confirmable'
        | 'incomplete'
        | 'no_right'
        | 'unknown';
    state: IntakeState;
    /** false: Auf dem Blatt kann die AHV-Nummer stehen, nur das Papier zählt (#520) */
    stores_scan: boolean;
    /** Formulare V8: alle Seiten des Blatts da und geordnet */
    complete: boolean;
    student: {
        id: string;
        name: string;
        class: string | null;
        school: string;
    } | null;
    document: string | null;
    document_label: string | null;
    printed_on: string | null;
};

export type Stack = {
    entries: StackEntry[];
    /** zufällige Kennung des geprüften Stapels; Ablegen nur mit ihr */
    batch: string | null;
};

export type StackLimits = {
    pages: number;
    file_mb: number;
    pages_per_document: number;
};
