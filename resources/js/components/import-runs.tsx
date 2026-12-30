import { Link } from '@inertiajs/react';
import {
    Badge,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { ChevronDown, History } from '@eduksx/ui/lucide';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { FOCUS_RING } from '@/lib/focus';
import { formatDate } from '@/types/shared';

export type ImportRun = {
    id: string;
    municipality: string;
    status: string;
    created_at: string | null;
    row_count: number;
    error_count: number;
    duplicate_count: number;
    created_count: number;
    /** offener Import: dort weiterfahren */
    continue_url: string | null;
    /** Importprotokoll, fehlt bei Importen vor #627 */
    report_url: string | null;
};

const IMPORT_STATUS: Record<
    string,
    { label: string; variant: 'success' | 'warning' | 'outline' }
> = {
    mapping: { label: 'Offen: Spalten zuordnen', variant: 'warning' },
    preview: { label: 'Offen: Daten prüfen', variant: 'warning' },
    applied: { label: 'Importiert', variant: 'success' },
    discarded: { label: 'Verworfen', variant: 'outline' },
};

const linkClass = cn(
    'rounded-sm font-semibold text-link underline underline-offset-4',
    FOCUS_RING,
);

/** Importhistorie einer Einschulung (#626), aufklappbar; ein offener Import klappt sie auf. */
export default function ImportRuns({ imports }: { imports: ImportRun[] }) {
    if (useStil() === 'klassisch') {
        return <ClassicRuns imports={imports} />;
    }
    if (imports.length === 0) {
        return (
            <section
                aria-label="Bisherige Importe"
                className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-border bg-card px-5 py-4 text-card-foreground shadow-card"
            >
                <History className="size-5" aria-hidden />
                <h2 className="font-semibold">Bisherige Importe</h2>
                <p className="text-sm text-muted-foreground">
                    Noch keine Listen eingelesen.
                </p>
            </section>
        );
    }
    const open = imports.filter((run) => run.continue_url !== null).length;

    return (
        <details
            open={open > 0}
            className="group rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <summary
                className={cn(
                    'flex cursor-pointer list-none flex-wrap items-center gap-x-4 gap-y-1 rounded-xl px-5 py-4 [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <History className="size-5" aria-hidden />
                <h2 className="font-semibold">Bisherige Importe</h2>
                <span className="text-sm text-muted-foreground">
                    {imports.length === 1
                        ? '1 Liste'
                        : `${imports.length} Listen`}
                    {open > 0 ? `, davon ${open} offen` : ''}
                </span>
                <ChevronDown
                    className="ml-auto size-5 transition-transform group-open:rotate-180"
                    aria-hidden
                />
            </summary>
            <div className="border-t border-border">
                <Table scrollLabel="Bisherige Importe">
                    <TableCaption className="sr-only">
                        Bisherige Importe dieser Einschulung
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Datum</TableHead>
                            <TableHead>Schulgemeinde</TableHead>
                            <TableHead numeric>Zeilen</TableHead>
                            <TableHead numeric>Fehler</TableHead>
                            <TableHead numeric>Dubletten</TableHead>
                            <TableHead numeric>Importiert</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead>Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {imports.map((run) => (
                            <TableRow key={run.id}>
                                <TableCell>
                                    {formatDate(run.created_at)}
                                </TableCell>
                                <TableCell>{run.municipality}</TableCell>
                                <TableCell numeric>{run.row_count}</TableCell>
                                <TableCell numeric>{run.error_count}</TableCell>
                                <TableCell numeric>
                                    {run.duplicate_count}
                                </TableCell>
                                <TableCell numeric>
                                    {run.created_count}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            IMPORT_STATUS[run.status]
                                                ?.variant ?? 'outline'
                                        }
                                    >
                                        {IMPORT_STATUS[run.status]?.label ??
                                            run.status}
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    {run.continue_url !== null ? (
                                        <Link
                                            href={run.continue_url}
                                            className={linkClass}
                                            aria-label={`Import ${run.municipality} vom ${formatDate(run.created_at)} fortsetzen`}
                                        >
                                            Fortsetzen
                                        </Link>
                                    ) : run.report_url !== null ? (
                                        <a
                                            href={run.report_url}
                                            className={linkClass}
                                            aria-label={`Protokoll ${run.municipality} vom ${formatDate(run.created_at)} herunterladen`}
                                        >
                                            Protokoll
                                        </a>
                                    ) : (
                                        '–'
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </details>
    );
}

/** Importhistorie im Stil «Klassisch»: immer offen, als Abschnitt unter dem Schritt. */
function ClassicRuns({ imports }: { imports: ImportRun[] }) {
    return (
        <PageSection
            number={3}
            title="Bisherige Importe"
            panel={false}
            className="border-t pt-6"
        >
            <ClassicTable
                title="Importe dieser Einschulung"
                note={
                    imports.length === 1
                        ? '1 Liste'
                        : `${imports.length} Listen`
                }
                empty="Noch keine Listen eingelesen."
                columns={[
                    { label: 'Datum', width: 'w-28' },
                    { label: 'Schulgemeinde' },
                    { label: 'Zeilen', width: 'w-20', numeric: true },
                    { label: 'Fehler', width: 'w-20', numeric: true },
                    { label: 'Dubletten', width: 'w-24', numeric: true },
                    { label: 'Importiert', width: 'w-24', numeric: true },
                    { label: 'Stand', width: 'w-52 pl-6' },
                    { label: 'Aktion', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {imports.map((run) => (
                    <TableRow key={run.id}>
                        <TableCell>{formatDate(run.created_at)}</TableCell>
                        <TableCell className="font-medium">
                            {run.municipality}
                        </TableCell>
                        <TableCell numeric>{run.row_count}</TableCell>
                        <TableCell numeric>{run.error_count}</TableCell>
                        <TableCell numeric>{run.duplicate_count}</TableCell>
                        <TableCell numeric>{run.created_count}</TableCell>
                        <TableCell className="pl-6">
                            <Badge
                                variant={
                                    IMPORT_STATUS[run.status]?.variant ??
                                    'outline'
                                }
                            >
                                {IMPORT_STATUS[run.status]?.label ?? run.status}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            {run.continue_url === null &&
                            run.report_url === null ? (
                                '–'
                            ) : (
                                <ButtonRow
                                    stack={false}
                                    className={BUTTON_COLUMNS[1]}
                                >
                                    {run.continue_url !== null ? (
                                        <Link
                                            href={run.continue_url}
                                            className={buttonClasses()}
                                            aria-label={`Import ${run.municipality} vom ${formatDate(run.created_at)} fortsetzen`}
                                        >
                                            Fortsetzen
                                        </Link>
                                    ) : (
                                        <a
                                            href={run.report_url ?? undefined}
                                            className={buttonClasses({
                                                variant: 'outline',
                                            })}
                                            aria-label={`Protokoll ${run.municipality} vom ${formatDate(run.created_at)} herunterladen`}
                                        >
                                            Protokoll
                                        </a>
                                    )}
                                </ButtonRow>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}
