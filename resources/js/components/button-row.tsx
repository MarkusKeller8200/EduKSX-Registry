import { cn } from '@eduksx/ui';
import type { ReactNode } from 'react';

/**
 * Knöpfe, die beieinander stehen, gleich breit und gleich hoch (Entscheid Markus 27.12.2026). Auf dem Handy stehen sie
 * untereinander. Mit `fixed` hat jeder Knopf dieselbe feste Breite: In einer Tabelle fluchten sie so über alle Zeilen,
 * auch wenn einzelne Zeilen weniger Knöpfe haben.
 */
export function ButtonRow({
    children,
    fixed = false,
    className,
}: {
    children: ReactNode;
    fixed?: boolean;
    className?: string;
}) {
    return (
        <div
            data-slot="button-row"
            className={cn(
                'grid w-fit max-w-full gap-2 *:h-full *:w-full sm:grid-flow-col',
                fixed ? 'sm:auto-cols-[8.5rem]' : 'sm:auto-cols-fr',
                className,
            )}
        >
            {children}
        </div>
    );
}
