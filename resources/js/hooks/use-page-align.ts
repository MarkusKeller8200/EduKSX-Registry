import { usePage } from '@inertiajs/react';
import {
    VIEW_ALIGN_EVENT,
    VIEW_ALIGN_HEADER_STORAGE_KEY,
    VIEW_ALIGN_STORAGE_KEY,
    VIEW_ALIGNS,
} from '@eduksx/ui';
import type { ViewAlign } from '@eduksx/ui';
import { useSyncExternalStore } from 'react';
import type { SharedProps } from '@/types/shared';

/**
 * Ausrichtung der Seite mit der Vorgabe der Schule (#785, DS37). `useViewAlign` und `useViewAlignInHeader` aus
 * `@eduksx/ui` kennen keine Vorgabe von aussen: Ohne Wahl gilt dort immer «Automatisch» und «nicht in der Kopfzeile».
 * Gleiche Schlüssel und gleiches Ereignis wie dort. «Nicht in der Kopfzeile» steht hier als `aus`, damit es sich von
 * «keine Wahl» unterscheidet; `@eduksx/ui` liest `aus` ebenfalls als aus.
 */

/** Wahl für diese Seite, wenn der Browser das Speichern verbietet */
const unsaved = new Map<string, string>();

function read(key: string): string | null {
    try {
        return window.localStorage.getItem(key) ?? unsaved.get(key) ?? null;
    } catch {
        return unsaved.get(key) ?? null;
    }
}

function write(key: string, value: string | null): void {
    unsaved.delete(key);
    try {
        if (value === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, value);
        }
    } catch {
        if (value !== null) {
            unsaved.set(key, value);
        }
    }
    window.dispatchEvent(new Event(VIEW_ALIGN_EVENT));
}

function subscribe(listener: () => void): () => void {
    window.addEventListener('storage', listener);
    window.addEventListener(VIEW_ALIGN_EVENT, listener);

    return () => {
        window.removeEventListener('storage', listener);
        window.removeEventListener(VIEW_ALIGN_EVENT, listener);
    };
}

const useStored = (key: string): string | null =>
    useSyncExternalStore(subscribe, () => read(key));

const isAlign = (value: unknown): value is ViewAlign =>
    VIEW_ALIGNS.includes(value as ViewAlign);

/** Ausrichtung lesen und wählen; `null` löscht die Wahl (= Vorgabe der Schule). */
export function usePageAlign(): [ViewAlign, (align: ViewAlign | null) => void] {
    const stored = useStored(VIEW_ALIGN_STORAGE_KEY);
    const school = usePage<SharedProps>().props.appearance?.align;

    return [
        isAlign(stored) ? stored : isAlign(school) ? school : 'auto',
        (align) => write(VIEW_ALIGN_STORAGE_KEY, align),
    ];
}

/** Ob die Ausrichtung in der Kopfzeile steht; `null` löscht die Wahl (= Vorgabe der Schule). */
export function usePageAlignInHeader(): [
    boolean,
    (shown: boolean | null) => void,
] {
    const stored = useStored(VIEW_ALIGN_HEADER_STORAGE_KEY);
    const school = usePage<SharedProps>().props.appearance?.alignInHeader;

    return [
        stored === null ? school === true : stored === 'an',
        (shown) =>
            write(
                VIEW_ALIGN_HEADER_STORAGE_KEY,
                shown === null ? null : shown ? 'an' : 'aus',
            ),
    ];
}
