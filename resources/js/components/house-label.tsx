import { usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { type HouseColor, houseMark } from '@/lib/house-colors';
import { softHyphens } from '@/lib/soft-hyphens';
import type { SharedProps } from '@/types/shared';

/** Farbpunkt eines Sek-Schulhauses, dekorativ: Der Name steht immer daneben. */
export function HouseDot({
    color,
    className,
}: {
    color: HouseColor | null | undefined;
    className?: string;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'inline-block size-3 shrink-0 rounded-full',
                className,
            )}
            style={{ backgroundColor: houseMark(color) }}
        />
    );
}

/**
 * Name eines Sek-Schulhauses mit seiner Farbe (#709), in allen Ansichten der Verwaltung gleich. Die Farbe kommt aus den
 * gemeinsamen Angaben der Seite; ein unbekannter Name (z. B. eine Abschrift in der Schullaufbahn) bleibt ohne Punkt.
 */
export function HouseLabel({ name }: { name: string }) {
    const { secondaryHouses } = usePage<SharedProps>().props;
    const house = secondaryHouses?.find((h) => h.name === name);

    return house ? (
        <span className="inline-flex items-baseline gap-2">
            <HouseDot color={house.color} className="translate-y-px" />
            <span>{softHyphens(name)}</span>
        </span>
    ) : (
        <>{softHyphens(name)}</>
    );
}
