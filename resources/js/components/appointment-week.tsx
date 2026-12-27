import { Button, IconButton, VALUE_COLOR_CLASSES, cn } from '@eduksx/ui';
import { ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';
import { CategoryIcon } from '@/components/category-badge';
import { WeekGrid } from '@/components/week-grid';
import type { WeekGridEntry } from '@/components/week-grid';
import { nameOf, slotOf } from '@/lib/appointment-planning';
import type {
    Draft,
    PlanningCalendar,
    PlanningSlot,
    PlanningStudent,
} from '@/lib/appointment-planning';
import { clock, isoWeek, minutesOf, mondayOf, today } from '@/lib/day-time';
import { FOCUS_RING } from '@/lib/focus';
import { addDays } from '@/lib/ics-busy';
import { CATEGORIES, weekday } from '@/lib/schedule-items';
import type { ScheduleCategory } from '@/lib/schedule-items';
import { timeRange } from '@/lib/teacher-calendar';
import { formatDate } from '@/types/shared';

const tone = (category: ScheduleCategory): string =>
    VALUE_COLOR_CLASSES[CATEGORIES[category].color].badge;

/** Woche mit dem nächsten Gespräch oder freien Fenster, sonst die laufende. */
export function firstWeek({ students, slots }: PlanningCalendar): string {
    const now = today();
    const dates = [...students, ...slots]
        .map((entry) => entry.date)
        .filter((date): date is string => date !== null && date >= now)
        .sort();

    return mondayOf(dates[0] ?? now);
}

/**
 * Wochenansicht von «Gespräche planen» (#684): Gespräche, freie Fenster und Lücken. Ein Klick auf ein Gespräch öffnet
 * das Kind, ein Klick auf ein freies Fenster oder eine freie Stelle füllt das Formular. Auf dem Handy als Liste.
 */
export function AppointmentWeek({
    monday,
    onMonday,
    calendar,
    selected,
    draft,
    onStudent,
    onSlot,
    onTime,
}: {
    monday: string;
    onMonday: (monday: string) => void;
    calendar: PlanningCalendar;
    selected: PlanningStudent | null;
    /** noch nicht gespeicherte Eingaben zum gewählten Kind */
    draft: Draft | null;
    onStudent: (student: PlanningStudent) => void;
    onSlot: (slot: PlanningSlot) => void;
    onTime: (date: string, time: string) => void;
}) {
    const sunday = addDays(monday, 6);
    const inWeek = (date: string) => date >= monday && date <= sunday;
    const minutes = Number(draft?.duration) || 30;
    const chosen =
        draft && selected ? slotOf(draft, calendar.slots) : undefined;
    const entries: WeekGridEntry[] = [
        ...calendar.students.flatMap((s) => {
            if (s.date === null || s.time === null || !inWeek(s.date)) {
                return [];
            }
            const category = s.conflicts.length > 0 ? 'kollision' : 'gespraech';
            const range = timeRange({ ...s, date: s.date, time: s.time });

            return [
                {
                    key: `kind-${s.id}`,
                    date: s.date,
                    start: minutesOf(s.time),
                    duration: s.duration,
                    content: <Content category={category} title={nameOf(s)} />,
                    className: cn(
                        tone(category),
                        s.id === selected?.id && 'ring-2 ring-ring',
                    ),
                    label: [
                        `${nameOf(s)}, ${weekday(s.date)}, ${formatDate(s.date)}, ${range} Uhr`,
                        s.place,
                        ...s.conflicts,
                    ]
                        .filter(Boolean)
                        .join(', '),
                    onSelect: () => onStudent(s),
                },
            ];
        }),
        ...calendar.slots
            // das gewählte Fenster steht als Entwurf an seinem Platz
            .filter((slot) => inWeek(slot.date) && slot !== chosen)
            .map((slot) => ({
                key: `fenster-${slot.id}`,
                date: slot.date,
                start: minutesOf(slot.time),
                duration: slot.duration,
                content: (
                    <Content
                        category="fenster"
                        title={slot.released ? 'Frei' : 'Nicht freigegeben'}
                    />
                ),
                className: cn(
                    tone('fenster'),
                    !slot.released && 'border-dashed',
                ),
                label: `${slot.released ? 'Freies Terminfenster' : 'Terminfenster, nicht freigegeben'}, ${weekday(slot.date)}, ${formatDate(slot.date)}, ${timeRange(slot)} Uhr`,
                onSelect: () => onSlot(slot),
            })),
    ];
    if (draft && selected && draft.time !== '' && inWeek(draft.date)) {
        entries.push({
            key: 'entwurf',
            date: draft.date,
            start: minutesOf(draft.time),
            duration: minutes,
            content: `Neu: ${nameOf(selected)}`,
            label: `Noch nicht gespeichert: ${nameOf(selected)}, ${draft.time} Uhr`,
            preview: true,
        });
    }
    const busy = calendar.busy
        .filter((b) => inWeek(b.date))
        .map((b) => ({
            date: b.date,
            start: minutesOf(b.time),
            end: minutesOf(b.time) + b.duration,
        }));
    const holidays = calendar.holidays
        .filter((h) => h.from <= sunday && h.until >= monday)
        .map((h) => ({
            key: `ferien-${h.from}`,
            date: h.from,
            until: h.until,
            content: h.name,
            className: tone('schulferien'),
            label: h.name,
        }));
    const listed = entries
        .filter((e) => !e.preview)
        .sort((a, b) => a.date.localeCompare(b.date) || a.start - b.start);

    return (
        <div className="flex min-w-0 flex-col gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <IconButton
                    variant="outline"
                    label="Vorherige Woche"
                    onClick={() => onMonday(addDays(monday, -7))}
                    icon={<ChevronLeft />}
                />
                <IconButton
                    variant="outline"
                    label="Nächste Woche"
                    onClick={() => onMonday(addDays(monday, 7))}
                    icon={<ChevronRight />}
                />
                <h3
                    data-focus-home
                    tabIndex={-1}
                    aria-live="polite"
                    className={cn(
                        'rounded-sm font-semibold tabular-nums sm:text-lg',
                        FOCUS_RING,
                    )}
                >
                    {formatDate(monday).slice(0, 6)}–{formatDate(sunday)}
                    <span className="ml-2 text-sm font-normal text-muted-foreground">
                        KW {isoWeek(monday)}
                    </span>
                </h3>
                <Button
                    variant="outline"
                    className="ml-auto"
                    onClick={() => onMonday(mondayOf(today()))}
                >
                    Heute
                </Button>
            </div>
            <div className="hidden md:block">
                <WeekGrid
                    monday={monday}
                    today={today()}
                    entries={entries}
                    allDay={holidays}
                    busy={busy}
                    label="Woche mit Gesprächen und freien Terminfenstern"
                    pickMinutes={minutes}
                    onPick={(date, start) => onTime(date, clock(start))}
                />
                {/* das Raster zeigt belegte Zeiten nur als Schraffur */}
                {busy.length > 0 ? (
                    <p className="sr-only">
                        Belegt:{' '}
                        {busy
                            .map(
                                (b) =>
                                    `${weekday(b.date)}, ${formatDate(b.date)}, ${clock(b.start)}–${clock(b.end)} Uhr`,
                            )
                            .join('; ')}
                    </p>
                ) : null}
            </div>
            <ul className="flex flex-col gap-2 md:hidden">
                {holidays.map((h) => (
                    <li
                        key={h.key}
                        className={cn('rounded-md border p-3', h.className)}
                    >
                        Ferien: {h.content}
                    </li>
                ))}
                {listed.length === 0 && busy.length === 0 ? (
                    <li className="text-sm">
                        In dieser Woche gibt es keine Gespräche und keine freien
                        Terminfenster.
                    </li>
                ) : null}
                {listed.map((e) => (
                    <li key={e.key}>
                        <button
                            type="button"
                            aria-label={e.label}
                            onClick={e.onSelect}
                            className={cn(
                                'flex min-h-11 w-full items-center gap-3 rounded-md border px-3 py-2 text-left text-sm',
                                e.className,
                                FOCUS_RING,
                            )}
                        >
                            <span className="w-28 shrink-0 tabular-nums">
                                {weekday(e.date).slice(0, 2)}{' '}
                                {formatDate(e.date).slice(0, 6)}{' '}
                                {clock(e.start)}
                            </span>
                            {e.content}
                        </button>
                    </li>
                ))}
                {busy.map((b) => (
                    <li
                        key={`${b.date}-${b.start}`}
                        className="rounded-md border border-border bg-muted px-3 py-2 text-sm"
                    >
                        {weekday(b.date).slice(0, 2)}{' '}
                        {formatDate(b.date).slice(0, 6)} {clock(b.start)} belegt
                    </li>
                ))}
            </ul>
            <ul
                aria-label="Farben"
                className="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm"
            >
                {(
                    [
                        ['gespraech', 'Gespräch'],
                        ['fenster', 'Freies Terminfenster'],
                        ['kollision', 'Überschneidung'],
                    ] as const
                ).map(([category, label]) => (
                    <li key={category} className="flex items-center gap-1.5">
                        <span
                            className={cn(
                                'flex size-6 items-center justify-center rounded-md border',
                                tone(category),
                            )}
                        >
                            <CategoryIcon category={category} />
                        </span>
                        {label}
                    </li>
                ))}
                {busy.length > 0 ? (
                    <li className="flex items-center gap-1.5">
                        <span
                            aria-hidden
                            className="size-6 rounded-md border border-border bg-muted-foreground/20"
                        />
                        Belegt
                    </li>
                ) : null}
            </ul>
        </div>
    );
}

function Content({
    category,
    title,
}: {
    category: ScheduleCategory;
    title: string;
}) {
    return (
        <span className="flex w-full min-w-0 items-center gap-1 text-sm font-semibold">
            <CategoryIcon category={category} />
            <span className="truncate">{title}</span>
        </span>
    );
}
