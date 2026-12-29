import { Head } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { DashboardClassic } from '@/components/dashboard-classic';
import { DashboardOverview } from '@/components/dashboard-overview';
import { PictureHero } from '@/components/picture-hero';
import { StatisticsScope } from '@/components/statistics-scope';
import { StatisticsRoundPicker } from '@/components/statistics-overview';
import AdminLayout from '@/layouts/admin-layout';
import type { DashboardPage } from '@/types/dashboard';

/**
 * Überblick › Dashboard der Verwaltung Sek (#564, #662): dieselbe Ausgabe wie die Statistik, dazu Fortschritt und offene
 * Schritte aus dem Ablauf. Was der Server nicht liefert oder unterdrückt, erscheint auch hier nicht. Kein Export.
 */
export default function Dashboard(props: DashboardPage) {
    const {
        archive_hidden,
        rounds,
        round,
        statistics,
        progress,
        tasks,
        closed,
    } = props;
    const classic = useStil() === 'klassisch';

    return (
        <AdminLayout>
            <Head title="Dashboard" />
            {classic ? (
                <DashboardClassic {...props} />
            ) : (
                <>
                    <PictureHero
                        eyebrow={round?.name}
                        title="Dashboard"
                        page="dashboard"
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
                                    page="/verwaltung/dashboard"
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
                        <DashboardOverview
                            roundId={round.id}
                            statistics={statistics}
                            progress={progress}
                            tasks={tasks}
                            closed={closed}
                        />
                    )}
                </>
            )}
        </AdminLayout>
    );
}
