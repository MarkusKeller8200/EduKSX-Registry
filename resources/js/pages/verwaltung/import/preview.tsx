import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Checkbox,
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

type Row = {
    id: string;
    line: number;
    family_name: string | null;
    given_name: string | null;
    birth_year: number | null;
    class: string | null;
    school: string | null;
    teacher: string;
    teacher_email: string | null;
    errors: { code: string; message: string }[];
    duplicate: 'in_file' | 'existing' | null;
    differences: string[];
};

type Props = {
    run: {
        id: string;
        round: { id: string; name: string };
        municipality: string;
        row_count: number;
        file_encoding: string;
    };
    summary: {
        rows: number;
        valid: number;
        errors: number;
        duplicates_in_file: number;
        existing: number;
        differences: number;
        missing: number;
    };
    errorRows: Row[];
    duplicateRows: Row[];
    validRows: Row[];
};

function RowCells({ row }: { row: Row }) {
    return (
        <>
            <TableCell numeric>{row.line}</TableCell>
            <TableCell>{row.family_name ?? '–'}</TableCell>
            <TableCell>{row.given_name ?? '–'}</TableCell>
            <TableCell>{row.birth_year ?? '–'}</TableCell>
            <TableCell>{row.class ?? '–'}</TableCell>
            <TableCell>{row.school ?? '–'}</TableCell>
            <TableCell>{row.teacher || '–'}</TableCell>
        </>
    );
}

function RowHead() {
    return (
        <>
            <TableHead numeric>Zeile</TableHead>
            <TableHead>Name</TableHead>
            <TableHead>Vorname</TableHead>
            <TableHead>Jahrgang</TableHead>
            <TableHead>Klasse</TableHead>
            <TableHead>Schulhaus</TableHead>
            <TableHead>Klassenlehrperson</TableHead>
        </>
    );
}

/** V5 Import – Vorschau: Zusammenfassung, Fehler, Dubletten, erste Zeilen; übernehmen oder verwerfen (A1–A3). */
export default function ImportPreview({
    run,
    summary,
    errorRows,
    duplicateRows,
    validRows,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm<{ include_duplicates: string[] }>({
        include_duplicates: [],
    });
    const toggle = (id: string, checked: boolean) => {
        const current = form.data.include_duplicates.filter((x) => x !== id);
        form.setData(
            'include_duplicates',
            checked ? [...current, id] : current,
        );
    };
    const apply = () =>
        new Promise<void>((resolve, reject) => {
            form.post(`/verwaltung/importe/${run.id}/uebernehmen`, {
                onSuccess: () => resolve(),
                onError: () => reject(new Error('Übernahme fehlgeschlagen')),
            });
        });

    return (
        <AdminLayout>
            <Head title="Vorschau Import" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Vorschau Import
            </h1>
            <p className="text-sm">
                {run.municipality} · {run.round.name}
            </p>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">Zeilen in der Datei</dt>
                <dd>{summary.rows}</dd>
                <dt className="font-medium">Neu zu übernehmen</dt>
                <dd>{summary.valid}</dd>
                <dt className="font-medium">Mit Fehlern (nicht übernommen)</dt>
                <dd>{summary.errors}</dd>
                <dt className="font-medium">Doppelt in der Datei</dt>
                <dd>{summary.duplicates_in_file}</dd>
                <dt className="font-medium">Schon vorhanden</dt>
                <dd>
                    {summary.existing}
                    {summary.differences > 0
                        ? `, davon ${summary.differences} mit Abweichungen`
                        : ''}
                </dd>
                <dt className="font-medium">Nicht mehr in der Datei</dt>
                <dd>{summary.missing}</dd>
            </dl>
            {summary.missing > 0 ? (
                <Alert variant="info">
                    {summary.missing} früher eingelesene Kinder dieser Gemeinde
                    fehlen in der Datei. Sie bleiben gespeichert; bitte bei der
                    Gemeinde nachfragen.
                </Alert>
            ) : null}

            <Table scrollLabel="Zeilen mit Fehlern">
                <TableCaption>Zeilen mit Fehlern</TableCaption>
                <TableHeader>
                    <TableRow>
                        <RowHead />
                        <TableHead>Fehler</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {errorRows.length === 0 ? (
                        <TableEmpty colSpan={8}>Keine Fehler.</TableEmpty>
                    ) : (
                        errorRows.map((row) => (
                            <TableRow key={row.id}>
                                <RowCells row={row} />
                                <TableCell>
                                    <ul>
                                        {row.errors.map((error) => (
                                            <li key={error.code}>
                                                {error.message}
                                            </li>
                                        ))}
                                    </ul>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            {errorRows.length > 0 ? (
                <p>
                    <a
                        href={`/verwaltung/importe/${run.id}/fehler.csv`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Fehlerliste herunterladen (ohne Namen)
                    </a>
                </p>
            ) : null}

            <Table scrollLabel="Dubletten">
                <TableCaption>Dubletten</TableCaption>
                <TableHeader>
                    <TableRow>
                        <RowHead />
                        <TableHead>Hinweis</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {duplicateRows.length === 0 ? (
                        <TableEmpty colSpan={8}>Keine Dubletten.</TableEmpty>
                    ) : (
                        duplicateRows.map((row) => (
                            <TableRow key={row.id}>
                                <RowCells row={row} />
                                <TableCell>
                                    {row.duplicate === 'in_file' ? (
                                        <Checkbox
                                            label="Doppelt in der Datei – trotzdem als eigenes Kind übernehmen"
                                            checked={form.data.include_duplicates.includes(
                                                row.id,
                                            )}
                                            onChange={(e) =>
                                                toggle(row.id, e.target.checked)
                                            }
                                        />
                                    ) : (
                                        <>
                                            Schon vorhanden, wird nicht
                                            verändert.
                                            {row.differences.length > 0 ? (
                                                <ul>
                                                    {row.differences.map(
                                                        (text) => (
                                                            <li key={text}>
                                                                {text}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            ) : null}
                                        </>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <Table scrollLabel="Neue Kinder">
                <TableCaption>Neue Kinder (erste 20 Zeilen)</TableCaption>
                <TableHeader>
                    <TableRow>
                        <RowHead />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {validRows.length === 0 ? (
                        <TableEmpty colSpan={7}>Keine neuen Kinder.</TableEmpty>
                    ) : (
                        validRows.map((row) => (
                            <TableRow key={row.id}>
                                <RowCells row={row} />
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <div className="flex flex-wrap gap-2">
                <Button onClick={() => setConfirming(true)}>
                    Import übernehmen
                </Button>
                <Button
                    variant="outline"
                    onClick={() =>
                        router.post(`/verwaltung/importe/${run.id}/verwerfen`)
                    }
                >
                    Verwerfen
                </Button>
            </div>
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Import übernehmen?"
                description={`${summary.valid + form.data.include_duplicates.length} Kinder werden neu übernommen. Zeilen mit Fehlern und vorhandene Kinder bleiben unverändert.`}
                confirmLabel="Übernehmen"
                onConfirm={apply}
            />
        </AdminLayout>
    );
}
