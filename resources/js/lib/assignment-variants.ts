import type { AssignmentWish } from '@/components/wish-effects';
import {
    NO_PLACE,
    placeCounts,
    placementChecks,
    samePlace,
} from '@/lib/placement-check';
import type { AssignmentIndex } from '@/lib/placement-check';
import { counts, fulfilment, wishState } from '@/lib/wish-check';
import type { Place, PlaceOf } from '@/lib/wish-check';
import type { Learner, Variant, VariantPlan } from '@/types/class-assignment';

export const ORIGINS: Record<Variant['origin'], string> = {
    current: 'Kopie der Einteilung',
    empty: 'leer begonnen',
    suggestion: 'automatischer Vorschlag',
};

/** «Variante A» oder «Variante A, Schulhaus Muster» */
export const variantName = ({
    label,
    house,
}: Pick<Variant, 'label' | 'house'>): string =>
    `Variante ${label}${house ? `, ${house.name}` : ''}`;

export type Plan = {
    id: string;
    /** null = gültige Einteilung */
    variant: VariantPlan | null;
    title: string;
    placeOf: PlaceOf;
};

/** Auswirkungen einer Einteilung, für den Vergleich nebeneinander */
export type PlanResult = {
    withClass: number;
    houseOnly: number;
    unassigned: number;
    /** Anzahl je Ziel, Schlüssel wie `placeKey` */
    sizes: Record<string, number>;
    smallest: number;
    largest: number;
    overbooked: string[];
    wishes: ReturnType<typeof fulfilment>;
    /** nicht erfüllte Wünsche, verletzte Trennungen zuerst */
    missed: AssignmentWish[];
    separations: number;
    otherDivision: Learner[];
    otherHouse: Learner[];
};

export function planResult(
    { placeOf }: Plan,
    students: Learner[],
    index: AssignmentIndex,
): PlanResult {
    const sizes = placeCounts(students, placeOf);
    // leere Klassen eines archivierten Schulhauses zählen nicht zur Grösse
    const classSizes = [...index.classes.values()].flatMap((c) => {
        const size = sizes[`c:${c.id}`] ?? 0;

        return c.house.archived && size === 0 ? [] : [size];
    });
    const issues = (key: string) =>
        students.filter((s) =>
            placementChecks(
                [s.id],
                placeOf(s.id) ?? NO_PLACE,
                placeOf,
                index,
            ).some((c) => c.key === key && c.tone !== 'ok'),
        );
    const missed = index.wishes.filter(
        (w) => counts(w) && wishState(w, placeOf) === 'missed',
    );
    const separated = missed.filter((w) => w.kind === 'not_with_student');

    return {
        withClass: students.filter((s) => placeOf(s.id)?.class_id).length,
        houseOnly: students.filter((s) => {
            const place = placeOf(s.id);

            return place?.house_id && !place.class_id;
        }).length,
        unassigned: sizes[''] ?? 0,
        sizes,
        smallest: Math.min(...classSizes),
        largest: Math.max(...classSizes),
        overbooked: [...index.classes.values()]
            .filter(
                (c) => c.seats !== null && (sizes[`c:${c.id}`] ?? 0) > c.seats,
            )
            .map((c) => `${c.name}, ${c.house.name}`),
        wishes: fulfilment(index.wishes, placeOf),
        missed: [
            ...separated,
            ...missed.filter((w) => w.kind !== 'not_with_student'),
        ],
        separations: separated.length,
        otherDivision: issues('division'),
        otherHouse: issues('rule'),
    };
}

export type PlanChange = { learner: Learner; from: Place; to: Place };

/** Was die Übernahme ändert; ohne massgebende Zuteilung bleibt eine Einteilung unberührt */
export function planChanges(
    { placeOf }: Plan,
    students: Learner[],
): { added: PlanChange[]; moved: PlanChange[]; removed: PlanChange[] } {
    const changes = students
        .filter((s) => s.eligible)
        .map((learner): PlanChange => ({
            learner,
            from: learner,
            to: placeOf(learner.id) ?? NO_PLACE,
        }))
        .filter(({ from, to }) => !samePlace(from, to));

    return {
        added: changes.filter(({ from }) => from.house_id === null),
        moved: changes.filter(
            ({ from, to }) => from.house_id !== null && to.house_id !== null,
        ),
        removed: changes.filter(({ to }) => to.house_id === null),
    };
}
