import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';
import { formatDate } from '@/types/shared';

type Row = {
    id: string;
    line: number;
    family_name: string | null;
    given_name: string | null;
    born_on: string | null;
    guardians: number;
    class: string | null;
    school: string | null;
    teacher: string;
    teacher_email: string | null;
    errors: { code: string; message: string }[];
    duplicate: 'in_file' | 'existing' | null;
    differences: string[];
    warnings: string[];
    bista_missing: string[];
    /** Abgleich mit dem Bestand (#159 Teil B, Paket I2): nur die Art je Feld */
    matches: {
        school: string | null;
        class: string | null;
        teacher: string | null;
    };
};

type Suggestion = {
    token: string;
    type: 'school' | 'class' | 'teacher';
    value: string;
    suggestion: string;
    rows: number;
};

type ImportUrls = {
    mapping: string;
    preview: string;
    errors: string;
    apply: string;
    discard: string;
};

type Props = {
    urls: ImportUrls;
    layout: ImportLayout;
    run: {
        id: string;
        round: { id: string; name: string };
        municipality: string;
        row_count: number;
        file_encoding: string;
        denied_groups: string[];
    };
    summary: {
        rows: number;
        valid: number;
        errors: number;
        duplicates_in_file: number;
        existing: number;
        differences: number;
        missing: number;
        warnings: number;
        bista_incomplete: number;
        unassigned: number;
    };
    suggestions: Suggestion[];
    ignoredColumns: string[];
    /** Hinweise zu besonderen Angaben, die diese Person nicht ansehen darf (1432) */
    hiddenWarnings: boolean;
    errorRows: Row[];
    duplicateRows: Row[];
    validRows: Row[];
};

/** Art des Abgleichs als kurzer Zusatz; «!» = unsicher, bitte prüfen. */
function matchLabel(kind: string | null): string | null {
    switch (kind) {
        case 'new':
            return 'neu';
        case 'similar':
            return '! ähnlich';
        case 'none':
        case 'no_school':
            return 'ohne Klasse';
        case 'ambiguous':
            return '! mehrdeutig';
        case 'not_found':
            return '! nicht gefunden';
        case 'incomplete':
            return '! ohne Name';
        default:
            return null;
    }
}

function WithMatch({
    value,
    kind,
}: {
    value: string | null;
    kind: string | null;
}) {
    const label = matchLabel(kind);

    return (
        <>
            {value !== null && value !== '' ? value : '–'}
            {label !== null ? (
                <span className="block text-xs text-muted-foreground">
                    {label}
                </span>
            ) : null}
        </>
    );
}

const SUGGESTION_TYPE: Record<Suggestion['type'], string> = {
    school: 'Schulhaus',
    class: 'Klasse',
    teacher: 'Klassenlehrperson',
};

function RowCells({ row }: { row: Row }) {
    return (
        <>
            <TableCell numeric>{row.line}</TableCell>
            <TableCell>{row.family_name ?? '–'}</TableCell>
            <TableCell>{row.given_name ?? '–'}</TableCell>
            <TableCell>{formatDate(row.born_on)}</TableCell>
            <TableCell>
                <WithMatch value={row.class} kind={row.matches.class} />
            </TableCell>
            <TableCell>
                <WithMatch value={row.school} kind={row.matches.school} />
            </TableCell>
            <TableCell numeric>{row.guardians}</TableCell>
            <TableCell>
                <WithMatch value={row.teacher} kind={row.matches.teacher} />
            </TableCell>
            <TableCell>
                {row.bista_missing.length > 0 ? (
                    <span title={`Fehlt: ${row.bista_missing.join(', ')}`}>
                        ! {row.bista_missing.length} fehlen
                    </span>
                ) : (
                    'vollständig'
                )}
            </TableCell>
        </>
    );
}

function RowHead() {
    return (
        <>
            <TableHead numeric>Zeile</TableHead>
            <TableHead>Name</TableHead>
            <TableHead>Vorname</TableHead>
            <TableHead>Geburtsdatum</TableHead>
            <TableHead>Klasse</TableHead>
            <TableHead>Schulhaus</TableHead>
            <TableHead numeric>Eltern</TableHead>
            <TableHead>Klassenlehrperson</TableHead>
            <TableHead>BISTA</TableHead>
        </>
    );
}

/** V5 Import – Vorschau: Zusammenfassung, Fehler, Dubletten, erste Zeilen; übernehmen oder verwerfen (A1–A3). */
export default function ImportPreview({
    urls,
    layout,
    run,
    summary,
    errorRows,
    duplicateRows,
    validRows,
    ignoredColumns,
    hiddenWarnings,
    suggestions,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm<{
        include_duplicates: string[];
        accept_suggestions: string[];
    }>({
        include_duplicates: [],
        accept_suggestions: [],
    });
    const toggleSuggestion = (token: string, checked: boolean) => {
        const current = form.data.accept_suggestions.filter((x) => x !== token);
        form.setData(
            'accept_suggestions',
            checked ? [...current, token] : current,
        );
    };
    const toggle = (id: string, checked: boolean) => {
        const current = form.data.include_duplicates.filter((x) => x !== id);
        form.setData(
            'include_duplicates',
            checked ? [...current, id] : current,
        );
    };
    const apply = () =>
        new Promise<void>((resolve, reject) => {
            form.post(urls.apply, {
                onSuccess: () => resolve(),
                onError: () => reject(new Error('Übernahme fehlgeschlagen')),
            });
        });

    return (
        <ImportFrame layout={layout}>
            <Head title="Vorschau Import" />
            <PageBand
                title="Vorschau Import"
                badges={
                    <>
                        <Badge variant="outline">{run.municipality}</Badge>
                        <Badge variant="outline">{run.round.name}</Badge>
                    </>
                }
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => router.post(urls.discard)}
                        >
                            Verwerfen
                        </Button>
                        <Button onClick={() => setConfirming(true)}>
                            Import übernehmen
                        </Button>
                    </>
                }
            />
            <PageSection number={3} title="Zusammenfassung" columns={1}>
                <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                    <dt className="font-medium">Zeilen in der Datei</dt>
                    <dd>{summary.rows}</dd>
                    <dt className="font-medium">Neu zu übernehmen</dt>
                    <dd>{summary.valid}</dd>
                    <dt className="font-medium">
                        Mit Fehlern (nicht übernommen)
                    </dt>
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
                    <dt className="font-medium">Ohne Klasse übernommen</dt>
                    <dd>{summary.unassigned}</dd>
                </dl>
            </PageSection>
            {run.denied_groups.length > 0 ? (
                <Alert variant="warning">
                    Mit deiner Rolle lassen sich diese Angaben nicht
                    importieren: {run.denied_groups.join(', ')}. Diese Spalten
                    und Spalten mit unklarem Namen wurden nicht gespeichert.
                    Fehlt eine andere Spalte, sie in der Datei eindeutig
                    benennen und die Liste neu hochladen. Sollen auch die
                    genannten Angaben mitkommen, diesen Import verwerfen und die
                    Liste von einer Person mit diesem Recht hochladen lassen:
                    Bei schon erfassten Kindern trägt ein Import nichts nach.
                </Alert>
            ) : null}
            {summary.unassigned > 0 ? (
                <Alert variant="info">
                    {summary.unassigned === 1
                        ? '1 Kind wird'
                        : `${summary.unassigned} Kinder werden`}{' '}
                    ohne Klasse übernommen (Klasse fehlt oder lässt sich nicht
                    eindeutig zuordnen). Die Zuteilung zu einer Klasse folgt
                    danach von Hand unter «Kinder ohne Klasse».
                </Alert>
            ) : null}
            {suggestions.length > 0 ? (
                <PageSection
                    id="aehnliche-namen"
                    title="Ähnliche Namen prüfen («!»)"
                    columns={1}
                    description={
                        <p>
                            Diese Namen aus der Datei sind ähnlich wie
                            bestehende. Ohne Häkchen wird ein neuer Eintrag
                            angelegt bzw. bei der Klassenlehrperson keine
                            zugeordnet.
                        </p>
                    }
                >
                    <ul className="flex flex-col gap-2">
                        {suggestions.map((s) => (
                            <li key={s.token}>
                                <Checkbox
                                    label={`${SUGGESTION_TYPE[s.type]} «${s.value}» (${s.rows} ${s.rows === 1 ? 'Zeile' : 'Zeilen'}): bestehend «${s.suggestion}» verwenden`}
                                    checked={form.data.accept_suggestions.includes(
                                        s.token,
                                    )}
                                    onChange={(e) =>
                                        toggleSuggestion(
                                            s.token,
                                            e.target.checked,
                                        )
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            {ignoredColumns.length > 0 ? (
                <Alert variant="info">
                    Diese Spalten der Datei wurden nicht übernommen und
                    verworfen: {ignoredColumns.join(', ')}.
                </Alert>
            ) : null}
            {summary.warnings > 0 ? (
                <Alert variant="warning">
                    {summary.warnings} Zeilen mit Hinweisen (z. B. Prüfziffer
                    der AHV-Nummer). Sie werden übernommen. Die
                    Klassenlehrperson prüft die Personalien, die AHV-Nummer das
                    Sekretariat auf der Seite des Kindes.
                </Alert>
            ) : null}
            {hiddenWarnings ? (
                <Alert variant="info">
                    Bei den besonderen Angaben gibt es Hinweise. Ansehen und
                    prüfen kann sie nur das Sekretariat, nach der Übernahme auf
                    der Seite des Kindes.
                </Alert>
            ) : null}
            {summary.bista_incomplete > 0 ? (
                <Alert variant="warning">
                    {summary.bista_incomplete === 1
                        ? '1 Kind ist'
                        : `${summary.bista_incomplete} Kinder sind`}{' '}
                    für die BISTA unvollständig (AHV-Nummer, Name, Vorname,
                    Geschlecht, Geburtsdatum, Nationalität, Erstsprache oder ISR
                    fehlt). Sie werden übernommen und markiert; die Angaben
                    müssen vor dem Abschluss der Liste ergänzt werden.
                </Alert>
            ) : null}
            {summary.missing > 0 ? (
                <Alert variant="info">
                    {summary.missing} früher eingelesene Kinder dieser
                    Schulgemeinde fehlen in der Datei. Sie bleiben gespeichert;
                    bitte bei der Schulgemeinde nachfragen.
                </Alert>
            ) : null}

            <TablePanel>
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
                            <TableEmpty colSpan={9}>Keine Fehler.</TableEmpty>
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
            </TablePanel>
            {errorRows.length > 0 ? (
                <p>
                    <a
                        href={urls.errors}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Fehlerliste herunterladen (ohne Namen)
                    </a>
                </p>
            ) : null}

            <TablePanel>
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
                            <TableEmpty colSpan={9}>
                                Keine Dubletten.
                            </TableEmpty>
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
                                                    toggle(
                                                        row.id,
                                                        e.target.checked,
                                                    )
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
            </TablePanel>

            <TablePanel>
                <Table scrollLabel="Neue Kinder">
                    <TableCaption>Neue Kinder (erste 20 Zeilen)</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <RowHead />
                            <TableHead>Hinweise</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {validRows.length === 0 ? (
                            <TableEmpty colSpan={10}>
                                Keine neuen Kinder.
                            </TableEmpty>
                        ) : (
                            validRows.map((row) => (
                                <TableRow key={row.id}>
                                    <RowCells row={row} />
                                    <TableCell>
                                        {row.warnings.length === 0 ? (
                                            '–'
                                        ) : (
                                            <ul>
                                                {row.warnings.map((text) => (
                                                    <li key={text}>{text}</li>
                                                ))}
                                            </ul>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>

            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Import übernehmen?"
                description={`${summary.valid + form.data.include_duplicates.length} Kinder werden neu übernommen. Zeilen mit Fehlern und vorhandene Kinder bleiben unverändert.`}
                confirmLabel="Übernehmen"
                onConfirm={apply}
            />
        </ImportFrame>
    );
}
