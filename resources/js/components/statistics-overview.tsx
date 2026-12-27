import {
    Card,
    StatCount,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ShieldCheck } from '@eduksx/ui/lucide';
import { ArchivedNotice } from '@/components/archived-notice';
import { RoundPicker } from '@/components/round-picker';
import type {
    AdminStatistics,
    RoundStatistics,
    StatTable,
} from '@/types/statistics';

/** Stand der Bearbeitung; alles Übrige steht unter «Weitere Angaben» */
const PROGRESS_KEYS = ['decided', 'ze2', 'completed'];

export function StatisticsRoundPicker({
    rounds,
    current,
    page,
}: {
    rounds: AdminStatistics['rounds'];
    current: string;
    page: string;
}) {
    return (
        <RoundPicker
            rounds={rounds.map((r) => ({
                id: r.id,
                school_year: r.school_year_long,
            }))}
            current={current}
            href={(id) => `${page}?einschulung=${id}`}
        />
    );
}

/**
 * Statistik (#663): Gemeindevergleich in einer Tabelle, darunter Bearbeitungsstand und weitere Angaben. Alle Werte kommen
 * fertig unterdrückt vom Server, hier wird nichts nachgerechnet.
 */
export function StatisticsOverview({
    statistics,
    sensitive,
    threshold,
}: {
    statistics: RoundStatistics;
    sensitive: boolean;
    threshold: number;
}) {
    const { tables, round_totals: totals } = statistics;
    const municipalities = tables.find((t) => t.key === 'students');
    // Mit Abteilungen je Schulgemeinde steht das Total schon in dieser Tabelle
    const combined = tables.some(
        (t) => t.key === 'division' && t.totals !== null,
    );
    const progress = totals.filter((t) => PROGRESS_KEYS.includes(t.key));
    const others = totals.filter((t) => !PROGRESS_KEYS.includes(t.key));

    return (
        <div className="flex flex-col gap-5">
            <p className="text-lg">
                {municipalities?.rows.length ?? 0} Schulgemeinden ·{' '}
                {statistics.classes_count} Klassen ·{' '}
                <StatCount value={statistics.students_total} /> Kinder
            </p>
            <ArchivedNotice statistics={statistics} />
            {tables
                .filter((table) => !combined || table.key !== 'students')
                .map((table) => (
                    <CountTable
                        key={table.key}
                        table={table}
                        title={
                            combined && table.key === 'division'
                                ? 'Kinder je Schulgemeinde'
                                : table.caption
                        }
                    />
                ))}
            <div className="grid items-start gap-5 md:grid-cols-2">
                {progress.length > 0 ? (
                    <CountList title="Bearbeitungsstand" items={progress} />
                ) : null}
                {others.length > 0 ? (
                    <CountList title="Weitere Angaben" items={others} />
                ) : null}
            </div>
            <div className="flex gap-3 rounded-xl border border-border bg-secondary p-4 text-secondary-foreground">
                <ShieldCheck className="size-6 shrink-0" aria-hidden />
                <div className="flex max-w-4xl flex-col gap-1 text-sm">
                    <p>
                        Wir zeigen nur Anzahlen, keine Namen. 1 bis{' '}
                        {threshold - 1} Kinder erscheinen als «&lt; {threshold}
                        ». Ein Strich («–») steht, wo sich eine kleine Zahl
                        zurückrechnen liesse. Die Statistik lässt sich nicht
                        exportieren.
                    </p>
                    {sensitive ? null : (
                        <p>
                            Die Abteilungen, die Anforderungsstufen und die
                            Zahlen zu den Zuteilungsentscheiden sehen nur
                            Personen mit dem Recht «Statistik mit Verteilung der
                            Abteilungen lesen».
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}

function CountTable({ table, title }: { table: StatTable; title: string }) {
    const rowTotal = table.rows.some((row) => row.total !== null);
    const { totals } = table;

    return (
        <Card className="flex min-w-0 flex-col gap-3 p-4 sm:p-5">
            <h2 className="font-title text-xl font-bold">{title}</h2>
            <Table scrollLabel={title}>
                <TableCaption className="sr-only">{table.caption}</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>{table.row_header}</TableHead>
                        {table.columns.map((column) => (
                            <TableHead key={column.key} numeric>
                                {column.label}
                            </TableHead>
                        ))}
                        {rowTotal ? <TableHead numeric>Total</TableHead> : null}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {table.rows.length === 0 ? (
                        <TableEmpty
                            colSpan={table.columns.length + (rowTotal ? 2 : 1)}
                        >
                            Noch keine Schulgemeinde erfasst.
                        </TableEmpty>
                    ) : (
                        table.rows.map((row) => (
                            <TableRow key={row.label}>
                                <TableHead scope="row">{row.label}</TableHead>
                                {table.columns.map((column) => (
                                    <TableCell key={column.key} numeric>
                                        <StatCount
                                            value={row.cells[column.key]}
                                        />
                                    </TableCell>
                                ))}
                                {row.total !== null ? (
                                    <TableCell numeric>
                                        <StatCount value={row.total} />
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))
                    )}
                </TableBody>
                {totals !== null ? (
                    <TableFooter>
                        <TableRow>
                            <TableHead scope="row">Total</TableHead>
                            {table.columns.map((column) => (
                                <TableCell key={column.key} numeric>
                                    <StatCount value={totals[column.key]} />
                                </TableCell>
                            ))}
                            {rowTotal && table.grand_total !== null ? (
                                <TableCell numeric>
                                    <StatCount value={table.grand_total} />
                                </TableCell>
                            ) : null}
                        </TableRow>
                    </TableFooter>
                ) : null}
            </Table>
        </Card>
    );
}

function CountList({
    title,
    items,
}: {
    title: string;
    items: RoundStatistics['round_totals'];
}) {
    return (
        <Card className="flex flex-col gap-2 p-4 sm:p-5">
            <h2 className="font-title text-xl font-bold">{title}</h2>
            <dl className="flex flex-col divide-y divide-border">
                {items.map((item) => (
                    <div
                        key={item.key}
                        className="flex items-baseline justify-between gap-4 py-2"
                    >
                        <dt>{item.label}</dt>
                        <dd className="tabular-nums">
                            <StatCount value={item.value} />
                        </dd>
                    </div>
                ))}
            </dl>
        </Card>
    );
}
