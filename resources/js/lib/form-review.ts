import { normalizeSearch } from '@eduksx/ui';
import type { ReviewRow, ReviewSelection } from '@/types/form-review';

const query = (selection: ReviewSelection) => {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(selection)) {
        if (value !== null && value !== 'eingang') {
            params.set(key, value);
        }
    }

    return params;
};

/** Adresse der Prüfliste mit der Auswahl, ohne Suchtext; die ZE2-Formulare stehen im Register «Formularprüfung» (#702). */
export function reviewListUrl(
    roundId: string,
    selection: ReviewSelection,
    secondTalk = false,
) {
    const params = query({ ...selection, liste: null });
    if (secondTalk) {
        params.set('reiter', 'pruefung');
    }
    const search = params.toString();

    return `/verwaltung/einschulungen/${roundId}/${secondTalk ? 'ze2' : 'pruefstand'}${search === '' ? '' : `?${search}`}`;
}

/** Seite des Kindes im Prüfmodus; er folgt der Auswahl der Liste. */
export function reviewStudentUrl(id: string, selection: ReviewSelection) {
    const params = query(selection);
    params.set('pruefen', '1');

    return `/verwaltung/kinder/${id}?${params.toString()}`;
}

/** Zeilen passend zu Suche und Auswahl, noch ohne Status, in der gewählten Reihenfolge */
export function matchingRows(
    rows: ReviewRow[],
    selection: ReviewSelection,
    search: string,
): ReviewRow[] {
    const words = normalizeSearch(search).split(' ').filter(Boolean);
    const { gemeinde, schulhaus, klasse, sortierung } = selection;

    return rows
        .filter((row) => {
            const name = normalizeSearch(
                `${row.given_name} ${row.family_name}`,
            );

            return (
                (gemeinde === null || row.municipality_id === gemeinde) &&
                (schulhaus === null || row.school_id === schulhaus) &&
                (klasse === null || row.class_id === klasse) &&
                words.every((word) => name.includes(word))
            );
        })
        .sort((a, b) => a.ranks[sortierung] - b.ranks[sortierung]);
}

type Choice = { id: string; label: string };

const unique = (choices: { id: string | null; label: string | null }[]) =>
    [
        ...new Map(
            choices
                .filter((c): c is Choice => c.id !== null && c.label !== null)
                .map((c) => [c.id, c]),
        ).values(),
    ].sort((a, b) => a.label.localeCompare(b.label, 'de-CH'));

/** Auswahl der Filter: Schulhäuser der gewählten Schulgemeinde, Klassen des gewählten Schulhauses */
export function reviewChoices(rows: ReviewRow[], selection: ReviewSelection) {
    const inMunicipality = rows.filter(
        (r) =>
            selection.gemeinde === null ||
            r.municipality_id === selection.gemeinde,
    );
    const inSchool = inMunicipality.filter(
        (r) =>
            selection.schulhaus === null || r.school_id === selection.schulhaus,
    );

    return {
        municipalities: unique(
            rows.map((r) => ({ id: r.municipality_id, label: r.municipality })),
        ),
        schools: unique(
            inMunicipality.map((r) => ({ id: r.school_id, label: r.school })),
        ),
        classes: unique(
            inSchool.map((r) => ({
                id: r.class_id,
                // «6a» gibt es in mehreren Schulhäusern
                label:
                    selection.schulhaus === null
                        ? `${r.class}, ${r.school}`
                        : r.class,
            })),
        ),
    };
}
