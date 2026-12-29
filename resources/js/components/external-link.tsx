import { cn } from '@eduksx/ui';
import type { ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/** Einfacher Link auf eine fremde Seite, öffnet in neuem Tab (#397, MV8): lädt nichts, solange niemand klickt. */
export default function ExternalLink({
    href,
    newTabHint = '(öffnet in neuem Tab)',
    children,
}: {
    href: string;
    /** für Seiten in anderen Sprachen (Elternzugang) */
    newTabHint?: string;
    children: ReactNode;
}) {
    return (
        <a
            href={href}
            className={cn('underline underline-offset-4', FOCUS_RING)}
            target="_blank"
            rel="noopener noreferrer"
        >
            {children}
            <span className="sr-only"> {newTabHint}</span>
        </a>
    );
}
