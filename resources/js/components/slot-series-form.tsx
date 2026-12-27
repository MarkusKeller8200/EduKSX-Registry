import { Alert, Button, Field, FieldRow, IconButton, Input } from '@eduksx/ui';
import { CalendarPlus, CalendarSearch, X } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { SlotDraftSheet } from '@/components/slot-draft-sheet';
import { PLACE_HINT } from '@/components/slot-edit-sheet';
import { clock, minutesOf } from '@/lib/day-time';
import { weekday } from '@/lib/schedule-items';
import { hasChanges } from '@/lib/form-changes';
import { nextFreeStart, seriesStarts } from '@/lib/slot-plan';
import type { SlotContext, Span } from '@/lib/slot-plan';
import { formatDate } from '@/types/shared';

/** Zahl aus einem Eingabefeld in den erlaubten Grenzen, sonst null */
export function numberIn(value: string, min: number, max: number) {
    const number = Number(value);

    return value !== '' &&
        Number.isInteger(number) &&
        number >= min &&
        number <= max
        ? number
        : null;
}

/** Serie erfassen (#680): gleich lange Gespräche hintereinander, mit Pausen und auf Wunsch an mehreren Tagen. */
export function SlotSeriesForm({
    initial,
    context,
    onClose,
}: {
    initial: { date: string; place: string; count: number };
    context: SlotContext;
    onClose: () => void;
}) {
    const [start] = useState({
        date: initial.date,
        time: '14:00',
        duration: '30',
        count: String(initial.count),
        pause: '0',
        place: initial.place,
    });
    const [form, setForm] = useState(start);
    const [breaks, setBreaks] = useState<Record<number, number>>({});
    const [copies, setCopies] = useState<string[]>([]);
    const [copyTo, setCopyTo] = useState('');
    const [nothingFree, setNothingFree] = useState(false);

    const duration = numberIn(form.duration, 5, 240);
    const count = numberIn(form.count, 1, 30);
    const pause = numberIn(form.pause, 0, 120);
    const complete =
        form.date !== '' &&
        form.time !== '' &&
        duration !== null &&
        count !== null &&
        pause !== null;
    const starts = complete
        ? seriesStarts(minutesOf(form.time), duration, count, pause, breaks)
        : [];
    const dates = [...new Set([form.date, ...copies])].sort();
    const spans: Span[] = complete
        ? dates.flatMap((date) =>
              starts.map((start) => ({ date, start, duration })),
          )
        : [];
    const set = (field: keyof typeof form) => ({
        value: form[field],
        onChange: (e: { target: { value: string } }) => {
            setNothingFree(false);
            setForm({ ...form, [field]: e.target.value });
        },
    });
    const range = (value: number | null, text: string) =>
        value === null ? text : undefined;

    return (
        <SlotDraftSheet
            title="Serie erfassen"
            description="Mehrere Gespräche hintereinander. Die Vorschau zeigt sofort, was entsteht."
            spans={spans}
            place={form.place}
            context={context}
            changed={
                hasChanges(form, start) ||
                copies.length > 0 ||
                Object.keys(breaks).length > 0
            }
            breaks={{
                date: form.date,
                values: breaks,
                onChange: (index, minutes) => {
                    const next = { ...breaks };
                    if (minutes === null) {
                        delete next[index];
                    } else {
                        next[index] = minutes;
                    }
                    setBreaks(next);
                },
            }}
            emptyText="Bitte Datum, Beginn, Dauer und Anzahl eintragen."
            onClose={onClose}
        >
            <FieldRow>
                <Field label="Datum" required>
                    <Input type="date" {...set('date')} />
                </Field>
                <Field label="Beginn" required>
                    <Input type="time" step={300} {...set('time')} />
                </Field>
            </FieldRow>
            <FieldRow columns={3}>
                <Field
                    label="Dauer in Minuten"
                    error={range(duration, '5 bis 240')}
                    required
                >
                    <Input
                        type="number"
                        min={5}
                        max={240}
                        {...set('duration')}
                    />
                </Field>
                <Field
                    label="Anzahl je Tag"
                    error={range(count, '1 bis 30')}
                    required
                >
                    <Input type="number" min={1} max={30} {...set('count')} />
                </Field>
                <Field
                    label="Pause dazwischen"
                    error={range(pause, '0 bis 120')}
                    required
                >
                    <Input type="number" min={0} max={120} {...set('pause')} />
                </Field>
            </FieldRow>
            <Button
                variant="outline"
                className="w-fit"
                icon={<CalendarSearch className="size-4" aria-hidden />}
                disabled={!complete}
                onClick={() => {
                    if (!complete) {
                        return;
                    }
                    const start = minutesOf(form.time);
                    const free = nextFreeStart(
                        { date: form.date, start },
                        starts.map((s) => s - start),
                        duration,
                        context,
                    );
                    setNothingFree(free === null);
                    if (free) {
                        setForm({
                            ...form,
                            date: free.date,
                            time: clock(free.start),
                        });
                    }
                }}
            >
                Nächste freie Zeit suchen
            </Button>
            {nothingFree ? (
                <Alert variant="warning" announce>
                    In den nächsten 60 Tagen hat die Serie ab dieser Uhrzeit
                    nirgends ganz Platz. Weniger Gespräche oder ein früherer
                    Beginn helfen.
                </Alert>
            ) : null}
            <Field label="Ort" hint={PLACE_HINT}>
                <Input maxLength={200} {...set('place')} />
            </Field>
            <div className="flex flex-col gap-3">
                <div className="flex items-end gap-2">
                    <Field
                        label="Auf weiteren Tag kopieren"
                        className="min-w-0 flex-1"
                    >
                        <Input
                            type="date"
                            value={copyTo}
                            onChange={(e) => setCopyTo(e.target.value)}
                        />
                    </Field>
                    <Button
                        variant="outline"
                        icon={<CalendarPlus className="size-4" aria-hidden />}
                        disabled={copyTo === '' || dates.includes(copyTo)}
                        onClick={() => {
                            setCopies([...copies, copyTo].sort());
                            setCopyTo('');
                        }}
                    >
                        Hinzufügen
                    </Button>
                </div>
                {copies.length > 0 ? (
                    <ul className="flex flex-col divide-y divide-border rounded-lg border border-border">
                        {copies.map((date) => (
                            <li
                                key={date}
                                className="flex items-center justify-between gap-2 py-1 pr-1 pl-3"
                            >
                                {weekday(date)}, {formatDate(date)}
                                <IconButton
                                    variant="ghost"
                                    label={`${formatDate(date)} entfernen`}
                                    icon={<X />}
                                    onClick={() =>
                                        setCopies(
                                            copies.filter((d) => d !== date),
                                        )
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                ) : null}
            </div>
        </SlotDraftSheet>
    );
}
