import { Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { ChevronLeft } from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/**
 * Seitenstil D (Entscheid Markus 11.12.2026, Mischung aus den Vorschlägen B und C): Kopfband über der Seite mit
 * Rücksprung, Titel, Kennzeichen und Hauptknopf; darunter nummerierte Abschnitte, links Titel und Erklärung, rechts die
 * Felder bzw. die Tabelle im Rahmen. Farben nur aus Tokens. Bilder: registry/stil/vorschlag-d.png.
 */
export function PageBand({
    title,
    back,
    badges,
    actions,
    children,
}: {
    title: ReactNode;
    /** Rücksprung zur übergeordneten Seite */
    back?: { href: string; label: ReactNode };
    /** Kennzeichen unter dem Titel, z. B. Einschulung, Status, Anzahl */
    badges?: ReactNode;
    /** Hauptknopf bzw. Knöpfe rechts neben dem Titel */
    actions?: ReactNode;
    /** kurze Einleitung unter dem Titel */
    children?: ReactNode;
}) {
    return (
        <header
            data-slot="page-band"
            className="-mx-4 -mt-4 flex flex-col gap-2 border-b border-border bg-muted/60 px-4 py-5 sm:-mx-6 sm:-mt-6 sm:px-6"
        >
            {back ? (
                <Link
                    href={back.href}
                    className={cn(
                        'inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground',
                        FOCUS_RING,
                    )}
                >
                    <ChevronLeft className="size-4" aria-hidden />
                    {back.label}
                </Link>
            ) : null}
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {actions ? (
                    // ml-auto: auch nach einem Umbruch rechts (Stil D, Hauptknopf rechts)
                    <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                        {actions}
                    </div>
                ) : null}
            </div>
            {badges ? (
                <div className="flex flex-wrap items-center gap-2">
                    {badges}
                </div>
            ) : null}
            {children ? (
                <div className="max-w-3xl text-sm text-muted-foreground">
                    {children}
                </div>
            ) : null}
        </header>
    );
}

/**
 * Abschnitt einer Seite: links Nummer, Titel und Erklärung, rechts der Inhalt. Mit `panel` (Vorgabe) stehen die Felder
 * im Rahmen, zweispaltig ab «sm» (`columns={1}` einspaltig); ohne `panel` steht der Inhalt frei (z. B. eine Tabelle
 * mit eigenem Rahmen). Auf dem Handy untereinander.
 */
export function PageSection({
    number,
    title,
    description,
    children,
    panel = true,
    columns = 2,
    id,
    className,
    stacked = false,
}: {
    number?: number;
    title: ReactNode;
    description?: ReactNode;
    children: ReactNode;
    panel?: boolean;
    columns?: 1 | 2;
    id?: string;
    className?: string;
    /**
     * Ohne linke Spalte (Vorschlag 14.12.2026): Nummer und Titel als Überschrift über dem Inhalt, Erklärung und
     * Hinweise darunter, der Inhalt nutzt die volle Breite.
     */
    stacked?: boolean;
}) {
    const headingId = useId();

    if (stacked) {
        return (
            <section
                id={id}
                aria-labelledby={headingId}
                className={cn(
                    'flex scroll-mt-20 flex-col gap-3 border-border not-first-of-type:border-t not-first-of-type:pt-6',
                    className,
                )}
            >
                <h2
                    id={headingId}
                    className="flex items-center gap-3 text-lg font-semibold"
                >
                    {number !== undefined ? (
                        <span
                            aria-hidden
                            className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground"
                        >
                            {number}
                        </span>
                    ) : null}
                    {title}
                </h2>
                {description ? (
                    <div
                        className={cn(
                            'flex max-w-4xl flex-col gap-2 text-sm text-muted-foreground',
                            number !== undefined && 'sm:pl-9',
                        )}
                    >
                        {description}
                    </div>
                ) : null}
                {panel ? (
                    <div
                        className={cn(
                            'grid min-w-0 content-start gap-4 rounded-lg border border-border bg-card p-4 sm:p-5',
                            columns === 2 && 'sm:grid-cols-2',
                        )}
                    >
                        {children}
                    </div>
                ) : (
                    <div className="flex min-w-0 flex-col gap-4">
                        {children}
                    </div>
                )}
            </section>
        );
    }

    return (
        <section
            id={id}
            aria-labelledby={headingId}
            className={cn(
                // Trennlinie zwischen Abschnitten; Dialoge dahinter im DOM stören nicht (kein `last:`)
                'grid scroll-mt-20 gap-4 border-border not-first-of-type:border-t not-first-of-type:pt-6 md:grid-cols-[16rem_minmax(0,1fr)] md:gap-10',
                className,
            )}
        >
            <div className="flex flex-col gap-2">
                <h2
                    id={headingId}
                    className="flex items-center gap-3 font-semibold"
                >
                    {number !== undefined ? (
                        <span
                            aria-hidden
                            className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground"
                        >
                            {number}
                        </span>
                    ) : null}
                    {title}
                </h2>
                {description ? (
                    <div className="flex flex-col gap-2 text-sm text-muted-foreground">
                        {description}
                    </div>
                ) : null}
            </div>
            {panel ? (
                <div
                    className={cn(
                        'grid min-w-0 content-start gap-4 rounded-lg border border-border bg-card p-4 sm:p-5',
                        columns === 2 && 'sm:grid-cols-2',
                    )}
                >
                    {children}
                </div>
            ) : (
                <div className="flex min-w-0 flex-col gap-4">{children}</div>
            )}
        </section>
    );
}

/** Wichtiger Hinweis in der Erklärung links (statt eines grossen Hinweiskastens über der Seite). */
export function SectionNote({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-md border-l-4 border-l-primary bg-muted px-3 py-2 wrap-anywhere text-foreground">
            {children}
        </p>
    );
}

/** Tabelle im Rahmen, für `PageSection` ohne `panel`. */
export function TablePanel({ children }: { children: ReactNode }) {
    return (
        <div className="min-w-0 rounded-lg border border-border bg-card">
            {children}
        </div>
    );
}
