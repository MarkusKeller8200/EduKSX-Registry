/** Prüfstatus eines eingereichten Übertrittsformulars (App\Transition\Form\ReviewState) */
export type ReviewStatus =
    | 'unreviewed'
    | 'answered'
    | 'changed'
    | 'query'
    | 'reviewed';

export type ReviewSort = 'eingang' | 'eingang-neu' | 'stand' | 'name';

/** Auswahl der Prüfliste; steht in der Adresse, darum nur IDs, Status und Sortierung */
export type ReviewSelection = {
    gemeinde: string | null;
    schulhaus: string | null;
    klasse: string | null;
    status: ReviewStatus | null;
    sortierung: ReviewSort;
    /** Kennung der Liste für den Prüfmodus; was sie bedeutet, weiss nur der Server (Auflage 1914) */
    liste: string | null;
};

export type ReviewRow = {
    id: string;
    family_name: string;
    given_name: string;
    municipality_id: string | null;
    municipality: string | null;
    school_id: string | null;
    school: string;
    class_id: string | null;
    class: string;
    submitted_at: string | null;
    /** nur mit offener Rückfrage */
    reopened_at: string | null;
    state: ReviewStatus;
    /** Platz je Sortierung, vom Server wie im Prüfmodus */
    ranks: Record<ReviewSort, number>;
};

/** Prüfmodus auf der Seite des Kindes */
export type ReviewQueue = {
    selection: ReviewSelection;
    /** noch zu prüfende Formulare der Auswahl, dieses eingeschlossen */
    pending: number;
    next_url: string | null;
    list_url: string;
};
