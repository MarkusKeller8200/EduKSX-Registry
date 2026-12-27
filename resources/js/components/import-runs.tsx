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
    cn,
} from '@eduksx/ui';
import { ChevronDown, History } from '@eduksx/ui/lucide';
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
