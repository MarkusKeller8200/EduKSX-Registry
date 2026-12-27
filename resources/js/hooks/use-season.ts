import { todayIso } from '@eduksx/ui';
import { useSyncExternalStore } from 'react';
import { seasonOf, type Season } from '@/lib/title-pictures';

/**
 * Jahreszeit der Titelbilder (#654): die aktuelle, ausser die Person wählt von Hand eine andere. Die Wahl liegt nur im
 * Speicher der Seite: Sie bleibt beim Wechsel zwischen den Seiten und ist nach dem Neuladen weg (Vorgabe im Auftrag).
 */
let state: { chosen: Season | null; paused: boolean } = {
    chosen: null,
    paused: false,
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

const chooseSeason = (season: Season) =>
    change({ chosen: season === seasonOf(todayIso()) ? null : season });
const setPaused = (paused: boolean) => change({ paused });

export function useSeason() {
    const { chosen, paused } = useSyncExternalStore(subscribe, () => state);
    const current = seasonOf(todayIso());

    return {
        /** Jahreszeit nach Datum */
        current,
        season: chosen ?? current,
        chooseSeason,
        paused,
        setPaused,
    };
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
