import { ValueBadge } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import type { ReactNode } from 'react';

export type StateTone =
    | 'green'
    | 'orange'
    | 'gray'
    | 'red'
    | 'blue'
    | 'yellow'
    | 'violet';

const COLORS: Record<StateTone, ValueColor> = {
    green: 'emerald',
    orange: 'orange',
    gray: 'slate',
    red: 'rose',
    blue: 'sky',
    yellow: 'amber',
    violet: 'violet',
};

/** Stand als Farbe, Symbol und Text; die Farbe allein sagt nie etwas aus. */
export function StateBadge({
    tone,
    icon,
    children,
}: {
    tone: StateTone;
    /** Lucide-Symbol, rein schmückend */
    icon: ReactNode;
    children: ReactNode;
}) {
    return (
        <ValueBadge color={COLORS[tone]} className="gap-1.5 whitespace-nowrap">
            <span aria-hidden className="[&_svg]:size-3.5">
                {icon}
            </span>
            {children}
        </ValueBadge>
    );
}
