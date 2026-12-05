import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Button,
    buttonClasses,
    Dialog,
    Field,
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
import { RoundFields, type RoundFormData } from '@/components/round-form';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type Round = {
    id: string;
    name: string;
    school_year_start: number;
    school_year: string;
    submission_due_on: string;
    second_submission_due_on: string | null;
    links_valid_until_on: string;
    placement_requests_due_on: string | null;
    status: string;
    status_label: string;
    lock_version: number;
};

type Municipality = {
    id: string;
    name: string;
    classes_count: number;
    students_count: number;
};

type ImportRun = {
    id: string;
    municipality: string;
    status: string;
    created_at: string | null;
    row_count: number;
    error_count: number;
    duplicate_count: number;
    created_count: number;
};

const IMPORT_STATUS: Record<string, string> = {
    mapping: 'Spalten zuordnen',
    preview: 'Vorschau',
    applied: 'Übernommen',
    discarded: 'Verworfen',
};

/** V2 Einschulung: Angaben, Stand je Gemeinde, Importe (Stories B1, A1). */
export default function RoundShow({
    round,
    municipalities,
    imports,
}: {
    round: Round;
    municipalities: Municipality[];
    imports: ImportRun[];
}) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['transition_rounds.write'] === true;
    const canAdmin = auth?.can['transition_rounds.admin'] === true;
    const canImport = auth?.can['imports.write'] === true;
    const [editing, setEditing] = useState(false);
    const form = useForm<
        RoundFormData & { status: string; lock_version: number }
    >({
        school_year_start: String(round.school_year_start),
        name: round.name,
        submission_due_on: round.submission_due_on,
        second_submission_due_on: round.second_submission_due_on ?? '',
        links_valid_until_on: round.links_valid_until_on,
        placement_requests_due_on: round.placement_requests_due_on ?? '',
        status: round.status,
        lock_version: round.lock_version,
    });

    const submit = () => {
        form.put(`/verwaltung/einschulungen/${round.id}`, {
            onSuccess: () => setEditing(false),
        });
    };

    return (
        <AdminLayout>
            <Head title={round.name} />
            <p className="text-sm">
                <Link
                    href="/verwaltung/einschulungen"
                    className="underline underline-offset-4"
                >
                    Einschulungen
                </Link>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">
                    {round.name}
                </h1>
                <div className="flex flex-wrap gap-2">
                    {canImport && round.status !== 'closed' ? (
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/import`}
                            className={buttonClasses()}
                        >
                            Liste einlesen
                        </Link>
                    ) : null}
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/klassen`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Klassen und Zugänge
                    </Link>
                    {canWrite ? (
                        <Button
                            variant="outline"
                            onClick={() => setEditing(true)}
                        >
                            Bearbeiten
                        </Button>
                    ) : null}
                </div>
            </div>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">Schuljahr</dt>
                <dd>{round.school_year}</dd>
                <dt className="font-medium">Status</dt>
                <dd>{round.status_label}</dd>
                <dt className="font-medium">Frist ZE1</dt>
                <dd>{formatDate(round.submission_due_on)}</dd>
                <dt className="font-medium">Frist ZE2</dt>
                <dd>{formatDate(round.second_submission_due_on)}</dd>
                <dt className="font-medium">Links gültig bis</dt>
                <dd>{formatDate(round.links_valid_until_on)}</dd>
                <dt className="font-medium">Frist Einteilungsgesuche</dt>
                <dd>{formatDate(round.placement_requests_due_on)}</dd>
            </dl>

            <Table scrollLabel="Stand je Gemeinde">
                <TableCaption>Stand je Gemeinde</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Gemeinde</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {municipalities.length === 0 ? (
                        <TableEmpty colSpan={3}>
                            Noch keine Gemeinde. Lesen Sie die erste Liste ein.
                        </TableEmpty>
                    ) : (
                        municipalities.map((m) => (
                            <TableRow key={m.id}>
                                <TableCell>{m.name}</TableCell>
                                <TableCell numeric>{m.classes_count}</TableCell>
                                <TableCell numeric>
                                    {m.students_count}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <Table scrollLabel="Importe">
                <TableCaption>Importe dieser Einschulung</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Gemeinde</TableHead>
                        <TableHead>Datum</TableHead>
                        <TableHead numeric>Zeilen</TableHead>
                        <TableHead numeric>Fehler</TableHead>
                        <TableHead numeric>Dubletten</TableHead>
                        <TableHead numeric>Neu</TableHead>
                        <TableHead>Stand</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {imports.length === 0 ? (
                        <TableEmpty colSpan={7}>
                            Für diese Einschulung ist noch keine Liste
                            eingelesen.
                        </TableEmpty>
                    ) : (
                        imports.map((run) => (
                            <TableRow key={run.id}>
                                <TableCell>{run.municipality}</TableCell>
                                <TableCell>
                                    {formatDate(run.created_at)}
                                </TableCell>
                                <TableCell numeric>{run.row_count}</TableCell>
                                <TableCell numeric>{run.error_count}</TableCell>
                                <TableCell numeric>
                                    {run.duplicate_count}
                                </TableCell>
                                <TableCell numeric>
                                    {run.created_count}
                                </TableCell>
                                <TableCell>
                                    {run.status === 'mapping' ||
                                    run.status === 'preview' ? (
                                        <Link
                                            href={`/verwaltung/importe/${run.id}/${run.status === 'mapping' ? 'zuordnung' : 'vorschau'}`}
                                            className="underline underline-offset-4"
                                        >
                                            {IMPORT_STATUS[run.status]}
                                        </Link>
                                    ) : (
                                        IMPORT_STATUS[run.status]
                                    )}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <Dialog
                open={editing}
                onOpenChange={setEditing}
                title="Einschulung bearbeiten"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            Speichern
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <RoundFields
                        data={form.data}
                        errors={form.errors}
                        setData={(key, value) => form.setData(key, value)}
                    />
                    <Field
                        label="Status"
                        hint="Abschliessen nur mit Recht «Einschulungen abschliessen»"
                        error={form.errors.status ?? form.errors.lock_version}
                        required
                    >
                        <NativeSelect
                            value={form.data.status}
                            onChange={(e) =>
                                form.setData('status', e.target.value)
                            }
                        >
                            <option value="draft">Vorbereitet</option>
                            <option value="open">Offen</option>
                            <option value="closed" disabled={!canAdmin}>
                                Abgeschlossen
                            </option>
                        </NativeSelect>
                    </Field>
                </div>
            </Dialog>
        </AdminLayout>
    );
}
