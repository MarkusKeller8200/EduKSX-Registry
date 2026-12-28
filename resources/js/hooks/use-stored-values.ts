import { useEffect, useRef } from 'react';

type StoredForm<T> = {
    isDirty: boolean;
    processing: boolean;
    setData: (update: (data: T) => T) => void;
    setDefaults: (fields: Partial<T>) => void;
    clearErrors: () => void;
};

/**
 * Einen geänderten gespeicherten Stand übernehmen, ausser im Formular steht Ungespeichertes oder es speichert gerade.
 * `seen` ist der zuletzt übernommene Stand; zurück kommt der neue.
 */
export function adoptStored<T extends object>(
    form: StoredForm<T>,
    seen: string,
    stored: T,
): string {
    const key = JSON.stringify(stored);
    if (seen === key || form.isDirty || form.processing) {
        return seen;
    }
    form.setDefaults(stored);
    form.setData(() => stored);
    form.clearErrors();

    return key;
}

/**
 * Formular, das auf der Seite stehen bleibt, dem gespeicherten Stand folgen lassen (#605): Ändert er sich, übernimmt das
 * Formular die neuen Werte, solange nichts Ungespeichertes darin steht. Ersetzt den Neuaufbau über `key`, bei dem während
 * des Speicherns Getipptes verloren ging. Zusammen mit `keepTyping` als `onSuccess`.
 */
export function useStoredValues<T extends object>(
    form: StoredForm<T>,
    stored: T,
): void {
    const seen = useRef(JSON.stringify(stored));
    useEffect(() => {
        seen.current = adoptStored(form, seen.current, stored);
    });
}
