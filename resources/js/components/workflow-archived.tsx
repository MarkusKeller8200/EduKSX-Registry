import { Alert } from '@eduksx/ui';
import { TextLink } from '@/components/text-link';

/** Statt des Ablaufs, sobald die Übertrittsdaten gelöscht und die Zahlen festgehalten sind (#669, Auflage 2151) */
export function WorkflowArchived({ roundId }: { roundId: string }) {
    return (
        <Alert variant="info" title="Der Übertritt ist beendet">
            <p>
                Die Angaben der Kinder sind gelöscht. Der Ablauf zeigt darum
                keinen Stand mehr. Die Zahlen stehen in der Statistik.
            </p>
            <TextLink href={`/verwaltung/statistik?einschulung=${roundId}`}>
                Zur Statistik
            </TextLink>
        </Alert>
    );
}
