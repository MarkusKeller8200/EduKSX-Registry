import { Card, cn } from '@eduksx/ui';
import { ChevronDown, School } from '@eduksx/ui/lucide';
import { useId, useState, type ReactNode } from 'react';
import { ICON_TONES, type IconTone } from '@/components/icon-card';
import { FOCUS_RING } from '@/lib/focus';

/** Karte eines Schulhauses der Primarschule (#906); der Titel blendet die Klassen ein und aus. */
export function SchoolHouseCard({
    name,
    tone,
    actions,
    empty,
    children,
}: {
    name: string;
    tone: IconTone;
    actions: ReactNode;
    /** noch keine Klasse */
    empty: boolean;
    /** `li` je Klasse */
    children: ReactNode;
}) {
    const id = useId();
    const [open, setOpen] = useState(true);

    return (
        <Card className="flex min-w-0 flex-col gap-4 p-4 sm:p-5">
            <h2 className="font-title text-xl font-bold">
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={id}
                    onClick={() => setOpen(!open)}
                    className={cn(
                        'flex w-full cursor-pointer items-center gap-4 rounded-lg text-left',
                        FOCUS_RING,
                    )}
                >
                    <span
                        aria-hidden
                        className={cn(
                            'flex size-12 shrink-0 items-center justify-center rounded-xl',
                            ICON_TONES[tone],
                        )}
                    >
                        <School className="size-6" />
                    </span>
                    <span className="mr-auto min-w-0 wrap-anywhere">
                        {name}
                    </span>
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-5 shrink-0 transition-transform motion-reduce:transition-none',
                            open && 'rotate-180',
                        )}
                    />
                </button>
            </h2>
            <div id={id} hidden={!open} className="border-t border-border pt-4">
                {empty ? (
                    <p>Noch keine Klasse in dieser Einschulung.</p>
                ) : (
                    <ul className="flex flex-col divide-y divide-border">
                        {children}
                    </ul>
                )}
            </div>
            {actions}
        </Card>
    );
}
