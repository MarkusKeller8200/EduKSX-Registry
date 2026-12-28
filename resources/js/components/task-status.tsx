import { cn } from '@eduksx/ui';
import {
    Check,
    Circle,
    CircleAlert,
    Clock,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { StateBadge, type StateTone } from '@/components/state-badge';
import { percentDone } from '@/lib/allocation';
import type { AllocationStatus } from '@/types/allocation';

const STATUSES: Record<
    AllocationStatus,
    { tone: StateTone; icon: ReactNode; bar: string }
> = {
    pending: { tone: 'gray', icon: <Circle />, bar: 'bg-value-slate' },
    running: {
        tone: 'blue',
        icon: <Clock />,
        bar: 'bg-value-sky-foreground',
    },
    attention: {
        tone: 'orange',
        icon: <CircleAlert />,
        bar: 'bg-value-orange-foreground',
    },
    overdue: {
        tone: 'red',
        icon: <TriangleAlert />,
        bar: 'bg-value-rose-foreground',
    },
    done: {
        tone: 'green',
        icon: <Check />,
        bar: 'bg-value-emerald-foreground',
    },
};

/** Einheitlicher Stand einer Aufgabe (#758) mit Farbe, Symbol und Text */
export function TaskStatusBadge({
    status,
    label,
}: {
    status: AllocationStatus;
    label: string;
}) {
    const { tone, icon } = STATUSES[status];

    return (
        <StateBadge tone={tone} icon={icon}>
            {label}
        </StateBadge>
    );
}

/** Balken in der Farbe des Stands mit Prozenten; die genauen Zahlen stehen als Text daneben. Ohne Gesamtzahl nichts. */
export function TaskProgress({
    done,
    total,
    status,
    className,
}: {
    done: number;
    total: number;
    status: AllocationStatus;
    className?: string;
}) {
    if (total === 0) {
        return null;
    }
    const percent = percentDone(done, total);

    return (
        <span className={cn('flex w-full items-center gap-2', className)}>
            <span
                aria-hidden
                className="h-2 min-w-12 flex-1 overflow-hidden rounded-full bg-muted ring-1 ring-border ring-inset"
            >
                <span
                    className={cn(
                        'block h-full rounded-full',
                        STATUSES[status].bar,
                    )}
                    style={{ width: `${percent}%` }}
                />
            </span>
            <span className="w-12 text-right text-sm font-semibold tabular-nums">
                {percent}&nbsp;%
            </span>
        </span>
    );
}
