/** Schulhaus und Klasse eines Kindes in der Sekundarschule; null = noch offen */
export type Place = { house_id: string | null; class_id: string | null };

/** Angaben eines Wunsches, die für die Prüfung zählen */
export type CheckedWish = {
    student_id: string;
    kind: string;
    secondary_school_house_id: string | null;
    target_student_id: string | null;
    /** Klassen der gewünschten Lehrperson; leer = keine oder keine eindeutige Klasse */
    teacher_classes: string[];
    outcome: string;
};

/**
 * met = erfüllt, missed = nicht erfüllt, open = noch nicht entschieden (Kind oder Klasse fehlt), unknown = nicht prüfbar
 * (bisheriger Freitext, Lehrperson ohne eindeutige Klasse, Kind noch nicht zugeordnet)
 */
export type WishState = 'met' | 'missed' | 'open' | 'unknown';

export type PlaceOf = (studentId: string) => Place | undefined;

const check = (known: boolean, met: boolean): WishState =>
    !known ? 'open' : met ? 'met' : 'missed';

/** Einziger Ort der Regel, wann eine Einteilung einen Wunsch erfüllt (#705). Ein Hinweis, nie eine Sperre. */
export function wishState(wish: CheckedWish, placeOf: PlaceOf): WishState {
    const own = placeOf(wish.student_id);

    switch (wish.kind) {
        case 'school_house':
            if (wish.secondary_school_house_id === null) {
                return 'unknown';
            }

            return check(
                !!own?.house_id,
                own?.house_id === wish.secondary_school_house_id,
            );
        case 'with_teacher':
            if (wish.teacher_classes.length === 0) {
                return 'unknown';
            }

            return check(
                !!own?.class_id,
                wish.teacher_classes.includes(own?.class_id ?? ''),
            );
        case 'with_student':
        case 'not_with_student': {
            // Name der Eltern noch keinem Kind zugeordnet (#746)
            if (wish.target_student_id === null) {
                return 'unknown';
            }
            const together = sameClass(own, placeOf(wish.target_student_id));

            return check(
                together !== null,
                together === (wish.kind === 'with_student'),
            );
        }
        default:
            return 'unknown';
    }
}

/** null = noch offen; verschiedene Schulhäuser trennen auch ohne Klasse */
function sameClass(a?: Place, b?: Place): boolean | null {
    if (!a?.house_id || !b?.house_id) {
        return null;
    }
    if (a.house_id !== b.house_id) {
        return false;
    }

    return a.class_id && b.class_id ? a.class_id === b.class_id : null;
}

/** «Nicht berücksichtigt» ist entschieden und zählt weder zum Erfüllungsgrad noch als verletzt. */
export const counts = (wish: CheckedWish) => wish.outcome !== 'not_considered';

export function fulfilment(
    wishes: CheckedWish[],
    placeOf: PlaceOf,
): Record<WishState, number> & { total: number } {
    const result = { met: 0, missed: 0, open: 0, unknown: 0, total: 0 };
    for (const wish of wishes.filter(counts)) {
        result[wishState(wish, placeOf)]++;
        result.total++;
    }

    return result;
}

export type WishEffect<W> = { wish: W; from: WishState; to: WishState };

/**
 * Wünsche, die durch das Verschieben von Kindern neu erfüllt oder verletzt würden, auch Wünsche anderer Kinder, die ein
 * verschobenes Kind nennen.
 */
export function wishEffects<W extends CheckedWish>(
    wishes: W[],
    placeOf: PlaceOf,
    moved: ReadonlyMap<string, Place>,
): WishEffect<W>[] {
    const after: PlaceOf = (id) => moved.get(id) ?? placeOf(id);

    return wishes
        .filter(
            (w) =>
                counts(w) &&
                (moved.has(w.student_id) ||
                    (w.target_student_id !== null &&
                        moved.has(w.target_student_id))),
        )
        .map((wish) => ({
            wish,
            from: wishState(wish, placeOf),
            to: wishState(wish, after),
        }))
        .filter(
            ({ from, to }) => from !== to && (from === 'met' || to !== 'open'),
        );
}
