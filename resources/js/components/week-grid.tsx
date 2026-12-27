import { cn } from '@eduksx/ui';
import { useState } from 'react';
import type { DragEvent, ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';
import { SNAP_MINUTES, clock, nowMinutes } from '@/lib/day-time';
import { addDays, weekday } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';
import { formatDate } from '@/types/shared';

/** Höhe einer Minute in Pixeln (15 Minuten = 18 px, eine Stunde = 72 px) */
const PX = 1.2;

const DAY_LABELS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

const DRAG_TYPE = 'application/x-registry-week-grid';

/** Länge des gezogenen Eintrags: Während des Ziehens gibt der Browser die Daten nicht her, nur ihren Typ. */
let draggedMinutes: number = SNAP_MINUTES;

/** Für Bausteine ausserhalb des Rasters, die sich hineinziehen lassen (`onDragStart`). */
export function startWeekGridDrag(
    event: DragEvent<HTMLElement>,
    key: string,
    minutes: number,
) {
    draggedMinutes = minutes;
    event.dataTransfer.setData(DRAG_TYPE, key);
    event.dataTransfer.effectAllowed = 'move';
}

export type WeekGridEntry = {
    key: string;
    /** JJJJ-MM-TT */
    date: string;
    /** Minuten ab Mitternacht */
    start: number;
    /** Dauer in Minuten */
    duration: number;
    content: ReactNode;
    /** Farben und Rahmen */
    className?: string;
    /** voller Text mit Tag und Uhrzeit für Bildschirmleser und Tooltip */
    label: string;
    onSelect?: () => void;
    draggable?: boolean;
    /** noch nicht gespeichert: gestrichelt, nicht anklickbar */
    preview?: boolean;
};

/** Termin ohne Uhrzeit oder Zeitraum über mehrere Tage. */
export type WeekGridAllDay = {
    key: string;
    date: string;
    until: string | null;
    content: ReactNode;
    className?: string;
    label: string;
    onSelect?: () => void;
};

type Placed = WeekGridEntry & { column: number; columns: number };

/** Gleichzeitige Einträge eines Tages nebeneinander; jede zusammenhängende Gruppe teilt sich die Breite. */
export function placeEntries(entries: WeekGridEntry[]): Placed[] {
    const placed: Placed[] = [];
    let group: Placed[] = [];
    let ends: number[] = [];
    const close = () => {
        group.forEach((entry) => (entry.columns = ends.length));
        placed.push(...group);
        group = [];
        ends = [];
    };
    [...entries]
        .sort((a, b) => a.start - b.start || b.duration - a.duration)
        .forEach((entry) => {
            if (ends.length > 0 && Math.max(...ends) <= entry.start) {
                close();
            }
            const free = ends.findIndex((end) => end <= entry.start);
            const column = free === -1 ? ends.length : free;
            ends[column] = entry.start + entry.duration;
            group.push({ ...entry, column, columns: 1 });
        });
    close();

    return placed;
}

/**
 * Wochenraster mit Uhrzeiten (#676), für «Terminplan», vorbereitet für «Terminfenster» und «Gespräche planen»: ganztägige Einträge oben, darunter
 * die Stunden von 7 bis 19 Uhr, erweitert um Einträge ausserhalb. Samstag und Sonntag erscheinen nur, wenn dort etwas
 * steht. Klick in eine freie Stelle (`onPick`) und Drag & Drop (`onDrop`) rasten auf 15 Minuten ein.
 *
 * Braucht Platz: Auf schmalen Bildschirmen zeigt die Seite besser eine Liste. Was mit der Maus geht, muss die Seite auch
 * ohne Maus anbieten.
 */
export function WeekGrid({
    monday,
    today,
    entries,
    allDay = [],
    busy = [],
    label,
    onPick,
    onDrop,
    pickMinutes = SNAP_MINUTES,
}: {
    /** erster Tag der Woche, JJJJ-MM-TT */
    monday: string;
    today: string;
    entries: WeekGridEntry[];
    allDay?: WeekGridAllDay[];
    /** belegte Zeiten, z. B. aus Outlook: hinterlegt und nicht anklickbar */
    busy?: BusyBlock[];
    label: string;
    onPick?: (date: string, start: number) => void;
    onDrop?: (key: string, date: string, start: number) => void;
    /** Länge eines Eintrags, der mit `onPick` entsteht */
    pickMinutes?: number;
}) {
    const [preview, setPreview] = useState<{
        date: string;
        start: number;
    } | null>(null);
    const all = DAY_LABELS.map((_, i) => addDays(monday, i));
    const inUse = (day: string) =>
        entries.some((e) => e.date === day) ||
        // ein Zeitraum über das Wochenende hinweg braucht dort keine Spalte
        allDay.some((a) => a.date === day || a.until === day);
    const count = inUse(all[6]) ? 7 : inUse(all[5]) ? 6 : 5;
    const days = all.slice(0, count);
    const shown = entries.filter((e) => days.includes(e.date));
    const from = Math.min(
        7 * 60,
        ...shown.map((e) => Math.floor(e.start / 60) * 60),
    );
    const to = Math.min(
        24 * 60,
        Math.max(
            19 * 60,
            ...shown.map((e) => Math.ceil((e.start + e.duration) / 60) * 60),
        ),
    );
    const height = (to - from) * PX;
    const hours = Array.from(
        { length: (to - from) / 60 },
        (_, i) => from + i * 60,
    );
    const now = nowMinutes();
    const whole = allDay.filter(
        (a) => a.date <= days[count - 1] && (a.until ?? a.date) >= days[0],
    );

    /** Beginn aus der Mausposition in einer Tagesspalte, der Eintrag liegt mittig unter der Maus. */
    const startAt = (
        event: { clientY: number; currentTarget: HTMLElement },
        minutes: number,
    ): number => {
        const { top } = event.currentTarget.getBoundingClientRect();
        const raw = from + (event.clientY - top) / PX - minutes / 2;

        return Math.max(
            from,
            Math.min(
                to - minutes,
                Math.round(raw / SNAP_MINUTES) * SNAP_MINUTES,
            ),
        );
    };

    return (
        <div
            role="group"
            // Scrollbereich per Tastatur erreichbar
            tabIndex={0}
            aria-label={label}
            data-slot="week-grid"
            className={cn(
                'overflow-x-auto rounded-lg border border-border bg-card',
                FOCUS_RING,
            )}
        >
            <div
                className="grid min-w-[44rem]"
                style={{
                    gridTemplateColumns: `3.5rem repeat(${count}, minmax(0, 1fr))`,
                }}
            >
                <span />
                {days.map((day, i) => (
                    <span
                        key={day}
                        aria-current={day === today ? 'date' : undefined}
                        className={cn(
                            'border-l border-border px-2 py-1.5 text-center text-sm font-semibold tabular-nums',
                            i > 4 && 'bg-muted/70',
                            day === today && 'bg-primary/10',
                        )}
                    >
                        {DAY_LABELS[i]} {formatDate(day).slice(0, 6)}
                    </span>
                ))}
            </div>
            {whole.length > 0 ? (
                <div
                    className="grid min-w-[44rem] gap-y-1 border-t border-border py-1"
                    style={{
                        gridTemplateColumns: `3.5rem repeat(${count}, minmax(0, 1fr))`,
                    }}
                >
                    {whole.map((item) => {
                        const end = item.until ?? item.date;
                        const first =
                            item.date < days[0] ? 0 : weekday(item.date);
                        const last =
                            end > days[count - 1] ? count - 1 : weekday(end);
                        const props = {
                            className: cn(
                                'mx-1 flex min-w-0 items-start gap-1.5 rounded-md border border-l-4 px-1.5 py-1 text-left text-sm leading-snug font-semibold',
                                item.className,
                                item.onSelect && `cursor-pointer ${FOCUS_RING}`,
                            ),
                            style: {
                                gridColumn: `${first + 2} / span ${last - first + 1}`,
                            },
                        };

                        return item.onSelect ? (
                            <button
                                key={item.key}
                                type="button"
                                aria-label={item.label}
                                onClick={item.onSelect}
                                {...props}
                            >
                                {item.content}
                            </button>
                        ) : (
                            <span key={item.key} {...props}>
                                {item.content}
                            </span>
                        );
                    })}
                </div>
            ) : null}
            <div
                className="grid min-w-[44rem] border-t border-border"
                style={{
                    gridTemplateColumns: `3.5rem repeat(${count}, minmax(0, 1fr))`,
                }}
            >
                <div className="relative" style={{ height }} aria-hidden>
                    {hours.map((h) => (
                        <span
                            key={h}
                            className="absolute right-2 text-xs text-muted-foreground tabular-nums"
                            style={{ top: (h - from) * PX + 2 }}
                        >
                            {clock(h)}
                        </span>
                    ))}
                </div>
                {days.map((day, i) => (
                    <div
                        key={day}
                        data-date={day}
                        className={cn(
                            'relative border-l border-border',
                            i > 4 && 'bg-muted/50',
                            onPick && 'cursor-copy',
                        )}
                        style={{
                            height,
                            // Linie je Stunde
                            backgroundImage:
                                'linear-gradient(to bottom, var(--color-border) 0 1px, transparent 1px)',
                            backgroundSize: `100% ${60 * PX}px`,
                        }}
                        onClick={
                            onPick
                                ? (event) => {
                                      if (
                                          event.target === event.currentTarget
                                      ) {
                                          onPick(
                                              day,
                                              startAt(event, pickMinutes),
                                          );
                                      }
                                  }
                                : undefined
                        }
                        onDragOver={
                            onDrop
                                ? (event) => {
                                      if (
                                          !event.dataTransfer.types.includes(
                                              DRAG_TYPE,
                                          )
                                      ) {
                                          return;
                                      }
                                      event.preventDefault();
                                      event.dataTransfer.dropEffect = 'move';
                                      setPreview({
                                          date: day,
                                          start: startAt(event, draggedMinutes),
                                      });
                                  }
                                : undefined
                        }
                        onDragLeave={
                            onDrop
                                ? (event) => {
                                      // nicht beim Wechsel auf einen Eintrag derselben Spalte
                                      if (
                                          !event.currentTarget.contains(
                                              event.relatedTarget as Node | null,
                                          )
                                      ) {
                                          setPreview(null);
                                      }
                                  }
                                : undefined
                        }
                        onDrop={
                            onDrop
                                ? (event) => {
                                      event.preventDefault();
                                      setPreview(null);
                                      const key =
                                          event.dataTransfer.getData(DRAG_TYPE);
                                      if (key !== '') {
                                          onDrop(
                                              key,
                                              day,
                                              startAt(event, draggedMinutes),
                                          );
                                      }
                                  }
                                : undefined
                        }
                    >
                        {busy
                            .filter(
                                (b) =>
                                    b.date === day &&
                                    b.end > from &&
                                    b.start < to,
                            )
                            .map((b) => {
                                const top = Math.max(b.start, from);

                                return (
                                    <div
                                        key={`${b.start}-${b.end}`}
                                        className="pointer-events-none absolute inset-x-0 bg-muted-foreground/20"
                                        style={{
                                            top: (top - from) * PX,
                                            height:
                                                (Math.min(b.end, to) - top) *
                                                PX,
                                            backgroundImage:
                                                'repeating-linear-gradient(45deg, transparent 0 6px, rgb(0 0 0 / 0.06) 6px 12px)',
                                        }}
                                    />
                                );
                            })}
                        {day === today && now > from && now < to ? (
                            <div
                                aria-hidden
                                className="pointer-events-none absolute inset-x-0 z-2 border-t-2 border-destructive"
                                style={{ top: (now - from) * PX }}
                            />
                        ) : null}
                        {preview?.date === day ? (
                            <div
                                className="pointer-events-none absolute inset-x-1 z-2 rounded-md border-2 border-dashed border-primary-mark bg-primary/10 px-1 text-xs"
                                style={{
                                    top: (preview.start - from) * PX,
                                    height: draggedMinutes * PX,
                                }}
                            >
                                {clock(preview.start)}–
                                {clock(preview.start + draggedMinutes)}
                            </div>
                        ) : null}
                        {placeEntries(shown.filter((e) => e.date === day)).map(
                            (entry) => (
                                <Block
                                    key={entry.key}
                                    entry={entry}
                                    top={(entry.start - from) * PX}
                                    onDragEnd={() => setPreview(null)}
                                />
                            ),
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}

function Block({
    entry,
    top,
    onDragEnd,
}: {
    entry: Placed;
    top: number;
    onDragEnd: () => void;
}) {
    const { key, duration, column, columns, draggable, preview } = entry;
    const select = preview ? undefined : entry.onSelect;
    const props = {
        title: entry.label,
        className: cn(
            'absolute z-1 flex flex-col items-start overflow-hidden rounded-md border border-l-4 px-1.5 py-px text-left text-xs leading-tight',
            entry.className,
            preview && 'pointer-events-none border-dashed opacity-80',
            select && `cursor-pointer ${FOCUS_RING}`,
            draggable && 'cursor-grab active:cursor-grabbing',
        ),
        style: {
            top: top + 1,
            // 15 Minuten sind 16 px hoch, damit direkt folgende Einträge sich nicht überdecken
            height: Math.max(duration * PX - 2, 16),
            left: `calc(${(column / columns) * 100}% + 2px)`,
            width: `calc(${100 / columns}% - 4px)`,
        },
        draggable,
        onDragStart: draggable
            ? (event: DragEvent<HTMLElement>) =>
                  startWeekGridDrag(event, key, duration)
            : undefined,
        onDragEnd: draggable ? onDragEnd : undefined,
    };

    return select ? (
        <button
            type="button"
            aria-label={entry.label}
            onClick={select}
            {...props}
        >
            {entry.content}
        </button>
    ) : (
        <div {...props}>{entry.content}</div>
    );
}
