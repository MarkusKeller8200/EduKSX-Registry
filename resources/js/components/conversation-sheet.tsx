import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Badge, Button, Field, Input } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { CategoryBadge } from '@/components/category-badge';
import { InputWindow } from '@/components/input-window';
import { TextLink } from '@/components/text-link';
import { getJson } from '@/lib/post-json';
import { weekday } from '@/lib/schedule-items';
import {
    STATUS,
    isConversation,
    slotLabel,
    timeRange,
} from '@/lib/teacher-calendar';
import type { Conversation, FreeSlot } from '@/lib/teacher-calendar';
import { formatDate } from '@/types/shared';

const PLANNING = '/uebertritt/gespraeche';

/**
 * Gespräch oder freies Fenster im Detail (#676): Kind, Erziehungsberechtigte, Zeit, Ort, Bestätigung, verschieben und
 * absagen. Die Namen der Erziehungsberechtigten lädt das Fenster erst beim Öffnen (Auflage 1816). Im Präsentationsmodus
 * bleiben Datum, Zeit und Dauer (Auflage 1817).
 */
export function ConversationSheet({
    entry,
    presentation,
    parents,
    open,
    onClose,
    onMoved,
    onCancelled,
}: {
    entry: Conversation | FreeSlot;
    presentation: boolean;
    /** Elternzugang eingeschaltet */
    parents: boolean;
    open: boolean;
    onClose: () => void;
    /** neues Datum nach dem Verschieben */
    onMoved: (date: string) => void;
    onCancelled: () => void;
}) {
    const [moving, setMoving] = useState(false);
    const [asking, setAsking] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string>();
    const conversation = isConversation(entry) ? entry : null;
    const editable =
        conversation !== null && !conversation.locked && !presentation;
    const url = `${PLANNING}/${conversation?.student_id}`;

    const cancel = () => {
        setAsking(false);
        router.delete(url, {
            data: {
                lock_version: conversation?.lock_version,
                appointment_id: conversation?.appointment_id,
            },
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setSaving(true);
                setError(undefined);
            },
            onFinish: () => setSaving(false),
            onError: (errors) => setError(Object.values(errors)[0]),
            onSuccess: onCancelled,
        });
    };

    return (
        <>
            <InputWindow
                open={open}
                onOpenChange={(next) => (next ? undefined : onClose())}
                title={
                    conversation === null
                        ? slotLabel(entry as FreeSlot)
                        : presentation
                          ? 'Gespräch'
                          : conversation.name
                }
                size="lg"
                footer={
                    <Button variant="outline" onClick={onClose}>
                        Schliessen
                    </Button>
                }
            >
                <div className="flex flex-col gap-5">
                    <div className="flex flex-wrap gap-2">
                        <CategoryBadge
                            category={
                                conversation === null ? 'fenster' : 'gespraech'
                            }
                        />
                        {conversation?.status && !presentation ? (
                            <Badge
                                variant={STATUS[conversation.status].variant}
                            >
                                {STATUS[conversation.status].label}
                            </Badge>
                        ) : null}
                    </div>
                    {entry.conflicts.length > 0 ? (
                        <Alert variant="warning" title="Bitte prüfen">
                            <ul className="list-disc pl-5">
                                {entry.conflicts.map((conflict) => (
                                    <li key={conflict}>{conflict}</li>
                                ))}
                            </ul>
                            <p className="mt-1">
                                Nur ein Hinweis: Führen mehrere Lehrpersonen
                                Gespräche, kann das gewollt sein.
                            </p>
                        </Alert>
                    ) : null}
                    <dl className="flex flex-col gap-4">
                        {conversation !== null && !presentation ? (
                            <>
                                {conversation.second ? (
                                    <Entry label="Gespräch">
                                        Zweites Gespräch
                                    </Entry>
                                ) : null}
                                <Entry label="Erziehungsberechtigte">
                                    <Guardians
                                        studentId={conversation.student_id}
                                    />
                                </Entry>
                            </>
                        ) : null}
                        <Entry label="Datum">
                            {weekday(entry.date)}, {formatDate(entry.date)}
                        </Entry>
                        <Entry label="Uhrzeit">
                            {timeRange(entry)} Uhr ({entry.duration} Minuten)
                        </Entry>
                        {presentation ? null : (
                            <Entry label="Ort">
                                {entry.place ?? 'Noch kein Ort eingetragen'}
                            </Entry>
                        )}
                    </dl>
                    {error ? (
                        <Alert variant="destructive" announce>
                            {error}
                        </Alert>
                    ) : null}
                    {conversation === null ? (
                        <TextLink href="/uebertritt/terminfenster">
                            Terminfenster verwalten
                        </TextLink>
                    ) : presentation ? null : (
                        <>
                            {editable && moving ? (
                                <MoveForm
                                    url={url}
                                    conversation={conversation}
                                    parents={parents}
                                    onCancel={() => setMoving(false)}
                                    onSaved={(date) => {
                                        setMoving(false);
                                        onMoved(date);
                                    }}
                                />
                            ) : editable ? (
                                <ButtonRow className="sm:w-fit">
                                    <Button
                                        variant="outline"
                                        disabled={saving}
                                        onClick={() => setMoving(true)}
                                    >
                                        Termin ändern …
                                    </Button>
                                    <Button
                                        variant="outline"
                                        loading={saving}
                                        onClick={() => setAsking(true)}
                                    >
                                        Termin absagen …
                                    </Button>
                                </ButtonRow>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {conversation.second
                                        ? 'Diesen Termin ändern Sie auf der Seite des Kindes.'
                                        : 'Die Frist ist abgelaufen oder die Einschulung abgeschlossen. Der Termin ist nur noch lesbar.'}
                                </p>
                            )}
                            <TextLink
                                href={`/uebertritt/kinder/${conversation.student_id}`}
                            >
                                Zuteilungsformular öffnen
                            </TextLink>
                        </>
                    )}
                </div>
            </InputWindow>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="Termin absagen?"
                description={
                    `Der Termin wird gelöscht. ${conversation?.in_slot ? 'Das belegte Fenster wird wieder frei. ' : ''}` +
                    'Die Eltern erhalten keine Nachricht. Bitte informieren Sie sie selbst.'
                }
                confirmLabel="Absagen"
                tone="destructive"
                onConfirm={cancel}
            />
        </>
    );
}

function MoveForm({
    url,
    conversation,
    parents,
    onCancel,
    onSaved,
}: {
    url: string;
    conversation: Conversation;
    parents: boolean;
    onCancel: () => void;
    onSaved: (date: string) => void;
}) {
    const [data, setData] = useState({
        date: conversation.date,
        time: conversation.time,
        duration: String(conversation.duration),
        place: conversation.place ?? '',
    });
    // Stand beim Öffnen: Nach «inzwischen geändert» überschreibt ein zweites Speichern nichts
    const [version] = useState({
        lock_version: conversation.lock_version,
        appointment_id: conversation.appointment_id,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const field = (name: keyof typeof data) => ({
        value: data[name],
        onChange: (e: { target: { value: string } }) =>
            setData({ ...data, [name]: e.target.value }),
    });
    const general = errors.lock_version ?? errors.appointment ?? errors.student;

    return (
        <form
            aria-label="Termin ändern"
            className="flex flex-col gap-4 rounded-lg border border-border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                router.put(
                    url,
                    { ...data, ...version },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setSaving(true),
                        onFinish: () => setSaving(false),
                        onError: setErrors,
                        onSuccess: () => onSaved(data.date),
                    },
                );
            }}
        >
            {general ? (
                <Alert variant="destructive" announce>
                    {general}
                </Alert>
            ) : null}
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label="Datum" error={errors.date}>
                    <Input type="date" required {...field('date')} />
                </Field>
                <Field label="Zeit" error={errors.time}>
                    <Input type="time" required {...field('time')} />
                </Field>
                <Field label="Dauer (Minuten)" error={errors.duration}>
                    <Input
                        type="number"
                        required
                        min={5}
                        max={240}
                        {...field('duration')}
                    />
                </Field>
            </div>
            <Field
                label="Ort"
                hint={`Keine Namen oder Angaben zum Kind.${parents ? ' Die Eltern sehen den Ort.' : ''}`}
                error={errors.place}
            >
                <Input maxLength={200} {...field('place')} />
            </Field>
            <p className="text-sm">
                {conversation.in_slot
                    ? 'Bei neuem Datum oder neuer Zeit wird das belegte Fenster wieder frei. '
                    : ''}
                Die Eltern erhalten keine Nachricht.{' '}
                {parents
                    ? 'Die neue Bestätigung senden Sie unter «Gespräche planen».'
                    : 'Bitte informieren Sie sie selbst.'}
            </p>
            <ButtonRow className="sm:w-fit">
                <Button type="button" variant="outline" onClick={onCancel}>
                    Abbrechen
                </Button>
                <Button type="submit" loading={saving}>
                    Speichern
                </Button>
            </ButtonRow>
        </form>
    );
}

function Guardians({ studentId }: { studentId: string }) {
    const [names, setNames] = useState<string[] | null | undefined>();

    useEffect(() => {
        let current = true;
        void getJson<{ guardians: string[] }>(
            `${PLANNING}/${studentId}/personen`,
        ).then((data) => {
            if (current) {
                setNames(data?.guardians ?? null);
            }
        });

        return () => {
            current = false;
        };
    }, [studentId]);

    return (
        <span aria-live="polite">
            {names === undefined
                ? 'Wird geladen …'
                : names === null
                  ? 'Die Namen lassen sich gerade nicht laden.'
                  : names.length === 0
                    ? 'Keine Angaben'
                    : names.join(', ')}
        </span>
    );
}

function Entry({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="wrap-anywhere">{children}</dd>
        </div>
    );
}
