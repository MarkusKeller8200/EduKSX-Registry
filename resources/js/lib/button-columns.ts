/**
 * Knöpfe einer `ButtonRow` in Spalten fester Breite: In einer Tabelle fluchten sie so über alle Zeilen, auch wenn einzelne
 * Zeilen weniger Knöpfe haben, und lange Beschriftungen brechen um. Zusammen mit `stack={false}` verwenden.
 */
const CELL =
    'grid-flow-row auto-rows-fr *:h-auto *:min-h-9 *:gap-1.5 *:px-1.5 *:text-center *:whitespace-normal';

export const BUTTON_COLUMNS = {
    1: `${CELL} grid-cols-[9.5rem]`,
    2: `${CELL} grid-cols-[repeat(2,9.5rem)]`,
    3: `${CELL} grid-cols-[repeat(3,9.5rem)]`,
} as const;
