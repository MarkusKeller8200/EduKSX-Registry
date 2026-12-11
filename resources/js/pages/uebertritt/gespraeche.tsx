import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    PrintHeader,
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
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import TransitionLayout from '@/layouts/transition-layout';
import { formatDate } from '@/types/shared';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    /** Frist abgelaufen oder Einschulung abgeschlossen: nur lesen */
    locked: boolean;
    /** Datum (Y-m-d) und Zeit (H:i) in Europe/Zurich; null ohne Termin */
    date: string | null;
    time: string | null;
    place: string | null;
    /** 0 = noch kein Termin */
    lock_version: number;
    /** von den Eltern online gebucht (#227) */
    booked_online: boolean;
};

/** Zeitfenster für Eltern (#227 E4) */
type Slot = {
    id: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
    released: boolean;
    booked_by: string | null;
    lock_version: number;
};

type Slots = { items: Slot[]; locked: boolean } | null;

/** Termin als Text, z. B. «20.01.2027, 16:30 Uhr». */
function when(s: Student): string {
    return s.date ? `${formatDate(s.date)}, ${s.time ?? ''} Uhr` : '–';
}

/** Eintrag je Kind: Datum, Zeit, Ort; speichern bzw. löschen nur für dieses Kind. */
function AppointmentRow({
    student,
    active,
    onSubmit,
}: {
    student: Student;
    active: boolean;
    onSubmit: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const shown = active ? errors : {};
    const [date, setDate] = useState(student.date ?? '');
    const [time, setTime] = useState(student.time ?? '');
    const [place, setPlace] = useState(student.place ?? '');
    const [busy, setBusy] = useState(false);
    const name = `${student.given_name} ${student.family_name}`;
    const headingId = `kind-${student.id}`;
    const url = `/uebertritt/gespraeche/${student.id}`;
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const general =
        shown.lock_version ?? shown.appointment ?? shown.student ?? null;

    return (
        <li
            className="flex flex-col gap-3 rounded-md border p-4"
            aria-labelledby={headingId}
        >
            <h2 id={headingId} className="text-lg font-semibold">
                {name}
                {student.booked_online ? (
                    <Badge variant="outline" className="ml-2 align-middle">
                        von den Eltern gebucht
                    </Badge>
                ) : null}
            </h2>
            {general ? (
                <p role="alert" className="text-sm text-destructive">
                    {general}
                </p>
            ) : null}
            {student.locked ? (
                <p className="text-sm">
                    {student.date
                        ? `Termin: ${when(student)}${student.place ? `, ${student.place}` : ''}`
                        : 'Kein Termin geplant.'}{' '}
                    Die Frist ist abgelaufen; der Termin ist nur noch lesbar.
                </p>
            ) : (
                <form
                    className="flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        onSubmit();
                        router.put(
                            url,
                            {
                                lock_version: student.lock_version,
                                date,
                                time,
                                place,
                            },
                            options,
                        );
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-[max-content_max-content_1fr]">
                        <Field label="Datum" error={shown.date}>
                            <Input
                                type="date"
                                value={date}
                                onChange={(e) => setDate(e.target.value)}
                            />
                        </Field>
                        <Field label="Zeit" error={shown.time}>
                            <Input
                                type="time"
                                value={time}
                                onChange={(e) => setTime(e.target.value)}
                            />
                        </Field>
                        <Field
                            label="Ort"
                            hint="Zum Beispiel das Schulzimmer. Höchstens 200 Zeichen, nichts zum Inhalt des Gesprächs."
                            error={shown.place}
                        >
                            <Input
                                value={place}
                                maxLength={200}
                                onChange={(e) => setPlace(e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={busy}
                            aria-describedby={headingId}
                        >
                            Termin speichern
                        </Button>
                        {student.lock_version > 0 ? (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                aria-describedby={headingId}
                                onClick={() => {
                                    onSubmit();
                                    router.delete(url, {
                                        data: {
                                            lock_version: student.lock_version,
                                        },
                                        ...options,
                                    });
                                }}
                            >
                                Termin löschen
                            </Button>
                        ) : null}
                    </div>
                </form>
            )}
        </li>
    );
}

/**
 * Gespräche planen (#198, Paket Z3 aus #189): Termine der Zuteilungsgespräche (ZE1) mit Eltern und Kind für die
 * eigene Klasse, je Kind Datum, Zeit und Ort. Druckansicht als Terminliste (nur Name, Termin, Ort). Die Eltern
 * erhalten keine Nachricht aus der Registry (Auflage 605), ausser mit eingeschaltetem Elternzugang über die Seite
 * «Eltern» (#226); die Verwaltung Sek sieht nur die Anzahl.
 */
export default function Appointments({
    class: klass,
    students,
    slots,
}: {
    class: { name: string; school: string };
    students: Student[];
    slots: Slots;
}) {
    const [active, setActive] = useState<string | null>(null);
    // Elternzugang eingeschaltet (#224, #226): Einladungen über «Eltern», sonst kein Versand (Auflage 605)
    const parentAccess =
        usePage<{ parentAccess?: boolean }>().props.parentAccess === true;
    const planned = students.filter((s) => s.date !== null).length;
    const title = `Gespräche planen – Klasse ${klass.name}`;

    return (
        <TransitionLayout signedIn>
            <Head title={`${title} – Übertritt`} />
            <PrintHeader
                title={`Terminliste Zuteilungsgespräche – Klasse ${klass.name}, ${klass.school}`}
            />
            <div data-print="hide" className="flex flex-col gap-6">
                <PageBand
                    title={title}
                    back={{
                        href: '/uebertritt/klasse',
                        label: 'Zurück zur Klasse',
                    }}
                    badges={
                        <Badge
                            variant={
                                students.length > 0 &&
                                planned === students.length
                                    ? 'success'
                                    : 'secondary'
                            }
                        >
                            {planned} von {students.length} Gesprächen geplant
                        </Badge>
                    }
                    actions={
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            Terminliste drucken
                        </Button>
                    }
                />
                <PageSection
                    title="Termine"
                    description={
                        <p>
                            Planen Sie hier das Zuteilungsgespräch mit den
                            Eltern und dem Kind: Datum, Zeit und Ort. Der Termin
                            erscheint im Formular des Kindes im Schritt
                            «Gespräch».{' '}
                            {parentAccess
                                ? 'Einladungen an die Eltern senden Sie auf der Seite «Eltern».'
                                : 'Die Eltern laden Sie selbst ein; die Registry sendet ihnen keine Nachricht.'}
                        </p>
                    }
                    panel={false}
                >
                    {students.length === 0 ? (
                        <p>In dieser Klasse sind keine Kinder zu planen.</p>
                    ) : (
                        <ul className="flex flex-col gap-4">
                            {students.map((s) => (
                                <AppointmentRow
                                    // neuer Stand nach dem Speichern: Eingaben aus den Props übernehmen
                                    key={`${s.id}-${s.lock_version}`}
                                    student={s}
                                    active={active === s.id}
                                    onSubmit={() => setActive(s.id)}
                                />
                            ))}
                        </ul>
                    )}
                </PageSection>
                {slots ? <SlotSection slots={slots} /> : null}
            </div>
            <div data-print="only">
                <Table scrollLabel="Terminliste">
                    <TableCaption>{`Zuteilungsgespräche der Klasse ${klass.name}`}</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Name</TableHead>
                            <TableHead scope="col">Vorname</TableHead>
                            <TableHead scope="col">Termin</TableHead>
                            <TableHead scope="col">Ort</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {students.length === 0 ? (
                            <TableEmpty colSpan={4}>Keine Kinder.</TableEmpty>
                        ) : (
                            students.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>{s.family_name}</TableCell>
                                    <TableCell>{s.given_name}</TableCell>
                                    <TableCell>{when(s)}</TableCell>
                                    <TableCell>{s.place ?? '–'}</TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </div>
        </TransitionLayout>
    );
}

/**
 * Zeitfenster für Eltern (#227, Paket E4): Serie anlegen (Datum, erste Zeit, Dauer, Anzahl, Ort), freigeben, freie
 * Fenster ändern oder löschen. Gebuchte Fenster zeigen das Kind (nur eigene Klasse); ändern bzw. löschen lässt sich
 * dann nur der Termin oben. Eltern sehen nur freie Fenster ohne Namen.
 */
/** Fehler eines eigenen Fehlerbeutels (Inertia errorBag), sonst leer. */
function bag(
    errors: Record<string, string | Record<string, string>>,
    name: string,
): Record<string, string> {
    const value = errors[name];

    return typeof value === 'object' && value !== null ? value : {};
}

/**
 * Zeitfenster für Eltern (#227). «Serie anlegen» und «Fenster ändern» haben je einen eigenen Fehlerbeutel (`slots`,
 * `slotEdit`): Fehler erscheinen nur im betroffenen Formular, nicht bei den Terminen der Kinder.
 */
function SlotSection({ slots }: { slots: NonNullable<Slots> }) {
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
            title="Zeitfenster für Eltern"
            panel={false}
            description={
                <>
                    <p>
                        Legen Sie Zeitfenster an und geben Sie sie frei. Die
                        Eltern wählen im Elternzugang ein freies Fenster; der
                        Termin erscheint dann oben beim Kind.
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
                        hint="Zum Beispiel das Schulzimmer. Die Eltern sehen den Ort im Elternzugang, nicht in der E-Mail. Höchstens 200 Zeichen."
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
                        <Button
                            type="submit"
                            form="fenster-aendern"
                            loading={busy === 'edit'}
                            disabled={busy !== null}
                        >
                            Speichern
                        </Button>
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
                        hint="Sichtbar im Elternzugang, nicht in der E-Mail."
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
