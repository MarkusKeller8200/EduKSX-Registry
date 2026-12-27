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
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    /** Frist abgelaufen oder Einschulung abgeschlossen: nur lesen */
    locked: boolean;
    /** Datum (Y-m-d) und Zeit (H:i) in Europe/Zurich; null ohne Termin */
    date: string | null;
    time: string | null;
    /** Minuten; ohne Termin die Vorgabe */
    duration: number;
    place: string | null;
    /** 0 = noch kein Termin */
    lock_version: number;
    /** von den Eltern online gebucht (#227) */
    booked_online: boolean;
    /** Eltern verzichten auf einen Termin (#294) */
    waived: boolean;
    /** Terminbestätigung mit ICS (#292); null ohne Elternzugang */
    confirmation: 'none' | 'open' | 'sent' | 'changed' | null;
    /** Personen mit bestätigter E-Mail-Adresse */
    mailable: number;
};

const CONFIRMATION: Record<
    'open' | 'sent' | 'changed',
    { label: string; variant: 'secondary' | 'success' | 'warning' }
> = {
    open: { label: 'Bestätigung offen', variant: 'secondary' },
    sent: { label: 'Bestätigung gesendet', variant: 'success' },
    changed: { label: 'Termin seit Bestätigung geändert', variant: 'warning' },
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
    const [duration, setDuration] = useState(String(student.duration));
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
                {student.waived ? (
                    <Badge variant="warning" className="ml-2 align-middle">
                        Eltern verzichten auf einen Termin
                    </Badge>
                ) : null}
                {student.confirmation && student.confirmation !== 'none' ? (
                    <Badge
                        variant={CONFIRMATION[student.confirmation].variant}
                        className="ml-2 align-middle"
                    >
                        {student.mailable === 0
                            ? 'ohne bestätigte Adresse: Brief'
                            : CONFIRMATION[student.confirmation].label}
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
                                duration,
                                place,
                            },
                            options,
                        );
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-[max-content_max-content_8rem_1fr]">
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
                        <Field label="Dauer (Min.)" error={shown.duration}>
                            <Input
                                type="number"
                                required
                                min={5}
                                max={240}
                                value={duration}
                                onChange={(e) => setDuration(e.target.value)}
                            />
                        </Field>
                        <Field
                            label="Ort"
                            hint="Zum Beispiel Schulhaus und Zimmer. Höchstens 200 Zeichen, keine Namen oder Angaben zum Kind. Mit Elternzugang sehen die Eltern den Ort im Elternzugang, in der Terminbestätigung und in der Kalenderdatei."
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
                        <SaveButton
                            changed={hasChanges(
                                { date, time, duration, place },
                                {
                                    date: student.date,
                                    time: student.time,
                                    duration: String(student.duration),
                                    place: student.place,
                                },
                            )}
                            type="submit"
                            loading={busy}
                            aria-describedby={headingId}
                        >
                            Termin speichern
                        </SaveButton>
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
    parents = false,
    students,
}: {
    class: { name: string; school: string };
    /** Elternzugang eingeschaltet: Bestätigung mit ICS (#292) */
    parents?: boolean;
    students: Student[];
}) {
    const [active, setActive] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    // offene bzw. geänderte Bestätigungen an Personen mit bestätigter Adresse
    const toConfirm = students.filter(
        (s) =>
            s.mailable > 0 &&
            (s.confirmation === 'open' || s.confirmation === 'changed'),
    ).length;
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
                        <>
                            {parents ? (
                                <Button
                                    disabled={toConfirm === 0}
                                    loading={confirming}
                                    onClick={() =>
                                        router.post(
                                            '/uebertritt/gespraeche-bestaetigen',
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () =>
                                                    setConfirming(true),
                                                onFinish: () =>
                                                    setConfirming(false),
                                            },
                                        )
                                    }
                                >
                                    {toConfirm === 0
                                        ? 'Keine Bestätigung offen'
                                        : `Bestätigung an alle senden (${toConfirm === 1 ? '1 Kind' : `${toConfirm} Kinder`})`}
                                </Button>
                            ) : null}
                            <Button
                                variant="outline"
                                onClick={() => window.print()}
                            >
                                Terminliste drucken
                            </Button>
                        </>
                    }
                />
                {errors.confirm ? (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.confirm}
                    </p>
                ) : null}
                <PageSection
                    title="Termine"
                    description={
                        <p>
                            Planen Sie hier das Zuteilungsgespräch mit den
                            Eltern und dem Kind: Datum, Zeit und Ort. Der Termin
                            erscheint im Formular des Kindes im Schritt
                            «Gespräch».{' '}
                            {parentAccess
                                ? 'Zeitfenster für die Online-Buchung legen Sie unter «Terminfenster» an, Einladungen an die Eltern senden Sie unter «Elterninfo». Sind die Termine geplant, sendet «Bestätigung an alle» jeder Person mit bestätigter Adresse den Termin mit Ort und einer Kalenderdatei (ICS); erneut nur bei geändertem Termin.'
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
                            <TableHead scope="col">Dauer</TableHead>
                            <TableHead scope="col">Ort</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {students.length === 0 ? (
                            <TableEmpty colSpan={5}>Keine Kinder.</TableEmpty>
                        ) : (
                            students.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>{s.family_name}</TableCell>
                                    <TableCell>{s.given_name}</TableCell>
                                    <TableCell>{when(s)}</TableCell>
                                    <TableCell>
                                        {s.date ? `${s.duration} Min.` : '–'}
                                    </TableCell>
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
