import { Head } from '@inertiajs/react';
import { Alert, Badge, StatCount, StatCountLegend } from '@eduksx/ui';
import type { StatValue } from '@eduksx/ui';
import { RoundSelect } from '@/components/overview-layout';
import { PageBand, PageSection } from '@/components/page-layout';
import StatBars, { visibleMax } from '@/components/stat-bars';
import AdminLayout from '@/layouts/admin-layout';

type StatTable = {
    key: string;
    caption: string;
    columns: { key: string; label: string }[];
    rows: { label: string; cells: Record<string, StatValue> }[];
    /** Total je Abteilung wie in der Statistik; null ohne Total */
    totals: Record<string, StatValue> | null;
};

/**
 * Überblick › Dashboard der Verwaltung Sek (#564): dieselbe Ausgabe wie die Statistik, als Balken. Es rechnet nichts
 * nach; was der Server nicht liefert oder unterdrückt, erscheint auch hier nicht. Kein Export.
 */
export default function Dashboard({
    rounds,
    round,
    statistics,
    threshold,
}: {
    rounds: { id: string; name: string }[];
    round: { id: string; name: string; status_label: string } | null;
    statistics: {
        tables: StatTable[];
        round_totals: { key: string; label: string; value: StatValue }[];
        classes_count: number;
        students_total: StatValue;
    } | null;
    threshold: number;
}) {
    return (
        <AdminLayout>
            <Head title="Dashboard" />
            <PageBand
                title="Dashboard"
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
                Die Zahlen der Statistik als Balken. Werte von 1 bis{' '}
                {threshold - 1} erscheinen als «&lt; {threshold}», Zahlen, aus
                denen sie sich zurückrechnen liessen, als «–»; beide ohne
                Balken.
            </PageBand>
            {round === null || statistics === null ? (
                <Alert variant="info">Es gibt noch keine Einschulung.</Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/verwaltung/dashboard"
                        rounds={rounds}
                        round={round}
                    />
                    <p>
                        Klassen: {statistics.classes_count} – Kinder:{' '}
                        <StatCount value={statistics.students_total} />
                    </p>
                    {statistics.tables.map((table) => {
                        const rows =
                            table.totals === null || table.rows.length === 0
                                ? table.rows
                                : [
                                      ...table.rows,
                                      { label: 'Total', cells: table.totals },
                                  ];
                        const max = visibleMax(
                            rows.flatMap((row) => Object.values(row.cells)),
                        );

                        return (
                            <PageSection
                                key={table.key}
                                title={table.caption}
                                columns={1}
                            >
                                {table.rows.length === 0 ? (
                                    <p>Noch keine Schulgemeinde erfasst.</p>
                                ) : (
                                    table.columns.map((column) => (
                                        <StatBars
                                            key={column.key}
                                            title={column.label}
                                            max={max}
                                            bars={rows.map((row) => ({
                                                label: row.label,
                                                value: row.cells[column.key],
                                            }))}
                                        />
                                    ))
                                )}
                            </PageSection>
                        );
                    })}
                    <PageSection
                        title="Total der Sek in dieser Einschulung"
                        columns={1}
                    >
                        <StatBars
                            title="Anzahl Kinder"
                            max={visibleMax(
                                statistics.round_totals.map((t) => t.value),
                            )}
                            bars={statistics.round_totals}
                        />
                        <StatCountLegend />
                    </PageSection>
                </>
            )}
        </AdminLayout>
    );
}
