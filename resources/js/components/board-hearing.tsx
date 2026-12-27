import { router, useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Dialog, Field, Input } from '@eduksx/ui';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

/** Anhörungstermin vor der Schulpflege (#203, U45); nur mit board_write und «Zuteilung lesen» vom Server. */
export type Hearing = {
    lock_version: number;
    date: string;
    time: string;
    place: string | null;
    school_head_name: string;
    school_head_email: string;
    secondary_teacher_name: string | null;
    secondary_teacher_email: string | null;
    notified_at: string | null;
    changed_since_notice: boolean;
};

export type HearingDefaults = {
    school_head_name: string;
    school_head_email: string;
    secondary_teacher_name: string;
    secondary_teacher_email: string;
};

export type HearingCase = {
    id: string;
    name: string;
    hearing?: Hearing | null;
    hearing_open?: boolean;
    hearing_defaults?: HearingDefaults | null;
    /** Angaben zum Kind, wie sie in der Einladung stehen */
    class?: string;
    mail_child?: string;
    mail_school?: string;
};

/** Termin als Text: «12.05.2027, 17:00 Uhr, Ort». */
export function hearingLabel(hearing: Hearing | null | undefined): string {
    if (!hearing) {
        return 'Kein Termin';
    }
    const when = `${formatDate(hearing.date)}, ${hearing.time} Uhr`;

    return hearing.place ? `${when}, ${hearing.place}` : when;
}

/** Stand der Einladung als Text (nicht nur Farbe). */
export function hearingNoticeState(
    hearing: Hearing | null | undefined,
): string {
    if (!hearing) {
        return '';
    }
    if (!hearing.notified_at) {
        return 'Noch nicht eingeladen';
    }
    const sent = `Eingeladen am ${formatDate(hearing.notified_at)}`;

    return hearing.changed_since_notice
        ? `${sent}, Termin seither geändert`
        : sent;
}

/** Termin erfassen bzw. ändern: Datum, Zeit, Ort, Schulleitung und Lehrperson Sek. */
export function HearingDialog({
    row,
    onClose,
}: {
    row: HearingCase | null;
    onClose: () => void;
}) {
    const hearing = row?.hearing ?? null;
    const defaults = row?.hearing_defaults ?? null;
    const form = useForm({
        lock_version: hearing?.lock_version ?? 0,
        date: hearing?.date ?? '',
        time: hearing?.time ?? '',
        place: hearing?.place ?? '',
        school_head_name:
            hearing?.school_head_name ?? defaults?.school_head_name ?? '',
        school_head_email:
            hearing?.school_head_email ?? defaults?.school_head_email ?? '',
        secondary_teacher_name:
            hearing?.secondary_teacher_name ??
            defaults?.secondary_teacher_name ??
            '',
        secondary_teacher_email:
            hearing?.secondary_teacher_email ??
            defaults?.secondary_teacher_email ??
            '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    // Vorbelegte Personen gelten erst mit dem Speichern: fehlt eine beim erfassten Termin, zählt das als Änderung
    const changed =
        hearing === null
            ? form.isDirty
            : hasChanges(form.data, {
                  date: hearing.date,
                  time: hearing.time,
                  place: hearing.place,
                  school_head_name: hearing.school_head_name,
                  school_head_email: hearing.school_head_email,
                  secondary_teacher_name: hearing.secondary_teacher_name,
                  secondary_teacher_email: hearing.secondary_teacher_email,
              });

    return (
        <Dialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Anhörungstermin: ${row?.name ?? ''}`}
            description="Gespräch mit den Eltern vor dem Entscheid der Schulpflege. Die Einladung an die Sekundarschule senden Sie danach in der Liste; die Eltern erhalten keine E-Mail."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={changed}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/kinder/${row?.id}/anhoerung`,
                                {
                                    onSuccess: onClose,
                                    preserveScroll: true,
                                },
                            )
                        }
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.lock_version || errors.hearing ? (
                    <Alert variant="destructive" announce>
                        {errors.lock_version ?? errors.hearing}
                    </Alert>
                ) : null}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Datum" error={form.errors.date} required>
                        <Input
                            type="date"
                            value={form.data.date}
                            onChange={(e) =>
                                form.setData('date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Zeit" error={form.errors.time} required>
                        <Input
                            type="time"
                            value={form.data.time}
                            onChange={(e) =>
                                form.setData('time', e.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field
                    label="Ort"
                    hint="Nur Schulhaus und Raum, keine Angaben zum Kind oder zum Verfahren."
                    error={form.errors.place}
                >
                    <Input
                        maxLength={200}
                        value={form.data.place}
                        onChange={(e) => form.setData('place', e.target.value)}
                    />
                </Field>
                <Field
                    label="Schulleitung Sekundarschule"
                    error={form.errors.school_head_name}
                    required
                >
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.school_head_name}
                        onChange={(e) =>
                            form.setData('school_head_name', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="E-Mail-Adresse Schulleitung"
                    hint="Nur Adressen der Schule."
                    error={form.errors.school_head_email}
                    required
                >
                    <Input
                        type="email"
                        maxLength={254}
                        autoComplete="off"
                        value={form.data.school_head_email}
                        onChange={(e) =>
                            form.setData('school_head_email', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Lehrperson Sekundarschule (freiwillig)"
                    error={form.errors.secondary_teacher_name}
                >
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.secondary_teacher_name}
                        onChange={(e) =>
                            form.setData(
                                'secondary_teacher_name',
                                e.target.value,
                            )
                        }
                    />
                </Field>
                <Field
                    label="E-Mail-Adresse Lehrperson"
                    hint="Nur Adressen der Schule."
                    error={form.errors.secondary_teacher_email}
                >
                    <Input
                        type="email"
                        maxLength={254}
                        autoComplete="off"
                        value={form.data.secondary_teacher_email}
                        onChange={(e) =>
                            form.setData(
                                'secondary_teacher_email',
                                e.target.value,
                            )
                        }
                    />
                </Field>
            </div>
        </Dialog>
    );
}

/** Rückfrage vor dem Senden der Einladung (ohne Link, nicht an die Eltern). */
export function HearingInviteDialog({
    row,
    onClose,
    onError,
}: {
    row: HearingCase | null;
    onClose: () => void;
    /** Meldung des Servers, wenn die Aktion nicht ging */
    onError?: (message: string) => void;
}) {
    const hearing = row?.hearing ?? null;
    const names = [hearing?.school_head_name, hearing?.secondary_teacher_name]
        .filter((n): n is string => Boolean(n))
        .join(' und ');

    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                hearing?.notified_at ? 'Erneut einladen?' : 'Einladung senden?'
            }
            description={`Eine E-Mail ohne Link mit dem Termin geht an ${names}. Das Kind erscheint darin nur mit Vornamen und Initiale. Die Eltern erhalten keine E-Mail.`}
            confirmLabel="Senden"
            onConfirm={() => {
                if (row) {
                    router.post(
                        `/verwaltung/kinder/${row.id}/anhoerung/einladung`,
                        {},
                        {
                            preserveScroll: true,
                            onError: (errors) =>
                                onError?.(Object.values(errors)[0] ?? ''),
                        },
                    );
                }
                onClose();
            }}
        >
            {hearing && row?.mail_child ? (
                <dl className="grid grid-cols-1 gap-x-6 gap-y-2 rounded-lg border border-border p-4 text-sm sm:grid-cols-[max-content_1fr] [&_dd]:wrap-anywhere [&_dt]:font-medium">
                    <dt>An</dt>
                    <dd>
                        {[
                            hearing.school_head_email,
                            hearing.secondary_teacher_email,
                        ]
                            .filter(Boolean)
                            .join(', ')}
                    </dd>
                    <dt>Kind</dt>
                    <dd>{`${row.mail_child}, Klasse ${row.class}, ${row.mail_school}`}</dd>
                    <dt>Termin</dt>
                    <dd>{`${formatDate(hearing.date)}, ${hearing.time} Uhr`}</dd>
                    <dt>Ort</dt>
                    <dd>{hearing.place ?? 'wird noch mitgeteilt'}</dd>
                    <dt>Teilnehmende</dt>
                    <dd>{names}</dd>
                </dl>
            ) : null}
        </AlertDialog>
    );
}

/** Rückfrage vor dem Löschen des Termins. */
export function HearingDeleteDialog({
    row,
    onClose,
    onError,
}: {
    row: HearingCase | null;
    onClose: () => void;
    /** Meldung des Servers, wenn die Aktion nicht ging */
    onError?: (message: string) => void;
}) {
    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title="Anhörungstermin löschen?"
            description={
                row?.hearing?.notified_at
                    ? `Der Termin für ${row.name} wird endgültig gelöscht. Die Anwendung benachrichtigt niemanden. Bereits eingeladene Personen bitte selbst informieren.`
                    : `Der Termin für ${row?.name ?? ''} wird endgültig gelöscht.`
            }
            confirmLabel="Löschen"
            tone="destructive"
            onConfirm={() => {
                if (row?.hearing) {
                    router.delete(
                        `/verwaltung/kinder/${row.id}/anhoerung?lock_version=${row.hearing.lock_version}`,
                        {
                            preserveScroll: true,
                            onError: (errors) =>
                                onError?.(Object.values(errors)[0] ?? ''),
                        },
                    );
                }
                onClose();
            }}
        />
    );
}
