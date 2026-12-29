/** Seite «Angaben» im Elternzugang (App\Transition\Parents\Details\DetailPage). */

export type DetailTarget = 'student' | 'guardian';

export type DetailRow = {
    target: DetailTarget;
    /** leer bei Angaben, zu denen es nur einen Hinweis gibt */
    field: string;
    label: string;
    value: string | null;
    type:
        | 'text'
        | 'tel'
        | 'email'
        | 'birth'
        | 'past'
        | 'gender'
        | 'relationship'
        | 'authority'
        | 'country'
        | 'language'
        | 'ahv'
        | 'note';
    correctable: boolean;
    /** Meldung eingegangen und noch nicht entschieden */
    pending: boolean;
    /** gemeldeter Wert; bei der AHV-Nummer nie */
    reported: string | null;
};

export type DetailStatus =
    | 'check'
    | 'confirmed'
    | 'submitted'
    | 'hidden'
    | 'info';

export type DetailArea = {
    key: 'child' | 'contact' | 'school' | 'guardians' | 'emergency';
    title: string;
    status: DetailStatus;
    rows: DetailRow[];
};

export type DetailChoices = {
    relationships: { value: string; label: string }[];
    /** Antworten auf «Erziehungsberechtigt» (#877) */
    authorities: { value: string; label: string }[];
    /** Vorschläge; null ohne Brief */
    suggestions: { country: string[]; language: string[] } | null;
    /** JJJJ-MM: Hier öffnet der Kalender für das Geburtsdatum des Kindes */
    birthMonth: string;
};
