import { todayIso } from '@eduksx/ui';
import { useLayoutEffect, useSyncExternalStore } from 'react';
import { seasonOf, type Season } from '@/lib/title-pictures';

/**
 * Jahreszeit der Titelbilder (#654): die aktuelle, ausser die Person wählt von Hand eine andere. Die Wahl liegt nur im
 * Speicher der Seite: Sie bleibt beim Wechsel zwischen den Seiten und ist nach dem Neuladen weg (Vorgabe im Auftrag).
 *
 * Seiten mit einem Kalender melden den angezeigten Monat (`useShownMonth`, #665): Dann folgt das Bild diesem Monat. Eine
 * Wahl von Hand gilt dort, bis der nächste Monat gewählt wird.
 */
let state: { chosen: Season | null; paused: boolean; month: string | null } = {
    chosen: null,
    paused: false,
    month: null,
};
const listeners = new Set<() => void>();

function subscribe(listener: () => void) {
    listeners.add(listener);

    return () => void listeners.delete(listener);
}

function change(next: Partial<typeof state>) {
    state = { ...state, ...next };
    listeners.forEach((listener) => listener());
}

/** ohne Wahl von Hand: angezeigter Monat, sonst heute */
const defaultSeason = () => seasonOf(state.month ?? todayIso());
const chooseSeason = (season: Season) =>
    change({ chosen: season === defaultSeason() ? null : season });
const setPaused = (paused: boolean) => change({ paused });

export function useSeason() {
    const { chosen, paused, month } = useSyncExternalStore(
        subscribe,
        () => state,
    );
    const current = seasonOf(todayIso());

    return {
        /** Jahreszeit nach Datum */
        current,
        season: chosen ?? seasonOf(month ?? todayIso()),
        chooseSeason,
        paused,
        setPaused,
    };
}

/** Titelbild folgt dem angezeigten Monat (JJJJ-MM), solange die Seite offen ist. */
export function useShownMonth(month: string) {
    useLayoutEffect(() => {
        if (state.month !== month) {
            change({
                month,
                // erst das Blättern hebt die Wahl von Hand auf, nicht schon das Öffnen der Seite
                chosen: state.month === null ? state.chosen : null,
            });
        }
    }, [month]);
    useLayoutEffect(() => () => change({ month: null }), []);
}

const REDUCED = '(prefers-reduced-motion: reduce)';

function subscribeMotion(listener: () => void) {
    const query = window.matchMedia(REDUCED);
    const observer = new MutationObserver(listener);
    query.addEventListener('change', listener);
    observer.observe(document.documentElement, {
        attributeFilter: ['data-bewegung'],
    });

    return () => {
        query.removeEventListener('change', listener);
        observer.disconnect();
    };
}

/** «Animationen reduzieren» im Betriebssystem oder unter «Erscheinungsbild»: dann steht das Bild ohnehin still. */
export function useReducedMotion(): boolean {
    return useSyncExternalStore(
        subscribeMotion,
        () =>
            window.matchMedia(REDUCED).matches ||
            document.documentElement.dataset.bewegung === 'aus',
    );
}
