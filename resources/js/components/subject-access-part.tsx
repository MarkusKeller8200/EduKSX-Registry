import { cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Check, ChevronDown, Circle } from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-layout';
import { StateBadge } from '@/components/state-badge';
import { FOCUS_RING } from '@/lib/focus';
import type { PartNumber } from '@/lib/subject-access';

/**
 * Bereich der Auskunft (#1021): in «Campus» aufklappbar mit Stand und Zusammenfassung, in «Klassisch» der nummerierte Abschnitt,
 * immer offen. Zugeklappt bleiben die Felder im Formular.
 */
export function SubjectAccessPart({
    number,
    title,
    description,
    summary,
    done,
    open,
    onToggle,
    children,
}: {
    number: PartNumber;
    title: string;
    description?: ReactNode;
    /** Stand in einer Zeile, sichtbar bei zugeklapptem Bereich */
    summary: ReactNode;
    /** ohne Angabe kein Kennzeichen */
    done?: boolean;
    open: boolean;
    onToggle: () => void;
    children: ReactNode;
}) {
    const id = useId();
    if (useStil() === 'klassisch') {
        return (
            <PageSection
                number={number}
                title={title}
                description={description}
                columns={1}
            >
                {children}
            </PageSection>
        );
    }

    return (
        <section
            aria-labelledby={`${id}-title`}
            className="scroll-mt-24 rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <h2>
                <button
                    type="button"
                    id={`auskunft-bereich-${number}`}
                    aria-expanded={open}
                    aria-controls={`${id}-content`}
                    onClick={onToggle}
                    className={cn(
                        'grid min-h-16 w-full cursor-pointer grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 rounded-xl px-4 py-3 text-left hover:bg-muted/50 sm:px-6',
                        !open &&
                            'lg:grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)_auto]',
                        FOCUS_RING,
                    )}
                >
                    <span
                        aria-hidden
                        className="flex size-9 items-center justify-center rounded-full bg-primary font-bold text-primary-foreground"
                    >
                        {number}
                    </span>
                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span
                            id={`${id}-title`}
                            className="font-title text-xl font-bold wrap-anywhere"
                        >
                            {title}
                        </span>
                        {done === undefined ? null : (
                            <StateBadge
                                tone={done ? 'green' : 'orange'}
                                icon={done ? <Check /> : <Circle />}
                            >
                                {done ? 'Erledigt' : 'Offen'}
                            </StateBadge>
                        )}
                    </span>
                    {open ? null : (
                        <span className="col-span-2 col-start-2 row-start-2 flex flex-col text-sm text-muted-foreground lg:col-span-1 lg:col-start-3 lg:row-start-1 lg:border-l lg:border-border lg:pl-5">
                            {summary}
                        </span>
                    )}
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'col-start-3 row-start-1 size-6 text-primary-mark transition-transform motion-reduce:transition-none',
                            open ? 'rotate-180' : 'lg:col-start-4',
                        )}
                    />
                </button>
            </h2>
            <div
                id={`${id}-content`}
                hidden={!open}
                className="border-t border-border px-4 py-5 sm:px-6"
            >
                <div className="flex flex-col gap-4">
                    {description ? (
                        <div className="flex max-w-4xl flex-col gap-2 text-sm text-muted-foreground">
                            {description}
                        </div>
                    ) : null}
                    {children}
                </div>
            </div>
        </section>
    );
}
