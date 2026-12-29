import { Button, DropdownMenu } from '@eduksx/ui';
import { Check, ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';

/** Nächste und vorherige Person in der Reihenfolge der Klasse; am Rand null. */
export function neighbours<T extends { id: string }>(
    persons: T[],
    current: string,
): { previous: T | null; next: T | null } {
    const index = persons.findIndex((p) => p.id === current);

    return {
        previous: index > 0 ? persons[index - 1] : null,
        next: index >= 0 ? (persons[index + 1] ?? null) : null,
    };
}

/** Wechsel zu einer anderen Person der Klasse, ohne Umweg über die Übersicht (#919). Der Schritt bleibt derselbe. */
export function PersonSwitch({
    persons,
    current,
    busy,
    onSelect,
}: {
    persons: { id: string; name: string }[];
    current: string;
    busy: boolean;
    onSelect: (id: string) => void;
}) {
    if (persons.length < 2) {
        return null;
    }
    const { previous, next } = neighbours(persons, current);

    return (
        <div
            role="group"
            aria-label="Lernende wechseln"
            className="flex items-center gap-2"
        >
            <Button
                type="button"
                variant="outline"
                size="icon"
                disabled={previous === null || busy}
                aria-label={
                    previous
                        ? `Vorherige Person: ${previous.name}`
                        : 'Keine vorherige Person'
                }
                onClick={() => previous && onSelect(previous.id)}
            >
                <ChevronLeft aria-hidden />
            </Button>
            <DropdownMenu
                trigger="Lernende wechseln"
                label="Lernende der Klasse"
                align="end"
                items={persons.map((p) => ({
                    id: p.id,
                    label: p.id === current ? `${p.name} (geöffnet)` : p.name,
                    icon: p.id === current ? <Check aria-hidden /> : undefined,
                    onSelect: () => {
                        if (p.id !== current) {
                            onSelect(p.id);
                        }
                    },
                }))}
            />
            <Button
                type="button"
                variant="outline"
                size="icon"
                disabled={next === null || busy}
                aria-label={
                    next
                        ? `Nächste Person: ${next.name}`
                        : 'Keine nächste Person'
                }
                onClick={() => next && onSelect(next.id)}
            >
                <ChevronRight aria-hidden />
            </Button>
        </div>
    );
}
