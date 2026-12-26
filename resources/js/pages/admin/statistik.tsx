import { Head, router } from '@inertiajs/react';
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
import type { StatValue } from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type RoundOption = { id: string; name: string; school_year: string };

type Round = {
    id: string;
    name: string;
    school_year_long: string;
    status_label: string;
};

type StatTable = {
    key: string;
    caption: string;
    /** Kopf der Zeilen, z. B. «Gemeinde» oder «Niveaufach» (#124) */
    row_header: string;
    columns: { key: string; label: string }[];
    rows: {
        label: string;
        cells: Record<string, StatValue>;
        total: StatValue | null;
    }[];
    /** null: kein Spaltentotal (Stufen je Niveaufach lassen sich nicht zusammenzählen) */
    totals: Record<string, StatValue> | null;
    grand_total: StatValue | null;
};

type Statistics = {
    tables: StatTable[];
    round_totals: { key: string; label: string; value: StatValue }[];
    classes_count: number;
    students_total: StatValue;
    /** Tag, an dem die Zahlen vor der Löschung der Kinder festgehalten wurden (#615) */
    archived_on?: string | null;
    /** Zahlen, die dabei nicht mehr zu ermitteln waren */
    missing?: string[];
};

/**
 * Überblick › Statistik (#64, #564, KONZEPT-ADMIN AD17, AD18; Kleinzahlregel #55): nur Aggregate je Gemeinde und
 * Einschulung. Alle Werte kommen fertig unterdrückt vom Server («< 5», «–»); hier wird nichts nachgerechnet.
 * Kein Export (AD18). Die Verteilung der Abteilungen liefert der Server nur mit `statistics.read_sensitive`.
 */
export default function AdminStatistics({
    rounds,
    round,
    statistics,
    sensitive,
    threshold,
}: {
    rounds: RoundOption[];
    round: Round | null;
    statistics: Statistics | null;
    sensitive: boolean;
    threshold: number;
}) {
    return (
        <AdminLayout>
            <Head title="Statistik" />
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

            {round === null || statistics === null ? (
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
                        {statistics.archived_on ? (
                            <Alert variant="info">
                                Die Zahlen wurden am{' '}
                                {formatDate(statistics.archived_on)}{' '}
                                festgehalten. Danach werden die Daten der Kinder
                                gelöscht; die Zahlen bleiben und ändern sich
                                nicht mehr.
                                {statistics.missing?.length
                                    ? ` Nicht mehr zu ermitteln: ${statistics.missing.join(', ')}.`
                                    : null}
                            </Alert>
                        ) : null}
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
                                ) : null}
                                <p>
                                    Der Stand «Schulpflege» folgt mit dem
                                    Prozess nach VSA.
                                </p>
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
        </AdminLayout>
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
