import { Alert } from '@eduksx/ui';

/** Hinweise zur Reihenfolge im Terminplan (#66), nie sperrend. Ferien und Wochenenden: `ScheduleChecks`. */
export function ScheduleHints({ hints }: { hints: string[] }) {
    return hints.length > 0 ? (
        <Alert variant="warning" title="Bitte Reihenfolge prüfen">
            <ul className="list-disc pl-5">
                {hints.map((hint) => (
                    <li key={hint}>{hint}</li>
                ))}
            </ul>
            <p className="mt-1">Der Terminplan ist trotzdem gespeichert.</p>
        </Alert>
    ) : null;
}
