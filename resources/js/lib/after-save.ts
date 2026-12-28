import { isObject, same } from '@/lib/form-changes';

type SavedForm<T> = {
    data: T;
    setData: (update: (data: T) => T) => void;
    setDefaults: (fields: Partial<T>) => void;
};

/**
 * `onSuccess` für Formulare, die nach dem Speichern offen bleiben (#598): Gespeichert ist, was gesendet wurde. Inertia
 * nähme sonst die Eingaben im Moment der Antwort als gespeichert, und wer während des Speicherns weitertippt, sähe
 * «Keine Änderungen», obwohl etwas fehlt. Beim Absenden aufrufen: `form.put(url, { onSuccess: afterSave(form) })`.
 *
 * Mit `version` übernimmt das Formular auch den neuen Stand (`lock_version`), sonst meldet das nächste Speichern einen
 * Konflikt mit sich selbst. Nur den des eigenen Speicherns: Ist er um mehr als eins gestiegen, hat jemand dazwischen
 * gespeichert, und der alte Stand bleibt, damit das nächste Speichern den Konflikt meldet.
 */
export function afterSave<T extends object>(
    form: SavedForm<T>,
    version?: (props: Record<string, unknown>) => number,
): (page: { props: object }) => void {
    const sent = form.data;

    return ({ props }) => {
        const before = (sent as { lock_version?: number }).lock_version;
        const now = version?.(props as Record<string, unknown>);
        if (
            now === undefined ||
            before === undefined ||
            acceptedVersion(before, now) !== now
        ) {
            form.setDefaults(sent);

            return;
        }
        const lock = { lock_version: now } as unknown as Partial<T>;
        form.setDefaults({ ...sent, ...lock });
        form.setData((data) => ({ ...data, ...lock }));
    };
}

/**
 * Wie `afterSave`, wenn der Server den Stand des eigenen Speicherns als `saved_version` nennt (#604). Nötig, wo ein
 * Speichern den Stand um mehr als eins erhöht: am neuen Stand allein ist dann nicht zu sehen, ob jemand dazwischen
 * gespeichert hat.
 */
export function afterOwnSave<T extends { lock_version: number }>(
    form: SavedForm<T>,
): (page: { props: object }) => void {
    const sent = form.data;

    return ({ props }) => {
        const saved = (props as { saved_version?: number | null })
            .saved_version;
        const lock = {
            lock_version: saved ?? sent.lock_version,
        } as Partial<T>;
        form.setDefaults({ ...sent, ...lock });
        form.setData((data) => ({ ...data, ...lock }));
    };
}

/**
 * Stand (`lock_version`) nach dem eigenen Speichern (#604), wenn jedes Speichern ihn um genau eins erhöht. Ist er
 * weiter gestiegen, hat jemand dazwischen gespeichert; dann gilt weiter der alte Stand, und das nächste Speichern meldet den Konflikt.
 */
export function acceptedVersion(before: number, now: number): number {
    return now > before + 1 ? before : now;
}

/**
 * Eingaben nach dem Speichern (#605): Was seit dem Absenden unverändert ist, folgt dem gespeicherten Wert (der Server
 * schneidet z. B. Leerzeichen ab); was inzwischen getippt wurde, bleibt stehen.
 */
export function mergeSaved<T extends object>(data: T, sent: T, stored: T): T {
    const merged = { ...stored } as Record<string, unknown>;
    const current = data as Record<string, unknown>;
    const before = sent as Record<string, unknown>;
    for (const [key, value] of Object.entries(stored)) {
        const [now, then] = [current[key], before[key]];
        if (isObject(value) && isObject(now) && isObject(then)) {
            merged[key] = mergeSaved(now, then, value);
        } else if (!same(now, then)) {
            merged[key] = now;
        }
    }

    return merged as T;
}

/**
 * `onSuccess` für Formulare mit `useStoredValues`: übernimmt den gespeicherten Stand und lässt stehen, was während des
 * Speicherns getippt wurde (#605). `read` liest die Werte des Formulars aus den Angaben der Seite.
 */
export function keepTyping<T extends object>(
    form: SavedForm<T>,
    read: (props: Record<string, unknown>) => T,
): (page: { props: object }) => void {
    const sent = form.data;

    return ({ props }) => {
        const stored = read(props as Record<string, unknown>);
        const before = (sent as { lock_version?: number }).lock_version;
        const now = (stored as { lock_version?: number }).lock_version;
        if (
            before !== undefined &&
            now !== undefined &&
            acceptedVersion(before, now) !== now
        ) {
            form.setDefaults(sent);

            return;
        }
        form.setDefaults(stored);
        form.setData((data) => mergeSaved(data, sent, stored));
    };
}
