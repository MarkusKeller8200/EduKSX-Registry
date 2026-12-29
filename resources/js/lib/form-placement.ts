/** Stellen der Felder eines Übertrittsformulars (#933, U146), in Millimetern ab der linken oberen Ecke. */
export type Kind = 'text' | 'area' | 'box' | 'logo';

export type Entry = {
    id: string;
    key: string;
    /** Seite im mitgelieferten Formular */
    page: number;
    kind: Kind;
    label: string;
    group: string;
    required: boolean;
};

export type Rect = { x: number; y: number; w: number; h: number };

export type Spot = Rect & { page: number };

export type Placement = {
    fields: Record<string, Spot>;
    signatures: Record<string, Spot>;
    code: Record<string, { x: number; y: number }>;
    omitted: string[];
};

export const PAPER = { w: 210, h: 297 };

/** Formularfeld eines hochgeladenen PDF */
export type Widget = Spot & { name: string; label: string; box: boolean };

const round = (value: number) => Math.round(value * 10) / 10;

const between = (value: number, min: number, max: number) =>
    Math.min(Math.max(value, min), Math.max(min, max));

/** Auf dem Blatt halten, mindestens so gross wie `min`; auf Zehntelmillimeter gerundet. */
export function fit(spot: Spot, min: readonly number[]): Spot {
    const w = between(spot.w, min[0], PAPER.w);
    const h = between(spot.h, min[1], PAPER.h);

    return {
        page: spot.page,
        x: round(between(spot.x, 0, PAPER.w - w)),
        y: round(between(spot.y, 0, PAPER.h - h)),
        w: round(w),
        h: round(h),
    };
}

/** Einträge, die weder platziert noch bewusst weggelassen sind. */
export const openEntries = (entries: Entry[], placement: Placement): Entry[] =>
    entries.filter(
        ({ id }) =>
            !(id in placement.fields) && !placement.omitted.includes(id),
    );

const overlap = (a: Rect, b: Rect) =>
    Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x) > 0.5 &&
    Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y) > 0.5;

/** Was auf Dokumentcode und Unterschriften liegt; der Server prüft vor der Freigabe dasselbe. */
export function collisions(
    entries: Entry[],
    signatures: Record<string, string>,
    placement: Placement,
    codeSize: { w: number; h: number },
): string[] {
    const guarded: (Spot & { label: string })[] = [
        ...Object.entries(placement.code).map(([page, spot]) => ({
            ...spot,
            ...codeSize,
            page: Number(page),
            label: 'Dokumentcode',
        })),
        ...Object.entries(placement.signatures).map(([key, spot]) => ({
            ...spot,
            label: `Unterschrift: ${signatures[key]}`,
        })),
    ];
    const names = new Map(entries.map(({ id, label }) => [id, label]));

    return guarded.flatMap((area, index) => [
        ...guarded
            .slice(index + 1)
            .filter((other) => other.page === area.page && overlap(area, other))
            .map(
                (other) =>
                    `Seite ${area.page}: «${area.label}» und «${other.label}» überdecken sich.`,
            ),
        ...Object.entries(placement.fields)
            .filter(
                ([, spot]) => spot.page === area.page && overlap(area, spot),
            )
            .map(
                ([id]) =>
                    `Seite ${area.page}: «${names.get(id)}» liegt auf «${area.label}».`,
            ),
    ]);
}

const plain = (text: string) =>
    text
        .toLowerCase()
        .replace(/[^a-z0-9äöüé]+/g, ' ')
        .trim();

/** So weit (mm) darf ein Formularfeld von der bisherigen Stelle entfernt sein, um als dasselbe zu gelten. */
const NEAR = 12;

const distance = (a: Rect, b: Rect) => Math.hypot(a.x - b.x, a.y - b.y);

export type Recognition = {
    placement: Placement;
    /** Stelle aus einem Formularfeld des PDF übernommen */
    found: number;
    /** ohne passendes Formularfeld, muss von Hand platziert werden */
    missing: number;
};

/**
 * Stellen für ein neues PDF: Hat es Formularfelder, gilt je Eintrag jenes mit seinem Namen oder das nächste an der
 * bisherigen Stelle; was keines hat, bleibt offen. Ohne Formularfelder bleibt alles, wo es war. Logo, Kopf, Code und
 * Unterschriften haben keine Formularfelder und bleiben immer.
 */
export function recognise(
    entries: Entry[],
    before: Placement,
    widgets: Widget[],
): Recognition {
    if (widgets.length === 0) {
        return { placement: before, found: 0, missing: 0 };
    }
    const free = new Set(widgets);
    const fields: Record<string, Spot> = {};
    const search = entries.filter(
        ({ id, group }) =>
            group !== 'Kopf und Fuss' && !before.omitted.includes(id),
    );
    const take = (entry: Entry, widget: Widget) => {
        free.delete(widget);
        const { page, x, y, w, h } = widget;
        const size = Math.min(w, h);
        fields[entry.id] =
            entry.kind === 'box'
                ? {
                      page,
                      x: round(x),
                      y: round(y),
                      w: round(size),
                      h: round(size),
                  }
                : { page, x: round(x), y: round(y), w: round(w), h: round(h) };
    };
    // zuerst die eindeutigen Namen: Sie gelten auch, wenn das Feld an einer ganz anderen Stelle steht
    for (const entry of search) {
        const names = [entry.id, entry.key, entry.label].map(plain);
        const same = [...free].filter(
            (widget) =>
                widget.box === (entry.kind === 'box') &&
                (widget.page === entry.page || widget.name === entry.id) &&
                [widget.name, widget.label].some((name) =>
                    names.includes(plain(name)),
                ),
        );
        if (same.length === 1) {
            take(entry, same[0]);
        }
    }
    // danach die nächsten Paare zuerst, damit kein Feld einem näheren weggenommen wird
    const pairs = search
        .filter(({ id }) => !(id in fields) && id in before.fields)
        .flatMap((entry) => {
            const spot = before.fields[entry.id];

            return [...free]
                .filter(
                    (widget) =>
                        widget.page === spot.page &&
                        widget.box === (entry.kind === 'box'),
                )
                .map((widget) => ({
                    entry,
                    widget,
                    far: distance(spot, widget),
                }))
                .filter(({ far }) => far <= NEAR);
        })
        .toSorted((a, b) => a.far - b.far);
    for (const { entry, widget } of pairs) {
        if (!(entry.id in fields) && free.has(widget)) {
            take(entry, widget);
        }
    }
    const found = Object.keys(fields).length;
    for (const { id, group } of entries) {
        if (group === 'Kopf und Fuss' && id in before.fields) {
            fields[id] = before.fields[id];
        }
    }

    return {
        placement: { ...before, fields },
        found,
        missing: search.length - found,
    };
}

/** Gleiche Stellen, unabhängig von der Reihenfolge der Einträge */
export function samePlacement(a: Placement, b: Placement): boolean {
    return a === b || canonical(a) === canonical(b);
}

function canonical(placement: Placement): string {
    const sorted = (_: string, value: unknown): unknown =>
        typeof value === 'object' && value !== null && !Array.isArray(value)
            ? Object.fromEntries(
                  Object.entries(value).toSorted(([a], [b]) =>
                      a < b ? -1 : 1,
                  ),
              )
            : value;

    return JSON.stringify(
        { ...placement, omitted: placement.omitted.toSorted() },
        sorted,
    );
}
