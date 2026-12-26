import { Link } from '@inertiajs/react';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageSection, TablePanel } from '@/components/page-layout';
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
};

const IMPORT_STATUS: Record<string, string> = {
    mapping: 'Spalten zuordnen',
    preview: 'Vorschau',
    applied: 'Übernommen',
    discarded: 'Verworfen',
};

/** Eingelesene Listen einer Einschulung (Story A1), auf «Kinder importieren» (#572). */
export default function ImportRuns({ imports }: { imports: ImportRun[] }) {
    return (
        <PageSection
            title="Importe"
            panel={false}
            description={<p>Eingelesene Listen dieser Einschulung.</p>}
        >
            <TablePanel>
                <Table scrollLabel="Importe">
                    <TableCaption>Importe dieser Einschulung</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Schulgemeinde</TableHead>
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
                                    <TableCell numeric>
                                        {run.row_count}
                                    </TableCell>
                                    <TableCell numeric>
                                        {run.error_count}
                                    </TableCell>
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
            </TablePanel>
        </PageSection>
    );
}
