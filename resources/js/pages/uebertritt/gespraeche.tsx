import { Head, router, usePage } from '@inertiajs/react';
import {
    Badge,
    Button,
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
import { PageBand, PageSection } from '@/components/page-layout';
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
 * «Elterninfo» (#226); die Verwaltung Sek sieht nur die Anzahl.
 */
export default function Appointments({
    class: klass,
    students,
}: {
    class: { name: string; school: string };
    students: Student[];
}) {
    const [active, setActive] = useState<string | null>(null);
    // Elternzugang eingeschaltet (#224, #226): Einladungen über «Elterninfo», sonst kein Versand (Auflage 605)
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
                        label: 'Zurück zur Übersicht',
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
                                ? 'Zeitfenster für die Online-Buchung legen Sie unter «Terminfenster» an, Einladungen an die Eltern senden Sie unter «Elterninfo».'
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
