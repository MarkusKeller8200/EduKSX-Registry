import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Student = {
    id: string;
    class: string;
    family_name: string;
    given_name: string;
    submitted_at: string | null;
    state: 'unreviewed' | 'reviewed' | 'query';
    state_label: string;
};

const FILTERS: { value: string; label: string }[] = [
    { value: '', label: 'Alle' },
    { value: 'unreviewed', label: 'Ungeprüft' },
    { value: 'reviewed', label: 'Geprüft' },
    { value: 'query', label: 'Rückfrage' },
];

/**
 * Prüfstand der Formulare je Einschulung (#113): abgeschlossene und in Rückfrage stehende Formulare mit Stand.
 * Geprüft bzw. Rückfrage wird beim Kind gesetzt.
 */
export default function FormReviewList({
    round,
    students,
}: {
    round: { id: string; name: string; closed: boolean };
    students: Student[];
}) {
    const [filter, setFilter] = useState('unreviewed');
    const shown =
        filter === '' ? students : students.filter((s) => s.state === filter);
    const count = (state: string) =>
        students.filter((s) => s.state === state).length;

    return (
        <AdminLayout>
            <Head title={`Prüfstand – ${round.name}`} />
            <PageBand
                title="Prüfstand der Formulare"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}/ablauf`,
                    label: `Ablauf ${round.name}`,
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            {count('reviewed')} geprüft
                        </Badge>
                        <Badge variant="outline">
                            {count('unreviewed')} ungeprüft
                        </Badge>
                        <Badge variant="outline">
                            {count('query')} mit Rückfrage
                        </Badge>
                    </>
                }
            />
            {round.closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Der Prüfstand ist nur
                    noch lesbar.
                </Alert>
            ) : null}
            <PageSection
                title="Formulare"
                panel={false}
                description={
                    <>
                        <p>
                            {count('reviewed')} geprüft, {count('unreviewed')}{' '}
                            ungeprüft, {count('query')} mit Rückfrage. Prüfen
                            und Rückfragen stellen Sie beim Kind im Abschnitt
                            «Prüfstand».
                        </p>
                        <Field label="Anzeigen">
                            <NativeSelect
                                value={filter}
                                onChange={(e) => setFilter(e.target.value)}
                            >
                                {FILTERS.map((f) => (
                                    <option key={f.value} value={f.value}>
                                        {f.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </>
                }
            >
                <p aria-live="polite" className="text-sm">
                    {shown.length === 1
                        ? '1 Formular angezeigt.'
                        : `${shown.length} Formulare angezeigt.`}
                </p>
                <TablePanel>
                    <Table scrollLabel="Prüfstand der Formulare">
                        <TableCaption>Formulare ({shown.length})</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Klasse</TableHead>
                                <TableHead>Name</TableHead>
                                <TableHead>Vorname</TableHead>
                                <TableHead>Abgeschlossen am</TableHead>
                                <TableHead>Stand</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {shown.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    {students.length === 0
                                        ? 'Noch keine Formulare abgeschlossen.'
                                        : 'Keine Formulare in dieser Auswahl.'}
                                </TableEmpty>
                            ) : (
                                shown.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>{s.class}</TableCell>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/kinder/${s.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {s.family_name}
                                                <span className="sr-only">
                                                    {' '}
                                                    {s.given_name}, Klasse{' '}
                                                    {s.class}
                                                </span>
                                            </Link>
                                        </TableCell>
                                        <TableCell>{s.given_name}</TableCell>
                                        <TableCell>
                                            {formatDate(s.submitted_at)}
                                        </TableCell>
                                        <TableCell>{s.state_label}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </AdminLayout>
    );
}
