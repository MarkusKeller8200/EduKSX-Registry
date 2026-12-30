/** Verbleibende Sekunden bis zum Zeitpunkt, nie negativ */
export const secondsLeft = (until: string, now: number): number =>
    Math.max(0, Math.ceil((Date.parse(until) - now) / 1000));

/** «14:05» */
export const clock = (seconds: number): string =>
    `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

/** Ansage für Bildschirmleser: nur bei 5, 2 und 1 Minute, sonst nichts */
export const spoken = (seconds: number): string => {
    const minutes = [1, 2, 5].find((m) => seconds <= m * 60);

    return minutes === undefined || seconds === 0
        ? ''
        : `Die Escola-Anmeldung endet in höchstens ${minutes === 1 ? '1 Minute' : `${minutes} Minuten`}.`;
};
