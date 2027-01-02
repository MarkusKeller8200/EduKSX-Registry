import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { Mail } from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import { SaveButton } from '@/components/save-button';
import {
    hintsFor,
    isChanged,
    knownPlaces,
    nameOf,
    slotOf,
    storedDraft,
} from '@/lib/appointment-planning';
import type {
    Carry,
    Draft,
    PlanningCalendar,
    PlanningSlot,
    PlanningStudent,
} from '@/lib/appointment-planning';
import { FOCUS_RING } from '@/lib/focus';
import { timeRange } from '@/lib/teacher-calendar';
import { weekday } from '@/lib/schedule-items';
import { formatDate } from '@/types/shared';

/** Wert der Auswahl für das Fenster, in dem der Termin schon liegt */
const CURRENT = 'bisher';

const slotText = (slot: PlanningSlot): string =>
    [
        `${weekday(slot.date).slice(0, 2)} ${formatDate(slot.date)}, ${timeRange(slot)}`,
        slot.place,
        slot.released ? null : 'nicht freigegeben',
    ]
        .filter(Boolean)
        .join(' · ');

/**
 * Termin eines Kindes erfassen (#684): freies Terminfenster oder eigene Zeit, Ort, Hinweise auf Überschneidungen,
 * speichern und löschen. Gemeinsam für den Bearbeitungsbereich und die Formulare je Kind im Stil «Klassisch» (`inline`).
 */
export function AppointmentForm({
    student,
    draft: given,
    onDraft,
    carry,
    calendar,
    parents,
    inline = false,
    sent,
    busy,
    onSend,
    onFinish,
    onRefresh,
    onSaved,
    onDeleted,
    onCancel,
}: {
    student: PlanningStudent;
    /** null: noch nichts geändert */
    draft: Draft | null;
    onDraft: (draft: Draft | null) => void;
    carry: Carry;
    calendar: PlanningCalendar;
    /** Elternzugang eingeschaltet */
    parents: boolean;
    inline?: boolean;
    /** Zuletzt wurde dieser Termin gesendet: Fehler gehören zu diesem Kind */
    sent: boolean;
    /** Eine Anfrage läuft, auch für ein anderes Kind */
    busy: boolean;
    onSend: () => void;
    onFinish: () => void;
    /** Eingaben zugunsten des neuen Stands verworfen */
    onRefresh: () => void;
    /** mit den neuen Angaben der Klasse */
    onSaved: (draft: Draft, students: PlanningStudent[]) => void;
    onDeleted?: () => void;
    onCancel?: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const placesId = useId();
    const hintsId = useId();
    const [deleting, setDeleting] = useState(false);
    const shown = sent ? errors : {};
    const draft = given ?? storedDraft(student, carry);
    const chosen = slotOf(draft, calendar.slots);
    // zur gleichen Zeit ist nachträglich ein Fenster entstanden: Speichern belegt es
    const changed =
        isChanged(student, draft, carry) ||
        (chosen !== undefined && !student.in_slot);
    // Die Eltern oder ein anderes Fenster haben den Termin inzwischen geändert
    const stale =
        draft.lock_version !== student.lock_version ||
        draft.appointment_id !== student.appointment_id;
    // der Server gibt das Fenster nur bei anderem Beginn frei
    const unmoved = draft.date === student.date && draft.time === student.time;
    const hints = hintsFor(draft, student, calendar);
    const letters = student.letters;
    const url = `/uebertritt/gespraeche/${student.id}`;
    const general =
        (stale ? null : shown.lock_version) ??
        shown.appointment ??
        shown.student ??
        null;
    const set = (values: Partial<Draft>) => onDraft({ ...draft, ...values });
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: onSend,
        onFinish,
    };

    if (student.locked) {
        return (
            <p className="text-sm">
                {student.date
                    ? `Termin: ${formatDate(student.date)}, ${student.time} Uhr${student.place ? `, ${student.place}` : ''}.`
                    : 'Kein Termin geplant.'}{' '}
                Die Frist ist abgelaufen; der Termin ist nur noch lesbar.
            </p>
        );
    }

    return (
        <form
            noValidate
            className="flex flex-col gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                if (!changed || busy || stale) {
                    return;
                }
                router.put(
                    url,
                    {
                        lock_version: draft.lock_version,
                        appointment_id: draft.appointment_id,
                        place: draft.place,
                        ...(student.persons.length > 0 && !student.agreed_fixed
                            ? { agreed_with: draft.agreed_with || null }
                            : {}),
                        ...(chosen
                            ? { slot: chosen.id }
                            : {
                                  date: draft.date,
                                  time: draft.time,
                                  duration: draft.duration,
                              }),
                    },
                    {
                        ...options,
                        onSuccess: (page) => {
                            onDraft(null);
                            onSaved(
                                draft,
                                page.props.students as PlanningStudent[],
                            );
                        },
                    },
                );
            }}
        >
            {general ? (
                <Alert variant="destructive" announce>
                    {general}
                </Alert>
            ) : null}
            {stale ? (
                <Alert
                    variant="warning"
                    announce
                    title="Der Termin wurde inzwischen geändert"
                >
                    <p>
                        {student.date
                            ? `Neuer Stand: ${formatDate(student.date)}, ${student.time} Uhr${student.booked_online ? ', von den Eltern gebucht' : ''}.`
                            : 'Der Termin wurde gelöscht.'}{' '}
                        Ihre Eingaben sind nicht gespeichert.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="mt-2"
                        onClick={() => {
                            onDraft(null);
                            onRefresh();
                        }}
                    >
                        Neuen Stand übernehmen
                    </Button>
                </Alert>
            ) : null}
            {student.waived ? (
                <Alert variant="warning">
                    Die Eltern verzichten auf einen Termin.
                </Alert>
            ) : null}
            {student.waiver_open.length > 0 ? (
                <Alert variant="warning" title="Verzicht klären">
                    {student.waiver_open.join(' und ')}{' '}
                    {student.waiver_open.length > 1 ? 'haben' : 'hat'} auf einen
                    Termin verzichtet. Bitte klären Sie das nur mit dieser
                    Person.
                </Alert>
            ) : null}
            {student.booked_online ? (
                <Alert variant="info" title="Von den Eltern gebucht">
                    Ändern oder löschen Sie den Termin, erhalten die Eltern
                    keine automatische Nachricht.
                </Alert>
            ) : null}
            {calendar.slots.length > 0 ? (
                <Field
                    label="Freies Terminfenster"
                    error={shown.slot}
                    hint={
                        chosen
                            ? 'Nach dem Speichern ist das Fenster vergeben.'
                            : student.in_slot && !unmoved
                              ? 'Nach dem Speichern ist das bisherige Fenster wieder frei.'
                              : undefined
                    }
                >
                    <NativeSelect
                        disabled={busy}
                        value={
                            chosen?.id ??
                            (student.in_slot && unmoved ? CURRENT : '')
                        }
                        onChange={(e) => {
                            if (e.target.value === CURRENT) {
                                set({
                                    date: student.date ?? '',
                                    time: student.time ?? '',
                                    duration: String(student.duration),
                                });

                                return;
                            }
                            const slot = calendar.slots.find(
                                (s) => s.id === e.target.value,
                            );
                            set(
                                slot
                                    ? {
                                          date: slot.date,
                                          time: slot.time,
                                          duration: String(slot.duration),
                                          place: slot.place ?? draft.place,
                                      }
                                    : { date: '', time: '' },
                            );
                        }}
                    >
                        <option value="">Eigene Zeit eintragen</option>
                        {student.in_slot && student.date && student.time ? (
                            <option value={CURRENT}>
                                {`Bisheriges Fenster: ${weekday(student.date).slice(0, 2)} ${formatDate(student.date)}, ${timeRange({ date: student.date, time: student.time, duration: student.duration })}`}
                            </option>
                        ) : null}
                        {calendar.slots.map((slot) => (
                            <option key={slot.id} value={slot.id}>
                                {slotText(slot)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : shown.slot ? (
                <Alert variant="destructive" announce>
                    {shown.slot}
                </Alert>
            ) : null}
            <fieldset
                disabled={busy}
                className={cn(
                    'grid items-start gap-x-3 gap-y-4',
                    inline
                        ? 'sm:grid-cols-2 lg:grid-cols-[11rem_8rem_7rem_minmax(0,1fr)]'
                        : 'grid-cols-2 sm:grid-cols-[minmax(0,1.35fr)_minmax(0,1.1fr)_minmax(0,0.95fr)]',
                )}
            >
                <div
                    className={inline ? undefined : 'col-span-2 sm:col-span-1'}
                >
                    <Field label="Datum" error={shown.date}>
                        <Input
                            type="date"
                            value={draft.date}
                            onChange={(e) => set({ date: e.target.value })}
                        />
                    </Field>
                </div>
                <Field label="Zeit" error={shown.time}>
                    <Input
                        type="time"
                        value={draft.time}
                        onChange={(e) => set({ time: e.target.value })}
                    />
                </Field>
                <Field label="Dauer (Min.)" error={shown.duration}>
                    <Input
                        type="number"
                        min={5}
                        max={240}
                        value={draft.duration}
                        onChange={(e) => set({ duration: e.target.value })}
                    />
                </Field>
                <div className={inline ? undefined : 'col-span-full'}>
                    <Field
                        label="Ort"
                        hint={
                            parents
                                ? 'Schulhaus und Zimmer, keine Namen oder Angaben zum Kind. Die Eltern sehen den Ort.'
                                : 'Schulhaus und Zimmer, keine Namen oder Angaben zum Kind.'
                        }
                        error={shown.place}
                    >
                        <Input
                            value={draft.place}
                            maxLength={200}
                            list={placesId}
                            autoComplete="off"
                            onChange={(e) => set({ place: e.target.value })}
                        />
                    </Field>
                    <datalist id={placesId}>
                        {knownPlaces(calendar).map((place) => (
                            <option key={place} value={place} />
                        ))}
                    </datalist>
                </div>
                {student.persons.length > 0 ? (
                    <div className={inline ? undefined : 'col-span-full'}>
                        <AgreedWith
                            student={student}
                            value={draft.agreed_with}
                            error={shown.agreed_with}
                            onChange={(agreed_with) => set({ agreed_with })}
                        />
                    </div>
                ) : null}
            </fieldset>
            <div role="status" id={hintsId} className="empty:hidden">
                {hints.length > 0 ? (
                    <Alert variant="warning" title="Bitte prüfen">
                        <ul className="list-disc pl-5">
                            {hints.map((hint) => (
                                <li key={hint}>{hint}</li>
                            ))}
                        </ul>
                    </Alert>
                ) : null}
            </div>
            {/* «Klassisch» zeigt den Brief als Kennzeichen beim Kind */}
            {parents && letters > 0 && !inline ? (
                <LetterNote student={student} letters={letters} />
            ) : null}
            <ButtonRow className="max-sm:flex-col sm:w-fit">
                <SaveButton
                    changed={changed}
                    loading={busy && sent}
                    disabled={stale || (busy && !sent)}
                    aria-label={`Termin speichern, ${nameOf(student)}`}
                    aria-describedby={hints.length > 0 ? hintsId : undefined}
                >
                    Speichern
                </SaveButton>
                {student.lock_version > 0 ? (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        aria-label={`Termin löschen, ${nameOf(student)}`}
                        onClick={() => setDeleting(true)}
                    >
                        Löschen
                    </Button>
                ) : null}
                {onCancel ? (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={onCancel}
                    >
                        Abbrechen
                    </Button>
                ) : null}
            </ButtonRow>
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Termin löschen?"
                description={[
                    `Der Termin von ${nameOf(student)} wird gelöscht.`,
                    student.in_slot ? 'Das Terminfenster ist wieder frei.' : '',
                    given !== null && changed
                        ? 'Ihre Eingaben gehen dabei verloren.'
                        : '',
                    parents
                        ? 'Die Eltern erhalten keine automatische Nachricht.'
                        : '',
                ]
                    .filter(Boolean)
                    .join(' ')}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    setDeleting(false);
                    router.delete(url, {
                        data: {
                            lock_version: student.lock_version,
                            appointment_id: student.appointment_id,
                        },
                        ...options,
                        onSuccess: () => {
                            onDraft(null);
                            onDeleted?.();
                        },
                    });
                }}
            />
        </form>
    );
}

/** Mit wem der Termin vereinbart ist (#1074). Immer gezeigt: Ob Angaben geschützt sind, ist hier nicht erkennbar. */
function AgreedWith({
    student,
    value,
    error,
    onChange,
}: {
    student: PlanningStudent;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field
            label="Termin vereinbart mit"
            hint={
                student.agreed_fixed
                    ? 'Diese Person hat online gebucht.'
                    : 'Sind Kontaktangaben geschützt, sieht nur diese Person den Termin online und erhält die Bestätigung. Ohne Angabe sieht ihn dann niemand.'
            }
            error={error}
        >
            <NativeSelect
                value={value}
                disabled={student.agreed_fixed}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Keine Angabe</option>
                {student.persons.map((person) => (
                    <option key={person.id} value={person.id}>
                        {person.name}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}

function LetterNote({
    student,
    letters,
}: {
    student: PlanningStudent;
    letters: number;
}) {
    return (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-value-amber-soft px-3 py-2 text-sm text-value-amber-foreground">
            <Mail className="size-5 shrink-0" aria-hidden />
            <p className="min-w-0 flex-1 basis-40">
                <strong className="block">Brief erforderlich</strong>
                {student.mailable === 0
                    ? 'Keine bestätigte E-Mail-Adresse.'
                    : letters === 1
                      ? '1 Person ohne bestätigte E-Mail-Adresse.'
                      : `${letters} Personen ohne bestätigte E-Mail-Adresse.`}
            </p>
            <Link
                href="/uebertritt/eltern"
                className={cn(
                    'inline-flex min-h-8 items-center rounded-sm font-semibold underline underline-offset-4',
                    FOCUS_RING,
                )}
            >
                Zur Elterninfo
            </Link>
        </div>
    );
}
