import { VIEW_WIDTH_STORAGE_KEY, viewWidthClass } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';

/**
 * Ansicht (Breite) nach EduKSX-UI DS15 (#38, #54): Zustand, Speicherung und Klassen kommen aus `@eduksx/ui`
 * (`useViewWidth`, `viewWidthClass`, Schlüssel `eduksx:ansicht`, nur `localStorage`, kein Cookie – Datenschutz-Auflage 96).
 * Die Registry ergänzt nur, welche Seiten darstellungsoptimiert bleiben (KONZEPT-ADMIN AD19), und übernimmt einmalig
 * den alten Schlüssel `registry:ansicht`.
 */

/** Bisheriger Schlüssel der Registry (Werte `mobile`/`narrow`/`full`): einmalig übernehmen, danach löschen (#72). */
const LEGACY_KEY = 'registry:ansicht';
const LEGACY_VALUES: Record<string, ViewWidth> = {
    mobile: 'mobile',
    narrow: 'optimized',
    optimized: 'optimized',
    wide: 'wide',
    full: 'full',
};

/** Einmal beim Start (app.tsx), vor dem ersten Zeichnen: alten Schlüssel übernehmen, falls der neue fehlt. */
export function migrateLegacyViewWidth(): void {
    try {
        const storage = window.localStorage;
        const legacy = storage.getItem(LEGACY_KEY);
        if (legacy === null) {
            return;
        }
        storage.removeItem(LEGACY_KEY);
        const migrated = LEGACY_VALUES[legacy];
        if (
            migrated !== undefined &&
            storage.getItem(VIEW_WIDTH_STORAGE_KEY) === null
        ) {
            storage.setItem(VIEW_WIDTH_STORAGE_KEY, migrated);
        }
    } catch {
        // gesperrter Speicher: Vorgabe «Darstellungsoptimiert»
    }
}

/**
 * Darstellungsoptimierte Seiten (KONZEPT-ADMIN AD19): Formulare und Detailseiten bleiben bei «Breit» und «Voll» auf
 * der optimierten Breite; Listen und Tabellen nutzen die gewählte Breite. Einträge = Inertia-Komponente bzw. Präfix
 * mit «/» am Ende.
 */
const OPTIMIZED = [
    'start',
    'hilfe',
    'rechtliches',
    'verwaltung/import/create',
    'verwaltung/import/mapping',
    'verwaltung/kinder/show',
    'verwaltung/schullaufbahn/show',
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

/** Breite des Hauptinhalts für eine Seite (`viewWidthClass` aus `@eduksx/ui`). */
export function pageWidthClass(view: ViewWidth, component: string): string {
    return viewWidthClass(view, isOptimizedPage(component));
}
