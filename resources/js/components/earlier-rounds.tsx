import { cn } from '@eduksx/ui';
import { ChevronDown, History } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/** «Frühere Schuljahre»: abgeschlossene Einschulungen, zugeklappt mit Anzahl (#925). */
export function EarlierRounds({
    count,
    children,
}: {
    count: number;
    children: ReactNode;
}) {
    return (
        <details className="group rounded-xl border border-border bg-card text-card-foreground">
            <summary
                className={cn(
                    'flex cursor-pointer list-none items-center gap-3 rounded-xl px-4 py-3 sm:px-5 [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <History
                    className="size-5 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <h2 className="text-lg font-semibold">
                    Frühere Schuljahre{' '}
                    <span className="font-normal text-muted-foreground tabular-nums">
                        ({count})
                    </span>
                </h2>
                <ChevronDown
                    className="ml-auto size-5 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                    aria-hidden
                />
            </summary>
            <div className="border-t border-border">{children}</div>
        </details>
    );
}
