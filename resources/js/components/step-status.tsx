import { cn } from '@eduksx/ui';
import {
    Check,
    Circle,
    CircleDashed,
    Clock,
    Hourglass,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { StateBadge, type StateTone } from '@/components/state-badge';
import { statusOf } from '@/lib/workflow';
import type { StepStatus, Task, TaskStatus } from '@/lib/workflow';

const STATUSES: Record<
    StepStatus,
    { tone: StateTone; icon: ReactNode; marker: string; label?: string }
> = {
    done: {
        tone: 'green',
        icon: <Check />,
        marker: 'border-value-emerald-foreground bg-value-emerald-foreground text-card',
    },
    running: {
        tone: 'blue',
        icon: <Clock />,
        marker: 'border-value-sky-foreground bg-value-sky-soft text-value-sky-foreground',
    },
    open: {
        tone: 'gray',
        icon: <Circle />,
        marker: 'border-value-slate bg-value-slate-soft text-value-slate-foreground',
    },
    planned: {
        tone: 'gray',
        icon: <CircleDashed />,
        marker: 'border-dashed border-value-slate bg-card text-value-slate-foreground',
    },
    due_soon: {
        tone: 'orange',
        icon: <Hourglass />,
        marker: 'border-value-orange-foreground bg-value-orange-soft text-value-orange-foreground',
        label: 'Frist nähert sich',
    },
    overdue: {
        tone: 'red',
        icon: <TriangleAlert />,
        marker: 'border-value-rose-foreground bg-value-rose-foreground text-card',
        label: 'Überfällig',
    },
};

/** Stand eines Schritts mit Farbe, Symbol und Text; eine nahe oder verpasste Frist geht dem Stand vor. */
export function StepStatusBadge({ step }: { step: TaskStatus }) {
    const { tone, icon, label } = STATUSES[statusOf(step)];

    return (
        <StateBadge tone={tone} icon={icon}>
            {label ?? step.state_label}
        </StateBadge>
    );
}

/** Nummer des Schritts im Kreis, farbig nach dem Stand; ausgewählt in Petrol. Der Text dazu steht daneben. */
export function StepMarker({
    step,
    selected,
}: {
    step: Task;
    selected: boolean;
}) {
    const status = statusOf(step);

    return (
        <span
            aria-hidden
            className={cn(
                'relative flex size-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold tabular-nums [&_svg]:size-5',
                selected
                    ? 'border-value-teal-foreground bg-value-teal-foreground text-card'
                    : STATUSES[status].marker,
            )}
        >
            {status === 'done' ? <Check /> : step.number}
        </span>
    );
}

/** Erledigt oder offen als rundes Symbol, z. B. in der Checkliste. Der Text dazu steht daneben oder in der Legende. */
export function DoneMark({ done }: { done: boolean }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-7 shrink-0 items-center justify-center rounded-full border-2',
                done
                    ? STATUSES.done.marker
                    : 'border-value-slate-foreground bg-card',
            )}
        >
            {done ? <Check className="size-4" strokeWidth={3} /> : null}
        </span>
    );
}
