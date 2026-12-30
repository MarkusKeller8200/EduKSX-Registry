export type LegalContent = {
    laws: { heading: string; paragraphs: string[] }[];
    supplement: string;
    collection: string;
    vsa_templates: string;
    form_version: string;
};

/** Fassung zur Auswahl: von EduKSX geliefert oder von der Schule angelegt */
export type LegalVersion = {
    source: 'eduksx' | 'own';
    key: string;
    label: string;
    checked_on: string;
    content: LegalContent;
    /** nur eigene Fassungen */
    lock_version: number | null;
};

/** Für eine Einschulung freigegebene Kopie einer Fassung */
export type LegalRelease = {
    id: string;
    source: 'eduksx' | 'own';
    label: string;
    checked_on: string;
    content: LegalContent;
    valid_from: string;
    released_at: string;
    released_by: string | null;
    /** geplant, oder heute freigegeben und noch auf keinem Blatt */
    cancellable: boolean;
    state: 'current' | 'planned' | 'past';
};

export type Edition = {
    number: number;
    label: string;
    checked_on: string;
    content: LegalContent;
};
