import { Alert, Checkbox, Field, FieldRow, Input } from '@eduksx/ui';
import { useState } from 'react';
import { SlotDraftSheet } from '@/components/slot-draft-sheet';
import { PLACE_HINT } from '@/components/slot-edit-sheet';
import { numberIn } from '@/components/slot-series-form';
import { minutesOf } from '@/lib/day-time';
import { hasChanges } from '@/lib/form-changes';
import { suggestSlots } from '@/lib/slot-plan';
import type { Availability, SlotContext } from '@/lib/slot-plan';

const DAYS = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag'];

/**
 * «Terminfenster automatisch erstellen» (#680): Aus Zeitraum, Wochentagen, Dauer und Pause entstehen genügend kollisionsfreie Fenster
 * für die Klasse. Die Verfügbarkeit bleibt im Speicher der Seite (Auflage 1843); angelegt wird erst nach der Bestätigung.
 */
export function SlotSuggestionForm({
    initial,
    context,
    calendarShown,
    onClose,
}: {
    initial: { from: string; until: string; place: string; count: number };
    context: SlotContext;
    /** belegte Zeiten des eigenen Kalenders sind geladen */
    calendarShown: boolean;
    onClose: () => void;
}) {
    const [start] = useState({
        ...initial,
        count: String(initial.count),
        duration: '30',
        pause: '5',
        perDay: '6',
    });
    const [form, setForm] = useState(start);
    const [usual] = useState(() =>
        // Mittwoch ist der Nachmittag, an dem in der Regel kein Unterricht ist
        DAYS.map((name, i) => ({
            name,
            active: i !== 4,
            from: i === 2 ? '13:30' : '15:30',
            to: '18:00',
        })),
    );
    const [days, setDays] = useState(usual);

    const duration = numberIn(form.duration, 5, 240);
    const pause = numberIn(form.pause, 0, 120);
    const perDay = numberIn(form.perDay, 1, 30);
    const count = numberIn(form.count, 1, 60);
    const range = (value: number | null, text: string) =>
        value === null ? text : undefined;
    const availability: Availability = {};
    days.forEach((day, i) => {
        if (day.active && day.from !== '' && day.to > day.from) {
            availability[i] = {
                from: minutesOf(day.from),
                to: minutesOf(day.to),
            };
        }
    });
    const ready =
        form.from !== '' &&
        form.until !== '' &&
        duration !== null &&
        pause !== null &&
        perDay !== null &&
        count !== null;
    const spans = ready
        ? suggestSlots(
              {
                  from: form.from,
                  until: form.until,
                  availability,
                  duration,
                  pause,
                  perDay,
                  count,
              },
              context,
          )
        : [];
    const set = (field: keyof typeof form) => ({
        value: form[field],
        onChange: (e: { target: { value: string } }) =>
            setForm({ ...form, [field]: e.target.value }),
    });
    const setDay = (index: number, change: Partial<(typeof days)[number]>) =>
        setDays(
            days.map((day, i) => (i === index ? { ...day, ...change } : day)),
        );

    return (
        <SlotDraftSheet
            title="Terminfenster automatisch erstellen"
            description="Sie geben an, wann Sie Zeit haben. Registry schlägt freie Fenster für die ganze Klasse vor, Sie prüfen und bestätigen."
            spans={spans}
            place={form.place}
            context={context}
            changed={hasChanges(form, start) || days !== usual}
            emptyText="In diesen Zeiten ist kein Fenster frei."
            note={
                <>
                    {count !== null &&
                    spans.length > 0 &&
                    spans.length < count ? (
                        <Alert variant="warning">
                            Nur {spans.length} von {count} Fenstern{' '}
                            {spans.length === 1 ? 'hat' : 'haben'} Platz. Mehr
                            Tage, längere Zeiten oder kürzere Gespräche helfen.
                        </Alert>
                    ) : null}
                    {calendarShown ? null : (
                        <p className="text-sm">
                            Ihr eigener Kalender ist nicht verbunden. Der
                            Vorschlag kennt nur Fenster und Gespräche aus
                            Registry und die Schulferien.
                        </p>
                    )}
                </>
            }
            onClose={onClose}
        >
            <FieldRow>
                <Field label="Von" required>
                    <Input type="date" {...set('from')} />
                </Field>
                <Field label="Bis" required>
                    <Input type="date" {...set('until')} />
                </Field>
            </FieldRow>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-2 text-sm font-medium">
                    Verfügbare Zeiten
                </legend>
                {days.map((day, i) => (
                    <div
                        key={day.name}
                        className="grid grid-cols-[minmax(0,1fr)_auto_auto_auto] items-center gap-2"
                    >
                        <Checkbox
                            label={day.name}
                            checked={day.active}
                            onChange={(e) =>
                                setDay(i, { active: e.target.checked })
                            }
                        />
                        <Input
                            type="time"
                            step={300}
                            className="w-28"
                            aria-label={`${day.name} von`}
                            disabled={!day.active}
                            value={day.from}
                            onChange={(e) =>
                                setDay(i, { from: e.target.value })
                            }
                        />
                        <span className="text-sm">bis</span>
                        <Input
                            type="time"
                            step={300}
                            className="w-28"
                            aria-label={`${day.name} bis`}
                            aria-invalid={day.active && day.to <= day.from}
                            disabled={!day.active}
                            value={day.to}
                            onChange={(e) => setDay(i, { to: e.target.value })}
                        />
                    </div>
                ))}
            </fieldset>
            <FieldRow>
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
                    label="Pause dazwischen"
                    error={range(pause, '0 bis 120')}
                    required
                >
                    <Input type="number" min={0} max={120} {...set('pause')} />
                </Field>
            </FieldRow>
            <FieldRow>
                <Field
                    label="Anzahl Fenster"
                    hint="Vorgabe: so viele, wie der Klasse fehlen"
                    error={range(count, '1 bis 60')}
                    required
                >
                    <Input type="number" min={1} max={60} {...set('count')} />
                </Field>
                <Field
                    label="Höchstens je Tag"
                    error={range(perDay, '1 bis 30')}
                    required
                >
                    <Input type="number" min={1} max={30} {...set('perDay')} />
                </Field>
            </FieldRow>
            <Field label="Ort" hint={PLACE_HINT}>
                <Input maxLength={200} {...set('place')} />
            </Field>
        </SlotDraftSheet>
    );
}
