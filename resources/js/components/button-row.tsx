import { cn } from '@eduksx/ui';
import type { ReactNode } from 'react';

/**
 * Knöpfe, die beieinander stehen, gleich breit und gleich hoch (Entscheid Markus 27.12.2026). Auf dem Handy stehen sie
 * untereinander. Mit `columns` haben die Knöpfe eine feste Breite und so viele Spalten: In einer Tabelle fluchten sie so
 * über alle Zeilen, auch wenn einzelne Zeilen weniger Knöpfe haben.
 */
export function ButtonRow({
    children,
    columns,
    className,
}: {
    children: ReactNode;
    columns?: 1 | 2 | 3;
    className?: string;
}) {
    return (
        <div
            data-slot="button-row"
            className={cn(
                'grid w-fit max-w-full gap-2 *:h-auto *:min-h-9 *:w-full',
                columns === undefined && 'sm:auto-cols-fr sm:grid-flow-col',
                columns === 1 && 'grid-cols-[9.5rem]',
                columns === 2 && 'grid-cols-[repeat(2,9.5rem)]',
                columns === 3 && 'grid-cols-[repeat(3,9.5rem)]',
                columns !== undefined && '*:px-2',
                className,
            )}
        >
            {children}
        </div>
    );
}
