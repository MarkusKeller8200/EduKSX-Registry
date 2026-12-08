import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Plan = {
    lock_version: number;
    secondary_teacher_name: string;
    secondary_teacher_email: string;
    date: string | null;
    time: string | null;
    scheduled_at: string | null;
    place: string | null;
    notified_at: string | null;
    changed_since_notice: boolean;
};

type Row = {
    id: string;
    name: string;
    /** Formular noch nicht abgeschlossen (Auflage 261) */
    draft: boolean;
    class: string;
    school: string;
    class_teachers: string[];
    /** ZE1 inzwischen «einverstanden»: Planung entfällt (Auflage 262) */
    cancelled: boolean;
    second_stage: 'open' | 'recorded' | 'agreed' | 'disagreed';
    plan: Plan | null;
};

type Teacher = { name: string; email: string };

const SECOND_STAGE: Record<Row['second_stage'], string> = {
    open: 'Offen',
    recorded: 'Erfasst',
    agreed: 'Einverstanden',
    disagreed: 'Nicht einverstanden',
};

function noticeState(plan: Plan | null): string {
    if (!plan) {
        return '–';
    }
    if (!plan.notified_at) {
        return 'Nicht versendet';
    }
    const sent = `Versendet am ${formatDate(plan.notified_at)}`;

    return plan.changed_since_notice
        ? `${sent}, geändert seit Mitteilung`
        : sent;
}

function appointment(plan: Plan | null): string {
    if (!plan) {
        return '–';
    }
    const when = plan.date
        ? plan.time
            ? `${formatDate(plan.date)}, ${plan.time} Uhr`
            : formatDate(plan.date)
        : 'Termin offen';

    return plan.place ? `${when}, ${plan.place}` : when;
}

/** Planung je Kind: Lehrperson Sek, Datum und Zeit getrennt, Ort (#114). */
function PlanDialog({
    row,
    teachers,
    onClose,
}: {
    row: Row | null;
    teachers: Teacher[];
    onClose: () => void;
}) {
    const form = useForm({
        lock_version: row?.plan?.lock_version ?? 0,
        secondary_teacher_name: row?.plan?.secondary_teacher_name ?? '',
        secondary_teacher_email: row?.plan?.secondary_teacher_email ?? '',
        date: row?.plan?.date ?? '',
        time: row?.plan?.time ?? '',
        place: row?.plan?.place ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Zweites Gespräch planen: ${row?.name ?? ''}`}
            description="Die Mitteilung an die Lehrpersonen senden Sie danach in der Liste."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/kinder/${row?.id}/ze2-planung`,
                                { onSuccess: onClose, preserveScroll: true },
                            )
                        }
                    >
                        Speichern
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.lock_version || errors.plan ? (
                    <Alert variant="destructive" announce>
                        {errors.lock_version ?? errors.plan}
                    </Alert>
                ) : null}
                <Field
                    label="Lehrperson Sekundarschule"
                    error={form.errors.secondary_teacher_name}
                    required
                >
                    <Input
                        list="ze2-teachers"
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.secondary_teacher_name}
                        onChange={(e) => {
                            const name = e.target.value;
                            const known = teachers.find((t) => t.name === name);
                            form.setData((data) => ({
                                ...data,
                                secondary_teacher_name: name,
                                secondary_teacher_email:
                                    known && data.secondary_teacher_email === ''
                                        ? known.email
                                        : data.secondary_teacher_email,
                            }));
                        }}
                    />
                </Field>
                <datalist id="ze2-teachers">
                    {teachers.map((t) => (
                        <option key={`${t.name}|${t.email}`} value={t.name} />
                    ))}
                </datalist>
                <Field
                    label="E-Mail-Adresse"
                    hint="Nur Adressen der Schule."
                    error={form.errors.secondary_teacher_email}
                    required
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
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Datum" error={form.errors.date}>
                        <Input
                            type="date"
                            value={form.data.date}
                            onChange={(e) =>
                                form.setData('date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Zeit" error={form.errors.time}>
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
                    hint="Zum Beispiel Schulhaus und Zimmer."
                    error={form.errors.place}
                >
                    <Input
                        maxLength={200}
                        value={form.data.place}
                        onChange={(e) => form.setData('place', e.target.value)}
                    />
                </Field>
            </div>
        </Dialog>
    );
}

/**
 * ZE2-Gespräche planen (#114, Schritt 9): Kinder mit ZE1 «nicht einverstanden», Lehrperson Sek, Termin und Ort,
 * Mitteilung ohne Link an Sek-LP und Primar-KLP. Recht second_talks.write und Zuteilung lesen (Server).
 * Abgeschlossene Einschulung: nur lesen.
 */
export default function SecondTalks({
    round,
    students,
    pending,
    teachers,
}: {
    round: { id: string; name: string; status: string };
    students: Row[];
    pending: number;
    teachers: Teacher[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const closed = round.status === 'closed';
    const [editing, setEditing] = useState<Row | null>(null);
    const [notifying, setNotifying] = useState<Row | null>(null);
    const [notifyingAll, setNotifyingAll] = useState(false);

    return (
        <AdminLayout>
            <Head title={`ZE2-Gespräche – ${round.name}`} />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}`}
                    className="underline underline-offset-4"
                >
                    {round.name}
                </Link>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">
                    ZE2-Gespräche
                </h1>
                {!closed ? (
                    <Button
                        disabled={pending === 0}
                        onClick={() => setNotifyingAll(true)}
                    >
                        {`Mitteilungen senden (${pending})`}
                    </Button>
                ) : null}
            </div>
            <p className="text-sm">
                Kinder, deren Eltern dem Zuteilungsentscheid 1 nicht zugestimmt
                haben. Teilen Sie jedem Fall eine Lehrperson der Sekundarschule,
                einen Termin und einen Ort zu. Die Mitteilung geht ohne Link an
                die Lehrperson der Sekundarschule und an die Klassenlehrpersonen
                der Primarschule; die Klassenlehrperson lädt die Eltern ein.
            </p>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Planung ist nur noch
                    lesbar.
                </Alert>
            ) : null}
            {errors.plan || errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.plan ?? errors.lock_version}
                </Alert>
            ) : null}
            <Table scrollLabel="ZE2-Gespräche">
                <TableCaption>Zweite Gespräche dieser Einschulung</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Kind</TableHead>
                        <TableHead>Klasse (Primar)</TableHead>
                        <TableHead>Primar-KLP</TableHead>
                        <TableHead>Lehrperson Sek</TableHead>
                        <TableHead>Termin / Ort</TableHead>
                        <TableHead>Mitteilung</TableHead>
                        <TableHead>Stand ZE2</TableHead>
                        <TableHead>Aktion</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={8}>
                            Kein Kind mit Zuteilungsentscheid 1 «nicht
                            einverstanden».
                        </TableEmpty>
                    ) : (
                        students.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>
                                    <Link
                                        href={`/verwaltung/kinder/${row.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {row.name}
                                    </Link>
                                    {row.draft ? (
                                        <span className="block text-xs text-muted-foreground">
                                            Entwurf
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    {row.class}
                                    <span className="block text-xs text-muted-foreground">
                                        {row.school}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {row.class_teachers.join(', ') || '–'}
                                </TableCell>
                                <TableCell>
                                    {row.plan?.secondary_teacher_name ?? '–'}
                                </TableCell>
                                <TableCell>{appointment(row.plan)}</TableCell>
                                <TableCell>
                                    {row.cancelled
                                        ? 'Entfällt'
                                        : noticeState(row.plan)}
                                </TableCell>
                                <TableCell>
                                    {SECOND_STAGE[row.second_stage]}
                                </TableCell>
                                <TableCell>
                                    {!closed && !row.cancelled ? (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Zweites Gespräch für ${row.name} ${row.plan ? 'ändern' : 'planen'}`}
                                                onClick={() => setEditing(row)}
                                            >
                                                {row.plan ? 'Ändern' : 'Planen'}
                                            </Button>
                                            {row.plan?.date ? (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Mitteilung für ${row.name} ${row.plan.notified_at ? 'erneut senden' : 'senden'}`}
                                                    onClick={() =>
                                                        setNotifying(row)
                                                    }
                                                >
                                                    {row.plan.notified_at
                                                        ? 'Erneut senden'
                                                        : 'Mitteilung senden'}
                                                </Button>
                                            ) : null}
                                        </div>
                                    ) : null}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            <PlanDialog
                key={editing?.id ?? 'none'}
                row={editing}
                teachers={teachers}
                onClose={() => setEditing(null)}
            />
            <AlertDialog
                open={notifying !== null}
                onOpenChange={(open) => (open ? null : setNotifying(null))}
                title="Mitteilung senden?"
                description={`Eine E-Mail ohne Link geht an ${notifying?.plan?.secondary_teacher_name ?? ''} und die Klassenlehrpersonen der Klasse ${notifying?.class ?? ''}.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    if (notifying) {
                        router.post(
                            `/verwaltung/kinder/${notifying.id}/ze2-planung/mitteilung`,
                            {},
                            { preserveScroll: true },
                        );
                    }
                    setNotifying(null);
                }}
            />
            <AlertDialog
                open={notifyingAll}
                onOpenChange={setNotifyingAll}
                title="Mitteilungen senden?"
                description={`Für ${pending} geplante Gespräche ohne bisherige Mitteilung geht je eine E-Mail ohne Link an die Lehrperson der Sekundarschule und die Klassenlehrpersonen.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/ze2/mitteilungen`,
                        {},
                        { preserveScroll: true },
                    );
                    setNotifyingAll(false);
                }}
            />
        </AdminLayout>
    );
}
