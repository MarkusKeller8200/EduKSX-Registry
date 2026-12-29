import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { OverviewLayout, RoundSelect } from '@/components/overview-layout';
import type { OverviewArea, OverviewRound } from '@/components/overview-layout';
import { useStil } from '@eduksx/ui/experimental';
import { TablePanel } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';
import { PrimaryStatistics } from '@/components/primary-statistics';
import type { PrimarySummary } from '@/components/primary-statistics';
import { TeacherStatistics } from '@/components/teacher-statistics';
import type { TeacherProgress } from '@/components/teacher-statistics';
import type { CockpitClass } from '@/types/cockpit';
import { FOCUS_RING } from '@/lib/focus';

/**
 * Überblick › Statistik für Schulverwaltung Primar (eigene Gemeinde) und Klassenlehrpersonen (eigene Klasse), #564.
 * Nur Anzahlen, fertig vom Server.
 */
export default function OwnStatistics({
    area,
    rounds,
    round,
    note,
    tables,
    summary = null,
    municipality = null,
    progress = null,
    class: klass,
}: {
    area: OverviewArea;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    note: string;
    tables: {
        caption: string;
        rows: { label: string; value: number | string; href?: string | null }[];
    }[];
    /** nur Schulverwaltung Primar: Karten und Ring in «Campus»; «Klassisch» zeigt dieselben Zahlen als Tabelle */
    summary?: PrimarySummary | null;
    municipality?: string | null;
    /** nur Klassenlehrperson: Fortschritt der eigenen Klasse in «Campus» */
    progress?: TeacherProgress | null;
    class?: CockpitClass;
}) {
    const classic = useStil() === 'klassisch';
    if (summary !== null && round !== null && !classic) {
        return (
            <OverviewLayout area={area}>
                <Head title="Statistik" />
                <PrimaryStatistics
                    rounds={rounds}
                    round={round}
                    summary={summary}
                    municipality={municipality}
                />
            </OverviewLayout>
        );
    }

    if (progress !== null && klass !== undefined && !classic) {
        return (
            <OverviewLayout area={area}>
                <Head title="Statistik" />
                <TeacherStatistics class={klass} progress={progress} />
            </OverviewLayout>
        );
    }

    return (
        <OverviewLayout area={area}>
            <Head title="Statistik" />
            <PictureBand
                title="Statistik"
                page={
                    area === 'teacher'
                        ? 'teacher_statistics'
                        : 'primary_statistics'
                }
                eyebrow={round?.name}
                classicBadges={
                    round !== null ? (
                        <Badge variant="outline">{round.name}</Badge>
                    ) : undefined
                }
            >
                {note}
            </PictureBand>
            {round === null ? (
                <Alert variant="info">
                    Zurzeit gibt es keine Einschulung für Sie.
                </Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/primar/statistik"
                        rounds={rounds}
                        round={round}
                    />
                    {tables.map((table) => (
                        <TablePanel key={table.caption}>
                            <Table scrollLabel={table.caption}>
                                <TableCaption>{table.caption}</TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Angabe</TableHead>
                                        <TableHead numeric>Anzahl</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {table.rows.map((row) => (
                                        <TableRow key={row.label}>
                                            <TableHead scope="row">
                                                {row.href ? (
                                                    <Link
                                                        href={row.href}
                                                        className={`text-link underline ${FOCUS_RING}`}
                                                    >
                                                        {row.label}
                                                    </Link>
                                                ) : (
                                                    row.label
                                                )}
                                            </TableHead>
                                            <TableCell numeric>
                                                {row.value}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </TablePanel>
                    ))}
                </>
            )}
        </OverviewLayout>
    );
}
