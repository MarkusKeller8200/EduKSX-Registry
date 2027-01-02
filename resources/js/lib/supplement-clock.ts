/** So lange vor dem Ende warnt die Beilage ohne Konto (#1044) */
const WARN_MS = 2 * 60 * 1000;

export type SupplementPhase = 'open' | 'ending' | 'over';

/** Stand der Beilage zu einem Zeitpunkt; mit der Uhr, damit er auch nach dem Ruhezustand des Geräts stimmt */
export function supplementPhase(until: number, now: number): SupplementPhase {
    if (now >= until) {
        return 'over';
    }

    return until - now <= WARN_MS ? 'ending' : 'open';
}
