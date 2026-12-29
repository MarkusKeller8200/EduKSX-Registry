import { Card, cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ChevronDown } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { ICON_TONES } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { FOCUS_RING } from '@/lib/focus';

/**
 * Teil eines Formularschritts (h3 unter der Schrittüberschrift). In «Campus» eine Karte mit Symbol, die sich mit `summary`
 * auf eine Zeile zuklappen lässt; in «Klassisch» wie bisher Titel und Rahmen, immer offen.
 */
export function FormPart({
    title,
    headingId,
    help,
    icon: Icon,
    tone = 'sky',
    summary,
    open: initial = true,
    error = false,
    reveal = 0,
    aside,
    children,
}: {
    title: string;
    headingId?: string;
    /** Hilfesymbol neben dem Titel */
    help?: ReactNode;
    icon: LucideIcon;
    tone?: IconTone;
    /** Kurzfassung rechts neben dem Titel; mit ihr lässt sich der Teil zuklappen */
    summary?: ReactNode;
    /** beim ersten Anzeigen offen */
    open?: boolean;
    /** darin steht ein Fehler: bleibt offen, bis er behoben ist */
    error?: boolean;
    /** Zähler: Jede Erhöhung klappt den Teil auf (Link «Noch offen») */
    reveal?: number;
    /** Angabe rechts im Kopf, z. B. die Frist */
    aside?: ReactNode;
    children: ReactNode;
}) {
    const classic = useStil() === 'klassisch';
    const generatedId = useId();
    const id = headingId ?? generatedId;
    const bodyId = useId();
    const [chosen, setOpen] = useState(initial);
    const [revealed, setRevealed] = useState(reveal);
    if (revealed !== reveal) {
        setRevealed(reveal);
        setOpen(true);
    }
    const open = chosen || error;

    if (classic) {
        return (
            <section
                aria-labelledby={id}
                className="flex flex-col gap-3 border-b border-border pb-6"
            >
                <div className="flex flex-wrap items-center gap-1">
                    <h3 id={id} className="font-semibold">
                        {title}
                    </h3>
                    {help}
                    {aside ? <div className="ml-auto">{aside}</div> : null}
                </div>
                <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                    {children}
                </div>
            </section>
        );
    }

    const collapsible = summary !== undefined;
    const symbol = (
        <span
            aria-hidden
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-lg',
                ICON_TONES[tone],
            )}
        >
            <Icon className="size-5" />
        </span>
    );

    return (
        <Card
            role="region"
            aria-labelledby={id}
            className="flex min-w-0 flex-col gap-0! p-0!"
        >
            <div className="flex min-h-16 flex-wrap items-center gap-x-1 gap-y-2 px-4 py-3 sm:px-5">
                {collapsible ? (
                    <h3 className="min-w-0 flex-1 font-title text-lg font-bold">
                        <button
                            type="button"
                            aria-expanded={open}
                            aria-controls={bodyId}
                            onClick={() => setOpen(!open)}
                            className={cn(
                                'flex w-full cursor-pointer items-center gap-3 rounded-md text-left',
                                FOCUS_RING,
                            )}
                        >
                            {symbol}
                            <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-0.5">
                                <span id={id} className="mr-auto">
                                    {title}
                                </span>
                                <span className="font-sans text-sm font-normal">
                                    {summary}
                                </span>
                            </span>
                            <ChevronDown
                                aria-hidden
                                className={cn(
                                    'size-5 shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none',
                                    open && 'rotate-180',
                                )}
                            />
                        </button>
                    </h3>
                ) : (
                    <div className="flex min-w-0 items-center gap-3">
                        {symbol}
                        <h3
                            id={id}
                            className="min-w-0 font-title text-lg font-bold"
                        >
                            {title}
                        </h3>
                        {help}
                    </div>
                )}
                {collapsible ? help : null}
                {aside ? <div className="ml-auto">{aside}</div> : null}
            </div>
            {/* zugeklappt nur ausgeblendet: Eingaben bleiben erhalten */}
            <div
                id={bodyId}
                hidden={collapsible && !open}
                className={cn(
                    'min-w-0 flex-col gap-4 px-4 pb-5 sm:px-5',
                    collapsible && !open ? 'hidden' : 'flex',
                )}
            >
                {children}
            </div>
        </Card>
    );
}

/** Kurzfassung mit Zeichen: erledigt oder noch offen, nie nur mit Farbe. */
export function PartState({
    icon: Icon,
    done,
    children,
}: {
    icon: LucideIcon;
    done: boolean;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 align-middle font-semibold',
                done
                    ? 'text-value-emerald-foreground'
                    : 'text-value-amber-foreground',
            )}
        >
            <Icon aria-hidden className="size-4 shrink-0" />
            {children}
        </span>
    );
}
