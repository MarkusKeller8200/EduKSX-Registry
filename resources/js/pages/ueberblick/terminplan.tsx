import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import MonthCalendar from '@/components/month-calendar';
import type { Holiday } from '@/components/month-calendar';
import { OverviewLayout, RoundSelect } from '@/components/overview-layout';
import type { OverviewArea, OverviewRound } from '@/components/overview-layout';
import { PageBand, TablePanel } from '@/components/page-layout';
import SchedulePrintSheet from '@/components/schedule-print';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';

const URLS: Record<OverviewArea, string> = {
    sek: '/verwaltung/terminplan',
    primary: '/primar/terminplan',
    teacher: '/uebertritt/terminplan',
};

/**
 * Überblick › Terminplan (#564): Monatskalender und Liste, nur lesend. Welche Termine erscheinen, bestimmt der Server je
 * Gruppe.
 */
export default function Schedule({
    area,
    rounds,
    round,
    entries,
    holidays,
    sheet,
    edit_url: editUrl,
}: {
    area: OverviewArea;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    sheet: ScheduleSheetHead | null;
    edit_url: string | null;
}) {
    const list = [
        ...entries,
        ...holidays.map((h) => ({
            key: `ferien-${h.from}`,
            label: h.name,
            date: h.from,
            until: h.until,
        })),
    ].sort((a, b) => a.date.localeCompare(b.date));

    return (
        <OverviewLayout area={area}>
            <Head title="Terminplan" />
            <PageBand
                title="Terminplan"
                badges={
                    round !== null ? (
                        <Badge variant="outline">{round.name}</Badge>
                    ) : undefined
                }
            >
                Termine des Übertritts und Ferien der Schule.
                {editUrl !== null ? (
                    <>
                        {' '}
                        <Link
                            href={editUrl}
                            className="underline underline-offset-4"
                        >
                            Termine bearbeiten
                        </Link>
                    </>
                ) : null}
            </PageBand>
            {round === null ? (
                <Alert variant="info">
                    {area === 'sek'
                        ? 'Es gibt noch keine Einschulung.'
                        : 'Zurzeit gibt es keine Einschulung für Sie.'}
                </Alert>
            ) : (
                <>
                    <RoundSelect
                        url={URLS[area]}
                        rounds={rounds}
                        round={round}
                    />
                    <div className="hidden md:block">
                        <MonthCalendar
                            key={round.id}
                            entries={entries}
                            holidays={holidays}
                        />
                    </div>
                    <TablePanel>
                        <Table scrollLabel="Alle Termine und Ferien">
                            <TableCaption>Alle Termine und Ferien</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Datum</TableHead>
                                    <TableHead>Termin</TableHead>
                                    {area === 'sek' ? (
                                        <TableHead>Hinweis</TableHead>
                                    ) : null}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {list.length === 0 ? (
                                    <TableEmpty
                                        colSpan={area === 'sek' ? 3 : 2}
                                    >
                                        Noch keine Termine erfasst.
                                    </TableEmpty>
                                ) : (
                                    list.map((e) => (
                                        <TableRow key={e.key}>
                                            <TableCell>
                                                {formatRange(e.date, e.until)}
                                            </TableCell>
                                            <TableCell>{e.label}</TableCell>
                                            {area === 'sek' ? (
                                                <TableCell>
                                                    {'note' in e ? e.note : ''}
                                                </TableCell>
                                            ) : null}
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </TablePanel>
                    {sheet !== null ? (
                        <>
                            <div>
                                <Button
                                    variant="outline"
                                    onClick={() => window.print()}
                                >
                                    Terminliste drucken
                                </Button>
                            </div>
                            <SchedulePrintSheet
                                head={sheet}
                                entries={entries}
                                holidays={holidays}
                                notes={area === 'sek'}
                            />
                        </>
                    ) : null}
                </>
            )}
        </OverviewLayout>
    );
}
