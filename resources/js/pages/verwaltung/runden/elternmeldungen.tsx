import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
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
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Item = {
    id: string;
    target: 'student' | 'guardian' | 'second_guardian';
    target_label: string;
    field_label: string;
    current: string | null;
    reported: string | null;
    reported_on: string | null;
};

type Student = {
    id: string;
    class_name: string;
    name: string;
    items: Item[];
};

/**
 * Meldungen der Eltern zu den Personalien (#225, Paket E2, Entscheid F3): offene Meldungen je Kind mit bisherigem und
 * gemeldetem Wert; übernehmen oder verwerfen je Feld bzw. «Alle übernehmen». Recht parent_reports.write (Sekretariat,
 * Administration). Beim Entscheid wird der gemeldete Wert gelöscht.
 */
export default function ParentReports({
    round,
    students,
    decided,
    retention_days: retentionDays,
}: {
    round: { id: string; name: string; status: string };
    students: Student[];
    decided: number;
    retention_days: number;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<Student | null>(null);
    const [rejecting, setRejecting] = useState<{
        id: string;
        label: string;
        student: string;
    } | null>(null);
    const open = students.reduce((sum, s) => sum + s.items.length, 0);
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });

    return (
        <AdminLayout>
            <Head title={`Meldungen der Eltern – ${round.name}`} />
            <PageBand
                title="Meldungen der Eltern"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant={open > 0 ? 'warning' : 'outline'}>
                            {open === 1
                                ? '1 offene Meldung'
                                : `${open} offene Meldungen`}
                        </Badge>
                        <Badge variant="outline">{`${decided} entschieden`}</Badge>
                    </>
                }
            />
            {errors.report ? (
                <Alert variant="destructive" announce>
                    {errors.report}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Offene Meldungen"
                panel={false}
                description={
                    <>
                        <p>
                            Eltern melden im Elternzugang Korrekturen zu den
                            Personalien oder eine zweite erziehungsberechtigte
                            Person. Erst «Übernehmen» ändert die Personalien.
                        </p>
                        <SectionNote>
                            Beim Entscheid wird der gemeldete Wert gelöscht;
                            entschiedene Meldungen verschwinden nach{' '}
                            {retentionDays} Tagen. Eine übernommene neue
                            E-Mail-Adresse muss die Person erneut bestätigen.
                            Bei einer zweiten Person zuerst den Namen
                            übernehmen.
                        </SectionNote>
                    </>
                }
            >
                {students.length === 0 ? (
                    <p>Keine offenen Meldungen.</p>
                ) : (
                    students.map((student) => (
                        <TablePanel key={student.id}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border p-3">
                                <h3 className="font-semibold">
                                    {student.name}{' '}
                                    <span className="font-normal text-muted-foreground">
                                        Klasse {student.class_name}
                                    </span>
                                </h3>
                                <Button
                                    size="sm"
                                    onClick={() => setPending(student)}
                                >
                                    Alle übernehmen
                                </Button>
                            </div>
                            <Table scrollLabel={`Meldungen ${student.name}`}>
                                <TableCaption>{`Meldungen zu ${student.name}`}</TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">
                                            Betrifft
                                        </TableHead>
                                        <TableHead scope="col">Feld</TableHead>
                                        <TableHead scope="col">
                                            Bisher
                                        </TableHead>
                                        <TableHead scope="col">
                                            Gemeldet
                                        </TableHead>
                                        <TableHead scope="col">
                                            Eingang
                                        </TableHead>
                                        <TableHead scope="col">
                                            Aktionen
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {student.items.map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell>
                                                {item.target_label}
                                            </TableCell>
                                            <TableCell>
                                                {item.field_label}
                                            </TableCell>
                                            <TableCell>
                                                {item.current ?? '–'}
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {item.reported ?? '–'}
                                            </TableCell>
                                            <TableCell>
                                                {formatDate(item.reported_on)}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`${item.field_label} von ${student.name} übernehmen`}
                                                        onClick={() =>
                                                            post(
                                                                `/verwaltung/elternmeldungen/${item.id}/uebernehmen`,
                                                            )
                                                        }
                                                    >
                                                        Übernehmen
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        aria-label={`${item.field_label} von ${student.name} verwerfen`}
                                                        onClick={() =>
                                                            setRejecting({
                                                                id: item.id,
                                                                label: item.field_label,
                                                                student:
                                                                    student.name,
                                                            })
                                                        }
                                                    >
                                                        Verwerfen
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </TablePanel>
                    ))
                )}
            </PageSection>
            <AlertDialog
                open={rejecting !== null}
                onOpenChange={(value) => (value ? null : setRejecting(null))}
                title="Meldung verwerfen?"
                description={`${rejecting?.label ?? ''} von ${rejecting?.student ?? ''}: Die Personalien bleiben unverändert, der gemeldete Wert wird gelöscht.`}
                confirmLabel="Verwerfen"
                tone="destructive"
                onConfirm={() => {
                    if (rejecting) {
                        post(
                            `/verwaltung/elternmeldungen/${rejecting.id}/verwerfen`,
                        );
                    }
                    setRejecting(null);
                }}
            />
            <AlertDialog
                open={pending !== null}
                onOpenChange={(value) => (value ? null : setPending(null))}
                title="Alle Meldungen übernehmen?"
                description={`Die Personalien von ${pending?.name ?? ''} werden mit ${pending?.items.length ?? 0} gemeldeten Werten geändert.`}
                confirmLabel="Alle übernehmen"
                onConfirm={() => {
                    if (pending) {
                        post(
                            `/verwaltung/kinder/${pending.id}/elternmeldungen/uebernehmen`,
                        );
                    }
                    setPending(null);
                }}
            />
        </AdminLayout>
    );
}
