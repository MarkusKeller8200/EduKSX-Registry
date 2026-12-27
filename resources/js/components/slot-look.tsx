import { cn } from '@eduksx/ui';
import {
    CalendarX,
    CircleAlert,
    CircleCheck,
    Clock,
    EyeOff,
    Lock,
    MessagesSquare,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { SlotState } from '@/lib/slot-plan';

export type SlotLook = SlotState | 'conflict' | 'talk';

/** Darstellung der Terminfenster (#679, Vorgabe Markus 27.12.2026): Farbe immer zusammen mit Symbol und Text. */
export const SLOT_LOOKS: Record<
    SlotLook,
    { label: string; icon: LucideIcon; className: string }
> = {
    booked: {
        label: 'Gebucht',
        icon: CircleCheck,
        className:
            'border-value-emerald-border bg-value-emerald-soft text-value-emerald-foreground',
    },
    talk: {
        label: 'Gespräch',
        icon: MessagesSquare,
        className:
            'border-value-emerald-border bg-value-emerald-soft text-value-emerald-foreground',
    },
    available: {
        label: 'Verfügbar',
        icon: Clock,
        className:
            'border-value-amber-border bg-value-amber-soft text-value-amber-foreground',
    },
    hidden: {
        label: 'Nicht freigegeben',
        icon: EyeOff,
        className:
            'border-dashed border-value-sky-border bg-card text-value-sky-foreground',
    },
    closed: {
        label: 'Nicht mehr buchbar',
        icon: Lock,
        className:
            'border-value-slate-border bg-value-slate-soft text-value-slate-foreground',
    },
    past: {
        label: 'Vorbei',
        icon: CalendarX,
        className:
            'border-value-slate-border bg-value-slate-soft text-value-slate-foreground',
    },
    conflict: {
        label: 'Kollision',
        icon: CircleAlert,
        className:
            'border-value-rose-border bg-value-rose-soft text-value-rose-foreground',
    },
};

export function SlotBadge({
    look,
    children,
}: {
    look: SlotLook;
    /** statt der üblichen Bezeichnung */
    children?: string;
}) {
    const { label, icon: Icon, className } = SLOT_LOOKS[look];

    return (
        <span
            className={cn(
                'inline-flex w-fit items-center gap-1.5 rounded-md border px-2 py-0.5 text-sm font-medium wrap-anywhere',
                className,
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden />
            {children ?? label}
        </span>
    );
}

const LEGEND: SlotLook[] = ['booked', 'available', 'hidden', 'conflict'];

/** `busy`: auch die schraffierten Zeiten des eigenen Kalenders erklären */
export function SlotLegend({ busy }: { busy: boolean }) {
    return (
        <ul className="flex flex-wrap gap-2" aria-label="Legende">
            {LEGEND.map((look) => (
                <li key={look}>
                    <SlotBadge look={look} />
                </li>
            ))}
            {busy ? (
                <li className="inline-flex items-center gap-1.5 rounded-md border border-border bg-muted-foreground/20 bg-[repeating-linear-gradient(45deg,transparent_0_6px,rgb(0_0_0/0.06)_6px_12px)] px-2 py-0.5 text-sm font-medium">
                    Im eigenen Kalender belegt
                </li>
            ) : null}
        </ul>
    );
}
