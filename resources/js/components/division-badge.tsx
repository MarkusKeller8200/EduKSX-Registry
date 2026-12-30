import { ValueBadge } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';

/** Farben der Abteilungen wie im Dashboard: A grün, B blau, C violett; der Text steht immer dabei (WCAG 1.4.1). */
const COLORS: Record<string, ValueColor> = {
    A: 'teal',
    B: 'sky',
    C: 'violet',
};

export function DivisionBadge({ division }: { division: string }) {
    return (
        <ValueBadge
            color={COLORS[division] ?? 'slate'}
            className="whitespace-nowrap"
        >
            {`Abteilung ${division}`}
        </ValueBadge>
    );
}
