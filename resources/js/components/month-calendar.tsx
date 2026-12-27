import { Button, cn } from '@eduksx/ui';
import { useState } from 'react';
import { DeadlineBadge } from '@/components/deadline-badge';
import { FOCUS_RING } from '@/lib/focus';
import { hyphenate } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';

export type Holiday = { name: string; from: string; until: string };

const WEEKDAYS = [
    ['Mo', 'Montag'],
    ['Di', 'Dienstag'],
    ['Mi', 'Mittwoch'],
    ['Do', 'Donnerstag'],
    ['Fr', 'Freitag'],
    ['Sa', 'Samstag'],
    ['So', 'Sonntag'],
];

const MONTH_NAME = new Intl.DateTimeFormat('de-CH', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

const EVENT = 'mt-1 block border-l-4 border-primary-mark pl-1 font-medium';

const iso = (date: Date): string => date.toISOString().slice(0, 10);

/**
 * Monatskalender als Tabelle (#564): je Tag Termine und Ferien als Text, Blättern mit Schaltflächen. Nur lesend; auf
 * schmalen Bildschirmen genügt die Liste darunter.
 */
export default function MonthCalendar({
    entries,
    holidays,
    onSelect,
    isDeadline,
}: {
    entries: ScheduleEntry[];
    holidays: Holiday[];
    /** Termin antippen, z. B. zum Bearbeiten (#619); ohne Angabe nur lesen */
    onSelect?: (key: string) => void;
    /** Fristen als «Frist» kennzeichnen (#619) */
    isDeadline?: (key: string) => boolean;
}) {
    const [month, setMonth] = useState(() => {
        const today = iso(new Date());
        const next = entries.find((e) => (e.until ?? e.date) >= today);

        return (next?.date ?? entries[0]?.date ?? today).slice(0, 7);
    });
    const [year, number] = month.split('-').map(Number);
    const first = new Date(Date.UTC(year, number - 1, 1));
    const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
    const cells: (string | null)[] = [
        ...Array<null>((first.getUTCDay() + 6) % 7).fill(null),
        ...Array.from({ length: days }, (_, i) =>
            iso(new Date(Date.UTC(year, number - 1, i + 1))),
        ),
    ];
    while (cells.length % 7 !== 0) {
        cells.push(null);
    }
    const shift = (by: number) =>
        setMonth(iso(new Date(Date.UTC(year, number - 1 + by, 1))).slice(0, 7));
    const title = MONTH_NAME.format(first);

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between gap-2">
                <Button variant="outline" onClick={() => shift(-1)}>
                    Voriger Monat
                </Button>
                <p className="font-semibold" aria-live="polite">
                    {title}
                </p>
                <Button variant="outline" onClick={() => shift(1)}>
                    Nächster Monat
                </Button>
            </div>
            <table className="w-full table-fixed border-collapse text-sm">
                <caption className="sr-only">
                    Termine und Ferien im {title}
                </caption>
                <thead>
                    <tr>
                        {WEEKDAYS.map(([short, long]) => (
                            <th
                                key={short}
                                scope="col"
                                abbr={long}
                                className="border border-border p-1 text-left"
                            >
                                {short}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {Array.from({ length: cells.length / 7 }, (_, week) => (
                        <tr key={week}>
                            {cells
                                .slice(week * 7, week * 7 + 7)
                                .map((day, i) => {
                                    const holiday = holidays.find(
                                        (h) =>
                                            day !== null &&
                                            day >= h.from &&
                                            day <= h.until,
                                    );
                                    const events = entries.filter(
                                        (e) =>
                                            day !== null &&
                                            day >= e.date &&
                                            day <= (e.until ?? e.date),
                                    );

                                    return (
                                        <td
                                            key={day ?? `leer-${i}`}
                                            className={`h-20 border border-border p-1 align-top break-words hyphens-auto ${holiday ? 'bg-muted' : ''}`}
                                        >
                                            {day !== null ? (
                                                <>
                                                    <span className="tabular-nums">
                                                        {Number(day.slice(8))}
                                                    </span>
                                                    {holiday ? (
                                                        <span className="block text-muted-foreground">
                                                            {hyphenate(
                                                                holiday.name,
                                                            )}
                                                        </span>
                                                    ) : null}
                                                    {events.map((e) =>
                                                        onSelect ? (
                                                            <button
                                                                key={e.key}
                                                                type="button"
                                                                onClick={() =>
                                                                    onSelect(
                                                                        e.key,
                                                                    )
                                                                }
                                                                className={cn(
                                                                    EVENT,
                                                                    'w-full cursor-pointer text-left hyphens-auto hover:bg-muted',
                                                                    FOCUS_RING,
                                                                    'rounded-none',
                                                                )}
                                                            >
                                                                {isDeadline?.(
                                                                    e.key,
                                                                ) ? (
                                                                    <DeadlineBadge />
                                                                ) : null}
                                                                {hyphenate(
                                                                    e.label,
                                                                )}
                                                                <span className="sr-only">
                                                                    {' '}
                                                                    bearbeiten
                                                                </span>
                                                            </button>
                                                        ) : (
                                                            <span
                                                                key={e.key}
                                                                className={
                                                                    EVENT
                                                                }
                                                            >
                                                                {isDeadline?.(
                                                                    e.key,
                                                                ) ? (
                                                                    <DeadlineBadge />
                                                                ) : null}
                                                                {hyphenate(
                                                                    e.label,
                                                                )}
                                                            </span>
                                                        ),
                                                    )}
                                                </>
                                            ) : null}
                                        </td>
                                    );
                                })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
