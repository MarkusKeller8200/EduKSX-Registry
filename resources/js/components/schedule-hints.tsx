import { Alert } from '@eduksx/ui';
import { formatDate } from '@/types/shared';

/** Hinweise zum Terminplan, nie blockierend: Reihenfolge (#66), Ferien und Wochenende (#329). */
export function ScheduleHints({
    hints,
    entries,
}: {
    hints: string[];
    entries: {
        key: string;
        label: string;
        date: string;
        warning: string | null;
    }[];
}) {
    const warnings = entries.filter((e) => e.warning !== null);

    return (
        <>
            {hints.length > 0 ? (
                <Alert variant="warning" title="Bitte Reihenfolge prüfen">
                    <ul className="list-disc pl-5">
                        {hints.map((hint) => (
                            <li key={hint}>{hint}</li>
                        ))}
                    </ul>
                    <p className="mt-1">
                        Der Terminplan ist trotzdem gespeichert.
                    </p>
                </Alert>
            ) : null}
            {warnings.length > 0 ? (
                <Alert
                    variant="warning"
                    title="Termine in den Ferien oder am Wochenende"
                >
                    <ul className="list-disc pl-5">
                        {warnings.map((e) => (
                            <li key={e.key}>
                                {`«${e.label}» (${formatDate(e.date)}) ${e.warning}.`}
                            </li>
                        ))}
                    </ul>
                    <p className="mt-1">
                        Die Ferien pflegt die Administration unter Einstellungen
                        › Stufenübertritt.
                    </p>
                </Alert>
            ) : null}
        </>
    );
}
