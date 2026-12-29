import { Head } from '@inertiajs/react';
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
import { TablePanel } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';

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
}: {
    area: OverviewArea;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    note: string;
    tables: { caption: string; rows: { label: string; value: number }[] }[];
}) {
    return (
        <OverviewLayout area={area}>
            <Head title="Statistik" />
            <PictureBand
                title="Statistik"
                picture={area === 'teacher' ? 'talk' : 'municipality'}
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
                                                {row.label}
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
