import { Head, Link } from '@inertiajs/react';
import {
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
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                    className="underline underline-offset-4"
                >
                    Ablauf {round.name}
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Prüfstand der Formulare
            </h1>
            <p>
                {count('reviewed')} geprüft, {count('unreviewed')} ungeprüft,{' '}
                {count('query')} mit Rückfrage. Prüfen und Rückfragen stellen
                Sie beim Kind im Abschnitt «Prüfstand».
            </p>
            <div className="max-w-sm">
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
            </div>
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
                            Keine Formulare in dieser Auswahl.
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
        </AdminLayout>
    );
}
