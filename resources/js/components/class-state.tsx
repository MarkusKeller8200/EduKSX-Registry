import { Progress } from '@eduksx/ui';
import {
    Check,
    Circle,
    Clock,
    MinusCircle,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { StateBadge, type StateTone } from '@/components/state-badge';

/** Bearbeitungsstand vom Server (App\Transition\Process\WorkState) */
export type WorkState =
    | 'open'
    | 'in_progress'
    | 'done'
    | 'overdue'
    | 'not_entering';

export const WORK_STATES: Record<
    WorkState,
    { label: string; tone: StateTone; icon: ReactNode }
> = {
    done: { label: 'Abgeschlossen', tone: 'green', icon: <Check /> },
    in_progress: { label: 'In Bearbeitung', tone: 'orange', icon: <Clock /> },
    open: { label: 'Offen', tone: 'gray', icon: <Circle /> },
    overdue: {
        label: 'Frist überschritten',
        tone: 'red',
        icon: <TriangleAlert />,
    },
    not_entering: {
        label: 'Tritt nicht ein',
        tone: 'gray',
        icon: <MinusCircle />,
    },
};

export function WorkStateBadge({ state }: { state: WorkState }) {
    const { label, tone, icon } = WORK_STATES[state];

    return (
        <StateBadge tone={tone} icon={icon}>
            {label}
        </StateBadge>
    );
}

/** «18 von 24 abgeschlossen – 75 %» mit Balken; ohne Kinder nur der Text. */
export function ClassProgress({
    done,
    total,
    state,
}: {
    done: number;
    total: number;
    state: WorkState;
}) {
    if (total === 0) {
        return <p className="text-sm text-muted-foreground">Keine Kinder</p>;
    }
    // abgerundet: 100 % steht erst da, wenn wirklich alle abgeschlossen sind
    const percent = Math.floor((done / total) * 100);

    return (
        <Progress
            label={`${done} von ${total} abgeschlossen – ${percent} %`}
            value={done}
            max={total}
            showValue={false}
            tone={
                state === 'done'
                    ? 'success'
                    : state === 'overdue'
                      ? 'destructive'
                      : 'warning'
            }
        />
    );
}
