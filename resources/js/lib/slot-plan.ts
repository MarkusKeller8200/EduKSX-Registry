import { addDays, weekday } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';
import { SNAP_MINUTES, minutesOf, nowMinutes, today } from '@/lib/day-time';

/**
 * Terminfenster planen (#679, #680): Kollisionen, Serie und automatischer Vorschlag. Alles rechnet der Browser aus dem, was die Seite
 * schon zeigt; belegte Zeiten des eigenen Kalenders verlassen ihn nicht (Auflagen 1140, 1843).
 */

/** Gesprächsfenster vom Server */
export type Slot = {
    id: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
    released: boolean;
    booked_by: string | null;
    /** Fenster eines Tages, die in einem Schritt entstanden sind */
    series: string | null;
    lock_version: number;
};

/** Gespräch ohne gebuchtes Fenster; `name` fehlt beim zweiten Gespräch */
export type Talk = {
    name: string | null;
    date: string;
    time: string;
    duration: number;
};

export type Holiday = { name: string; from: string; until: string };

/** Zeitspanne eines Tages, `start` in Minuten ab Mitternacht */
export type Span = { date: string; start: number; duration: number };

export type SlotContext = {
    slots: Slot[];
    talks: Talk[];
    busy: BusyBlock[];
    holidays: Holiday[];
};

export type Problem = {
    text: string;
    /** lässt sich nicht anlegen; sonst nur ein Hinweis */
    blocking: boolean;
};

export const spanOf = (entry: Slot | Talk): Span => ({
    date: entry.date,
    start: minutesOf(entry.time),
    duration: entry.duration,
});

const overlaps = (a: Span, b: Span): boolean =>
    a.date === b.date &&
    a.start < b.start + b.duration &&
    b.start < a.start + a.duration;

export const isPastSpan = ({ date, start }: Span): boolean =>
    date < today() || (date === today() && start <= nowMinutes());

/** Was gegen diese Zeit spricht; `except`: Fenster, die gerade geändert werden. */
export function problemsOf(
    span: Span,
    { slots, talks, busy, holidays }: SlotContext,
    except: string[] = [],
): Problem[] {
    const holiday = holidays.find(
        (h) => h.from <= span.date && span.date <= h.until,
    );

    return [
        span.start + span.duration > 24 * 60 && {
            text: 'Geht über Mitternacht hinaus',
            blocking: true,
        },
        isPastSpan(span) && { text: 'In der Vergangenheit', blocking: true },
        slots.some(
            (s) => !except.includes(s.id) && overlaps(span, spanOf(s)),
        ) && {
            text: 'Überschneidet ein anderes Fenster',
            blocking: true,
        },
        talks.some((t) => overlaps(span, spanOf(t))) && {
            text: 'Gleichzeitig mit einem Gespräch',
            blocking: false,
        },
        busy.some((b) =>
            overlaps(span, {
                date: b.date,
                start: b.start,
                duration: b.end - b.start,
            }),
        ) && { text: 'Im eigenen Kalender belegt', blocking: false },
        holiday && { text: `Ferien: ${holiday.name}`, blocking: false },
    ].filter((p) => typeof p === 'object');
}

export type SlotState = 'booked' | 'available' | 'closed' | 'hidden' | 'past';

/** Könnten Eltern dieses Fenster noch online buchen, wenn es freigegeben ist? */
export function inTime(slot: Slot, changeHours: number): boolean {
    const hours =
        (Date.parse(`${slot.date}T${slot.time}:00Z`) -
            Date.parse(`${today()}T00:00:00Z`)) /
            3_600_000 -
        nowMinutes() / 60;

    return hours > changeHours;
}

/** `closed`: freigegeben, aber so nahe, dass Eltern online nicht mehr buchen können. */
export function slotState(slot: Slot, changeHours: number): SlotState {
    if (slot.booked_by !== null) {
        return 'booked';
    }
    const span = spanOf(slot);
    if (isPastSpan(span)) {
        return 'past';
    }
    if (!slot.released) {
        return 'hidden';
    }
    return inTime(slot, changeHours) ? 'available' : 'closed';
}

/** Beginn jedes Gesprächs einer Serie; `breaks`: zusätzliche Pause nach dem Gespräch mit dieser Nummer (ab 0). */
export function seriesStarts(
    first: number,
    duration: number,
    count: number,
    pause: number,
    breaks: Record<number, number> = {},
): number[] {
    const starts: number[] = [];
    let at = first;
    for (let i = 0; i < count && at + duration <= 24 * 60; i++) {
        starts.push(at);
        at += duration + (breaks[i] ?? pause);
    }

    return starts;
}

/** Ende des Tages für Vorschläge */
const DAY_END = 19 * 60;

/** So weit voraus sucht «Nächste freie Zeit» */
const SEARCH_DAYS = 60;

/**
 * Nächster Beginn ab `from`, zu dem alle Gespräche der Serie ohne Kollision Platz haben: zuerst am gewählten Tag, dann an den
 * folgenden Werktagen, nie früher am Tag als gewählt.
 */
export function nextFreeStart(
    from: { date: string; start: number },
    offsets: number[],
    duration: number,
    context: SlotContext,
): { date: string; start: number } | null {
    const length = (offsets[offsets.length - 1] ?? 0) + duration;
    for (let day = 0; day <= SEARCH_DAYS; day++) {
        const date = addDays(from.date, day);
        if (day > 0 && weekday(date) > 4) {
            continue;
        }
        for (
            let start = from.start;
            start + length <= DAY_END;
            start += SNAP_MINUTES
        ) {
            if (
                offsets.every(
                    (offset) =>
                        problemsOf(
                            { date, start: start + offset, duration },
                            context,
                        ).length === 0,
                )
            ) {
                return { date, start };
            }
        }
    }

    return null;
}

/** Verfügbare Zeit je Wochentag (0 = Montag), Minuten ab Mitternacht */
export type Availability = Partial<
    Record<number, { from: number; to: number }>
>;

/** Kollisionsfreie Fenster in den verfügbaren Zeiten, der Reihe nach bis `count` erreicht ist. */
export function suggestSlots(
    {
        from,
        until,
        availability,
        duration,
        pause,
        perDay,
        count,
    }: {
        from: string;
        until: string;
        availability: Availability;
        duration: number;
        pause: number;
        perDay: number;
        count: number;
    },
    context: SlotContext,
): Span[] {
    const found: Span[] = [];
    // Beim Eintippen eines Datums steht kurz ein Jahr wie 0002 da: nie weiter als ein Jahr suchen
    const first = from > today() ? from : today();
    const limit = addDays(today(), 366);
    const last = until < limit ? until : limit;
    for (
        let date = first;
        date <= last && found.length < count;
        date = addDays(date, 1)
    ) {
        const time = availability[weekday(date)];
        if (!time) {
            continue;
        }
        let onDay = 0;
        let start = time.from;
        while (
            start + duration <= time.to &&
            onDay < perDay &&
            found.length < count
        ) {
            const span = { date, start, duration };
            if (problemsOf(span, context).length === 0) {
                found.push(span);
                onDay++;
                start += duration + pause;
            } else {
                // nach einer Kollision auf dem Raster weiter
                start = (Math.floor(start / SNAP_MINUTES) + 1) * SNAP_MINUTES;
            }
        }
    }

    return found;
}
