import { router, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input, NativeSelect, cn } from '@eduksx/ui';
import { useMemo, useRef, useState } from 'react';
import type { DragEvent, MouseEvent } from 'react';
import type { Slot } from '@/components/slot-section';
import { addDays, weekday } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';
import { formatDate } from '@/types/shared';

/** Raster für Drag & Drop und Klick (Wunsch Markus: 15 Minuten) */
export const SNAP_MINUTES = 15;

/** Wählbare Fensterlängen in Minuten */
export const DURATIONS = [15, 20, 30, 45, 60];

/** Höhe einer Minute in Pixeln (15 Minuten = 18 px) */
const PX = 1.2;

const DAY_LABELS = ['Mo', 'Di', 'Mi', 'Do', 'Fr'];

const DRAG_TYPE = 'application/x-registry-slot';

function pad(n: number): string {
    return String(n).padStart(2, '0');
}

/** Minuten ab Mitternacht als «08:15». */
export function clock(minutes: number): string {
    return `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
}

function minutesOf(time: string): number {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

/** Heutiges Datum (Ortszeit der Schule) als YYYY-MM-DD. */
function today(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Europe/Zurich',
    }).format(new Date());
}

/** Jetzt in Minuten ab Mitternacht (Ortszeit der Schule). */
function nowMinutes(): number {
    const [h, m] = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Europe/Zurich',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(new Date())
        .split(':')
        .map(Number);

    return h * 60 + m;
}

function mondayOf(date: string): string {
    return addDays(date, -weekday(date));
}

/** Kalenderwoche nach ISO 8601. */
function isoWeek(monday: string): number {
    const thursday = addDays(monday, 3);
    const [y] = thursday.split('-').map(Number);
    const jan4 = `${y}-01-04`;
    const firstMonday = mondayOf(jan4);
    let weeks = 0;
    for (let d = firstMonday; d < monday; d = addDays(d, 7)) {
        weeks++;
    }

    return weeks + 1;
}

type Drop = { date: string; start: number };

/**
 * Wochenkalender für die Gesprächsfenster der Klasse (#289, Paket L3): Montag bis Freitag im 15-Minuten-Raster.
 *
 * - Neues Fenster: den Baustein «Neues Fenster» in den Kalender ziehen oder in eine freie Stelle klicken.
 * - Freie Fenster per Drag & Drop verschieben; gebuchte Fenster bleiben (ändern nur über den Termin).
 * - Belegte Zeiten aus dem eigenen Kalender (.ics, nur im Browser, #290) grau hinterlegt.
 * - Ohne Maus: Formular «Mehrere Fenster anlegen» und «Ändern» in der Liste darunter (gleiche Funktionen).
 */
export default function SlotCalendar({
    slots,
    locked,
    busy,
}: {
    slots: Slot[];
    locked: boolean;
    busy: BusyBlock[];
}) {
    const { errors } = usePage<{
        errors: Record<string, string | Record<string, string>>;
    }>().props;
    const [duration, setDuration] = useState(30);
    const [place, setPlace] = useState('');
    const [week, setWeek] = useState(() => {
        const first = slots.find((s) => s.date >= today());

        return mondayOf(first?.date ?? today());
    });
    const [preview, setPreview] = useState<(Drop & { length: number }) | null>(
        null,
    );
    const [message, setMessage] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const dragging = useRef<{ id: string | null; length: number }>({
        id: null,
        length: duration,
    });

    const days = useMemo(
        () => [0, 1, 2, 3, 4].map((i) => addDays(week, i)),
        [week],
    );
    // sichtbarer Bereich: 07:00–19:00, erweitert um Fenster ausserhalb
    const [from, to] = useMemo(() => {
        let lo = 7 * 60;
        let hi = 19 * 60;
        for (const s of slots) {
            if (days.includes(s.date)) {
                lo = Math.min(lo, Math.floor(minutesOf(s.time) / 60) * 60);
                hi = Math.max(
                    hi,
                    Math.ceil((minutesOf(s.time) + s.duration) / 60) * 60,
                );
            }
        }

        return [lo, Math.min(hi, 24 * 60)];
    }, [slots, days]);
    const height = (to - from) * PX;
    const hours = [];
    for (let h = from; h < to; h += 60) {
        hours.push(h);
    }
    const firstOf = (bag: unknown): string | null =>
        typeof bag === 'object' && bag !== null
            ? (Object.values(bag as Record<string, string>)[0] ?? null)
            : null;
    const serverError: string | null =
        typeof errors.slot === 'string'
            ? errors.slot
            : (firstOf(errors.slots) ?? firstOf(errors.slotEdit));

    /** Startzeit aus der Mausposition in einer Tagesspalte, auf 15 Minuten gerundet. */
    const startAt = (
        event: { clientY: number; currentTarget: HTMLElement },
        length: number,
    ): number => {
        const rect = event.currentTarget.getBoundingClientRect();
        const minutes = from + (event.clientY - rect.top) / PX - length / 2;
        const snapped = Math.round(minutes / SNAP_MINUTES) * SNAP_MINUTES;

        return Math.max(from, Math.min(to - length, snapped));
    };

    /** Prüfung vor dem Senden: Zukunft, keine Überschneidung mit anderen Fenstern. */
    const check = (
        date: string,
        start: number,
        length: number,
        except: string | null,
    ): string | null => {
        if (date < today() || (date === today() && start <= nowMinutes())) {
            return 'Bitte einen Zeitpunkt in der Zukunft wählen.';
        }
        const overlap = slots.some(
            (s) =>
                s.id !== except &&
                s.date === date &&
                minutesOf(s.time) < start + length &&
                start < minutesOf(s.time) + s.duration,
        );

        return overlap
            ? 'Das Fenster überschneidet sich mit einem anderen Fenster.'
            : null;
    };

    const options = {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };

    const create = (date: string, start: number) => {
        const problem = check(date, start, duration, null);
        setMessage(problem);
        if (problem || locked) {
            return;
        }
        router.post(
            '/uebertritt/gespraeche/fenster',
            { date, time: clock(start), duration, count: 1, place },
            { ...options, errorBag: 'slots' },
        );
    };

    const move = (slot: Slot, date: string, start: number) => {
        const problem = check(date, start, slot.duration, slot.id);
        setMessage(problem);
        if (problem || locked) {
            return;
        }
        router.put(
            `/uebertritt/gespraeche/fenster/${slot.id}`,
            {
                date,
                time: clock(start),
                duration: slot.duration,
                place: slot.place ?? '',
                lock_version: slot.lock_version,
            },
            { ...options, errorBag: 'slotEdit' },
        );
    };

    const onDragOver = (date: string) => (event: DragEvent<HTMLDivElement>) => {
        if (locked || !event.dataTransfer.types.includes(DRAG_TYPE)) {
            return;
        }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        const length = dragging.current.length;
        setPreview({ date, start: startAt(event, length), length });
    };

    const onDrop = (date: string) => (event: DragEvent<HTMLDivElement>) => {
        event.preventDefault();
        const id = event.dataTransfer.getData(DRAG_TYPE);
        const length = dragging.current.length;
        const start = startAt(event, length);
        setPreview(null);
        if (id === 'new') {
            create(date, start);
        } else {
            const slot = slots.find((s) => s.id === id);
            if (slot) {
                move(slot, date, start);
            }
        }
    };

    const onClick = (date: string) => (event: MouseEvent<HTMLDivElement>) => {
        if (locked || event.target !== event.currentTarget) {
            return;
        }
        create(date, startAt(event, duration));
    };

    const startDrag =
        (id: string, length: number) => (event: DragEvent<HTMLElement>) => {
            dragging.current = { id, length };
            event.dataTransfer.setData(DRAG_TYPE, id);
            event.dataTransfer.effectAllowed = 'move';
        };

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-end gap-3">
                <Field label="Fensterlänge">
                    <NativeSelect
                        value={String(duration)}
                        onChange={(e) => setDuration(Number(e.target.value))}
                    >
                        {DURATIONS.map((d) => (
                            <option key={d} value={d}>
                                {d} Minuten
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Ort (freiwillig)">
                    <Input
                        value={place}
                        maxLength={200}
                        onChange={(e) => setPlace(e.target.value)}
                    />
                </Field>
                {!locked ? (
                    <div
                        draggable
                        onDragStart={startDrag('new', duration)}
                        onDragEnd={() => setPreview(null)}
                        className="flex min-h-11 cursor-grab items-center rounded-md border-2 border-dashed border-primary-mark bg-primary/10 px-3 text-sm font-medium active:cursor-grabbing"
                        title="In den Kalender ziehen"
                    >
                        Neues Fenster ({duration} Min.) – in den Kalender ziehen
                    </div>
                ) : null}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    onClick={() => setWeek(addDays(week, -7))}
                >
                    Vorherige Woche
                </Button>
                <Button
                    variant="outline"
                    onClick={() => setWeek(mondayOf(today()))}
                >
                    Diese Woche
                </Button>
                <Button
                    variant="outline"
                    onClick={() => setWeek(addDays(week, 7))}
                >
                    Nächste Woche
                </Button>
                <p className="text-sm font-medium" aria-live="polite">
                    KW {isoWeek(week)}: {formatDate(days[0])} bis{' '}
                    {formatDate(days[4])}
                </p>
            </div>
            {message || serverError ? (
                <Alert variant="destructive" announce>
                    {message ?? serverError}
                </Alert>
            ) : null}
            <div
                role="group"
                // Scrollbereich per Tastatur erreichbar (schmale Ansicht)
                tabIndex={0}
                aria-label="Kalender der Gesprächsfenster. Ohne Maus legen Sie Fenster mit dem Formular unten an."
                className={cn(
                    'overflow-x-auto rounded-lg border border-border bg-card',
                    saving && 'opacity-70',
                )}
            >
                <div
                    className="grid min-w-[640px]"
                    style={{
                        gridTemplateColumns: '3.5rem repeat(5, minmax(0, 1fr))',
                    }}
                >
                    <div className="border-b border-border" />
                    {days.map((date, i) => (
                        <div
                            key={date}
                            className={cn(
                                'border-b border-l border-border px-2 py-1 text-center text-sm font-medium',
                                date === today() && 'bg-primary/10',
                            )}
                        >
                            {DAY_LABELS[i]} {formatDate(date).slice(0, 6)}
                        </div>
                    ))}
                    <div className="relative" style={{ height }} aria-hidden>
                        {hours.map((h) => (
                            <span
                                key={h}
                                className="absolute right-2 -translate-y-1/2 text-xs text-muted-foreground"
                                style={{ top: (h - from) * PX }}
                            >
                                {h > from ? clock(h) : ''}
                            </span>
                        ))}
                    </div>
                    {days.map((date) => (
                        <div
                            key={date}
                            data-date={date}
                            className={cn(
                                'relative border-l border-border',
                                !locked && 'cursor-copy',
                            )}
                            style={{
                                height,
                                backgroundImage:
                                    'repeating-linear-gradient(to bottom, var(--color-border) 0 1px, transparent 1px 18px), repeating-linear-gradient(to bottom, var(--color-border) 0 1px, transparent 1px 72px)',
                                backgroundSize: '100% 18px, 100% 72px',
                            }}
                            onDragOver={onDragOver(date)}
                            onDragLeave={() => setPreview(null)}
                            onDrop={onDrop(date)}
                            onClick={onClick(date)}
                        >
                            {busy
                                .filter(
                                    (b) =>
                                        b.date === date &&
                                        b.end > from &&
                                        b.start < to,
                                )
                                .map((b, i) => (
                                    <div
                                        key={`busy-${i}`}
                                        className="pointer-events-none absolute inset-x-0 bg-muted-foreground/20"
                                        style={{
                                            top:
                                                (Math.max(b.start, from) -
                                                    from) *
                                                PX,
                                            height:
                                                (Math.min(b.end, to) -
                                                    Math.max(b.start, from)) *
                                                PX,
                                            backgroundImage:
                                                'repeating-linear-gradient(45deg, transparent 0 6px, rgb(0 0 0 / 0.06) 6px 12px)',
                                        }}
                                        title={`Belegt ${clock(b.start)}–${clock(b.end)}`}
                                    />
                                ))}
                            {preview && preview.date === date ? (
                                <div
                                    className="pointer-events-none absolute inset-x-1 rounded-md border-2 border-dashed border-primary-mark bg-primary/10 text-xs"
                                    style={{
                                        top: (preview.start - from) * PX,
                                        height: preview.length * PX,
                                    }}
                                >
                                    <span className="px-1">
                                        {clock(preview.start)}–
                                        {clock(preview.start + preview.length)}
                                    </span>
                                </div>
                            ) : null}
                            {slots
                                .filter((s) => s.date === date)
                                .map((s) => {
                                    const start = minutesOf(s.time);
                                    const movable =
                                        !locked && s.booked_by === null;

                                    return (
                                        <div
                                            key={s.id}
                                            draggable={movable}
                                            onDragStart={
                                                movable
                                                    ? startDrag(
                                                          s.id,
                                                          s.duration,
                                                      )
                                                    : undefined
                                            }
                                            onDragEnd={() => setPreview(null)}
                                            className={cn(
                                                'absolute inset-x-1 overflow-hidden rounded-md border px-1 text-xs leading-tight',
                                                s.booked_by
                                                    ? 'border-success bg-success/15'
                                                    : s.released
                                                      ? 'border-primary-mark bg-primary/15'
                                                      : 'border-dashed border-primary-mark bg-background',
                                                movable &&
                                                    'cursor-grab active:cursor-grabbing',
                                            )}
                                            style={{
                                                top: (start - from) * PX,
                                                height: Math.max(
                                                    s.duration * PX,
                                                    18,
                                                ),
                                            }}
                                            title={
                                                movable
                                                    ? 'Zum Verschieben ziehen'
                                                    : s.booked_by
                                                      ? 'Gebucht: ändern über «Gespräche planen»'
                                                      : undefined
                                            }
                                        >
                                            <span className="font-medium">
                                                {s.time}–
                                                {clock(start + s.duration)}
                                            </span>{' '}
                                            {s.booked_by ??
                                                (s.released
                                                    ? 'frei'
                                                    : 'nicht freigegeben')}
                                        </div>
                                    );
                                })}
                        </div>
                    ))}
                </div>
            </div>
            {busy.some((b) => days.includes(b.date)) ? (
                <details className="text-sm">
                    <summary className={cn('cursor-pointer', 'w-fit')}>
                        Belegte Zeiten im eigenen Kalender diese Woche
                    </summary>
                    <ul className="mt-2 list-disc pl-5">
                        {busy
                            .filter((b) => days.includes(b.date))
                            .sort((a, b) =>
                                a.date === b.date
                                    ? a.start - b.start
                                    : a.date < b.date
                                      ? -1
                                      : 1,
                            )
                            .map((b, i) => (
                                <li key={i}>
                                    {formatDate(b.date)}:{' '}
                                    {b.start === 0 && b.end === 1440
                                        ? 'ganzer Tag'
                                        : `${clock(b.start)}–${clock(b.end)}`}
                                </li>
                            ))}
                    </ul>
                </details>
            ) : null}
            <ul className="flex flex-wrap gap-4 text-sm text-muted-foreground">
                <li>
                    <span className="mr-1 inline-block size-3 rounded-sm border border-dashed border-primary-mark align-middle" />
                    nicht freigegeben
                </li>
                <li>
                    <span className="mr-1 inline-block size-3 rounded-sm border border-primary-mark bg-primary/15 align-middle" />
                    frei für Eltern
                </li>
                <li>
                    <span className="mr-1 inline-block size-3 rounded-sm border border-success bg-success/15 align-middle" />
                    gebucht
                </li>
                <li>
                    <span className="mr-1 inline-block size-3 rounded-sm bg-muted-foreground/20 align-middle" />
                    belegt im eigenen Kalender
                </li>
            </ul>
        </div>
    );
}
