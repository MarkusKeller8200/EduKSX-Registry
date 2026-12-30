import { Link, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Field,
    FieldRow,
    Input,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { CalendarClock, Eye, Trash2 } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { InputWindow } from '@/components/input-window';
import { SlotBadge } from '@/components/slot-look';
import { clock, minutesOf } from '@/lib/day-time';
import { hasChanges } from '@/lib/form-changes';
import { weekday } from '@/lib/schedule-items';
import { problemsOf, slotState, spanOf } from '@/lib/slot-plan';
import type { Slot, SlotContext } from '@/lib/slot-plan';
import { formatDate } from '@/types/shared';

export const SLOTS_URL = '/uebertritt/gespraeche/fenster';

export const PLACE_HINT =
    'Zum Beispiel Schulhaus und Zimmer, keine Namen oder Angaben zum Kind. Die Eltern sehen den Ort, auch in der Terminbestätigung.';

export type SlotForm = {
    date: string;
    time: string;
    duration: string;
    place: string;
};

/** Vor dem Absenden: Fehlt etwas oder überschneidet sich das Fenster? */
function Problems({
    form,
    context,
    except,
}: {
    form: Pick<SlotForm, 'date' | 'time' | 'duration'>;
    context: SlotContext;
    except: string[];
}) {
    if (form.date === '' || form.time === '' || !Number(form.duration)) {
        return null;
    }
    const problems = problemsOf(
        {
            date: form.date,
            start: minutesOf(form.time),
            duration: Number(form.duration),
        },
        context,
        except,
    );

    return problems.length > 0 ? (
        <Alert
            announce
            variant={
                problems.some((p) => p.blocking) ? 'destructive' : 'warning'
            }
            title="Kollision"
        >
            {problems.map((p) => p.text).join('. ')}.
        </Alert>
    ) : null;
}

/** Ein Fenster anlegen (`slot` null, Werte aus `initial`) oder ändern, freigeben und löschen (#679). */
export function SlotEditSheet({
    slot,
    initial,
    context,
    changeHours,
    onSeries,
    onClose,
}: {
    slot: Slot | null;
    initial: SlotForm;
    context: SlotContext;
    changeHours: number;
    /** zur ganzen Serie, wenn das Fenster zu einer gehört */
    onSeries?: () => void;
    onClose: () => void;
}) {
    const [form, setForm] = useState(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<'save' | 'release' | null>(null);
    const [deleting, setDeleting] = useState(false);
    // Stand beim Öffnen: Hat inzwischen jemand geändert, darf auch ein zweiter Versuch das nicht überschreiben
    const [version] = useState(slot?.lock_version);
    const edited = hasChanges(form, initial);
    // «Neues Fenster» sendet eine Liste mit einem Eintrag
    const dateError = errors.date ?? errors['starts.0.date'];
    const timeError = errors.time ?? errors['starts.0.time'];
    const options = (action: 'save' | 'release') => ({
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(action),
        onFinish: () => setBusy(null),
        onError: setErrors,
        onSuccess: onClose,
    });
    const set = (field: keyof SlotForm) => ({
        value: form[field],
        onChange: (e: { target: { value: string } }) =>
            setForm({ ...form, [field]: e.target.value }),
    });
    return (
        <>
            <EditSheet
                open
                onClose={onClose}
                title={slot ? 'Terminfenster ändern' : 'Neues Terminfenster'}
                description={
                    slot
                        ? undefined
                        : 'Die Eltern sehen das Fenster erst, wenn Sie es freigeben.'
                }
                changed={slot === null || edited}
                loading={busy === 'save'}
                onSave={() =>
                    slot
                        ? router.put(
                              `${SLOTS_URL}/${slot.id}`,
                              { ...form, lock_version: version },
                              options('save'),
                          )
                        : router.post(
                              SLOTS_URL,
                              {
                                  starts: [
                                      { date: form.date, time: form.time },
                                  ],
                                  duration: form.duration,
                                  place: form.place,
                                  release: false,
                              },
                              options('save'),
                          )
                }
            >
                {slot ? (
                    <div className="flex flex-wrap items-center gap-3">
                        <SlotBadge look={slotState(slot, changeHours)} />
                        {slot.released ? null : (
                            <Button
                                variant="outline"
                                icon={<Eye className="size-4" aria-hidden />}
                                loading={busy === 'release'}
                                disabled={edited}
                                onClick={() =>
                                    router.post(
                                        `${SLOTS_URL}/freigeben`,
                                        { ids: [slot.id] },
                                        options('release'),
                                    )
                                }
                            >
                                Für Eltern freigeben
                            </Button>
                        )}
                        {edited && (!slot.released || onSeries) ? (
                            <p className="text-sm text-muted-foreground">
                                Zuerst speichern, dann{' '}
                                {slot.released
                                    ? 'die ganze Serie öffnen'
                                    : 'freigeben'}
                                .
                            </p>
                        ) : null}
                    </div>
                ) : null}
                <SheetError
                    errors={errors}
                    fields={[
                        'date',
                        'time',
                        'duration',
                        'place',
                        'starts.0.date',
                        'starts.0.time',
                    ]}
                />
                <Problems
                    form={form}
                    context={context}
                    except={slot ? [slot.id] : []}
                />
                <FieldRow columns={3}>
                    <Field label="Datum" error={dateError} required>
                        <Input type="date" {...set('date')} />
                    </Field>
                    <Field label="Beginn" error={timeError} required>
                        <Input type="time" step={300} {...set('time')} />
                    </Field>
                    <Field
                        label="Dauer in Minuten"
                        error={errors.duration}
                        required
                    >
                        <Input
                            type="number"
                            min={5}
                            max={240}
                            {...set('duration')}
                        />
                    </Field>
                </FieldRow>
                <Field label="Ort" hint={PLACE_HINT} error={errors.place}>
                    <Input maxLength={200} {...set('place')} />
                </Field>
                {slot ? (
                    <ButtonRow className="sm:w-fit">
                        {onSeries ? (
                            <Button
                                variant="outline"
                                icon={
                                    <CalendarClock
                                        className="size-4"
                                        aria-hidden
                                    />
                                }
                                disabled={edited}
                                onClick={onSeries}
                            >
                                Ganze Serie
                            </Button>
                        ) : null}
                        <Button
                            variant="outline"
                            icon={<Trash2 className="size-4" aria-hidden />}
                            onClick={() => setDeleting(true)}
                        >
                            Fenster löschen
                        </Button>
                    </ButtonRow>
                ) : null}
            </EditSheet>
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Fenster löschen?"
                description={
                    slot
                        ? `${formatDate(slot.date)}, ${slot.time} Uhr. Es ist nicht gebucht.`
                        : undefined
                }
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() =>
                    router.delete(`${SLOTS_URL}/${slot?.id}`, options('save'))
                }
            />
        </>
    );
}

const versions = (slots: Slot[]) =>
    slots.map(({ id, lock_version }) => ({ id, lock_version }));

/** Freie Fenster einer Serie, nach Beginn; gebuchte bleiben unberührt. */
export const freeOfSeries = (slots: Slot[], series: string): Slot[] =>
    slots.filter((s) => s.series === series && s.booked_by === null);

/** Ganze Serie verschieben oder löschen (#680); gebuchte Fenster bleiben, wo sie sind. */
export function SlotSeriesSheet({
    slots,
    context,
    onClose,
}: {
    /** freie Fenster der Serie, mindestens eines */
    slots: Slot[];
    context: SlotContext;
    onClose: () => void;
}) {
    const first = slots[0];
    const initial = { date: first.date, time: first.time };
    const [form, setForm] = useState(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(false);
    // Stand beim Öffnen, wie beim einzelnen Fenster
    const [shown] = useState(() => versions(slots));
    const [deleting, setDeleting] = useState(false);
    const url = `${SLOTS_URL}/serie/${first.series}`;
    const booked =
        context.slots.filter((s) => s.series === first.series).length -
        slots.length;
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setLoading(true),
        onFinish: () => setLoading(false),
        onError: setErrors,
        onSuccess: onClose,
    };
    const ids = slots.map((s) => s.id);
    const shift =
        form.time === '' ? 0 : minutesOf(form.time) - minutesOf(first.time);
    const moved = slots.map((slot) => ({
        id: slot.id,
        span: {
            ...spanOf(slot),
            date: form.date,
            start: minutesOf(slot.time) + shift,
        },
    }));

    return (
        <>
            <EditSheet
                open
                onClose={onClose}
                title="Ganze Serie verschieben"
                description={`${slots.length === 1 ? '1 freies Fenster' : `${slots.length} freie Fenster`} am ${formatDate(first.date)}. ${booked > 0 ? 'Gebuchte Fenster bleiben, wo sie sind.' : ''}`}
                changed={hasChanges(form, initial)}
                loading={loading}
                onSave={() =>
                    router.put(url, { ...form, slots: shown }, options)
                }
            >
                <SheetError errors={errors} fields={['date', 'time']} />
                <FieldRow>
                    <Field label="Neues Datum" error={errors.date} required>
                        <Input
                            type="date"
                            value={form.date}
                            onChange={(e) =>
                                setForm({ ...form, date: e.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label="Beginn des ersten Fensters"
                        error={errors.time}
                        required
                    >
                        <Input
                            type="time"
                            step={300}
                            value={form.time}
                            onChange={(e) =>
                                setForm({ ...form, time: e.target.value })
                            }
                        />
                    </Field>
                </FieldRow>
                <section className="flex flex-col gap-2" aria-live="polite">
                    <h3 className="font-semibold">
                        Vorschau
                        {form.date === ''
                            ? ''
                            : `: ${weekday(form.date)}, ${formatDate(form.date)}`}
                    </h3>
                    <ul className="flex flex-col divide-y divide-border rounded-lg border border-border">
                        {moved.map(({ id, span }) => {
                            const [problem] =
                                form.date === ''
                                    ? []
                                    : problemsOf(span, context, ids);

                            return (
                                <li
                                    key={id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                >
                                    <span className="tabular-nums">
                                        {clock(span.start)} bis{' '}
                                        {clock(span.start + span.duration)}
                                    </span>
                                    {problem ? (
                                        <SlotBadge look="conflict">
                                            {problem.text}
                                        </SlotBadge>
                                    ) : null}
                                </li>
                            );
                        })}
                    </ul>
                </section>
                <Button
                    variant="outline"
                    className="w-fit"
                    icon={<Trash2 className="size-4" aria-hidden />}
                    onClick={() => setDeleting(true)}
                >
                    Ganze Serie löschen
                </Button>
            </EditSheet>
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Ganze Serie löschen?"
                description={`${slots.length === 1 ? '1 freies Fenster wird' : `${slots.length} freie Fenster werden`} gelöscht. Gebuchte Fenster bleiben.`}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() =>
                    router.delete(url, {
                        ...options,
                        data: { slots: shown },
                    })
                }
            />
        </>
    );
}

/** Fenster nur ansehen: gebucht (geändert wird der Termin des Kindes) oder nach Ablauf der Frist. */
export function SlotViewSheet({
    slot,
    changeHours,
    onClose,
}: {
    slot: Slot;
    changeHours: number;
    onClose: () => void;
}) {
    return (
        <InputWindow
            open
            onOpenChange={(next) => (next ? undefined : onClose())}
            title={slot.booked_by ?? 'Terminfenster'}
            size="md"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Schliessen
                    </Button>
                    {slot.booked_by ? (
                        <Link
                            href="/uebertritt/gespraeche"
                            className={buttonClasses()}
                        >
                            Gespräche planen
                        </Link>
                    ) : null}
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <SlotBadge look={slotState(slot, changeHours)} />
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
                    <dt className="text-muted-foreground">Datum</dt>
                    <dd>
                        {weekday(slot.date)}, {formatDate(slot.date)}
                    </dd>
                    <dt className="text-muted-foreground">Zeit</dt>
                    <dd className="tabular-nums">
                        {slot.time} bis{' '}
                        {clock(minutesOf(slot.time) + slot.duration)}
                    </dd>
                    <dt className="text-muted-foreground">Ort</dt>
                    <dd className="wrap-anywhere">
                        {slot.place ?? 'Nicht angegeben'}
                    </dd>
                </dl>
                {slot.booked_by ? (
                    <p className="text-sm">
                        Verschieben oder absagen können Sie den Termin unter
                        «Gespräche planen». Danach ist das Fenster wieder frei.
                    </p>
                ) : null}
            </div>
        </InputWindow>
    );
}
