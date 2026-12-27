import { ValueBadge, VALUE_COLOR_CLASSES, cn } from '@eduksx/ui';
import {
    CalendarCheck2,
    CalendarDays,
    CalendarRange,
    Clock,
    MessageCircle,
    TreePalm,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { CATEGORIES } from '@/lib/schedule-items';
import type { ScheduleCategory } from '@/lib/schedule-items';

const ICONS: Record<ScheduleCategory, LucideIcon> = {
    termin: CalendarDays,
    frist: Clock,
    zeitraum: CalendarRange,
    ferien: TreePalm,
    ueberfaellig: TriangleAlert,
    gespraech: MessageCircle,
    fenster: CalendarCheck2,
    schulferien: TreePalm,
    kollision: TriangleAlert,
};

export function CategoryIcon({
    category,
    className,
}: {
    category: ScheduleCategory;
    className?: string;
}) {
    const Icon = ICONS[category];

    return <Icon aria-hidden className={cn('size-3.5 shrink-0', className)} />;
}

/** Kategorie eines Termins als Farbe, Symbol und Text (#665). */
export function CategoryBadge({ category }: { category: ScheduleCategory }) {
    return (
        <ValueBadge
            color={CATEGORIES[category].color}
            className="gap-1.5 whitespace-nowrap"
        >
            <CategoryIcon category={category} />
            {CATEGORIES[category].label}
        </ValueBadge>
    );
}

/** Legende des Kalenders. */
export function CategoryLegend({
    categories,
}: {
    categories: ScheduleCategory[];
}) {
    return (
        <ul
            aria-label="Farben"
            className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"
        >
            {categories.map((category) => (
                <li key={category} className="flex items-center gap-1.5">
                    <span
                        aria-hidden
                        className={cn(
                            'inline-flex size-6 items-center justify-center rounded-md border',
                            VALUE_COLOR_CLASSES[CATEGORIES[category].color]
                                .badge,
                        )}
                    >
                        <CategoryIcon category={category} />
                    </span>
                    {CATEGORIES[category].label}
                </li>
            ))}
        </ul>
    );
}
