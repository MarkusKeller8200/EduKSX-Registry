import { useSyncExternalStore } from 'react';

/**
 * Breite der Ansicht (#38, Story B1), übernommen aus EduKSX-Glossary und angepasst (KONZEPT-ADMIN AD19, AD21):
 * drei Stufen statt vier – mobil (`mobile`), Desktop-optimiert (`narrow`, Vorgabe) und maximal (`full`).
 * Gespeichert nur im Browser (`localStorage`, feste Werte, kein Cookie, ohne Personenbezug; Datenschutz-Auflage 96),
 * gilt für Verwaltung und Administration. Der Zugang der Klassenlehrperson bleibt tabletgerecht ohne Umschalter.
 */
export type ViewWidth = 'mobile' | 'narrow' | 'full';

export const VIEW_WIDTH_KEY = 'registry:ansicht';
const VALUES: readonly ViewWidth[] = ['mobile', 'narrow', 'full'];

const listeners = new Set<() => void>();

const read = (): ViewWidth => {
    if (typeof window === 'undefined') {
        return 'narrow';
    }
    try {
        const value = window.localStorage.getItem(VIEW_WIDTH_KEY);

        return VALUES.includes(value as ViewWidth)
            ? (value as ViewWidth)
            : 'narrow';
    } catch {
        return 'narrow';
    }
};

let current: ViewWidth = read();

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

/** Klasse für die Breite des Hauptinhalts: mobil schmal und zentriert, sonst optimiert bzw. ganze Breite. */
export function widthClass(
    view: ViewWidth,
    narrow = 'max-w-page-optimized',
): string {
    switch (view) {
        case 'mobile':
            return 'max-w-page-mobile';
        case 'full':
            return 'max-w-none';
        default:
            return narrow;
    }
}

export function useViewWidth(): {
    view: ViewWidth;
    setView: (view: ViewWidth) => void;
} {
    const view = useSyncExternalStore(
        subscribe,
        () => current,
        () => 'narrow' as ViewWidth,
    );
    const setView = (next: ViewWidth): void => {
        current = VALUES.includes(next) ? next : 'narrow';
        try {
            window.localStorage.setItem(VIEW_WIDTH_KEY, current);
        } catch {
            // ohne Speicher gilt die Wahl nur bis zum Neuladen
        }
        listeners.forEach((listener) => listener());
    };

    return { view, setView };
}
