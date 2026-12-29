export type BistaField =
    | 'social_security_number'
    | 'family_name'
    | 'given_name'
    | 'gender'
    | 'born_on'
    | 'nationality_code'
    | 'first_language_code'
    | 'isr';

export type PrimaryStudent = {
    id: string;
    family_name: string;
    given_name: string;
    class_id: string | null;
    class: string;
    school: string;
    /** Felder, die für BISTA fehlen, auch ungültige */
    missing: BistaField[];
    /** davon erfasst, aber ungültig (#904); nie der Wert */
    invalid: BistaField[];
};

/** Auswahl über die Kennzahlen */
export type StudentView = 'all' | 'unassigned' | 'ahv';

/** Stand der Angaben: noch etwas nachzutragen oder nicht; leer = alle */
export type DetailsFilter = '' | 'offen' | 'vollstaendig';

export type StudentFilter = {
    query: string;
    /** `classText` der Klasse; leer = alle */
    className: string;
    details: DetailsFilter;
    view: StudentView;
};

export const NO_FILTER: StudentFilter = {
    query: '',
    className: '',
    details: '',
    view: 'all',
};

export function isFiltered(filter: StudentFilter): boolean {
    return (
        filter.query.trim() !== '' ||
        filter.className !== '' ||
        filter.details !== '' ||
        filter.view !== 'all'
    );
}

export type SortKey =
    | 'family_name'
    | 'given_name'
    | 'school'
    | 'class'
    | 'bista';
export type StudentSort = { key: SortKey; direction: 'asc' | 'desc' };

export function classLabel(school: string, name: string): string {
    return school !== '' ? `${school}, ${name}` : name;
}

/** Klasse mit Schulhaus, weil «6a» in mehreren Schulhäusern vorkommt. */
export function classText(student: PrimaryStudent): string {
    return classLabel(student.school, student.class);
}

export function inView(student: PrimaryStudent, view: StudentView): boolean {
    return (
        view === 'all' ||
        (view === 'unassigned'
            ? student.class_id === null
            : student.missing.includes('social_security_number'))
    );
}

const lower = (text: string) => text.toLocaleLowerCase('de-CH');

export function filterStudents(
    students: PrimaryStudent[],
    filter: StudentFilter,
): PrimaryStudent[] {
    const needle = lower(filter.query.trim());

    return students.filter(
        (s) =>
            // Name und Vorname in beiden Reihenfolgen
            lower(`${s.family_name} ${s.given_name} ${s.family_name}`).includes(
                needle,
            ) &&
            (filter.className === '' || classText(s) === filter.className) &&
            (filter.details === '' ||
                (filter.details === 'offen') === s.missing.length > 0) &&
            inView(s, filter.view),
    );
}

const compare = (a: string, b: string) =>
    a.localeCompare(b, 'de-CH', { numeric: true });

/** Nach der gewählten Spalte, bei Gleichstand nach Name und Vorname; «ohne Klasse» steht immer am Schluss. */
export function sortStudents(
    students: PrimaryStudent[],
    { key, direction }: StudentSort,
): PrimaryStudent[] {
    const sign = direction === 'asc' ? 1 : -1;

    return [...students].sort((a, b) => {
        if (key === 'school' || key === 'class') {
            const last =
                Number(a.class_id === null) - Number(b.class_id === null);
            if (last !== 0) {
                return last;
            }
        }
        const first =
            key === 'bista'
                ? a.missing.length - b.missing.length
                : compare(a[key], b[key]);

        return (
            sign * first ||
            compare(a.family_name, b.family_name) ||
            compare(a.given_name, b.given_name)
        );
    });
}

export type BistaState = 'complete' | 'incomplete' | 'invalid';

export function bistaState(student: PrimaryStudent): BistaState {
    return student.invalid.length > 0
        ? 'invalid'
        : student.missing.length > 0
          ? 'incomplete'
          : 'complete';
}

/**
 * BISTA-Stand mit den Namen der Felder, z. B. «AHV-Nummer ungültig; Geschlecht, ISR fehlen». Ohne Lücken bewusst nicht
 * «Vollständig»: Bei «nicht eintretend» wäre das falsch und fiele auf (Auflage 1435).
 */
export function bistaText(
    student: PrimaryStudent,
    labels: Record<BistaField, string>,
): string {
    const invalid = student.invalid.map((f) => labels[f]);
    const absent = student.missing
        .filter((f) => !student.invalid.includes(f))
        .map((f) => labels[f]);

    return (
        [
            invalid.length > 0 ? `${invalid.join(', ')} ungültig` : null,
            absent.length > 0
                ? `${absent.join(', ')} ${absent.length === 1 ? 'fehlt' : 'fehlen'}`
                : null,
        ]
            .filter((text) => text !== null)
            .join('; ') || 'Nichts nachzutragen'
    );
}
