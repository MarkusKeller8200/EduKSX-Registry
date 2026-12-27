import {
    Button,
    Field,
    IconButton,
    Input,
    NativeSelect,
    Switch,
    cn,
} from '@eduksx/ui';
import { ChevronLeft, ChevronRight, GripVertical } from '@eduksx/ui/lucide';
import { SLOT_LOOKS, SlotLegend } from '@/components/slot-look';
import type { SlotLook } from '@/components/slot-look';
import type { SlotRow } from '@/components/slot-list';
import { WeekGrid, startWeekGridDrag } from '@/components/week-grid';
import { clock, isoWeek, minutesOf, mondayOf, today } from '@/lib/day-time';
import { FOCUS_RING } from '@/lib/focus';
import { addDays } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';
import { weekday } from '@/lib/schedule-items';
import type { Holiday, Slot, Talk } from '@/lib/slot-plan';
import { formatDate } from '@/types/shared';

const DURATIONS = [15, 20, 30, 45, 60];

const NEW = 'neu';

/** Was gerade in den Kalender gezogen wird */
export type NewSlot = { duration: number; place: string };

/** Wochenkalender der Terminfenster (#679): anlegen, verschieben und öffnen; dieselben Schritte gehen ohne Maus über Liste und Detailansicht. */
export function SlotWeek({
    monday,
    onMonday,
    rows,
    talks,
    busy,
    busyShown,
    onBusyShown,
    holidays,
    locked,
    draft,
    onDraft,
    onSelect,
    onCreate,
    onPick,
    onNew,
    onMove,
}: {
    monday: string;
    onMonday: (monday: string) => void;
    rows: SlotRow[];
    talks: Talk[];
    /** belegte Zeiten des eigenen Kalenders; null: keiner geladen */
    busy: BusyBlock[] | null;
    busyShown: boolean;
    onBusyShown: (shown: boolean) => void;
    holidays: Holiday[];
    locked: boolean;
    draft: NewSlot;
    onDraft: (draft: NewSlot) => void;
    onSelect: (slot: Slot) => void;
    /** hineingezogen: sofort anlegen */
    onCreate: (date: string, start: number) => void;
    /** freie Stelle angeklickt: Detailansicht öffnen */
    onPick: (date: string, start: number) => void;
    /** ohne Maus: Detailansicht für ein neues Fenster */
    onNew: () => void;
    onMove: (slot: Slot, date: string, start: number) => void;
}) {
    const sunday = addDays(monday, 6);

    return (
        <>
            {locked ? null : (
                <div className="flex flex-wrap items-end gap-3">
                    <Field label="Dauer">
                        <NativeSelect
                            value={String(draft.duration)}
                            onChange={(e) =>
                                onDraft({
                                    ...draft,
                                    duration: Number(e.target.value),
                                })
                            }
                        >
                            {DURATIONS.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {minutes} Minuten
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Ort (Eltern sehen ihn, keine Namen)"
                        className="w-72"
                    >
                        <Input
                            maxLength={200}
                            value={draft.place}
                            onChange={(e) =>
                                onDraft({ ...draft, place: e.target.value })
                            }
                        />
                    </Field>
                    <button
                        type="button"
                        draggable
                        onClick={onNew}
                        onDragStart={(event) =>
                            startWeekGridDrag(event, NEW, draft.duration)
                        }
                        className={cn(
                            'flex min-h-10 cursor-grab items-center gap-2 rounded-md border-2 border-dashed border-primary-mark bg-primary/10 px-3 text-sm font-semibold active:cursor-grabbing',
                            FOCUS_RING,
                        )}
                    >
                        <GripVertical className="size-4" aria-hidden />
                        Neues Fenster: antippen oder in den Kalender ziehen
                    </button>
                </div>
            )}
            <div className="flex flex-wrap items-center gap-3">
                <IconButton
                    variant="outline"
                    label="Vorherige Woche"
                    icon={<ChevronLeft />}
                    onClick={() => onMonday(addDays(monday, -7))}
                />
                <p
                    aria-live="polite"
                    className="font-title text-lg font-bold tabular-nums"
                >
                    {formatDate(monday).slice(0, 6)} bis{' '}
                    {formatDate(addDays(monday, 4))}{' '}
                    <span className="text-base font-normal text-muted-foreground">
                        KW {isoWeek(monday)}
                    </span>
                </p>
                <IconButton
                    variant="outline"
                    label="Nächste Woche"
                    icon={<ChevronRight />}
                    onClick={() => onMonday(addDays(monday, 7))}
                />
                <Button
                    variant="outline"
                    onClick={() => onMonday(mondayOf(today()))}
                >
                    Diese Woche
                </Button>
                {busy ? (
                    <Switch
                        className="ml-auto"
                        label="Belegte Zeiten anzeigen"
                        checked={busyShown}
                        onCheckedChange={onBusyShown}
                    />
                ) : null}
            </div>
            <WeekGrid
                label="Wochenkalender der Terminfenster"
                monday={monday}
                today={today()}
                busy={busy && busyShown ? busy : []}
                allDay={holidays
                    .filter((h) => h.from <= sunday && h.until >= monday)
                    .map((h) => ({
                        key: `ferien-${h.from}`,
                        date: h.from,
                        until: h.until,
                        label: h.name,
                        className:
                            'border-value-slate-border bg-value-slate-soft text-value-slate-foreground',
                        content: h.name,
                    }))}
                entries={[
                    ...rows.map(({ slot, state, problems }) => {
                        const look = problems.length > 0 ? 'conflict' : state;

                        return {
                            key: slot.id,
                            date: slot.date,
                            start: minutesOf(slot.time),
                            duration: slot.duration,
                            className: SLOT_LOOKS[look].className,
                            label: [
                                `${weekday(slot.date)}, ${formatDate(slot.date)}`,
                                timeOf(slot),
                                slot.booked_by ?? SLOT_LOOKS[state].label,
                                ...problems.map((p) => p.text),
                                slot.place,
                            ]
                                .filter(Boolean)
                                .join(', '),
                            content: (
                                <EntryText
                                    look={look}
                                    time={timeOf(slot)}
                                    text={
                                        slot.booked_by ?? SLOT_LOOKS[look].label
                                    }
                                    short={slot.duration < 30}
                                />
                            ),
                            onSelect: () => onSelect(slot),
                            draggable: !locked && slot.booked_by === null,
                        };
                    }),
                    ...talks.map((talk, i) => ({
                        key: `gespraech-${i}`,
                        date: talk.date,
                        start: minutesOf(talk.time),
                        duration: talk.duration,
                        className: SLOT_LOOKS.talk.className,
                        label: `${weekday(talk.date)}, ${formatDate(talk.date)}, ${timeOf(talk)}, ${talk.name ?? 'Übertrittsgespräch'}`,
                        content: (
                            <EntryText
                                look="talk"
                                time={timeOf(talk)}
                                text={talk.name ?? 'Übertrittsgespräch'}
                                short={talk.duration < 30}
                            />
                        ),
                    })),
                ]}
                pickMinutes={draft.duration}
                onPick={locked ? undefined : onPick}
                onDrop={
                    locked
                        ? undefined
                        : (key, date, start) => {
                              const row = rows.find((r) => r.slot.id === key);
                              if (row) {
                                  onMove(row.slot, date, start);
                              } else if (key === NEW) {
                                  onCreate(date, start);
                              }
                          }
                }
            />
            <SlotLegend busy={busy !== null && busyShown} />
        </>
    );
}

const timeOf = ({ time, duration }: { time: string; duration: number }) =>
    `${time}–${clock(minutesOf(time) + duration)}`;

function EntryText({
    look,
    time,
    text,
    short,
}: {
    look: SlotLook;
    time: string;
    text: string;
    /** nur eine Zeile hoch: Zeit und Text nebeneinander */
    short: boolean;
}) {
    const Icon = SLOT_LOOKS[look].icon;

    return (
        <span className="flex w-full min-w-0 items-start gap-1">
            <Icon className="mt-px size-3.5 shrink-0" aria-hidden />
            <span className="min-w-0 flex-1 truncate">
                <span className="font-semibold tabular-nums">{time}</span>{' '}
                <span className={short ? undefined : 'block truncate'}>
                    {text}
                </span>
            </span>
        </span>
    );
}
