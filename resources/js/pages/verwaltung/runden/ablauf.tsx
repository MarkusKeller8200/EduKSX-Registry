import { Head } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { WorkflowBoard } from '@/components/workflow-board';
import { WorkflowClassic } from '@/components/workflow-classic';
import AdminLayout from '@/layouts/admin-layout';
import type { WorkflowPage } from '@/lib/workflow';

/**
 * Überblick › Ablauf (#110, #664): die Schritte des Übertritts mit berechnetem Stand, Stelle, Frist und Link auf die
 * bestehende Funktion, dazu die Fristen nach Datum. Der Stand steht immer auch als Text da. Nur Zahlen, keine Kindernamen.
 */
export default function RoundWorkflow(props: WorkflowPage) {
    const { round, rounds, steps, offices } = props;
    const classic = useStil() === 'klassisch';

    return (
        <AdminLayout>
            <Head title="Ablauf" />
            {classic ? (
                <WorkflowClassic key={round.id} {...props} />
            ) : (
                <>
                    <PictureHero
                        eyebrow={round.name}
                        title="Ablauf"
                        picture="signpost"
                        badges={
                            <Badge variant="outline">
                                {round.status_label}
                            </Badge>
                        }
                        tools={
                            <RoundPicker
                                rounds={rounds}
                                current={round.id}
                                href={(id) =>
                                    `/verwaltung/einschulungen/${id}/ablauf`
                                }
                            />
                        }
                    />
                    {round.status === 'closed' ? (
                        <Alert variant="info">
                            Die Einschulung ist abgeschlossen. Der Ablauf ist
                            nur noch lesbar.
                        </Alert>
                    ) : null}
                    <WorkflowBoard
                        key={round.id}
                        roundId={round.id}
                        closed={round.status === 'closed'}
                        steps={steps}
                        offices={offices}
                    />
                </>
            )}
        </AdminLayout>
    );
}
