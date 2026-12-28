import type { AssignmentWish } from '@/components/wish-effects';
import { learners } from '@/lib/learners';
import { counts, wishState } from '@/lib/wish-check';
import type { Place, PlaceOf } from '@/lib/wish-check';
import type {
    HouseOption,
    Learner,
    SekClassOption,
} from '@/types/class-assignment';

/** ok = passt, hint = prüfen, conflict = widerspricht einer Vorgabe. Immer nur ein Hinweis, nie eine Sperre. */
export type CheckTone = 'ok' | 'hint' | 'conflict';

export type Check = {
    key: string;
    tone: CheckTone;
    /** kurzes Urteil, z. B. «Passend» */
    label: string;
    text: string;
};

export const NO_PLACE: Place = { house_id: null, class_id: null };

export const samePlace = (a: Place, b: Place): boolean =>
    a.house_id === b.house_id && a.class_id === b.class_id;

/** Ziel als Text für Auswahlfelder: «c:Klasse», «h:Schulhaus» (Klasse noch offen) oder leer (nicht eingeteilt) */
export const placeKey = ({ house_id, class_id }: Place): string =>
    class_id !== null
        ? `c:${class_id}`
        : house_id !== null
          ? `h:${house_id}`
          : '';

export const fullName = (s: { given_name: string; family_name: string }) =>
    `${s.given_name} ${s.family_name}`;

/** Nachschlagen für die Prüfung; einmal je Seite aufgebaut */
export type AssignmentIndex = {
    students: Map<string, Learner>;
    houses: Map<string, HouseOption>;
    classes: Map<string, SekClassOption & { house: HouseOption }>;
    wishes: AssignmentWish[];
    /** Wünsche, die ein Kind hat oder in denen es genannt ist */
    wishesOf: Map<string, AssignmentWish[]>;
    /** Regeln zählen erst ab zwei aktiven Schulhäusern (#709) */
    rulesApply: boolean;
};

export function indexAssignment(
    students: Learner[],
    houses: HouseOption[],
): AssignmentIndex {
    const wishes = students.flatMap((s) =>
        (s.wishes ?? []).map((w): AssignmentWish => ({
            ...w,
            student_id: s.id,
            student: fullName(s),
        })),
    );
    const wishesOf = new Map<string, AssignmentWish[]>();
    for (const wish of wishes) {
        for (const id of new Set([wish.student_id, wish.target_student_id])) {
            if (id !== null) {
                wishesOf.set(id, [...(wishesOf.get(id) ?? []), wish]);
            }
        }
    }

    return {
        students: new Map(students.map((s) => [s.id, s])),
        houses: new Map(houses.map((h) => [h.id, h])),
        classes: new Map(
            houses.flatMap((h) =>
                h.classes.map((c) => [c.id, { ...c, house: h }] as const),
            ),
        ),
        wishes,
        wishesOf,
        rulesApply: houses.filter((h) => !h.archived).length > 1,
    };
}

export function placeFromKey(key: string, index: AssignmentIndex): Place {
    const [kind, id] = key.split(':');
    if (kind === 'c') {
        return {
            house_id: index.classes.get(id)?.house.id ?? null,
            class_id: id,
        };
    }

    return kind === 'h' ? { house_id: id, class_id: null } : NO_PLACE;
}

export function placeName(place: Place, index: AssignmentIndex): string {
    if (place.class_id !== null) {
        const found = index.classes.get(place.class_id);

        return found ? `${found.name}, ${found.house.name}` : 'Klasse';
    }

    return place.house_id !== null
        ? `${index.houses.get(place.house_id)?.name ?? 'Schulhaus'}, Klasse offen`
        : 'nicht eingeteilt';
}

/** Anzahl je Ziel, Schlüssel wie `placeKey` */
export function placeCounts(
    students: Learner[],
    placeOf: PlaceOf,
): Record<string, number> {
    const result: Record<string, number> = {};
    for (const s of students) {
        const key = placeKey(placeOf(s.id) ?? NO_PLACE);
        result[key] = (result[key] ?? 0) + 1;
    }

    return result;
}

const WISH_WORDS: Record<string, string> = {
    school_house: 'Schulhaus',
    with_student: 'mit',
    not_with_student: 'nicht mit',
    with_teacher: 'bei',
};

/** Wunsch als Satzteil: «Wunsch mit Emma Beispiel»; auf der Karte der genannten Person «Wunsch von …» */
export function wishTitle(
    wish: AssignmentWish,
    index: AssignmentIndex,
    ownerId: string = wish.student_id,
): string {
    const target =
        wish.target_student_id !== null
            ? index.students.get(wish.target_student_id)
            : undefined;
    if (ownerId !== wish.student_id && ownerId === wish.target_student_id) {
        return `Wunsch von ${wish.student} (${wish.kind === 'not_with_student' ? 'nicht zusammen' : 'zusammen'})`;
    }
    const detail = target ? fullName(target) : wish.detail;

    return detail && WISH_WORDS[wish.kind]
        ? `Wunsch ${WISH_WORDS[wish.kind]} ${detail}`
        : `Wunsch: ${wish.kind_label}`;
}

/**
 * Wo die genannte Person ist: «Emma Beispiel ist in der Klasse 1a.» Aus Sicht von `ownerId`, auch wenn der Wunsch von der
 * anderen Seite kommt.
 */
export function wishWhereabouts(
    wish: AssignmentWish,
    ownerId: string,
    placeOf: PlaceOf,
    index: AssignmentIndex,
): string | null {
    if (wish.target_student_id === null) {
        return null;
    }
    const otherId =
        wish.student_id === ownerId ? wish.target_student_id : wish.student_id;
    const other = index.students.get(otherId);
    if (!other) {
        return null;
    }
    const place = placeOf(otherId) ?? NO_PLACE;
    const found =
        place.class_id !== null ? index.classes.get(place.class_id) : undefined;

    return found
        ? `${other.given_name} ist in der Klasse ${found.name}, ${found.house.name}.`
        : place.house_id !== null
          ? `${other.given_name} ist im Schulhaus ${index.houses.get(place.house_id)?.name ?? ''}, Klasse noch offen.`
          : `${other.given_name} ist noch nicht eingeteilt.`;
}

/** Wünsche dieser Lernenden, die vorher erfüllt waren und danach nicht mehr */
export function lostWishes(
    ids: readonly string[],
    before: PlaceOf,
    after: PlaceOf,
    index: AssignmentIndex,
): Check[] {
    const wishes = new Map(
        ids
            .flatMap((id) => index.wishesOf.get(id) ?? [])
            .filter(
                (w) =>
                    counts(w) &&
                    // ohne Klasse ist niemand zusammen: eine Trennung geht dadurch nicht verloren
                    w.kind !== 'not_with_student' &&
                    wishState(w, before) === 'met' &&
                    wishState(w, after) !== 'met',
            )
            .map((w) => [w.id, w]),
    );

    return [...wishes.values()].map((wish) => ({
        key: `wish-${wish.id}`,
        tone: 'hint',
        label: 'Nicht mehr erfüllt',
        text:
            ids.length === 1
                ? wishTitle(wish, index, ids[0])
                : `${wish.student}: ${wishTitle(wish, index)}`,
    }));
}

/**
 * Einziger Ort der Prüfung einer Einteilung (#756): Abteilung, Wünsche, Schulhausregel, Plätze, Verfahren. Geprüft wird der
 * Stand, wenn `ids` am Ziel `place` sind; `placeOf` ist der Stand davor. Wann ein Wunsch erfüllt ist, sagt `wish-check.ts`.
 */
export function placementChecks(
    ids: readonly string[],
    place: Place,
    placeOf: PlaceOf,
    index: AssignmentIndex,
    /** ohne Plätze: für die Prüfung einer Karte, die Belegung steht an der Spalte */
    seatsCount?: Record<string, number>,
): Check[] {
    const moved = new Set(ids);
    if (place.house_id === null) {
        return lostWishes(
            ids,
            placeOf,
            (id) => (moved.has(id) ? place : placeOf(id)),
            index,
        );
    }
    const after: PlaceOf = (id) => (moved.has(id) ? place : placeOf(id));
    const rows = ids.flatMap((id) => index.students.get(id) ?? []);
    const target =
        place.class_id !== null ? index.classes.get(place.class_id) : undefined;
    const single = rows.length === 1;
    const checks: Check[] = [];

    if (target) {
        const other = rows.filter(
            (s) =>
                target.division !== null &&
                s.division !== null &&
                s.division !== target.division,
        );
        checks.push(
            other.length > 0
                ? {
                      key: 'division',
                      tone: 'conflict',
                      label: 'Konflikt',
                      text: single
                          ? `Abteilung ${other[0].division} passt nicht zur Klasse der Abteilung ${target.division}`
                          : `${learners(other.length)} aus einer anderen Abteilung als ${target.division}`,
                  }
                : {
                      key: 'division',
                      tone: 'ok',
                      label: 'Passend',
                      text:
                          target.division === null
                              ? 'Gemischte Klasse'
                              : `Abteilung ${target.division} stimmt überein`,
                  },
        );
    }

    // Eigene Wünsche zuerst: Wünschen sich zwei gegenseitig dasselbe, steht es nur einmal da
    const wishes = new Map<string, AssignmentWish>();
    const candidates = ids
        .flatMap((id) => index.wishesOf.get(id) ?? [])
        .filter(counts)
        .sort(
            (a, b) =>
                Number(moved.has(b.student_id)) -
                Number(moved.has(a.student_id)),
        );
    for (const wish of candidates) {
        const mutual = [...wishes.values()].some(
            (w) =>
                w.kind === wish.kind &&
                w.student_id === wish.target_student_id &&
                w.target_student_id === wish.student_id,
        );
        if (!mutual) {
            wishes.set(wish.id, wish);
        }
    }
    const wishLine = (wish: AssignmentWish) =>
        single
            ? wishTitle(wish, index, ids[0])
            : `${wish.student}: ${wishTitle(wish, index)}`;
    for (const wish of wishes.values()) {
        const state = wishState(wish, after);
        if (state === 'open' && wishState(wish, placeOf) === 'met') {
            checks.push({
                key: `wish-${wish.id}`,
                tone: 'hint',
                label: 'Nicht mehr erfüllt',
                text: wishLine(wish),
            });
        }
        if (state !== 'met' && state !== 'missed') {
            continue;
        }
        const separation = wish.kind === 'not_with_student';
        checks.push({
            key: `wish-${wish.id}`,
            tone: state === 'met' ? 'ok' : separation ? 'conflict' : 'hint',
            label:
                state === 'met'
                    ? 'Erfüllt'
                    : separation
                      ? 'Konflikt'
                      : 'Nicht erfüllt',
            text: wishLine(wish),
        });
    }

    const house = index.houses.get(place.house_id);
    if (house && house.elsewhere !== null) {
        checks.push({
            key: 'elsewhere',
            tone: 'hint',
            label: 'Hinweis',
            text: `Nach dem Speichern sehen Sie ${single ? 'diese Person' : 'diese Lernenden'} nicht mehr`,
        });
    }

    if (index.rulesApply) {
        const against = rows.filter(
            (s) =>
                s.rule_house_id !== null && s.rule_house_id !== place.house_id,
        );
        if (against.length > 0) {
            checks.push({
                key: 'rule',
                tone: 'hint',
                label: 'Hinweis',
                text: single
                    ? `Schulhausregel: ${index.houses.get(against[0].rule_house_id ?? '')?.name ?? 'anderes Schulhaus'}`
                    : `Weicht bei ${against.length} von der Schulhausregel ab`,
            });
        }
    }

    if (target && target.seats !== null && seatsCount) {
        const added = ids.filter(
            (id) => placeOf(id)?.class_id !== target.id,
        ).length;
        const total = (seatsCount[`c:${target.id}`] ?? 0) + added;
        if (total > target.seats) {
            checks.push({
                key: 'seats',
                tone: 'conflict',
                label: 'Warnung',
                text: `Klasse ${target.name} zu voll: ${total} auf ${target.seats} Plätze`,
            });
        }
    }

    return [...checks, ...openProceedings(rows)];
}

/** Hinweis auf offene Verfahren der Schulpflege oder im Rekurs */
export function openProceedings(rows: Learner[]): Check[] {
    const open = rows.filter((s) => s.proceeding.open !== null);

    return open.length === 0
        ? []
        : [
              {
                  key: 'proceeding',
                  tone: 'hint',
                  label: 'Prüfung erforderlich',
                  text:
                      rows.length === 1
                          ? `Verfahren offen: ${open[0].proceeding.open}`
                          : `Verfahren offen bei ${open.length}`,
              },
          ];
}

/** schwerstes Urteil einer Liste; leer = nichts zu prüfen */
export const worstTone = (checks: Check[]): CheckTone | null =>
    checks.some((c) => c.tone === 'conflict')
        ? 'conflict'
        : checks.some((c) => c.tone === 'hint')
          ? 'hint'
          : checks.length > 0
            ? 'ok'
            : null;
