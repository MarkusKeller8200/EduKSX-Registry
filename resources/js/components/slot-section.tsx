import { router, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageSection, SectionNote, TablePanel } from '@/components/page-layout';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

/** Zeitfenster für Eltern (#227 E4) */
export type Slot = {
    id: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
    released: boolean;
    booked_by: string | null;
    lock_version: number;
};

export type Slots = { items: Slot[]; locked: boolean } | null;

/** Fehler eines eigenen Fehlerbeutels (Inertia errorBag), sonst leer. */
function bag(
    errors: Record<string, string | Record<string, string>>,
    name: string,
): Record<string, string> {
    const value = errors[name];

    return typeof value === 'object' && value !== null ? value : {};
}

/**
 * Zeitfenster für Eltern (#227, Paket E4; Seite «Terminfenster» #289): Serie anlegen (Datum, erste Zeit, Dauer, Anzahl,
 * Ort), freigeben, freie Fenster ändern oder löschen. Gebuchte Fenster zeigen das Kind (nur eigene Klasse); ändern bzw.
 * löschen lässt sich dann nur der Termin unter «Gespräche planen». Eltern sehen nur freie Fenster ohne Namen. «Serie anlegen» und «Fenster ändern» haben je einen eigenen Fehlerbeutel (`slots`,
 * `slotEdit`): Fehler erscheinen nur im betroffenen Formular, nicht bei den Terminen der Kinder.
 */
export default function SlotSection({
    slots,
    number,
}: {
    slots: NonNullable<Slots>;
    number?: number;
}) {
    const { errors } = usePage<{
        errors: Record<string, string | Record<string, string>>;
    }>().props;
    const seriesErrors = bag(errors, 'slots');
    const editErrors = bag(errors, 'slotEdit');
    const general = typeof errors.slot === 'string' ? errors.slot : null;
    const [busy, setBusy] = useState<'series' | 'edit' | 'release' | null>(
        null,
    );
    const [series, setSeries] = useState({
        date: '',
        time: '',
        duration: '20',
        count: '6',
        place: '',
    });
    const [editing, setEditing] = useState<Slot | null>(null);
    const [edit, setEdit] = useState({
        date: '',
        time: '',
        duration: '',
        place: '',
    });
    const [deleting, setDeleting] = useState<Slot | null>(null);
    const unreleased = slots.items.filter((s) => !s.released).length;
    const options = { preserveScroll: true };
    const saveEdit = () => {
        if (!editing) {
            return;
        }
        router.put(
            `/uebertritt/gespraeche/fenster/${editing.id}`,
            { ...edit, lock_version: editing.lock_version },
            {
                ...options,
                errorBag: 'slotEdit',
                onStart: () => setBusy('edit'),
                onFinish: () => setBusy(null),
                onSuccess: () => setEditing(null),
            },
        );
    };

    return (
        <PageSection
            number={number}
            title="Liste der Fenster"
            panel={false}
            description={
                <>
                    <p>
                        Alle Fenster mit Anzahl. Hier legen Sie auch mehrere
                        Fenster auf einmal an, ändern oder löschen sie und geben
                        sie frei. Die Eltern wählen im Elternzugang ein freies
                        Fenster; der Termin erscheint dann unter «Gespräche
                        planen».
                    </p>
                    <SectionNote>
                        Eltern sehen nur freie Fenster, ohne Namen. Online
                        ändern oder absagen können sie bis 48 Stunden vorher.
                        Löschen Sie den Termin eines Kindes, ist sein Fenster
                        wieder frei.
                    </SectionNote>
                </>
            }
        >
            {general ? (
                <p role="alert" className="text-sm text-destructive">
                    {general}
                </p>
            ) : null}
            {slots.locked ? (
                <p className="text-sm">
                    Die Frist ist abgelaufen; die Fenster sind nur noch lesbar.
                </p>
            ) : (
                <form
                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/uebertritt/gespraeche/fenster', series, {
                            ...options,
                            errorBag: 'slots',
                            onStart: () => setBusy('series'),
                            onFinish: () => setBusy(null),
                            onSuccess: () =>
                                setSeries({ ...series, date: '', time: '' }),
                        });
                    }}
                >
                    <h3 className="font-semibold">Serie anlegen</h3>
                    {seriesErrors.slot ? (
                        <p role="alert" className="text-sm text-destructive">
                            {seriesErrors.slot}
                        </p>
                    ) : null}
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label="Datum" error={seriesErrors.date} required>
                            <Input
                                type="date"
                                value={series.date}
                                onChange={(e) =>
                                    setSeries({
                                        ...series,
                                        date: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Erste Zeit"
                            error={seriesErrors.time}
                            required
                        >
                            <Input
                                type="time"
                                value={series.time}
                                onChange={(e) =>
                                    setSeries({
                                        ...series,
                                        time: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Dauer (Minuten)"
                            error={seriesErrors.duration}
                            required
                        >
                            <Input
                                type="number"
                                min={5}
                                max={240}
                                value={series.duration}
                                onChange={(e) =>
                                    setSeries({
                                        ...series,
                                        duration: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Anzahl"
                            error={seriesErrors.count}
                            required
                        >
                            <Input
                                type="number"
                                min={1}
                                max={30}
                                value={series.count}
                                onChange={(e) =>
                                    setSeries({
                                        ...series,
                                        count: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <Field
                        label="Ort"
                        hint="Zum Beispiel Schulhaus und Zimmer. Keine Namen oder Angaben zum Kind. Die Eltern sehen den Ort im Elternzugang, in der Terminbestätigung und in der Kalenderdatei. Höchstens 200 Zeichen."
                        error={seriesErrors.place}
                    >
                        <Input
                            value={series.place}
                            maxLength={200}
                            onChange={(e) =>
                                setSeries({ ...series, place: e.target.value })
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            loading={busy === 'series'}
                            disabled={busy !== null}
                        >
                            Fenster anlegen
                        </Button>
                        {unreleased > 0 ? (
                            <Button
                                type="button"
                                variant="outline"
                                loading={busy === 'release'}
                                disabled={busy !== null}
                                onClick={() =>
                                    router.post(
                                        '/uebertritt/gespraeche/fenster/freigeben',
                                        {},
                                        {
                                            ...options,
                                            onStart: () => setBusy('release'),
                                            onFinish: () => setBusy(null),
                                        },
                                    )
                                }
                            >
                                {unreleased === 1
                                    ? '1 Fenster freigeben'
                                    : `${unreleased} Fenster freigeben`}
                            </Button>
                        ) : null}
                    </div>
                </form>
            )}
            <TablePanel>
                <Table scrollLabel="Zeitfenster für Eltern">
                    <TableCaption>Zeitfenster für Eltern</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Datum</TableHead>
                            <TableHead scope="col">Zeit</TableHead>
                            <TableHead scope="col">Dauer</TableHead>
                            <TableHead scope="col">Ort</TableHead>
                            <TableHead scope="col">Stand</TableHead>
                            <TableHead scope="col">Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {slots.items.length === 0 ? (
                            <TableEmpty colSpan={6}>
                                Noch keine Zeitfenster.
                            </TableEmpty>
                        ) : (
                            slots.items.map((slot) => (
                                <TableRow key={slot.id}>
                                    <TableCell>
                                        {formatDate(slot.date)}
                                    </TableCell>
                                    <TableCell>{slot.time} Uhr</TableCell>
                                    <TableCell>{slot.duration} Min.</TableCell>
                                    <TableCell>{slot.place ?? '–'}</TableCell>
                                    <TableCell>
                                        {slot.booked_by ? (
                                            <Badge variant="success">
                                                gebucht: {slot.booked_by}
                                            </Badge>
                                        ) : slot.released ? (
                                            <Badge variant="outline">
                                                frei
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                nicht freigegeben
                                            </Badge>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {!slots.locked && !slot.booked_by ? (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Fenster ${formatDate(slot.date)}, ${slot.time} Uhr ändern`}
                                                    onClick={() => {
                                                        setEdit({
                                                            date: slot.date,
                                                            time: slot.time,
                                                            duration: String(
                                                                slot.duration,
                                                            ),
                                                            place:
                                                                slot.place ??
                                                                '',
                                                        });
                                                        setEditing(slot);
                                                    }}
                                                >
                                                    Ändern
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    aria-label={`Fenster ${formatDate(slot.date)}, ${slot.time} Uhr löschen`}
                                                    onClick={() =>
                                                        setDeleting(slot)
                                                    }
                                                >
                                                    Löschen
                                                </Button>
                                            </div>
                                        ) : null}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            <Dialog
                open={editing !== null}
                onOpenChange={(open) => (open ? null : setEditing(null))}
                title="Fenster ändern"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={
                                editing !== null &&
                                hasChanges(edit, {
                                    date: editing.date,
                                    time: editing.time,
                                    duration: editing.duration,
                                    place: editing.place,
                                })
                            }
                            type="submit"
                            form="fenster-aendern"
                            loading={busy === 'edit'}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <form
                    id="fenster-aendern"
                    className="grid gap-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        saveEdit();
                    }}
                >
                    {editErrors.slot ? (
                        <p
                            role="alert"
                            className="text-sm text-destructive sm:col-span-2"
                        >
                            {editErrors.slot}
                        </p>
                    ) : null}
                    <Field label="Datum" error={editErrors.date}>
                        <Input
                            type="date"
                            value={edit.date}
                            onChange={(e) =>
                                setEdit({ ...edit, date: e.target.value })
                            }
                        />
                    </Field>
                    <Field label="Zeit" error={editErrors.time}>
                        <Input
                            type="time"
                            value={edit.time}
                            onChange={(e) =>
                                setEdit({ ...edit, time: e.target.value })
                            }
                        />
                    </Field>
                    <Field label="Dauer (Minuten)" error={editErrors.duration}>
                        <Input
                            type="number"
                            min={5}
                            max={240}
                            value={edit.duration}
                            onChange={(e) =>
                                setEdit({ ...edit, duration: e.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label="Ort"
                        hint="Keine Namen oder Angaben zum Kind. Sichtbar im Elternzugang, in der Terminbestätigung und in der Kalenderdatei."
                        error={editErrors.place}
                    >
                        <Input
                            value={edit.place}
                            maxLength={200}
                            onChange={(e) =>
                                setEdit({ ...edit, place: e.target.value })
                            }
                        />
                    </Field>
                </form>
            </Dialog>
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => (open ? null : setDeleting(null))}
                title="Fenster löschen?"
                description={
                    deleting
                        ? `Das Fenster am ${formatDate(deleting.date)} um ${deleting.time} Uhr wird gelöscht.`
                        : ''
                }
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (deleting) {
                        router.delete(
                            `/uebertritt/gespraeche/fenster/${deleting.id}`,
                            options,
                        );
                    }
                    setDeleting(null);
                }}
            />
        </PageSection>
    );
}
