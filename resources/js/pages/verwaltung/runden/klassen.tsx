import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Button,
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
import { formatDate, type SharedProps } from '@/types/shared';

type Teacher = {
    id: string;
    name: string;
    email: string;
    link: {
        id: string;
        sent_at: string | null;
        expires_at: string;
        revoked: boolean;
        locked: boolean;
        last_used_at: string | null;
    } | null;
};

type Klass = {
    id: string;
    name: string;
    school: string;
    municipality: string;
    students: number;
    submitted: number;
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

    return `Versendet am ${formatDate(link.sent_at)}, gültig bis ${formatDate(link.expires_at)}`;
}

/** V6 Klassen und Zugänge der Einschulung (Stories C1, C3, G1). */
export default function RoundClasses({
    round,
    classes,
}: {
    round: { id: string; name: string; status: string };
    classes: Klass[];
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const canInvite = auth?.can['invitations.write'] === true;
    const [pending, setPending] = useState<{
        classId: string;
        teacher: Teacher;
    } | null>(null);
    const [revoking, setRevoking] = useState<string | null>(null);

    return (
        <AdminLayout>
            <Head title="Klassen und Zugänge" />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}`}
                    className="underline underline-offset-4"
                >
                    {round.name}
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Klassen und Zugänge
            </h1>
            {round.status !== 'open' ? (
                <p>
                    Zugänge können erst versendet werden, wenn die Einschulung
                    offen ist.
                </p>
            ) : null}
            {errors.teacher_id ? (
                <p className="text-destructive">{errors.teacher_id}</p>
            ) : null}
            <Table scrollLabel="Klassen">
                <TableCaption>Klassen der Einschulung</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Klasse</TableHead>
                        <TableHead>Schulhaus</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                        <TableHead numeric>Abgeschlossen</TableHead>
                        <TableHead>Klassenlehrperson und Zugang</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {classes.length === 0 ? (
                        <TableEmpty colSpan={5}>
                            Noch keine Klassen. Lesen Sie zuerst eine Liste ein.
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
                                <TableCell numeric>{klass.students}</TableCell>
                                <TableCell numeric>{klass.submitted}</TableCell>
                                <TableCell>
                                    <ul className="flex flex-col gap-2">
                                        {klass.teachers.map((teacher) => (
                                            <li key={teacher.id}>
                                                {teacher.name} ({teacher.email}
                                                ): {linkState(teacher)}
                                                {canInvite ? (
                                                    <span className="ml-2 inline-flex flex-wrap gap-2">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                round.status !==
                                                                'open'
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
