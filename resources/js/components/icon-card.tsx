import { Card, cn } from '@eduksx/ui';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';

export const ICON_TONES = {
    teal: 'bg-value-teal-soft text-value-teal-foreground',
    violet: 'bg-value-violet-soft text-value-violet-foreground',
    amber: 'bg-value-amber-soft text-value-amber-foreground',
    sky: 'bg-value-sky-soft text-value-sky-foreground',
    rose: 'bg-value-rose-soft text-value-rose-foreground',
    emerald: 'bg-value-emerald-soft text-value-emerald-foreground',
};
export type IconTone = keyof typeof ICON_TONES;

/** Karte mit Symbol und Titel, für Übersichten; `action` steht rechts neben dem Titel. */
export function IconCard({
    icon: Icon,
    tone = 'teal',
    title,
    action,
    id: givenId,
    className,
    children,
}: {
    icon: LucideIcon;
    tone?: IconTone;
    title: string;
    action?: ReactNode;
    /** feste Kennung der Überschrift, wenn etwas dorthin springt */
    id?: string;
    className?: string;
    children: ReactNode;
}) {
    const ownId = useId();
    const id = givenId ?? ownId;

    return (
        <Card
            role="group"
            aria-labelledby={id}
            className={cn('flex min-w-0 flex-col gap-4 p-4 sm:p-5', className)}
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <span
                    aria-hidden
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-lg',
                        ICON_TONES[tone],
                    )}
                >
                    <Icon className="size-5" />
                </span>
                <h2 id={id} className="mr-auto font-title text-xl font-bold">
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </Card>
    );
}
