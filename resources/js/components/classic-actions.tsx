import { Button } from '@eduksx/ui';
import { ButtonRow } from '@/components/button-row';

export type ClassicAction = {
    label: string;
    /** Grund, warum die Aktion nicht geht; null = verfügbar */
    blocked: string | null;
    run: () => void;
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
    columns?: 1 | 2 | 3;
}) {
    const reasons = [...new Set(items.map((i) => i.blocked))].filter(
        (reason) => reason !== null,
    );
    const reasonId = (reason: string) =>
        `aktion-grund-${id}-${reasons.indexOf(reason)}`;

    return (
        <div className="flex flex-col gap-1.5">
            <ButtonRow columns={columns}>
                {items.map(({ label, blocked, run }) => (
                    <Button
                        key={label}
                        variant="outline"
                        aria-label={`${label.replace(' …', '')}, ${name}`}
                        aria-describedby={
                            blocked === null ? undefined : reasonId(blocked)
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
