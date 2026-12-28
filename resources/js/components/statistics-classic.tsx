import { router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Field,
    NativeSelect,
    StatCount,
    StatCountLegend,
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
import { ArchivedNotice } from '@/components/archived-notice';
import { RoundSelect } from '@/components/overview-layout';
import { StatisticsScope } from '@/components/statistics-scope';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import type { AdminStatistics, StatTable } from '@/types/statistics';

/** Statistik im Stil «Klassisch» (#663): der ursprüngliche Aufbau mit nummerierten Abschnitten und je Auswertung einer Tabelle. */
export function StatisticsClassic({
    rounds,
    round,
    statistics,
    sensitive,
    threshold,
    archive_hidden,
    own_houses,
}: AdminStatistics) {
    return (
        <>
            <PageBand
                title="Statistik"
                badges={
                    round !== null ? (
                        <>
                            <Badge variant="outline">{round.name}</Badge>
                            <Badge variant="secondary">
                                {round.status_label}
                            </Badge>
                        </>
                    ) : undefined
                }
            >
                Nur Anzahlen, keine Namen. Werte von 1 bis {threshold - 1}{' '}
                erscheinen als «&lt; {threshold}»; Zahlen, aus denen sie sich
                zurückrechnen liessen, als «–». Die Statistik lässt sich nicht
                exportieren.
            </PageBand>

            <StatisticsScope
                ownHouses={own_houses}
                archiveHidden={archive_hidden}
            />
            {archive_hidden && round !== null ? (
                <RoundSelect
                    url="/verwaltung/statistik"
                    rounds={rounds}
                    round={round}
                />
            ) : round === null || statistics === null ? (
                <Alert variant="info">Es gibt noch keine Einschulung.</Alert>
            ) : (
                <>
                    <PageSection number={1} title="Einschulung" columns={1}>
                        <Field label="Einschulung">
                            <NativeSelect
                                value={round.id}
                                onChange={(e) =>
                                    router.get(
                                        '/verwaltung/statistik',
                                        { einschulung: e.target.value },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {rounds.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name} ({r.school_year})
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <p>
                            {round.name} ({round.school_year_long}) – Status:{' '}
                            <strong>{round.status_label}</strong> – Klassen:{' '}
                            {statistics.classes_count} – Kinder:{' '}
                            <StatCount value={statistics.students_total} />
                        </p>
                        <ArchivedNotice statistics={statistics} />
                    </PageSection>

                    <PageSection
                        number={2}
                        title="Verteilung"
                        description={
                            <>
                                {!sensitive ? (
                                    <p>
                                        Die Verteilung der Abteilungen, die
                                        Anforderungsstufen und die Zahlen zu den
                                        Zuteilungsentscheiden sehen nur Personen
                                        mit dem Recht «Statistik mit Verteilung
                                        der Abteilungen lesen».
                                    </p>
                                ) : (
                                    <p>
                                        Gezählt wird je Kind der jüngste
                                        eingereichte Entscheid, auch jener der
                                        Schulpflege. Hat ein Rekurs die
                                        Abteilung geändert, zählt die neue.
                                    </p>
                                )}
                            </>
                        }
                        panel={false}
                    >
                        {statistics.tables.map((table) => (
                            <StatisticsTable key={table.key} table={table} />
                        ))}
                    </PageSection>

                    <PageSection
                        number={3}
                        title="Total der Sek in dieser Einschulung"
                        columns={1}
                    >
                        <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                            {statistics.round_totals.map((item) => (
                                <div key={item.key} className="contents">
                                    <dt className="text-muted-foreground">
                                        {item.label}
                                    </dt>
                                    <dd>
                                        <StatCount value={item.value} />
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <StatCountLegend />
                    </PageSection>
                </>
            )}
        </>
    );
}

function StatisticsTable({ table }: { table: StatTable }) {
    const hasRowTotal = table.rows.some((row) => row.total !== null);
    const totals = table.totals;
    const colSpan = table.columns.length + 1 + (hasRowTotal ? 1 : 0);

    return (
        <div className="flex flex-col gap-2">
            <TablePanel>
                <Table scrollLabel={table.caption}>
                    <TableCaption>{table.caption}</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{table.row_header}</TableHead>
                            {table.columns.map((column) => (
                                <TableHead key={column.key} numeric>
                                    {column.label}
                                </TableHead>
                            ))}
                            {hasRowTotal ? (
                                <TableHead numeric>Kinder</TableHead>
                            ) : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {table.rows.length === 0 ? (
                            <TableEmpty colSpan={colSpan}>
                                Noch keine Schulgemeinde erfasst.
                            </TableEmpty>
                        ) : (
                            table.rows.map((row) => (
                                <TableRow key={row.label}>
                                    <TableHead scope="row">
                                        {row.label}
                                    </TableHead>
                                    {table.columns.map((column) => (
                                        <TableCell key={column.key} numeric>
                                            <StatCount
                                                value={row.cells[column.key]}
                                            />
                                        </TableCell>
                                    ))}
                                    {hasRowTotal && row.total !== null ? (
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
                                {hasRowTotal ? (
                                    <TableCell numeric>
                                        {table.grand_total !== null ? (
                                            <StatCount
                                                value={table.grand_total}
                                            />
                                        ) : null}
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        </TableFooter>
                    ) : null}
                </Table>
            </TablePanel>
            <StatCountLegend />
        </div>
    );
}
