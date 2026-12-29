import { Head, Link } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { AllocationClassic } from '@/components/allocation-classic';
import { AllocationCockpit } from '@/components/allocation-cockpit';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { WorkflowArchived } from '@/components/workflow-archived';
import AdminLayout from '@/layouts/admin-layout';
import type { AllocationPage } from '@/types/allocation';

type Props =
    | AllocationPage
    | (Omit<AllocationPage, 'round' | 'signatures'> & {
          round: null;
          signatures: null;
      });

const roundHref = (id: string) => `/verwaltung/zuteilung?einschulung=${id}`;

/**
 * Zuteilung › Übersicht (#192, #758): Cockpit mit der aktuellen Aufgabe, den weiteren Aufgaben und den Unterschriften je Klasse. Nur
 * Zahlen, keine Kindernamen; Zahlen zu ZE2 und Schulpflege nur mit `placement_decisions.read_sensitive` (Auflagen 242, 600).
 * Mehrere laufende Einschulungen: Die Auswahl gilt für die Sitzung und alle Einträge unter «Zuteilung».
 */
export default function AllocationOverview(props: Props) {
    const classic = useStil() === 'klassisch';

    return (
        <AdminLayout>
            <Head title="Zuteilung – Übersicht" />
            {props.round === null ? (
                <>
                    <PictureHero
                        title="Zuteilung"
                        page="allocation"
                        tools={
                            props.archived && props.rounds.length > 1 ? (
                                <RoundPicker
                                    rounds={props.rounds}
                                    current={props.archived}
                                    href={roundHref}
                                />
                            ) : undefined
                        }
                    />
                    {props.archived ? (
                        <WorkflowArchived roundId={props.archived} />
                    ) : (
                        <Alert variant="info">
                            Zurzeit läuft keine Einschulung.{' '}
                            <Link
                                href="/verwaltung/einschulungen"
                                className="underline underline-offset-4"
                            >
                                Zu Vorbereitung und Planung
                            </Link>
                        </Alert>
                    )}
                </>
            ) : classic ? (
                <AllocationClassic
                    key={props.round.id}
                    {...props}
                    roundHref={roundHref}
                />
            ) : (
                <>
                    <PictureHero
                        eyebrow={props.round.name}
                        title="Zuteilung"
                        page="allocation"
                        badges={
                            <Badge variant="outline">
                                {props.round.status_label}
                            </Badge>
                        }
                        tools={
                            props.rounds.length > 1 ? (
                                <RoundPicker
                                    rounds={props.rounds}
                                    current={props.round.id}
                                    href={roundHref}
                                />
                            ) : undefined
                        }
                    />
                    <AllocationCockpit key={props.round.id} {...props} />
                </>
            )}
        </AdminLayout>
    );
}
