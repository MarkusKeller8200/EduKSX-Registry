import { useSyncExternalStore } from 'react';

/**
 * Ansicht (Breite) nach EduKSX-UI DS15 (KONZEPT-TOKENS 4.3, #54), übernommen aus EduKSX-Glossary (KONZEPT-ADMIN AD19,
 * AD21): vier Stufen – Mobil (`mobile`, 384 px), Darstellungsoptimiert (`optimized`, 1152 px, Vorgabe), Breit (`wide`,
 * 1536 px) und Voll (`full`). Gespeichert nur im Browser (`localStorage`, feste Werte, kein Cookie, ohne Personenbezug;
 * Datenschutz-Auflage 96) unter dem gemeinsamen Schlüssel aller Module `eduksx:ansicht` (EduKSX-UI #72). Gilt für
 * Verwaltung, Administration und den Zugang der Klassenlehrperson.
 */
export type ViewWidth = 'mobile' | 'optimized' | 'wide' | 'full';

export const VIEW_WIDTH_KEY = 'eduksx:ansicht';
/** Bisheriger Schlüssel der Registry (Werte `mobile`/`narrow`/`full`): einmalig übernehmen, danach löschen (#72). */
const LEGACY_KEY = 'registry:ansicht';
const VALUES: readonly ViewWidth[] = ['mobile', 'optimized', 'wide', 'full'];
const DEFAULT: ViewWidth = 'optimized';

/** Feste Werte prüfen; `narrow` (Glossary, alte Registry) gilt als `optimized`. */
const normalize = (value: string | null): ViewWidth | null => {
    if (value === 'narrow') {
        return 'optimized';
    }

    return VALUES.includes(value as ViewWidth) ? (value as ViewWidth) : null;
};

const listeners = new Set<() => void>();

const read = (): ViewWidth => {
    if (typeof window === 'undefined') {
        return DEFAULT;
    }
    try {
        const storage = window.localStorage;
        const stored = normalize(storage.getItem(VIEW_WIDTH_KEY));
        const legacy = storage.getItem(LEGACY_KEY);
        if (legacy !== null) {
            storage.removeItem(LEGACY_KEY);
            const migrated = normalize(legacy);
            if (stored === null && migrated !== null) {
                storage.setItem(VIEW_WIDTH_KEY, migrated);

                return migrated;
            }
        }

        return stored ?? DEFAULT;
    } catch {
        return DEFAULT;
    }
};

let current: ViewWidth = read();

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

/** Klasse für die Breite des Hauptinhalts (Tokens aus `@eduksx/ui`, wie `VIEW_WIDTH_CLASSES`). */
export function widthClass(
    view: ViewWidth,
    optimized = 'max-w-page-optimized',
): string {
    switch (view) {
        case 'mobile':
            return 'max-w-page-mobile';
        case 'wide':
            return 'max-w-page-wide';
        case 'full':
            return 'max-w-none';
        default:
            return optimized;
    }
}

/**
 * Darstellungsoptimierte Seiten (KONZEPT-ADMIN AD19): Formulare und Detailseiten bleiben bei «Breit» und «Voll» auf
 * 1152 px, wie im Glossary und in `@eduksx/ui` (`viewWidthClass`) vorgesehen; Listen und Tabellen nutzen die gewählte
 * Breite. Einträge = Inertia-Komponente bzw. Präfix mit «/» am Ende.
 */
const OPTIMIZED = [
    'verwaltung/import/create',
    'verwaltung/import/mapping',
    'verwaltung/kinder/show',
    'admin/benutzer/show',
    'admin/organisationen/show',
    'admin/bestaetigen',
    'uebertritt/',
    'auth/',
];

export function isOptimizedPage(component: string): boolean {
    return OPTIMIZED.some((p) =>
        p.endsWith('/') ? component.startsWith(p) : component === p,
    );
}

/** Breite des Hauptinhalts für eine Seite: optimierte Seiten nie breiter als «Darstellungsoptimiert». */
export function pageWidthClass(
    view: ViewWidth,
    component: string,
    optimized = 'max-w-page-optimized',
): string {
    if (view !== 'mobile' && isOptimizedPage(component)) {
        return optimized;
    }

    return widthClass(view, optimized);
}

export function useViewWidth(): {
    view: ViewWidth;
    setView: (view: ViewWidth) => void;
} {
    const view = useSyncExternalStore(
        subscribe,
        () => current,
        () => DEFAULT,
    );
    const setView = (next: ViewWidth): void => {
        current = normalize(next) ?? DEFAULT;
        try {
            window.localStorage.setItem(VIEW_WIDTH_KEY, current);
        } catch {
            // ohne Speicher gilt die Wahl nur bis zum Neuladen
        }
        listeners.forEach((listener) => listener());
    };

    return { view, setView };
}
