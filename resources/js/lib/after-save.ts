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
        if (now === undefined || before === undefined || now > before + 1) {
            form.setDefaults(sent);

            return;
        }
        const lock = { lock_version: now } as unknown as Partial<T>;
        form.setDefaults({ ...sent, ...lock });
        form.setData((data) => ({ ...data, ...lock }));
    };
}
