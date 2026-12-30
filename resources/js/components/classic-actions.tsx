import { Button } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

export type ClassicAction = {
    label: string;
    /** Grund, warum die Aktion nicht geht; null = verfügbar, '' = kurz gesperrt, solange gespeichert wird */
    blocked: string | null;
    run: () => void;
    /** Hauptaktion der Zeile, z. B. «Bestätigen» */
    primary?: boolean;
    /** Bezug, wenn er vom `name` der Zeile abweicht */
    subject?: string;
};

/**
 * Aktionen einer Zeile im Stil «Klassisch»: gleich grosse Knöpfe, zwei nebeneinander. Was nicht geht, bleibt sichtbar und
 * inaktiv; der Grund steht einmal darunter (Regel: inaktiv mit Grund).
 */
export function ClassicActions({
    id,
    name,
    items,
    columns = 2,
}: {
    id: string;
    /** worauf sich die Knöpfe beziehen, für Bildschirmleser */
    name: string;
    items: ClassicAction[];
    /** Spalten wie in `ButtonRow`; «row» = alle in einer Reihe */
    columns?: 1 | 2 | 3 | 'row';
}) {
    const reasons = [...new Set(items.map((i) => i.blocked))].filter(
        (reason): reason is string => reason !== null && reason !== '',
    );
    const reasonId = (reason: string) =>
        `aktion-grund-${id}-${reasons.indexOf(reason)}`;

    if (items.length === 0) {
        return '–';
    }

    return (
        <div className="flex flex-col gap-1.5">
            <ButtonRow
                stack={columns === 'row'}
                className={
                    columns === 'row'
                        ? 'max-sm:flex-col sm:w-fit'
                        : BUTTON_COLUMNS[columns]
                }
            >
                {items.map(({ label, blocked, run, primary, subject }) => (
                    <Button
                        key={label}
                        variant={primary ? 'default' : 'outline'}
                        aria-label={`${label.replace(' …', '')}, ${subject ?? name}`}
                        aria-describedby={
                            blocked === null || blocked === ''
                                ? undefined
                                : reasonId(blocked)
                        }
                        disabled={blocked !== null}
                        onClick={run}
                    >
                        {label}
                    </Button>
                ))}
            </ButtonRow>
            {reasons.map((reason) => (
                <p
                    key={reason}
                    id={reasonId(reason)}
                    className="text-sm text-muted-foreground"
                >
                    {reasons.length === 1
                        ? reason
                        : `${items
                              .filter((i) => i.blocked === reason)
                              .map((i) => i.label.replace(' …', ''))
                              .join(', ')}: ${reason}`}
                </p>
            ))}
        </div>
    );
}
