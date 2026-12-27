import { VALUE_COLOR_CLASSES, cn } from '@eduksx/ui';
import { CategoryIcon } from '@/components/category-badge';
import { monthTitle } from '@/components/month-calendar';
import { FOCUS_RING } from '@/lib/focus';
import { CATEGORIES, endDate, inMonth, weeksOf } from '@/lib/schedule-items';
import type { ScheduleItem } from '@/lib/schedule-items';

/** Bei mehreren Ereignissen am selben Tag zählt das wichtigste für die Farbe. */
const PRIORITY = [
    'kollision',
    'ueberfaellig',
    'frist',
    'gespraech',
    'termin',
    'zeitraum',
    'fenster',
    'ferien',
    'schulferien',
] as const;

/** Jahresübersicht (#665): zwölf kleine Monate mit den Farben der Kategorien. Ein Klick öffnet den Monat. */
export function YearOverview({
    year,
    today,
    items,
    onOpen,
}: {
    year: string;
    today: string;
    items: ScheduleItem[];
    onOpen: (month: string) => void;
}) {
    const months = Array.from(
        { length: 12 },
        (_, i) => `${year}-${String(i + 1).padStart(2, '0')}`,
    );

    return (
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            {months.map((month) => {
                const found = items.filter((i) => inMonth(i, month));

                return (
                    <li key={month}>
                        <button
                            type="button"
                            onClick={() => onOpen(month)}
                            className={cn(
                                'flex size-full cursor-pointer flex-col gap-2 border border-border bg-card p-3 text-left hover:bg-muted/60',
                                FOCUS_RING,
                                'rounded-lg',
                            )}
                        >
                            <span className="flex w-full items-baseline justify-between gap-2">
                                <span className="font-title font-bold">
                                    {monthTitle(month).split(' ')[0]}
                                    <span className="sr-only"> {year}</span>
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {found.length === 1
                                        ? '1 Eintrag'
                                        : `${found.length} Einträge`}
                                </span>
                            </span>
                            <span
                                aria-hidden
                                className="grid w-full grid-cols-7 gap-0.5 text-center text-xs tabular-nums"
                            >
                                {weeksOf(month)
                                    .flat()
                                    .map((day, i) => (
                                        <Day
                                            key={day}
                                            day={day}
                                            shown={day.startsWith(month)}
                                            weekend={i % 7 > 4}
                                            today={day === today}
                                            items={found}
                                        />
                                    ))}
                            </span>
                            <span className="mt-auto flex flex-wrap gap-1.5">
                                {PRIORITY.map((category) => {
                                    const count = found.filter(
                                        (i) => i.category === category,
                                    ).length;

                                    return count === 0 ? null : (
                                        <span
                                            key={category}
                                            className={cn(
                                                'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-xs font-semibold',
                                                VALUE_COLOR_CLASSES[
                                                    CATEGORIES[category].color
                                                ].badge,
                                            )}
                                        >
                                            <CategoryIcon category={category} />
                                            <span className="sr-only">
                                                {CATEGORIES[category].label}:
                                            </span>
                                            {count}
                                        </span>
                                    );
                                })}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

function Day({
    day,
    shown,
    weekend,
    today,
    items,
}: {
    day: string;
    shown: boolean;
    weekend: boolean;
    today: boolean;
    items: ScheduleItem[];
}) {
    if (!shown) {
        return <span className="py-1" />;
    }
    const category = PRIORITY.find((c) =>
        items.some(
            (i) => i.category === c && i.date <= day && endDate(i) >= day,
        ),
    );

    return (
        <span
            className={cn(
                'rounded-sm border border-transparent py-1',
                weekend && 'bg-muted/70',
                category &&
                    `font-bold ${VALUE_COLOR_CLASSES[CATEGORIES[category].color].badge}`,
                today && 'outline-2 -outline-offset-1 outline-primary',
            )}
        >
            {Number(day.slice(8))}
        </span>
    );
}
