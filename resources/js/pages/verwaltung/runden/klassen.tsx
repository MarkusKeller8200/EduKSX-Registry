import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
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
import { PageBand, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';

type Teacher = {
    id: string;
    name: string;
    email: string;
    /** dienstliche Notiz der Primar (#180), nur mit Verwaltungsrecht */
    note: string | null;
    link: {
        id: string;
        sent_at: string | null;
        expires_at: string;
        revoked: boolean;
        locked: boolean;
        last_used_at: string | null;
        last_reminder_at: string | null;
    } | null;
};

type Klass = {
    id: string;
    name: string;
    school: string;
    municipality: string;
    /** ohne Kinder «nicht eintretend» (#67) */
    students: number;
    submitted: number;
    not_entering: number;
    due_on: string;
    deadline_extended_until: string | null;
    teachers: Teacher[];
};

function linkState(teacher: Teacher): string {
    const link = teacher.link;
    if (!link) {
        return 'Nicht versendet';
    }
    if (link.revoked) {
        return 'Widerrufen';
    }
    if (link.locked) {
        return 'Gesperrt (zu viele falsche Codes)';
    }

    const reminded = link.last_reminder_at
        ? `, zuletzt erinnert am ${formatDate(link.last_reminder_at)}`
        : '';

    return `Versendet am ${formatDate(link.sent_at)}, gültig bis ${formatDate(link.expires_at)}${reminded}`;
}

/** Adresse ändern (C3, #18): alter Link ungültig, neuer Link an die neue Adresse. */
function EmailDialog({
    teacher,
    roundOpen,
    reopened,
    held,
    onClose,
}: {
    teacher: Teacher | null;
    roundOpen: boolean;
    reopened: boolean;
    held: boolean;
    onClose: () => void;
}) {
    const form = useForm({ email: teacher?.email ?? '' });

    return (
        <Dialog
            open={teacher !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title="E-Mail-Adresse ändern"
            description={
                held
                    ? 'Alle bisherigen Links dieser Lehrperson gelten danach nicht mehr. Die Einschulung ist gesperrt: Einen neuen Link bitte nach dem Bestätigen des Standes senden. Die bisherige Adresse erhält eine Mitteilung ohne Link.'
                    : roundOpen && reopened
                      ? 'Alle bisherigen Links dieser Lehrperson gelten danach nicht mehr. Nur für Klassen mit gerade gültigem Link geht ein neuer Link an die neue Adresse. Die bisherige Adresse erhält eine Mitteilung ohne Link.'
                      : roundOpen
                        ? 'Alle bisherigen Links dieser Lehrperson gelten danach nicht mehr. Ein neuer Link geht an die neue Adresse, die bisherige Adresse erhält eine Mitteilung ohne Link.'
                        : 'Alle bisherigen Links dieser Lehrperson gelten danach nicht mehr. Die bisherige Adresse erhält eine Mitteilung ohne Link.'
            }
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
                                `/verwaltung/lehrpersonen/${teacher?.id}/email`,
                                { onSuccess: onClose, preserveScroll: true },
                            )
                        }
                    >
                        {roundOpen && !reopened && !held
                            ? 'Ändern und Link senden'
                            : 'Ändern'}
                    </SaveButton>
                </>
            }
        >
            <Field
                label={`Neue Adresse für ${teacher?.name ?? ''}`}
                error={form.errors.email}
                required
            >
                <Input
                    type="email"
                    autoComplete="off"
                    maxLength={254}
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
            </Field>
        </Dialog>
    );
}

/** Frist der Klasse verlängern (H1, #21); leer = Frist der Einschulung. */
function DeadlineDialog({
    klass,
    roundDueOn,
    linksValidUntil,
    onClose,
}: {
    klass: Klass | null;
    roundDueOn: string;
    linksValidUntil: string;
    onClose: () => void;
}) {
    const form = useForm({
        deadline_extended_until: klass?.deadline_extended_until ?? '',
    });

    return (
        <Dialog
            open={klass !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Frist der Klasse ${klass?.name ?? ''}`}
            description={`Frist ZE1 der Einschulung: ${formatDate(roundDueOn)}. Eine spätere Frist hebt die Sperre für diese Klasse auf. Leer lassen, um die Frist der Einschulung zu verwenden.`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={() =>
                            form.post(
                                `/verwaltung/klassen/${klass?.id}/frist`,
                                { onSuccess: onClose, preserveScroll: true },
                            )
                        }
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <Field
                label="Verlängert bis"
                hint={`Höchstens bis ${formatDate(linksValidUntil)} (Gültigkeit der Links)`}
                error={form.errors.deadline_extended_until}
            >
                <Input
                    type="date"
                    max={linksValidUntil}
                    value={form.data.deadline_extended_until}
                    onChange={(e) =>
                        form.setData('deadline_extended_until', e.target.value)
                    }
                />
            </Field>
        </Dialog>
    );
}

/**
 * V6 Klassen und Zugänge der Einschulung (Stories C1, C3, G1); Adresse ändern (C3), Erinnerung (G2), Frist der Klasse
 * (H1). Abgeschlossene Einschulung: nur lesen (H2).
 */
export default function RoundClasses({
    round,
    classes,
}: {
    round: {
        id: string;
        name: string;
        status: string;
        reopened: boolean;
        held: boolean;
        submission_due_on: string;
        links_valid_until_on: string;
    };
    classes: Klass[];
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const closed = round.status === 'closed';
    const canInvite = auth?.can['invitations.write'] === true && !closed;
    const canWrite = auth?.can['transition_rounds.write'] === true && !closed;
    // Adresse ändern nur mit transition_rounds.admin (#85, Auflage 137)
    const canChangeEmail =
        auth?.can['transition_rounds.admin'] === true && !closed;
    const [editingEmail, setEditingEmail] = useState<Teacher | null>(null);
    const [editingDeadline, setEditingDeadline] = useState<Klass | null>(null);
    const [pending, setPending] = useState<{
        classId: string;
        teacher: Teacher;
    } | null>(null);
    const [revoking, setRevoking] = useState<string | null>(null);

    return (
        <AdminLayout>
            <Head title="Klassen und Zugänge" />
            <PageBand
                title="Klassen und Zugänge"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            {classes.length === 1
                                ? '1 Klasse'
                                : `${classes.length} Klassen`}
                        </Badge>
                        <Badge variant="outline">
                            Frist ZE1 {formatDate(round.submission_due_on)}
                        </Badge>
                    </>
                }
            />
            {closed ? (
                <p>
                    Die Einschulung ist abgeschlossen. Die Angaben sind nur noch
                    lesbar.
                </p>
            ) : round.held ? (
                <Alert variant="warning">
                    Nach dem Zurückspielen einer Sicherung ist die Einschulung
                    gesperrt. Links lassen sich widerrufen und Adressen ändern;
                    neue Links gehen erst nach dem Bestätigen des Standes
                    hinaus.
                </Alert>
            ) : round.status !== 'open' ? (
                <p>
                    Zugänge können erst versendet werden, wenn die Einschulung
                    offen ist.
                </p>
            ) : null}
            {errors.teacher_id || errors.reminder ? (
                <p className="text-destructive" role="alert">
                    {errors.teacher_id ?? errors.reminder}
                </p>
            ) : null}
            <TablePanel>
                <Table scrollLabel="Klassen">
                    <TableCaption>Klassen der Einschulung</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Klasse</TableHead>
                            <TableHead>Schulhaus</TableHead>
                            <TableHead numeric>Kinder</TableHead>
                            <TableHead numeric>Abgeschlossen</TableHead>
                            <TableHead>Frist</TableHead>
                            <TableHead>Klassenlehrperson und Zugang</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {classes.length === 0 ? (
                            <TableEmpty colSpan={6}>
                                Noch keine Klassen. Lesen Sie zuerst eine Liste
                                ein.
                            </TableEmpty>
                        ) : (
                            classes.map((klass) => (
                                <TableRow key={klass.id}>
                                    <TableCell>
                                        <Link
                                            href={`/verwaltung/klassen/${klass.id}`}
                                            className="underline underline-offset-4"
                                        >
                                            {klass.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        {klass.school} ({klass.municipality})
                                    </TableCell>
                                    <TableCell numeric>
                                        {klass.students}
                                        {klass.not_entering > 0 ? (
                                            <span className="block text-xs text-muted-foreground">
                                                {klass.not_entering} nicht
                                                eintretend
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell numeric>
                                        {klass.submitted}
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(klass.due_on)}
                                        {klass.deadline_extended_until
                                            ? ' (verlängert)'
                                            : ''}
                                        <span className="mt-1 flex flex-wrap gap-2">
                                            {canWrite ? (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setEditingDeadline(
                                                            klass,
                                                        )
                                                    }
                                                >
                                                    Frist ändern
                                                </Button>
                                            ) : null}
                                            {canInvite &&
                                            round.status === 'open' &&
                                            !round.held &&
                                            klass.submitted < klass.students ? (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.post(
                                                            `/verwaltung/klassen/${klass.id}/erinnerung`,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Erinnern
                                                </Button>
                                            ) : null}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <ul className="flex flex-col gap-2">
                                            {klass.teachers.map((teacher) => (
                                                <li key={teacher.id}>
                                                    {teacher.name} (
                                                    {teacher.email}
                                                    ): {linkState(teacher)}
                                                    {teacher.note !== null ? (
                                                        <span className="block text-sm text-muted-foreground">
                                                            Notiz der Primar:{' '}
                                                            {teacher.note}
                                                        </span>
                                                    ) : null}
                                                    {canInvite ? (
                                                        <span className="ml-2 inline-flex flex-wrap gap-2">
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    round.status !==
                                                                        'open' ||
                                                                    round.held
                                                                }
                                                                onClick={() =>
                                                                    setPending({
                                                                        classId:
                                                                            klass.id,
                                                                        teacher,
                                                                    })
                                                                }
                                                            >
                                                                {teacher.link
                                                                    ? 'Neu senden'
                                                                    : 'Link senden'}
                                                            </Button>
                                                            {teacher.link &&
                                                            !teacher.link
                                                                .revoked ? (
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    onClick={() =>
                                                                        setRevoking(
                                                                            teacher
                                                                                .link
                                                                                ?.id ??
                                                                                null,
                                                                        )
                                                                    }
                                                                >
                                                                    Widerrufen
                                                                </Button>
                                                            ) : null}
                                                            {canChangeEmail ? (
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    onClick={() =>
                                                                        setEditingEmail(
                                                                            teacher,
                                                                        )
                                                                    }
                                                                >
                                                                    Adresse
                                                                    ändern
                                                                </Button>
                                                            ) : null}
                                                            {teacher.link
                                                                ?.locked ? (
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    onClick={() =>
                                                                        router.post(
                                                                            `/verwaltung/zugaenge/${teacher.link?.id}/entsperren`,
                                                                        )
                                                                    }
                                                                >
                                                                    Entsperren
                                                                </Button>
                                                            ) : null}
                                                        </span>
                                                    ) : null}
                                                </li>
                                            ))}
                                        </ul>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            <EmailDialog
                key={editingEmail?.id ?? 'none'}
                teacher={editingEmail}
                roundOpen={round.status === 'open'}
                reopened={round.reopened}
                held={round.held}
                onClose={() => setEditingEmail(null)}
            />
            <DeadlineDialog
                key={editingDeadline?.id ?? 'none'}
                klass={editingDeadline}
                roundDueOn={round.submission_due_on}
                linksValidUntil={round.links_valid_until_on}
                onClose={() => setEditingDeadline(null)}
            />
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title="Link senden?"
                description={`Eine E-Mail geht an ${pending?.teacher.email ?? ''}. Ein früherer Link gilt danach nicht mehr.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    if (pending) {
                        router.post(
                            `/verwaltung/klassen/${pending.classId}/einladungen`,
                            { teacher_id: pending.teacher.id },
                        );
                    }
                    setPending(null);
                }}
            />
            <AlertDialog
                open={revoking !== null}
                onOpenChange={(open) => (open ? null : setRevoking(null))}
                title="Link widerrufen?"
                description="Der Link gilt sofort nicht mehr. Bereits erfasste Angaben bleiben erhalten."
                confirmLabel="Widerrufen"
                tone="destructive"
                onConfirm={() => {
                    if (revoking) {
                        router.post(
                            `/verwaltung/zugaenge/${revoking}/widerrufen`,
                        );
                    }
                    setRevoking(null);
                }}
            />
        </AdminLayout>
    );
}
