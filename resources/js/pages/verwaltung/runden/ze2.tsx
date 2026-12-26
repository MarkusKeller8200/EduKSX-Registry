import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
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
import { PageBand, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';

type Plan = {
    lock_version: number;
    secondary_teacher_name: string;
    secondary_teacher_email: string;
    date: string | null;
    time: string | null;
    scheduled_at: string | null;
    place: string | null;
    /** Termin von der Klassenlehrperson eingetragen (#215) */
    scheduled_by_teacher: boolean;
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
    /** Antrag ZE1 und Abteilungswunsch der Eltern (#214) */
    division: string | null;
    parent_division: string | null;
    /** Einladung der Eltern (#230): nur Kinder des eigenen Schulhauses (Schulleitung) */
    can_invite: boolean;
    /** Empfänger:innen der Elternmail zur Auswahl (Auflage 729), Adresse gekürzt */
    guardians: { id: string; name: string; email: string }[];
    plan: Plan | null;
};

/** Lehrperson zur Auswahl (#216): gemeldet durch die Schulleitung oder bereits von Hand verwendet */
type Teacher = {
    name: string;
    email: string;
    /** Telefon und Erreichbarkeit aus der Liste der Schulleitung (#222) */
    phone: string | null;
    availability: string | null;
    listed: boolean;
    talks: number;
};

function divisions(row: Row): string {
    if (!row.division) {
        return '–';
    }

    return row.parent_division
        ? `Antrag ${row.division}, Wunsch Eltern ${row.parent_division}`
        : `Antrag ${row.division}`;
}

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
        : 'Termin offen (legt die KLP fest)';
    const where = plan.place ? `${when}, ${plan.place}` : when;

    return plan.date && plan.scheduled_by_teacher
        ? `${where} (von der KLP eingetragen)`
        : where;
}

/** Planung je Kind: Lehrperson Sek, Datum und Zeit getrennt, Ort (#114). */
/** Einladung per E-Mail: Empfänger:innen einzeln wählen, keine Vorauswahl (Auflage 729) */
function InviteDialog({
    row,
    onClose,
}: {
    row: Row | null;
    onClose: () => void;
}) {
    const [selected, setSelected] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const guardians = row?.guardians ?? [];

    return (
        <Dialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Einladung an die Eltern senden: ${row?.name ?? ''}`}
            description="Je gewählte Person geht eine E-Mail ohne Link mit Termin und Ort, ohne Namen des Kindes. Wählen Sie nur Personen, die eingeladen werden sollen, zum Beispiel bei getrennt lebenden Eltern."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        disabled={busy || selected.length === 0}
                        onClick={() => {
                            if (!row) {
                                return;
                            }
                            setBusy(true);
                            router.post(
                                `/verwaltung/kinder/${row.id}/ze2-einladung/mail`,
                                { guardian_ids: selected },
                                {
                                    preserveScroll: true,
                                    onFinish: () => {
                                        setBusy(false);
                                        onClose();
                                    },
                                },
                            );
                        }}
                    >
                        {busy ? 'Wird gesendet …' : 'Senden'}
                    </Button>
                </>
            }
        >
            {guardians.length === 0 ? (
                <p className="text-sm">
                    Für die Erziehungsberechtigten ist keine E-Mail-Adresse
                    erfasst.
                </p>
            ) : (
                <fieldset className="flex flex-col gap-2">
                    <legend className="text-sm font-medium">
                        Empfänger:innen
                    </legend>
                    {guardians.map((g) => (
                        <Checkbox
                            key={g.id}
                            label={`${g.name} (${g.email})`}
                            checked={selected.includes(g.id)}
                            onChange={(e) =>
                                setSelected((current) =>
                                    e.target.checked
                                        ? [...current, g.id]
                                        : current.filter((id) => id !== g.id),
                                )
                            }
                        />
                    ))}
                </fieldset>
            )}
        </Dialog>
    );
}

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
    const listed = teachers.filter((t) => t.listed);
    const chosen =
        teachers.find(
            (t) =>
                t.email.toLowerCase() ===
                form.data.secondary_teacher_email.toLowerCase(),
        ) ?? null;
    const [manual, setManual] = useState(
        form.data.secondary_teacher_email !== '' && !chosen?.listed,
    );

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
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/kinder/${row?.id}/ze2-planung`,
                                { onSuccess: onClose, preserveScroll: true },
                            )
                        }
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.lock_version || errors.plan ? (
                    <Alert variant="destructive" announce>
                        {errors.lock_version ?? errors.plan}
                    </Alert>
                ) : null}
                {listed.length > 0 ? (
                    <Field
                        label="Lehrperson aus der Liste der Schulleitung"
                        hint="Zahl in Klammern: bereits zugeteilte Gespräche."
                    >
                        <NativeSelect
                            value={manual ? '' : (chosen?.email ?? '')}
                            onChange={(e) => {
                                const pick = listed.find(
                                    (t) => t.email === e.target.value,
                                );
                                setManual(pick === undefined);
                                form.setData((data) => ({
                                    ...data,
                                    secondary_teacher_name: pick?.name ?? '',
                                    secondary_teacher_email: pick?.email ?? '',
                                }));
                            }}
                        >
                            <option value="">
                                Andere Lehrperson (von Hand)
                            </option>
                            {listed.map((t) => (
                                <option key={t.email} value={t.email}>
                                    {`${t.name} (${t.talks})`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                ) : (
                    <p className="text-sm">
                        Die Schulleitung hat für diese Einschulung noch keine
                        Lehrpersonen gemeldet. Bitte von Hand erfassen.
                    </p>
                )}
                {chosen && (chosen.phone || chosen.availability) ? (
                    <p className="text-sm text-muted-foreground">
                        {[
                            chosen.phone ? `Telefon ${chosen.phone}` : null,
                            chosen.availability
                                ? `erreichbar: ${chosen.availability}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                ) : null}
                <p className="text-sm">
                    Keine Lehrperson wählen, die nach den Sommerferien eine 1.
                    Klasse übernimmt.
                </p>
                <Field
                    label="Lehrperson Sekundarschule"
                    error={form.errors.secondary_teacher_name}
                    required
                >
                    <Input
                        readOnly={listed.length > 0 && !manual}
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
                        readOnly={listed.length > 0 && !manual}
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
                <p className="text-sm">
                    Termin und Ort sind freiwillig. Ohne Termin legt die
                    Klassenlehrperson ihn nach dem Vorgespräch fest und trägt
                    ihn ein.
                </p>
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
    can_manage_teachers: canManageTeachers,
    parent_mail: parentMail,
}: {
    round: {
        id: string;
        name: string;
        status: string;
        second_talk_report_due_on: string | null;
        second_talks_from_on: string | null;
        second_submission_due_on: string | null;
    };
    students: Row[];
    pending: number;
    teachers: Teacher[];
    can_manage_teachers: boolean;
    /** Einladung der Eltern per E-Mail (#230): nur mit eingeschalteter Elternmail */
    parent_mail: boolean;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const closed = round.status === 'closed';
    const [editing, setEditing] = useState<Row | null>(null);
    const [notifying, setNotifying] = useState<Row | null>(null);
    const [inviting, setInviting] = useState<Row | null>(null);
    const [notifyingAll, setNotifyingAll] = useState(false);

    return (
        <AdminLayout>
            <Head title={`ZE2-Gespräche – ${round.name}`} />
            <PageBand
                title="ZE2-Gespräche"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        {round.second_talk_report_due_on ? (
                            <Badge variant="outline">
                                Meldung Gespräche ohne Einigung bis{' '}
                                {formatDate(round.second_talk_report_due_on)}
                            </Badge>
                        ) : null}
                        {round.second_talks_from_on ? (
                            <Badge variant="outline">
                                Zweitgespräche ab{' '}
                                {formatDate(round.second_talks_from_on)}
                            </Badge>
                        ) : null}
                        {round.second_submission_due_on ? (
                            <Badge variant="outline">
                                Frist ZE2{' '}
                                {formatDate(round.second_submission_due_on)}
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    !closed ? (
                        <Button
                            disabled={pending === 0}
                            onClick={() => setNotifyingAll(true)}
                        >
                            {`Mitteilungen senden (${pending})`}
                        </Button>
                    ) : null
                }
            >
                <p>
                    Kinder, deren Eltern dem Zuteilungsentscheid 1 nicht
                    zugestimmt haben. Teilen Sie jedem Fall eine Lehrperson der
                    Sekundarschule zu. Die Mitteilung geht ohne Link an die
                    Lehrperson der Sekundarschule und an die Klassenlehrpersonen
                    der Primarschule, mit der Adresse der jeweils anderen für
                    das Vorgespräch. Den Termin legt die Klassenlehrperson fest
                    und lädt die Eltern ein; Sie können ihn auch selbst
                    eintragen.
                </p>
                {canManageTeachers ? (
                    <p className="mt-2">
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/ze2-lehrpersonen`}
                            className="underline underline-offset-4"
                        >
                            Lehrpersonen für Zweitgespräche verwalten
                        </Link>
                    </p>
                ) : null}
            </PageBand>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Planung ist nur noch
                    lesbar.
                </Alert>
            ) : null}
            {errors.invitation ? (
                <Alert variant="destructive" announce>
                    {errors.invitation}
                </Alert>
            ) : null}
            {errors.plan || errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.plan ?? errors.lock_version}
                </Alert>
            ) : null}
            <TablePanel>
                <Table scrollLabel="ZE2-Gespräche">
                    <TableCaption>
                        Zweite Gespräche dieser Einschulung
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Kind</TableHead>
                            <TableHead>Klasse (Primar)</TableHead>
                            <TableHead>Primar-KLP</TableHead>
                            <TableHead>Abteilungen</TableHead>
                            <TableHead>Lehrperson Sek</TableHead>
                            <TableHead>Termin / Ort</TableHead>
                            <TableHead>Mitteilung</TableHead>
                            <TableHead>Stand ZE2</TableHead>
                            <TableHead>Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {students.length === 0 ? (
                            <TableEmpty colSpan={9}>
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
                                    <TableCell>{divisions(row)}</TableCell>
                                    <TableCell>
                                        {row.plan?.secondary_teacher_name ??
                                            '–'}
                                    </TableCell>
                                    <TableCell>
                                        {appointment(row.plan)}
                                    </TableCell>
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
                                                    aria-label={`${row.plan ? 'Ändern' : 'Planen'}: zweites Gespräch für ${row.name}`}
                                                    onClick={() =>
                                                        setEditing(row)
                                                    }
                                                >
                                                    {row.plan
                                                        ? 'Ändern'
                                                        : 'Planen'}
                                                </Button>
                                                {row.plan ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`${row.plan.notified_at ? 'Erneut senden' : 'Mitteilung senden'}: Mitteilung für ${row.name}`}
                                                        onClick={() =>
                                                            setNotifying(row)
                                                        }
                                                    >
                                                        {row.plan.notified_at
                                                            ? 'Erneut senden'
                                                            : 'Mitteilung senden'}
                                                    </Button>
                                                ) : null}
                                                {row.plan?.date &&
                                                row.can_invite ? (
                                                    <a
                                                        href={`/verwaltung/kinder/${row.id}/ze2-einladung.pdf`}
                                                        target="_blank"
                                                        rel="noreferrer noopener"
                                                        aria-label={`Einladung Eltern (PDF) für ${row.name}`}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    'outline',
                                                                size: 'sm',
                                                            },
                                                        )}
                                                    >
                                                        Einladung Eltern (PDF)
                                                    </a>
                                                ) : null}
                                                {row.plan?.date &&
                                                row.can_invite &&
                                                parentMail &&
                                                !closed ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`Einladung mailen an die Eltern von ${row.name}`}
                                                        onClick={() =>
                                                            setInviting(row)
                                                        }
                                                    >
                                                        Einladung mailen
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
            </TablePanel>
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
                description={`Eine E-Mail ohne Link geht an ${notifying?.plan?.secondary_teacher_name ?? ''} und die Klassenlehrpersonen der Klasse ${notifying?.class ?? ''}, mit der Adresse der jeweils anderen für das Vorgespräch.`}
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
            <InviteDialog
                key={`invite-${inviting?.id ?? 'none'}`}
                row={inviting}
                onClose={() => setInviting(null)}
            />
            <AlertDialog
                open={notifyingAll}
                onOpenChange={setNotifyingAll}
                title="Mitteilungen senden?"
                description={`Für ${pending} Planungen ohne bisherige Mitteilung geht je eine E-Mail ohne Link an die Lehrperson der Sekundarschule und die Klassenlehrpersonen.`}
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
