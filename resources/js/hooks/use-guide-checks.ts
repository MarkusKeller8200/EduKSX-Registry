import { useState } from 'react';

const KEY = 'registry:leitfaden-checkliste';

const read = (): string[] => {
    try {
        const value: unknown = JSON.parse(
            window.localStorage.getItem(KEY) ?? '[]',
        );

        return Array.isArray(value)
            ? value.filter((id): id is string => typeof id === 'string')
            : [];
    } catch {
        return [];
    }
};

/**
 * Haken der Checklisten im Leitfaden (#685): nur Nummern der Punkte und nur im Browser, nie an den Server und ohne Bezug zu
 * einem Kind (Auflage 1880).
 */
export function useGuideChecks(): {
    checked: string[];
    toggle: (id: string) => void;
    clear: (ids: string[]) => void;
} {
    const [checked, setChecked] = useState<string[]>(read);
    const store = (next: string[]) => {
        setChecked(next);
        try {
            if (next.length > 0) {
                window.localStorage.setItem(KEY, JSON.stringify(next));
            } else {
                window.localStorage.removeItem(KEY);
            }
        } catch {
            // gesperrter Speicher: Die Haken gelten bis zum Neuladen
        }
    };

    return {
        checked,
        toggle: (id) =>
            store(
                checked.includes(id)
                    ? checked.filter((other) => other !== id)
                    : [...checked, id],
            ),
        clear: (ids) => store(checked.filter((id) => !ids.includes(id))),
    };
}
