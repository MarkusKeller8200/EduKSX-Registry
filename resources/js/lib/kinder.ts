/**
 * Einzahl/Mehrzahl für Anzahlen von Kindern (#116, UI-Prüfung): «1 Kind» bzw. «3 Kinder».
 */
export function kinder(count: number): string {
    return count === 1 ? '1 Kind' : `${count} Kinder`;
}

/** Dativ, z. B. «von 1 Kind» bzw. «von 3 Kindern». */
export function kindern(count: number): string {
    return count === 1 ? '1 Kind' : `${count} Kindern`;
}
