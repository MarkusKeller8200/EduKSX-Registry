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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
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
    access_ended: boolean;
    classes_count: number;
    /** null, sobald die Übertrittsdaten gelöscht werden (#669) */
    students_count: number | null;
};

const DEADLINE_KEYS = [
    'placement_requests_due_on',
    'submission_due_on',
    'second_submission_due_on',
    'links_valid_until_on',
] as const;

type DeadlineKey = (typeof DEADLINE_KEYS)[number];

/**
 * V1 «Vorbereitung und Planung» (#155, Schritt 1 der Info-Seite «Schritte»): Liste der Einschulungen je Schuljahr,
 * «Neues Schuljahr anlegen» (Story B1). Die übrigen Bereiche stehen im Menü (#572).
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
    defaultDeadlines: Record<DeadlineKey, string | null>;
}) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['transition_rounds.write'] === true;
    // «Neues Schuljahr anlegen» im Menü des Schuljahrs öffnet das Formular direkt (#619)
    const [open, setOpen] = useState(
        () =>
            canWrite &&
            new URLSearchParams(window.location.search).get('neu') === '1',
    );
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

    // Vorgaben gelten für nextSchoolYear; unveränderte ziehen beim Wechsel des Schuljahrs mit (#607)
    const [defaultsYear, setDefaultsYear] = useState(String(nextSchoolYear));
    const deadlineFor = (key: DeadlineKey, year: string) => {
        const value = defaultDeadlines[key];

        return value === null ? '' : year + value.slice(4);
    };
    const setField = (key: keyof RoundFormData, value: string) => {
        if (key !== 'school_year_start' || !/^20\d\d$/.test(value)) {
            form.setData(key, value);

            return;
        }
        const next = { ...form.data, school_year_start: value };
        for (const field of DEADLINE_KEYS) {
            if (next[field] === deadlineFor(field, defaultsYear)) {
                next[field] = deadlineFor(field, value);
            }
        }
        form.setData(next);
        setDefaultsYear(value);
    };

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
                            Neues Schuljahr anlegen
                        </Button>
                    ) : null
                }
            />
            <PageSection
                title="Schuljahre"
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
                        <TableCaption>Schuljahre</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Einschulung</TableHead>
                                <TableHead>Schuljahr</TableHead>
                                <TableHead>Frist ZE1</TableHead>
                                <TableHead>Zugänge gültig bis</TableHead>
                                <TableHead numeric>Klassen</TableHead>
                                <TableHead numeric>Kinder</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Ablauf</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rounds.length === 0 ? (
                                <TableEmpty colSpan={8}>
                                    {canWrite
                                        ? 'Noch keine Einschulung. Legen Sie das kommende Schuljahr mit «Neues Schuljahr anlegen» an.'
                                        : 'Noch keine Einschulung. Das kommende Schuljahr legt die Schulverwaltung Sek oder die Administration an.'}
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
                                            {round.students_count ?? '–'}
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
                title="Neues Schuljahr anlegen"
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
                <p className="mb-4 text-sm text-muted-foreground">
                    Die übrigen Termine des Terminplans, die hier nicht stehen,
                    kommen aus den Standardwerten (Einstellungen ›
                    Stufenübertritt). Sie lassen sich danach unter «Terminplan
                    bearbeiten» ändern.
                </p>
                <RoundFields
                    data={form.data}
                    errors={form.errors}
                    setData={setField}
                />
            </Dialog>
        </AdminLayout>
    );
}
