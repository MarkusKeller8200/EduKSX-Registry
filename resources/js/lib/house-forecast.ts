import type { HouseColor } from '@/lib/house-colors';

/** Anzahlen je Primarschulhaus (`App\Transition\ClassAssignment\HouseForecast`), keine Namen */
export type SchoolCounts = {
    /** Kinder ohne Einteilung */
    open: number;
    /** eingeteilte Kinder je Sek-Schulhaus */
    assigned: Record<string, number>;
    /** offene Schulhauswünsche der Kinder ohne Einteilung je gewünschtem Sek-Schulhaus */
    wishes: Record<string, number>;
};

export type RuleSchool = SchoolCounts & {
    id: string;
    name: string;
    municipality: string;
    house_id: string | null;
};

/** Schulleitung: übrige Kinder je Sek-Schulhaus als Gesamtzahl, leer = ohne Schulhaus (#439); null = alle Kinder je Primarschulhaus */
export type Elsewhere = Record<
    string,
    { open: number; assigned: number }
> | null;

export type PlannedClasses = {
    count: number;
    /** Summe der eigenen Kapazitäten (#710) */
    own_seats: number;
    /** Klassen ohne eigene Kapazität je Abteilung, ohne Abteilung unter «mixed» */
    by_size: Record<string, number>;
};

export type RuleHouse = {
    id: string;
    name: string;
    archived: boolean;
    color: HouseColor;
    lock_version: number;
    classes: PlannedClasses;
    /** fehlende Plätze je Abteilung nach den gespeicherten Regeln */
    shortages: Record<string, number>;
};

/** Primarschulhaus → Sek-Schulhaus, leer = keine Regel */
export type Rules = Record<string, string>;

export type Capacity =
    | { state: 'ready'; seats: number }
    | { state: 'no_classes' }
    /** Abteilungen (bzw. «mixed»), deren Klassengrösse fehlt */
    | { state: 'size_missing'; missing: string[] };

export type HouseForecast = {
    house: RuleHouse;
    /** Primarschulhäuser mit Regel auf dieses Schulhaus */
    schools: number;
    children: number;
    assigned: number;
    classes: number;
    capacity: Capacity;
    /** offene Schulhauswünsche, die vom Vorschlag dieses Schulhauses abweichen */
    deviating: number;
};

/** Fluss der Verteilungsansicht; `school` leer = Kinder ohne Primarklasse, `house` null = noch ohne Vorschlag */
export type Flow = { school: string; house: string | null; children: number };

const sum = (values: Iterable<number>): number =>
    [...values].reduce((total, value) => total + value, 0);

export const totalOf = (counts: SchoolCounts): number =>
    counts.open + sum(Object.values(counts.assigned));

export function capacityOf(
    classes: PlannedClasses,
    sizes: Record<string, number>,
): Capacity {
    if (classes.count === 0) {
        return { state: 'no_classes' };
    }
    const planned = Object.entries(classes.by_size);
    const missing = planned
        .map(([division]) => division)
        .filter((division) => sizes[division] === undefined);

    return missing.length > 0
        ? { state: 'size_missing', missing: missing.sort() }
        : {
              state: 'ready',
              seats:
                  classes.own_seats +
                  sum(
                      planned.map(
                          ([division, count]) => count * sizes[division],
                      ),
                  ),
          };
}

/** Vorschlag einer Regel; eine Regel auf ein archiviertes Schulhaus schlägt nichts vor (Auflage 710). */
export const suggestion = (
    rules: Rules,
    houses: RuleHouse[],
    school: string,
): string | null =>
    houses.find((h) => h.id === rules[school] && !h.archived)?.id ?? null;

/**
 * Prognose aus den Regeln auf dem Bildschirm (#709): eingeteilte Kinder nach ihrer Einteilung, übrige nach der Regel.
 * Archivierte Schulhäuser erscheinen nur, solange noch Kinder eingeteilt sind.
 */
export function forecast(
    schools: RuleSchool[],
    withoutSchool: SchoolCounts,
    houses: RuleHouse[],
    rules: Rules,
    sizes: Record<string, number>,
    elsewhere: Elsewhere = null,
): { houses: HouseForecast[]; open: number; flows: Flow[] } {
    const suggested = new Map(
        schools.map((s) => [s.id, suggestion(rules, houses, s.id)]),
    );
    const rows = houses.map((house): HouseForecast => {
        const own = schools.filter((s) => suggested.get(s.id) === house.id);
        const other = elsewhere?.[house.id];
        const assigned =
            (other?.assigned ?? 0) +
            sum(
                [...schools, withoutSchool].map(
                    (s) => s.assigned[house.id] ?? 0,
                ),
            );

        return {
            house,
            schools: own.length,
            assigned,
            children:
                assigned + (other?.open ?? 0) + sum(own.map((s) => s.open)),
            classes: house.classes.count,
            capacity: capacityOf(house.classes, sizes),
            deviating: sum(
                own.flatMap((s) =>
                    Object.entries(s.wishes)
                        .filter(([wished]) => wished !== house.id)
                        .map(([, count]) => count),
                ),
            ),
        };
    });
    const sources = [...schools, { ...withoutSchool, id: '' }];
    const flows = sources.flatMap((school): Flow[] => {
        const target = suggested.get(school.id) ?? null;

        return [...houses.map((h) => h.id), null]
            .map((house) => ({
                school: school.id,
                house,
                children:
                    (house === null ? 0 : (school.assigned[house] ?? 0)) +
                    (house === target ? school.open : 0),
            }))
            .filter((flow) => flow.children > 0);
    });

    return {
        houses: rows.filter((r) => !r.house.archived || r.assigned > 0),
        open:
            withoutSchool.open +
            sum(
                schools
                    .filter((s) => suggested.get(s.id) === null)
                    .map((s) => s.open),
            ),
        flows,
    };
}

/**
 * Regeln der letzten Einschulung für Primarschulhäuser ohne Regel (#709), auch für solche, deren Regel auf ein
 * archiviertes Schulhaus zeigt. Geltende Regeln bleiben; archivierte Schulhäuser und neue Primarschulhäuser werden
 * genannt statt übernommen.
 */
export function takeOver(
    previous: Rules,
    schools: RuleSchool[],
    houses: RuleHouse[],
    rules: Rules,
): {
    taken: Rules;
    archived: { school: string; house: string }[];
    unknown: string[];
} {
    const taken: Rules = {};
    const archived: { school: string; house: string }[] = [];
    const unknown: string[] = [];
    for (const school of schools) {
        if (suggestion(rules, houses, school.id) !== null) {
            continue;
        }
        const house = houses.find((h) => h.id === previous[school.id]);
        if (!house) {
            unknown.push(school.name);
        } else if (house.archived) {
            archived.push({ school: school.name, house: house.name });
        } else {
            taken[school.id] = house.id;
        }
    }

    return { taken, archived, unknown };
}
