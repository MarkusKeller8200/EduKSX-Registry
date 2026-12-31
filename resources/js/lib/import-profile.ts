/** Importprofil einer Schulgemeinde (#998): Suche, doppelte Spaltennamen und geänderte Felder. */

export type ProfileField = {
    key: string;
    label: string;
    /** gespeicherter Spaltenname */
    column: string;
    /** Der Import erkennt diesen Spaltennamen auch ohne Profil */
    recognized: boolean;
};

export type ProfileArea = {
    key: string;
    label: string;
    /** besondere Angaben: Ansicht nur Sekretariat, in der Liste der Schulgemeinde auch Administration */
    restricted: boolean;
    groups: { label: string; fields: ProfileField[] }[];
};

/** Feld mit seinem Ort */
export type PlacedField = ProfileField & {
    area: string;
    areaLabel: string;
    group: string;
};

/** Zuordnung Feld → Spaltenname, wie sie im Formular steht */
export type Columns = Record<string, string>;

/** Untergruppen gibt es in mehreren Bereichen unter demselben Namen */
export const groupId = (area: string, group: string): string =>
    `${area}/${group}`;

export const placedFields = (areas: ProfileArea[]): PlacedField[] =>
    areas.flatMap((area) =>
        area.groups.flatMap((group) =>
            group.fields.map((field) => ({
                ...field,
                area: area.key,
                areaLabel: area.label,
                group: group.label,
            })),
        ),
    );

/** Gleiche Regel wie `ImportFields::normalize`: «KLP E-Mail» und «klp_email» sind beim Import derselbe Name. */
export const normalizeColumn = (name: string): string =>
    name
        .trim()
        .toLowerCase()
        .replaceAll('ä', 'ae')
        .replaceAll('ö', 'oe')
        .replaceAll('ü', 'ue')
        .replace(/[éè]/g, 'e')
        .replaceAll('à', 'a')
        .replace(/[^a-z0-9]/g, '');

export type Duplicate = { column: string; fields: PlacedField[] };

/** Spaltennamen, die bei mehreren Feldern stehen; der Import ordnet jede Spalte nur einem Feld zu. */
export function duplicateColumns(
    fields: PlacedField[],
    columns: Columns,
): Duplicate[] {
    const byName = new Map<string, Duplicate>();
    for (const field of fields) {
        const column = (columns[field.key] ?? '').trim();
        const name = normalizeColumn(column);
        if (name === '') {
            continue;
        }
        const entry = byName.get(name);
        if (entry) {
            entry.fields.push(field);
        } else {
            byName.set(name, { column, fields: [field] });
        }
    }

    return [...byName.values()].filter((entry) => entry.fields.length > 1);
}

const simple = (text: string): string =>
    text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');

/** Suche über alle Bereiche: jedes Wort muss in Bereich, Untergruppe, Feld oder Spaltenname vorkommen. */
export function searchFields(
    fields: PlacedField[],
    columns: Columns,
    query: string,
): PlacedField[] {
    const words = simple(query).split(/\s+/).filter(Boolean);
    if (words.length === 0) {
        return [];
    }

    return fields.filter((field) => {
        const text = simple(
            [
                field.areaLabel,
                field.group,
                field.label,
                columns[field.key] ?? '',
            ].join(' '),
        );

        return words.every((word) => text.includes(word));
    });
}

/** Nicht gespeicherte Felder; Leerzeichen am Rand zählen nicht, der Server schneidet sie ab. */
export const changedKeys = (
    fields: ProfileField[],
    columns: Columns,
): string[] =>
    fields
        .filter((field) => (columns[field.key] ?? '').trim() !== field.column)
        .map((field) => field.key);
