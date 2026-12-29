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
import { STATUS_LABELS, statusOf } from '@/lib/workflow';
import type { StepStatus, TaskStatus } from '@/lib/workflow';

const STATUSES: Record<StepStatus, { tone: StateTone; icon: ReactNode }> = {
    done: {
        tone: 'green',
        icon: <Check />,
    },
    running: {
        tone: 'blue',
        icon: <Clock />,
    },
    open: {
        tone: 'gray',
        icon: <Circle />,
    },
    planned: {
        tone: 'gray',
        icon: <CircleDashed />,
    },
    due_soon: {
        tone: 'orange',
        icon: <Hourglass />,
    },
    overdue: {
        tone: 'red',
        icon: <TriangleAlert />,
    },
};

/** Stand eines Schritts mit Farbe, Symbol und Text; eine nahe oder verpasste Frist geht dem Stand vor. */
export function StepStatusBadge({ step }: { step: TaskStatus }) {
    const status = statusOf(step);
    const { tone, icon } = STATUSES[status];

    return (
        <StateBadge tone={tone} icon={icon}>
            {STATUS_LABELS[status] ?? step.state_label}
        </StateBadge>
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
                    ? 'border-value-emerald-foreground bg-value-emerald-foreground text-card'
                    : 'border-value-slate-foreground bg-card',
            )}
        >
            {done ? <Check className="size-4" strokeWidth={3} /> : null}
        </span>
    );
}
