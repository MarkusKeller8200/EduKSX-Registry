/** Ereignis der Schullaufbahn, wie es der Server liefert. */
export type CareerEvent = {
    id: string;
    event_type: string;
    type_label: string;
    occurred_on: string;
    school_year: string;
    school_level: string | null;
    grade: number | null;
    placement: string | null;
    origin_school: string | null;
    destination_school: string | null;
    lock_version: number;
    /** nur mit Recht auf die besonders schützenswerten Angaben; sonst fehlt das Feld */
    division?: string | null;
    /** Anforderungsstufen aus der Übernahme (#124), z. B. «Mathematik II, Englisch I»; nur mit Recht */
    levels?: string;
    note?: string | null;
};

/** Klassenzuteilung mit Zeitraum (#31, K8): Abschrift von Schulhaus und Klasse, ohne Abteilung */
export type ClassAssignment = {
    id: string;
    school_year: string;
    starts_on: string;
    ends_on: string | null;
    school_house_name: string;
    class_name: string | null;
    /** nur wer das Schulhaus zuordnen kann (#805) */
    house_id?: string | null;
    lock_version?: number;
};

export type CareerKind =
    | 'entry'
    | 'transfer'
    | 'promotion'
    | 'repetition'
    | 'change'
    | 'restream'
    | 'exit'
    | 'house'
    | 'class'
    | 'placement';

/** Ein Punkt der Zeitleiste: ein Ereignis, oder ein Wechsel von Schulhaus oder Klasse ohne eigenes Ereignis. */
export type CareerRow = {
    key: string;
    date: string;
    school_year: string;
    kind: CareerKind;
    label: string;
    event: CareerEvent | null;
    /** Stufe und Abteilung vor dem Ereignis, wenn sie sich ändern */
    from: { placement: string | null; division: string | null };
    /** Zuteilung, die mit diesem Punkt beginnt */
    assignment: ClassAssignment | null;
    /** Zuteilung, die an diesem Tag weiter gilt */
    continued: ClassAssignment | null;
    /** Zuteilung davor, nur bei einem Punkt ohne Ereignis */
    previous: ClassAssignment | null;
};

/** So viele Tage dürfen Ereignis und Zuteilung auseinanderliegen, z. B. 1. August (Stichtag) und erster Schultag */
const NEAR_DAYS = 31;

const EVENT_KINDS: Record<string, CareerKind> = {
    entry: 'entry',
    transfer: 'transfer',
    promotion: 'promotion',
    repetition: 'repetition',
    change: 'change',
    exit: 'exit',
};

const days = (a: string, b: string): number =>
    Math.abs(Date.parse(a) - Date.parse(b)) / 86_400_000;

const covers = (a: ClassAssignment, day: string): boolean =>
    a.starts_on <= day && (a.ends_on === null || a.ends_on >= day);

/** Zuteilung von heute; null, wenn heute keine gilt */
export function currentAssignment(
    assignments: ClassAssignment[],
    today: string,
): ClassAssignment | null {
    return assignments.find((a) => covers(a, today)) ?? null;
}

/**
 * Letztes Ereignis bis heute mit einer Stufe: Stufe und Abteilung von heute. Ein erst geplantes Ereignis zählt nicht;
 * liegt alles in der Zukunft, gilt das erste.
 */
export function currentEvent(
    events: CareerEvent[],
    today: string,
): CareerEvent | null {
    const placed = events.filter((e) => e.placement !== null);

    return (
        placed.findLast((e) => e.occurred_on <= today) ?? placed.at(0) ?? null
    );
}

/** Abteilung von heute: die letzte erfasste seit dem Eintritt; ohne Recht liefert der Server keine */
export function currentDivision(
    events: CareerEvent[],
    today: string,
): string | null {
    const now = currentEvent(events, today);
    const until = events.slice(0, now === null ? 0 : events.indexOf(now) + 1);
    const since = until.findLastIndex((e) => e.event_type === 'exit') + 1;

    return until.slice(since).findLast((e) => e.division)?.division ?? null;
}

/**
 * Zeitleiste der Schullaufbahn (#1004), neueste zuerst. Jede Zuteilung steht beim nächstgelegenen Ereignis desselben
 * Schuljahrs, höchstens eine je Ereignis und nur, wenn an seinem Tag keine andere galt; ohne passendes Ereignis wird sie ein eigener Punkt (Schulhaus- oder
 * Klassenwechsel).
 *
 * @param events in zeitlicher Folge, älteste zuerst
 */
export function careerRows(
    events: CareerEvent[],
    assignments: ClassAssignment[],
): CareerRow[] {
    const periods = [...assignments].sort((a, b) =>
        a.starts_on.localeCompare(b.starts_on),
    );
    const paired = new Map<string, ClassAssignment>();
    const alone: ClassAssignment[] = [];
    // zuerst gleicher Tag, damit kein anderer Zeitraum das Ereignis belegt
    const rest = periods.filter((period) => {
        const same = events.find(
            (e) =>
                e.occurred_on === period.starts_on &&
                e.event_type !== 'exit' &&
                !paired.has(e.id),
        );
        if (same) {
            paired.set(same.id, period);
        }

        return !same;
    });
    for (const period of rest) {
        const near = events
            .filter(
                (e) =>
                    e.event_type !== 'exit' &&
                    e.school_year === period.school_year &&
                    !paired.has(e.id) &&
                    // galt am Tag des Ereignisses noch etwas anderes, ist es ein eigener Wechsel
                    !periods.some(
                        (p) => p !== period && covers(p, e.occurred_on),
                    ) &&
                    days(e.occurred_on, period.starts_on) <= NEAR_DAYS,
            )
            .sort(
                (a, b) =>
                    days(a.occurred_on, period.starts_on) -
                    days(b.occurred_on, period.starts_on),
            )[0];
        if (near) {
            paired.set(near.id, period);
        } else {
            alone.push(period);
        }
    }

    let placement: string | null = null;
    let division: string | null = null;
    const rows: CareerRow[] = events.map((event) => {
        const from = {
            placement:
                event.placement !== null && placement !== event.placement
                    ? placement
                    : null,
            division:
                event.division && division !== event.division ? division : null,
        };
        const restream =
            event.event_type === 'change' && from.division !== null;
        if (event.event_type === 'exit') {
            // nach einem Austritt beginnt die Laufbahn neu
            placement = null;
            division = null;
        } else {
            placement = event.placement ?? placement;
            division = event.division ?? division;
        }
        const assignment = paired.get(event.id) ?? null;

        return {
            key: event.id,
            date: event.occurred_on,
            school_year: event.school_year,
            kind: restream
                ? 'restream'
                : (EVENT_KINDS[event.event_type] ?? 'change'),
            label: restream ? 'Umstufung' : event.type_label,
            event,
            from,
            assignment,
            continued:
                assignment === null && event.event_type !== 'exit'
                    ? (periods.findLast((p) => covers(p, event.occurred_on)) ??
                      null)
                    : null,
            previous: null,
        };
    });
    for (const period of alone) {
        const previous = periods[periods.indexOf(period) - 1] ?? null;
        const [kind, label]: [CareerKind, string] =
            previous === null
                ? ['placement', 'Schulhaus zugeteilt']
                : previous.school_house_name !== period.school_house_name
                  ? ['house', 'Schulhauswechsel']
                  : previous.class_name !== period.class_name
                    ? ['class', 'Klassenwechsel']
                    : ['placement', 'Neuer Zeitraum'];
        rows.push({
            key: period.id,
            date: period.starts_on,
            school_year: period.school_year,
            kind,
            label,
            event: null,
            from: { placement: null, division: null },
            assignment: period,
            continued: null,
            previous,
        });
    }

    // stabil sortieren und umkehren: Am selben Tag steht das zuletzt erfasste Ereignis zuoberst
    return rows.sort((a, b) => a.date.localeCompare(b.date)).reverse();
}
