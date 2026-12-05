import { COLOR_SCHEME_STORAGE_KEY } from '@eduksx/ui';
import { useSyncExternalStore } from 'react';

/**
 * Hell / dunkel / wie System (#38, Story B2), übernommen aus EduKSX-Glossary und angepasst (KONZEPT-ADMIN AD20, AD21):
 * - gespeichert nur im Browser (`localStorage`, feste Werte `light` / `dark` / `system`), **kein Cookie**, nicht im
 *   Konto (Datenschutz-Auflage 96);
 * - jeder Zugriff auf `localStorage` und `matchMedia` in try/catch (gesperrter Speicher, alte Browser);
 * - Farben nur über die Tokens von `@eduksx/ui` (Klasse `dark` auf `<html>`). PDFs entstehen auf dem Server und bleiben
 *   hell.
 *
 * Schlüssel wie der Baustein `ColorSchemeToggle` von `@eduksx/ui`. Das Inline-Skript in `resources/views/app.blade.php`
 * liest denselben Schlüssel vor dem ersten Zeichnen (kein Aufblitzen).
 */
export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export const APPEARANCE_KEY = COLOR_SCHEME_STORAGE_KEY;
const VALUES: readonly Appearance[] = ['light', 'dark', 'system'];

const listeners = new Set<() => void>();
let current: Appearance = 'system';
let initialized = false;

const read = (): Appearance => {
    try {
        const value = window.localStorage.getItem(APPEARANCE_KEY);

        return VALUES.includes(value as Appearance)
            ? (value as Appearance)
            : 'system';
    } catch {
        return 'system';
    }
};

const mediaQuery = (): MediaQueryList | null => {
    try {
        return typeof window.matchMedia === 'function'
            ? window.matchMedia('(prefers-color-scheme: dark)')
            : null;
    } catch {
        return null;
    }
};

const isDark = (appearance: Appearance): boolean =>
    appearance === 'dark' ||
    (appearance === 'system' && (mediaQuery()?.matches ?? false));

const apply = (appearance: Appearance): void => {
    const dark = isDark(appearance);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
};

const notify = (): void => listeners.forEach((listener) => listener());

/** Einmal beim Start (app.tsx): gespeicherte Wahl anwenden und auf Systemwechsel hören. */
export function initializeAppearance(): void {
    if (typeof window === 'undefined' || initialized) {
        return;
    }
    initialized = true;
    current = read();
    apply(current);
    const query = mediaQuery();
    if (query === null) {
        return;
    }
    const onChange = (): void => {
        apply(current);
        notify();
    };
    try {
        query.addEventListener('change', onChange);
    } catch {
        // ältere Browser (Safari < 14) kennen nur addListener
        try {
            query.addListener(onChange);
        } catch {
            // ohne Benachrichtigung gilt die Systemvorgabe vom Laden
        }
    }
}

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

export function useAppearance(): {
    appearance: Appearance;
    resolvedAppearance: ResolvedAppearance;
    updateAppearance: (mode: Appearance) => void;
} {
    const appearance = useSyncExternalStore(
        subscribe,
        () => current,
        () => 'system' as Appearance,
    );

    const updateAppearance = (mode: Appearance): void => {
        current = VALUES.includes(mode) ? mode : 'system';
        try {
            window.localStorage.setItem(APPEARANCE_KEY, current);
        } catch {
            // ohne Speicher gilt die Wahl nur bis zum Neuladen
        }
        apply(current);
        notify();
    };

    return {
        appearance,
        resolvedAppearance: isDark(appearance) ? 'dark' : 'light',
        updateAppearance,
    };
}
