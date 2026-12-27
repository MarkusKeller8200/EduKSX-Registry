import { useSyncExternalStore } from 'react';

const KEY = 'registry:leitfaden-checkliste';
const NONE: string[] = [];

const read = (): string[] => {
    try {
        const value: unknown = JSON.parse(
            window.localStorage.getItem(KEY) ?? '[]',
        );

        return Array.isArray(value)
            ? value.filter((id): id is string => typeof id === 'string')
            : NONE;
    } catch {
        return NONE;
    }
};

// Ein Stand für alle Checklisten der Seite: «Klassisch» zeigt mehrere zugleich, das Hilfefenster kann dazukommen
let checks: string[] | null = null;
const listeners = new Set<() => void>();

const snapshot = (): string[] => (checks ??= read());

const publish = (next: string[]) => {
    checks = next;
    listeners.forEach((listener) => listener());
};

/** Haken aus einem anderen Tab übernehmen */
const onStorage = (event: StorageEvent) => {
    if (event.key === KEY || event.key === null) {
        publish(read());
    }
};

const subscribe = (listener: () => void) => {
    if (listeners.size === 0) {
        window.addEventListener('storage', onStorage);
    }
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
        if (listeners.size === 0) {
            window.removeEventListener('storage', onStorage);
            // beim nächsten Öffnen neu lesen
            checks = null;
        }
    };
};

const store = (next: string[]) => {
    try {
        if (next.length > 0) {
            window.localStorage.setItem(KEY, JSON.stringify(next));
        } else {
            window.localStorage.removeItem(KEY);
        }
    } catch {
        // gesperrter Speicher: Die Haken gelten, solange die Checkliste offen ist
    }
    publish(next);
};

const toggle = (id: string) => {
    const checked = snapshot();
    store(
        checked.includes(id)
            ? checked.filter((other) => other !== id)
            : [...checked, id],
    );
};

const clear = (ids: string[]) =>
    store(snapshot().filter((id) => !ids.includes(id)));

/**
 * Haken der Checklisten im Leitfaden (#685): nur Nummern der Punkte und nur im Browser, nie an den Server und ohne Bezug zu
 * einem Kind (Auflage 1880).
 */
export function useGuideChecks(): {
    checked: string[];
    toggle: (id: string) => void;
    clear: (ids: string[]) => void;
} {
    const checked = useSyncExternalStore(subscribe, snapshot, () => NONE);

    return { checked, toggle, clear };
}
