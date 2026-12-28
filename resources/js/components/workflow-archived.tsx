import { usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { TextLink } from '@/components/text-link';
import type { SharedProps } from '@/types/shared';

/** Statt des Stands, sobald die Zahlen festgehalten sind und die Übertrittsdaten gelöscht werden (#669, Auflage 2151) */
export function WorkflowArchived({ roundId }: { roundId: string }) {
    const statistics =
        usePage<SharedProps>().props.auth?.can['transition_statistics.read'];

    return (
        <Alert variant="info" title="Der Übertritt ist beendet">
            <p>
                Die Angaben der Kinder werden nach dem Übertritt gelöscht. Darum
                steht hier kein Stand mehr. Die Zahlen sind in der Statistik
                festgehalten.
            </p>
            {statistics ? (
                <TextLink href={`/verwaltung/statistik?einschulung=${roundId}`}>
                    Zur Statistik
                </TextLink>
            ) : null}
        </Alert>
    );
}
