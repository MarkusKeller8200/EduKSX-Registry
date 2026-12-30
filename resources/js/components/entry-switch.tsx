import { Button, DropdownMenu, buttonClasses } from '@eduksx/ui';
import { Check, ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';

/** Nächster und vorheriger Eintrag in der Reihenfolge der Liste; am Rand null. */
export function neighbours<T extends { id: string }>(
    entries: T[],
    current: string,
): { previous: T | null; next: T | null } {
    const index = entries.findIndex((entry) => entry.id === current);

    return {
        previous: index > 0 ? entries[index - 1] : null,
        next: index >= 0 ? (entries[index + 1] ?? null) : null,
    };
}

/** gesperrt, aber weiter mit der Tastatur erreichbar: Nach dem Wechsel bleibt der Fokus auf dem Pfeil */
const OFF = 'aria-disabled:cursor-not-allowed aria-disabled:opacity-50';

/**
 * Wechsel zu einem anderen Eintrag derselben Art, ohne Umweg über die Übersicht: vorheriger, nächster oder aus der
 * Liste gewählter (Lernende #919, Klassen #1000). Mit weniger als zwei Einträgen erscheint nichts.
 */
export function EntrySwitch({
    entries,
    current,
    busy,
    label,
    listLabel,
    texts,
    quiet = false,
    onSelect,
}: {
    entries: { id: string; name: string }[];
    current: string;
    busy: boolean;
    /** Name der Gruppe und Text des Knopfs, z. B. «Klasse wechseln» */
    label: string;
    /** Name des Menüs */
    listLabel: string;
    /** Beschriftung der Pfeile, z. B. «Nächste Klasse» und «Keine nächste Klasse» */
    texts: Record<'previous' | 'next' | 'noPrevious' | 'noNext', string>;
    /** ohne Rahmen, wenn der Behälter schon einen hat */
    quiet?: boolean;
    onSelect: (id: string) => void;
}) {
    if (entries.length < 2) {
        return null;
    }
    const { previous, next } = neighbours(entries, current);
    const variant = quiet ? 'ghost' : 'outline';

    return (
        <div
            role="group"
            aria-label={label}
            className={quiet ? 'flex items-center' : 'flex items-center gap-2'}
        >
            <Button
                type="button"
                variant={variant}
                size="icon"
                aria-disabled={previous === null || busy}
                className={OFF}
                aria-label={
                    previous
                        ? `${texts.previous}: ${previous.name}`
                        : texts.noPrevious
                }
                onClick={() => previous && !busy && onSelect(previous.id)}
            >
                <ChevronLeft aria-hidden />
            </Button>
            <DropdownMenu
                trigger={label}
                label={listLabel}
                align="end"
                triggerClassName={
                    quiet ? buttonClasses({ variant: 'ghost' }) : undefined
                }
                items={entries.map((entry) => ({
                    id: entry.id,
                    label:
                        entry.id === current
                            ? `${entry.name} (geöffnet)`
                            : entry.name,
                    icon:
                        entry.id === current ? (
                            <Check aria-hidden />
                        ) : undefined,
                    onSelect: () => {
                        if (entry.id !== current && !busy) {
                            onSelect(entry.id);
                        }
                    },
                }))}
            />
            <Button
                type="button"
                variant={variant}
                size="icon"
                aria-disabled={next === null || busy}
                className={OFF}
                aria-label={next ? `${texts.next}: ${next.name}` : texts.noNext}
                onClick={() => next && !busy && onSelect(next.id)}
            >
                <ChevronRight aria-hidden />
            </Button>
        </div>
    );
}
