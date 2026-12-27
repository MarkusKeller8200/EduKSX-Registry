import { Tabs, cn } from '@eduksx/ui';
import type { TabItem } from '@eduksx/ui';
import { useState } from 'react';

export type PageTab = Omit<TabItem, 'title'> & {
    title: string;
    /** Punkt neben dem Titel: Hier fehlt etwas. Der Text steht für Bildschirmleser, z. B. «Angaben fehlen». */
    attention?: string | false;
    /** Anzahl Einträge hinter dem Titel, auch 0 */
    count?: number;
};

/**
 * Gewählter Reiter, auch in der Adresse (`?reiter=…`): Neuladen, Lesezeichen und die Rückkehr nach dem Speichern öffnen
 * ihn wieder. Unbekannte Werte ergeben den ersten Reiter.
 */
export function usePageTab(
    ids: readonly string[],
): [string, (id: string) => void] {
    const [tab, setTab] = useState(() => {
        const wanted =
            typeof window === 'undefined'
                ? null
                : new URLSearchParams(window.location.search).get('reiter');

        return wanted !== null && ids.includes(wanted) ? wanted : ids[0];
    });

    return [
        tab,
        (id) => {
            setTab(id);
            const url = new URL(window.location.href);
            url.searchParams.set('reiter', id);
            // der Zustand von Inertia bleibt am Eintrag des Verlaufs
            window.history.replaceState(window.history.state, '', url);
        },
    ];
}

/** Reiter einer Seite in grösserer Schrift, mit Punkt für offenen Handlungsbedarf. Zustand aus `usePageTab`. */
export function PageTabs({
    label,
    tabs,
    value,
    onChange,
}: {
    label: string;
    tabs: PageTab[];
    value: string;
    onChange: (id: string) => void;
}) {
    return (
        <Tabs
            label={label}
            value={value}
            onValueChange={onChange}
            className="[&_[role=tab]]:px-4 [&_[role=tab]]:py-3 [&_[role=tab]]:text-base"
            tabs={tabs.map(({ attention, title, count, ...tab }) => ({
                ...tab,
                title:
                    count !== undefined ? (
                        <>
                            {title}
                            <span
                                aria-hidden
                                className={cn(
                                    'inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-sm font-semibold tabular-nums',
                                    tab.id === value
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-secondary text-secondary-foreground',
                                )}
                            >
                                {count}
                            </span>
                            <span className="sr-only">, {count}</span>
                        </>
                    ) : attention ? (
                        <>
                            {title}
                            <span
                                aria-hidden
                                className="size-2.5 rounded-full bg-value-amber"
                            />
                            <span className="sr-only">, {attention}</span>
                        </>
                    ) : (
                        title
                    ),
            }))}
        />
    );
}
