/** Aufteilung von Liste und Eingabe (#810): Anteil der Eingabe in Prozent, mit Mindestbreiten in Pixeln. */

/** Mindestbreite der Eingabe */
const MIN_END = 320;

/** Gemerkter Wert aus dem Browser; Unbrauchbares zählt als «nicht gewählt». */
export function readSize(stored: string | null): number | null {
    const size = stored === null || stored === '' ? NaN : Number(stored);

    return size >= 10 && size <= 90 ? size : null;
}

/** Grenzen bei dieser Breite; für die Liste bleiben `minStart` Pixel, solange beides Platz hat. */
export function sizeLimits(
    width: number,
    minStart: number,
): { min: number; max: number } {
    if (width <= 0) {
        return { min: 20, max: 70 };
    }
    const min = Math.min(50, Math.max(20, (MIN_END / width) * 100));

    return {
        min: Math.ceil(min),
        max: Math.floor(
            Math.max(min + 1, Math.min(70, 100 - (minStart / width) * 100)),
        ),
    };
}

export function clampSize(
    size: number,
    { min, max }: { min: number; max: number },
): number {
    return Math.round(Math.min(max, Math.max(min, size)) * 10) / 10;
}
