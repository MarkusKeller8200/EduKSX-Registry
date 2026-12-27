import { Button, IconButton, VALUE_COLOR_CLASSES, cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';
import { CategoryIcon } from '@/components/category-badge';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange, hyphenate } from '@/lib/schedule-format';
import {
    CATEGORIES,
    shiftMonth,
    weekBars,
    weeksOf,
} from '@/lib/schedule-items';
import type { ScheduleItem } from '@/lib/schedule-items';
import { formatDate } from '@/types/shared';

export type Holiday = { name: string; from: string; until: string };

const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

const MONTH_NAME = new Intl.DateTimeFormat('de-CH', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

export const monthTitle = (month: string): string =>
    MONTH_NAME.format(new Date(`${month}-01T00:00:00Z`));

/** Blättern und «Heute»; `year` blättert um ganze Jahre. */
export function MonthNav({
    month,
    today,
    onChange,
    year = false,
}: {
    month: string;
    /** heute als JJJJ-MM-TT */
    today: string;
    onChange: (month: string) => void;
    year?: boolean;
}) {
    const step = year ? 12 : 1;

    return (
        <div className="flex flex-wrap items-center gap-2">
            <IconButton
                label={year ? 'Voriges Jahr' : 'Voriger Monat'}
                variant="outline"
                size="icon"
                icon={<ChevronLeft />}
                onClick={() => onChange(shiftMonth(month, -step))}
            />
            <h2
                aria-live="polite"
                className={cn(
                    'text-center font-title text-xl font-bold sm:text-2xl',
                    year ? 'min-w-20' : 'min-w-44 sm:min-w-60',
                )}
            >
                {year ? month.slice(0, 4) : monthTitle(month)}
            </h2>
            <IconButton
                label={year ? 'Nächstes Jahr' : 'Nächster Monat'}
                variant="outline"
                size="icon"
                icon={<ChevronRight />}
                onClick={() => onChange(shiftMonth(month, step))}
            />
            <Button
                variant="outline"
                aria-label={
                    year
                        ? 'Heute, aktuelles Jahr zeigen'
                        : 'Heute, aktuellen Monat zeigen'
                }
                onClick={() => onChange(today.slice(0, 7))}
            >
                Heute
            </Button>
        </div>
    );
}

/**
 * Monatskalender (#564, #665): je Woche ein Raster, mehrtägige Ereignisse als durchgehende Balken, Wochenenden hinterlegt.
 * Braucht Platz, darum erst ab «md»; auf schmalen Bildschirmen zeigt die Seite die Liste. Für Bildschirmleser hat jeder
 * Balken Bezeichnung, Datum und Kategorie; seine Fortsetzung in der nächsten Woche ist nur gezeichnet.
 */
export function MonthGrid({
    month,
    today,
    items,
    onSelect,
    selectable = () => true,
}: {
    month: string;
    today: string;
    items: ScheduleItem[];
    onSelect?: (item: ScheduleItem) => void;
    selectable?: (item: ScheduleItem) => boolean;
}) {
    const classic = useStil() === 'klassisch';
    const weeks = weeksOf(month);

    return (
        <div
            role="group"
            aria-label={`Kalender ${monthTitle(month)}`}
            data-slot="month-grid"
            className={cn(
                'overflow-hidden border border-border',
                classic ? 'rounded-md' : 'rounded-lg',
            )}
        >
            <div aria-hidden className="grid grid-cols-7">
                {WEEKDAYS.map((day, i) => (
                    <span
                        key={day}
                        className={cn(
                            'px-2 py-1.5 text-sm font-semibold not-last:border-r not-last:border-border',
                            i > 4 && 'bg-muted/70',
                        )}
                    >
                        {day}
                    </span>
                ))}
            </div>
            {weeks.map((week, index) => {
                const bars = weekBars(items, week);
                const lanes = Math.max(0, ...bars.map((b) => b.lane + 1));

                return (
                    <div
                        key={week[0]}
                        role="group"
                        aria-label={`Woche vom ${formatDate(week[0])}`}
                        className="grid min-h-24 grid-cols-7 border-t border-border"
                        style={{
                            gridTemplateRows: `2rem ${lanes > 0 ? `repeat(${lanes}, auto) ` : ''}minmax(0.375rem, 1fr)`,
                        }}
                    >
                        {week.map((day, i) => (
                            <span
                                key={day}
                                aria-hidden
                                className={cn(
                                    'p-1.5 text-sm font-semibold tabular-nums',
                                    i < 6 && 'border-r border-border',
                                    i > 4 && 'bg-muted/70',
                                    !day.startsWith(month) &&
                                        'font-normal text-muted-foreground',
                                )}
                                style={{ gridColumn: i + 1, gridRow: '1 / -1' }}
                            >
                                <span
                                    className={cn(
                                        day === today &&
                                            'inline-flex size-6 items-center justify-center rounded-full bg-primary text-primary-foreground',
                                    )}
                                >
                                    {Number(day.slice(8))}
                                </span>
                            </span>
                        ))}
                        {bars.map((bar) => {
                            const { item } = bar;
                            const drawnOnly = bar.before && index > 0;
                            const look = cn(
                                'z-1 mb-1 flex min-w-0 items-start gap-1.5 border border-l-4 px-1.5 py-1 text-left text-sm leading-snug font-semibold',
                                classic ? 'rounded-sm' : 'rounded-md',
                                VALUE_COLOR_CLASSES[
                                    CATEGORIES[item.category].color
                                ].badge,
                                bar.before
                                    ? 'rounded-l-none border-l-0'
                                    : 'ml-1',
                                bar.after
                                    ? 'rounded-r-none border-r-0'
                                    : 'mr-1',
                            );
                            const style = {
                                gridColumn: `${bar.column + 1} / span ${bar.span}`,
                                gridRow: bar.lane + 2,
                            };
                            const content = (
                                <>
                                    <CategoryIcon
                                        category={item.category}
                                        className="mt-0.5"
                                    />
                                    <span className="min-w-0 wrap-anywhere hyphens-manual">
                                        {bar.span > 2
                                            ? item.label
                                            : hyphenate(item.label)}
                                    </span>
                                    <span className="sr-only">
                                        {`, ${formatRange(item.date, item.until)}, ${CATEGORIES[item.category].label}`}
                                    </span>
                                </>
                            );

                            return onSelect && selectable(item) ? (
                                <button
                                    key={item.key}
                                    type="button"
                                    aria-hidden={drawnOnly || undefined}
                                    tabIndex={drawnOnly ? -1 : undefined}
                                    onClick={() => onSelect(item)}
                                    className={cn(
                                        FOCUS_RING,
                                        look,
                                        'cursor-pointer hover:brightness-95 dark:hover:brightness-125',
                                    )}
                                    style={style}
                                >
                                    {content}
                                </button>
                            ) : (
                                <span
                                    key={item.key}
                                    aria-hidden={drawnOnly || undefined}
                                    className={look}
                                    style={style}
                                >
                                    {content}
                                </span>
                            );
                        })}
                    </div>
                );
            })}
        </div>
    );
}
