import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Button,
    Dialog,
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
import { RoundFields, type RoundFormData } from '@/components/round-form';

type Round = {
    id: string;
    name: string;
    school_year: string;
    submission_due_on: string;
    links_valid_until_on: string;
    status: string;
    status_label: string;
    classes_count: number;
    students_count: number;
};

/** V1 Einschulungen: Liste der Einschulungen, «Neue Einschulung» (Story B1). */
export default function RoundsIndex({
    rounds,
    nextSchoolYear,
    defaultReminderDays,
    defaultDeadlines,
}: {
    rounds: Round[];
    nextSchoolYear: number;
    defaultReminderDays: number | null;
    /** Vorgaben aus Administration › Einstellungen (#63); null = kein Vorschlag */
    defaultDeadlines: {
        placement_requests_due_on: string | null;
        submission_due_on: string | null;
        second_submission_due_on: string | null;
        links_valid_until_on: string | null;
    };
}) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['transition_rounds.write'] === true;
    const [open, setOpen] = useState(false);
    const form = useForm<RoundFormData>({
        school_year_start: String(nextSchoolYear),
        name: '',
        submission_due_on: defaultDeadlines.submission_due_on ?? '',
        second_submission_due_on:
            defaultDeadlines.second_submission_due_on ?? '',
        links_valid_until_on: defaultDeadlines.links_valid_until_on ?? '',
        placement_requests_due_on:
            defaultDeadlines.placement_requests_due_on ?? '',
        reminder_days_before:
            defaultReminderDays === null ? '' : String(defaultReminderDays),
    });

    const submit = () => {
        form.post('/verwaltung/einschulungen', {
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <AdminLayout>
            <Head title="Einschulungen" />
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">
                    Einschulungen
                </h1>
                {canWrite ? (
                    <Button onClick={() => setOpen(true)}>
                        Neue Einschulung
                    </Button>
                ) : null}
            </div>
            <Table scrollLabel="Einschulungen">
                <TableCaption>Einschulungen je Schuljahr</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Einschulung</TableHead>
                        <TableHead>Schuljahr</TableHead>
                        <TableHead>Frist ZE1</TableHead>
                        <TableHead>Links gültig bis</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                        <TableHead>Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rounds.length === 0 ? (
                        <TableEmpty colSpan={7}>
                            Noch keine Einschulung. Legen Sie die erste
                            Einschulung für das kommende Schuljahr an.
                        </TableEmpty>
                    ) : (
                        rounds.map((round) => (
                            <TableRow key={round.id}>
                                <TableCell>
                                    <Link
                                        href={`/verwaltung/einschulungen/${round.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {round.name}
                                    </Link>
                                </TableCell>
                                <TableCell>{round.school_year}</TableCell>
                                <TableCell>
                                    {formatDate(round.submission_due_on)}
                                </TableCell>
                                <TableCell>
                                    {formatDate(round.links_valid_until_on)}
                                </TableCell>
                                <TableCell numeric>
                                    {round.classes_count}
                                </TableCell>
                                <TableCell numeric>
                                    {round.students_count}
                                </TableCell>
                                <TableCell>{round.status_label}</TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Neue Einschulung"
                description="Eine Einschulung je Schuljahr. Status zuerst «Vorbereitet»."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            Anlegen
                        </Button>
                    </>
                }
            >
                <RoundFields
                    data={form.data}
                    errors={form.errors}
                    setData={(key, value) => form.setData(key, value)}
                />
            </Dialog>
        </AdminLayout>
    );
}
