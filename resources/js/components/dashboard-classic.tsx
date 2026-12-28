import {
    Alert,
    Badge,
    StatCount,
    StatCountLegend,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ArchivedNotice } from '@/components/archived-notice';
import { ClassicTable } from '@/components/classic-table';
import { RoundSelect } from '@/components/overview-layout';
import { StatisticsScope } from '@/components/statistics-scope';
import { PageBand, PageSection } from '@/components/page-layout';
import { RoundProgress } from '@/components/round-progress';
import StatBars, { visibleMax } from '@/components/stat-bars';
import { StepStatusBadge } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import { byUrgency, deadlineText } from '@/lib/workflow';
import type { DashboardPage } from '@/types/dashboard';
import { formatDate } from '@/types/shared';

/** Dashboard im Stil «Klassisch» (#662): die Zahlen der Statistik als Balken, Bearbeitungsstand und Aufgaben als Tabelle. */
export function DashboardClassic({
    rounds,
    round,
    statistics,
    threshold,
    archive_hidden,
    own_houses,
    progress,
    tasks,
    closed,
}: DashboardPage) {
    return (
        <>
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
            <StatisticsScope
                ownHouses={own_houses}
                archiveHidden={archive_hidden}
            />
            {archive_hidden && round !== null ? (
                <RoundSelect
                    url="/verwaltung/dashboard"
                    rounds={rounds}
                    round={round}
                />
            ) : round === null || statistics === null ? (
                <Alert variant="info">Es gibt noch keine Einschulung.</Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/verwaltung/dashboard"
                        rounds={rounds}
                        round={round}
                    />
                    <p>
                        Schulgemeinden:{' '}
                        {statistics.tables.find((t) => t.key === 'students')
                            ?.rows.length ?? 0}{' '}
                        – Klassen: {statistics.classes_count} – Kinder:{' '}
                        <StatCount value={statistics.students_total} />
                    </p>
                    {closed ? (
                        <Alert variant="info">
                            Die Einschulung ist abgeschlossen. Es gibt keine
                            offenen Arbeiten mehr.
                        </Alert>
                    ) : null}
                    <ArchivedNotice statistics={statistics} />
                    {tasks !== null ? (
                        <PageSection title="Aufgaben" panel={false}>
                            <ClassicTable
                                title="Offene Arbeiten und Fristen"
                                minWidth="min-w-[52rem]"
                                actions={
                                    <TextLink
                                        href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                                    >
                                        Zum Ablauf
                                    </TextLink>
                                }
                                columns={[
                                    { label: 'Schritt' },
                                    { label: 'Zuständig', width: 'w-[12rem]' },
                                    { label: 'Frist', width: 'w-[13rem]' },
                                    { label: 'Stand', width: 'w-[12rem]' },
                                    { label: 'Funktion', width: 'w-[14rem]' },
                                ]}
                                empty="Alle Schritte sind abgeschlossen."
                            >
                                {byUrgency(tasks).map((task) => (
                                    <TableRow key={task.key}>
                                        <TableCell>
                                            {task.label}
                                            {task.current
                                                ? ' (nächster Schritt)'
                                                : ''}
                                        </TableCell>
                                        <TableCell>{task.office}</TableCell>
                                        <TableCell>
                                            {task.deadline
                                                ? `${formatDate(task.deadline)} (${deadlineText(task.deadline)})`
                                                : 'keine'}
                                        </TableCell>
                                        <TableCell>
                                            <StepStatusBadge step={task} />
                                        </TableCell>
                                        <TableCell>
                                            {task.link ? (
                                                <TextLink href={task.link.href}>
                                                    {task.link.label}
                                                </TextLink>
                                            ) : (
                                                'keine'
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </ClassicTable>
                        </PageSection>
                    ) : null}
                    {statistics.students_total === 0 ? (
                        <Alert variant="info">
                            Noch keine Kinder erfasst. Verteilung und
                            Bearbeitungsstand erscheinen, sobald die ersten
                            Klassenlisten importiert sind.
                        </Alert>
                    ) : (
                        <>
                            {progress.length > 0 ? (
                                <PageSection
                                    title="Bearbeitungsstand"
                                    columns={1}
                                >
                                    <RoundProgress items={progress} />
                                    <TextLink
                                        href={`/verwaltung/statistik?einschulung=${round.id}`}
                                    >
                                        Zur Statistik
                                    </TextLink>
                                </PageSection>
                            ) : null}
                            {statistics.tables.map((table) => {
                                const rows =
                                    table.totals === null ||
                                    table.rows.length === 0
                                        ? table.rows
                                        : [
                                              ...table.rows,
                                              {
                                                  label: 'Total',
                                                  cells: table.totals,
                                              },
                                          ];
                                const max = visibleMax(
                                    rows.flatMap((row) =>
                                        Object.values(row.cells),
                                    ),
                                );

                                return (
                                    <PageSection
                                        key={table.key}
                                        title={table.caption}
                                        columns={1}
                                    >
                                        {table.rows.length === 0 ? (
                                            <p>
                                                Noch keine Schulgemeinde
                                                erfasst.
                                            </p>
                                        ) : (
                                            table.columns.map((column) => (
                                                <StatBars
                                                    key={column.key}
                                                    title={column.label}
                                                    max={max}
                                                    bars={rows.map((row) => ({
                                                        label: row.label,
                                                        value: row.cells[
                                                            column.key
                                                        ],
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
                                        statistics.round_totals.map(
                                            (t) => t.value,
                                        ),
                                    )}
                                    bars={statistics.round_totals}
                                />
                                <StatCountLegend />
                            </PageSection>
                        </>
                    )}
                </>
            )}
        </>
    );
}
