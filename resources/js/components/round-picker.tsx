import { router } from '@inertiajs/react';
import { DropdownMenu, buttonClasses } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { CalendarDays } from '@eduksx/ui/lucide';

/** Wahl des Schuljahrs im Seitenkopf; führt zur gleichen Seite der gewählten Einschulung. */
export function RoundPicker({
    rounds,
    current,
    href,
}: {
    rounds: { id: string; school_year: string }[];
    current: string;
    href: (id: string) => string;
}) {
    const classic = useStil() === 'klassisch';

    return (
        <DropdownMenu
            label="Schuljahr wählen"
            align="end"
            triggerClassName={buttonClasses(
                classic
                    ? { variant: 'outline', className: 'size-full' }
                    : { variant: 'ghost' },
            )}
            trigger={
                <>
                    <CalendarDays className="size-4" aria-hidden />
                    {rounds.find((r) => r.id === current)?.school_year}
                </>
            }
            items={rounds.map((r) => ({
                id: r.id,
                label:
                    r.id === current
                        ? `${r.school_year} (gewählt)`
                        : r.school_year,
                onSelect: () => router.visit(href(r.id)),
            }))}
        />
    );
}
