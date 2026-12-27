/**
 * Farben der Sek-Schulhäuser (#709), Schlüssel wie in `App\Models\SecondarySchoolHouse::COLORS`. Farbe steht nie allein,
 * immer neben dem Namen (WCAG 1.4.1). `mark` hebt sich in hell und dunkel mindestens 3:1 ab (1.4.11).
 */
export const HOUSE_COLORS = {
    teal: {
        label: 'Petrol',
        mark: 'var(--value-teal-foreground)',
        soft: 'var(--value-teal-soft)',
    },
    violet: {
        label: 'Violett',
        mark: 'var(--value-ci-violet)',
        soft: 'var(--value-ci-violet-soft)',
    },
    amber: {
        label: 'Braun',
        mark: 'var(--value-amber-foreground)',
        soft: 'var(--value-amber-soft)',
    },
    blue: {
        label: 'Blau',
        mark: 'var(--value-ci-blue)',
        soft: 'var(--value-ci-blue-soft)',
    },
    rose: {
        label: 'Rot',
        mark: 'var(--value-rose-foreground)',
        soft: 'var(--value-rose-soft)',
    },
} as const;

export type HouseColor = keyof typeof HOUSE_COLORS;

/** Farbe für «ohne Regel» bzw. ein unbekanntes Schulhaus */
export const NO_HOUSE_MARK = 'var(--muted-foreground)';

export const houseMark = (color: HouseColor | null | undefined): string =>
    color ? HOUSE_COLORS[color].mark : NO_HOUSE_MARK;
