import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Button,
    cn,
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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { FOCUS_RING } from '@/lib/focus';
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
    access_ended: boolean;
    classes_count: number;
    students_count: number;
};

/**
 * V1 «Vorbereitung und Planung» (#155, Schritt 1 der Info-Seite «Schritte»): Liste der Einschulungen je Schuljahr,
 * «Neues Schuljahr eröffnen» (Story B1) und die Aufgaben dieses Schritts. Jede Aufgabe erscheint nur mit dem Recht ihrer
 * Seite; die Rechte selbst ändern sich nicht.
 */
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
    // neueste nicht abgeschlossene Einschulung (Liste ist absteigend nach Schuljahr)
    const current = rounds.find((round) => round.status !== 'closed');
    const tasks = [
        current !== undefined
            ? {
                  href: `/verwaltung/einschulungen/${current.id}/ablauf`,
                  title: 'Ablauf',
                  text: `Assistent für ${current.name}: Schritt für Schritt durch den Übertritt.`,
              }
            : null,
        auth?.can['organizations.write'] === true
            ? {
                  href: '/verwaltung/schulen',
                  title: 'Schulen erfassen',
                  text: 'Primarschulgemeinden mit Domain und Funktionsadresse, Konten der Schulverwaltungen und Einladung.',
              }
            : null,
        auth?.can['statistics.read'] === true
            ? {
                  href: '/admin/statistik',
                  title: 'Statistik',
                  text: 'Zahlen je Einschulung, nur als Aggregate.',
              }
            : null,
    ].filter((task) => task !== null);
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
            <Head title="Vorbereitung und Planung" />
            <PageBand
                title="Vorbereitung und Planung"
                actions={
                    canWrite ? (
                        <Button onClick={() => setOpen(true)}>
                            Neues Schuljahr eröffnen
                        </Button>
                    ) : null
                }
            />
            {tasks.length > 0 ? (
                <nav aria-labelledby="aufgaben">
                    <h2 id="aufgaben" className="mb-3 text-lg font-semibold">
                        Aufgaben in diesem Schritt
                    </h2>
                    <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {tasks.map((task) => (
                            <li key={task.title}>
                                <Link
                                    href={task.href}
                                    className={cn(
                                        'flex h-full flex-col gap-1 rounded-lg border border-border bg-card p-4 hover:bg-accent hover:text-accent-foreground',
                                        FOCUS_RING,
                                    )}
                                >
                                    <span className="font-medium">
                                        {task.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {task.text}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
            ) : null}
            <PageSection
                title="Eröffnete Schuljahre"
                panel={false}
                description={
                    <p>
                        Eine Einschulung je Schuljahr. Über «Ablauf» sehen Sie
                        den Stand jedes Schritts.
                    </p>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Einschulungen">
                        <TableCaption>Eröffnete Schuljahre</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Einschulung</TableHead>
                                <TableHead>Schuljahr</TableHead>
                                <TableHead>Frist ZE1</TableHead>
                                <TableHead>Links gültig bis</TableHead>
                                <TableHead numeric>Klassen</TableHead>
                                <TableHead numeric>Kinder</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Ablauf</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rounds.length === 0 ? (
                                <TableEmpty colSpan={8}>
                                    Noch keine Einschulung. Eröffnen Sie das
                                    kommende Schuljahr mit «Neues Schuljahr
                                    eröffnen».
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
                                        <TableCell>
                                            {round.school_year}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(
                                                round.submission_due_on,
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(
                                                round.links_valid_until_on,
                                            )}
                                        </TableCell>
                                        <TableCell numeric>
                                            {round.classes_count}
                                        </TableCell>
                                        <TableCell numeric>
                                            {round.students_count}
                                        </TableCell>
                                        <TableCell>
                                            {round.status_label}
                                            {round.status === 'open' &&
                                            round.access_ended
                                                ? ' – bitte abschliessen'
                                                : null}
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                                                aria-label={`Ablauf von ${round.name}`}
                                                className="underline underline-offset-4"
                                            >
                                                Ablauf
                                            </Link>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <Dialog
                open={open}
                onOpenChange={setOpen}
                title="Neues Schuljahr eröffnen"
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
                            Eröffnen
                        </Button>
                    </>
                }
            >
                <p className="mb-4 text-sm text-muted-foreground">
                    Die übrigen Termine des Terminplans, die hier nicht stehen,
                    kommen aus den Standardwerten (Einstellungen ›
                    Stufenübertritt). Sie lassen sich danach unter «Terminplan
                    bearbeiten» ändern.
                </p>
                <RoundFields
                    data={form.data}
                    errors={form.errors}
                    setData={(key, value) => form.setData(key, value)}
                />
            </Dialog>
        </AdminLayout>
    );
}
