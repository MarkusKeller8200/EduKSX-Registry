import { VIEW_WIDTH_STORAGE_KEY, viewWidthClass } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';
import { useSyncExternalStore } from 'react';

/**
 * Ansicht (Breite) nach EduKSX-UI DS15 (#38, #54): Zustand, Speicherung und Klassen kommen aus `@eduksx/ui`
 * (`useViewWidth`, `viewWidthClass`, Schlüssel `eduksx:ansicht`, nur `localStorage`, kein Cookie – Datenschutz-Auflage 96).
 * Die Registry ergänzt nur die Höchststufe je Seitenart (#303), und übernimmt einmalig
 * den alten Schlüssel `registry:ansicht`.
 */

/** Bisheriger Schlüssel der Registry (Werte `mobile`/`narrow`/`full`): einmalig übernehmen, danach löschen (#72). */
const LEGACY_KEY = 'registry:ansicht';
const LEGACY_VALUES: Record<string, ViewWidth> = {
    // «Mobil» gibt es seit @eduksx/ui 0.17.0 nicht mehr (#550)
    mobile: 'optimized',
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
 * Seitenarten der Breite (#303, Entscheid Projektverantwortliche:r 14.12.2026, ersetzt die Liste nach KONZEPT-ADMIN AD19):
 * - `info` (Info-, Hilfe-, Rechts-, Fehler- und Demo-Seiten, Startseite, Elternzugang): «Darstellungsoptimiert» und «Breit»;
 *   bei «Voll» gilt «Breit», damit Fliesstext lesbar bleibt.
 * - `arbeit` (Seiten mit Eingaben, Tabellen, Listen, auch Formulare und Detailseiten): alle Stufen inklusive «Voll».
 *   Vorgabe für jede Seite ohne Eintrag.
 * - `schmal` (Anmeldung, Einstieg und Code von KLP und Eltern): höchstens «Darstellungsoptimiert».
 * Einträge = Inertia-Komponente bzw. Präfix mit «/» am Ende. Die Höchststufe gehört später in `@eduksx/ui`
 * (EduKSX-UI#215).
 */
export type PageKind = 'info' | 'arbeit' | 'schmal';

const NARROW = [
    'auth/',
    'uebertritt/start',
    'uebertritt/code',
    'eltern/code',
    'eltern/einmalcode',
];

const INFO = [
    'start',
    'hilfe',
    'versionen',
    'datenschutz',
    'rechtliches',
    'impressum',
    'api-docs',
    'entwickler',
    'ki-hinweise',
    'fehler',
    'info/',
    'demo/start',
    'demo/interesse',
    'demo/mail',
    'eltern/',
];

function matches(list: string[], component: string): boolean {
    return list.some((p) =>
        p.endsWith('/') ? component.startsWith(p) : component === p,
    );
}

export function pageKind(component: string): PageKind {
    if (matches(NARROW, component)) {
        return 'schmal';
    }

    return matches(INFO, component) ? 'info' : 'arbeit';
}

/** Breite des Hauptinhalts für eine Seite (`viewWidthClass` aus `@eduksx/ui`, Höchststufe je Seitenart). */
export function pageWidthClass(view: ViewWidth, component: string): string {
    const kind = pageKind(component);
    if (kind === 'schmal') {
        return viewWidthClass(view, true);
    }

    return viewWidthClass(kind === 'info' && view === 'full' ? 'wide' : view);
}

/**
 * Ansicht im Elternzugang: startet immer «Darstellungsoptimiert», auch wenn im selben Browser für die übrige Registry eine
 * andere Breite gewählt ist. Eine Wahl im Elternzugang bleibt darum unter einem eigenen Schlüssel.
 */
const PARENT_KEY = 'registry:ansicht-eltern';
const parentListeners = new Set<() => void>();
let parentView: ViewWidth | null = null;

function readParentView(): ViewWidth {
    if (parentView === null) {
        let stored: string | null = null;
        try {
            stored = window.localStorage.getItem(PARENT_KEY);
        } catch {
            // gesperrter Speicher: Vorgabe
        }
        parentView =
            stored === 'wide' || stored === 'full' ? stored : 'optimized';
    }

    return parentView;
}

function subscribeParentView(listener: () => void): () => void {
    parentListeners.add(listener);

    return () => parentListeners.delete(listener);
}

function chooseParentView(view: ViewWidth): void {
    parentView = view;
    try {
        window.localStorage.setItem(PARENT_KEY, view);
    } catch {
        // gesperrter Speicher: gilt bis zum Neuladen
    }
    parentListeners.forEach((listener) => listener());
}

export function useParentViewWidth(): [ViewWidth, (view: ViewWidth) => void] {
    return [
        useSyncExternalStore(subscribeParentView, readParentView),
        chooseParentView,
    ];
}
