import { Head } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { PictureHero } from '@/components/picture-hero';
import { StatisticsClassic } from '@/components/statistics-classic';
import {
    StatisticsOverview,
    StatisticsRoundPicker,
} from '@/components/statistics-overview';
import AdminLayout from '@/layouts/admin-layout';
import { StatisticsScope } from '@/components/statistics-scope';
import type { AdminStatistics } from '@/types/statistics';

/**
 * Überblick › Statistik (#64, #564, #663, KONZEPT-ADMIN AD17, AD18; Kleinzahlregel #55): nur Aggregate je Gemeinde und
 * Einschulung, vom Server fertig unterdrückt («< 5», «–»). Kein Export (AD18). Die Verteilung der Abteilungen liefert der
 * Server nur mit `statistics.read_sensitive`.
 */
export default function Statistics(props: AdminStatistics) {
    const { archive_hidden, rounds, round, statistics, sensitive, threshold } =
        props;
    const classic = useStil() === 'klassisch';

    return (
        <AdminLayout>
            <Head title="Statistik" />
            {classic ? (
                <StatisticsClassic {...props} />
            ) : (
                <>
                    <PictureHero
                        eyebrow={round?.name}
                        title="Statistik"
                        page="statistics"
                        badges={
                            round !== null ? (
                                <Badge variant="outline">
                                    {round.status_label}
                                </Badge>
                            ) : undefined
                        }
                        tools={
                            round !== null ? (
                                <StatisticsRoundPicker
                                    rounds={rounds}
                                    current={round.id}
                                    page="/verwaltung/statistik"
                                />
                            ) : undefined
                        }
                    />
                    <StatisticsScope
                        ownHouses={props.own_houses}
                        archiveHidden={props.archive_hidden}
                    />
                    {archive_hidden ? null : round === null ||
                      statistics === null ? (
                        <Alert variant="info">
                            Es gibt noch keine Einschulung.
                        </Alert>
                    ) : (
                        <StatisticsOverview
                            statistics={statistics}
                            sensitive={sensitive}
                            threshold={threshold}
                        />
                    )}
                </>
            )}
        </AdminLayout>
    );
}
