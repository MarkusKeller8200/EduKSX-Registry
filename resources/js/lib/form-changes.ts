/**
 * Gibt es etwas zu speichern (#598)? Vergleicht Eingaben mit dem gespeicherten Stand.
 *
 * Für Formulare, die auf der Seite stehen bleiben oder beim Öffnen neu entstehen, genügt `form.isDirty`. `hasChanges` ist
 * für Dialoge, die ihre Werte erst beim Öffnen setzen (dort gilt `isDirty` gegenüber den ersten Vorgaben, nicht gegenüber
 * dem Eintrag), und für Eingaben ohne `useForm`.
 *
 * Leer ist leer (`null`, `undefined`, `''`), Zahlen und Text gelten als gleich, Leerzeichen am Rand zählen nicht (der
 * Server schneidet sie ab). `lock_version` ist keine Eingabe.
 */
export function hasChanges(data: object, stored: object): boolean {
    const a = data as Record<string, unknown>;
    const b = stored as Record<string, unknown>;

    return [...new Set([...Object.keys(a), ...Object.keys(b)])].some(
        (key) => key !== 'lock_version' && !same(a[key], b[key]),
    );
}

export function same(a: unknown, b: unknown): boolean {
    if (isObject(a) || isObject(b)) {
        return !hasChanges(isObject(a) ? a : {}, isObject(b) ? b : {});
    }

    return text(a) === text(b);
}

export function isObject(value: unknown): value is object {
    return typeof value === 'object' && value !== null;
}

function text(value: unknown): string {
    return value === null || value === undefined
        ? ''
        : String(value as string | number | boolean).trim();
}
