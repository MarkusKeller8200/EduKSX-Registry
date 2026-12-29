import type { ScheduleEntry } from '@/lib/schedule-format';
import { formatRange } from '@/lib/schedule-format';
import { STATUS_LABELS, statusOf } from '@/lib/workflow';
import type { StepStatus, TaskStatus } from '@/lib/workflow';
import { formatDate } from '@/types/shared';

/** Farbe und Symbol eines Schritts; `null` = bevorstehend oder nur zur Information. */
export type TimelineTone = 'done' | 'action' | 'overdue';

/** Jeder Stand, den die gemeinsame Zeitachse zeigen kann. */
export type TimelineStatus = TimelineTone | StepStatus;

/** Stand eines Schritts für die Zeitachse; eine nahe oder verpasste Frist geht dem Stand vor. */
export function timelineState(step: TaskStatus): {
    tone: StepStatus;
    label: string;
} {
    const tone = statusOf(step);

    return { tone, label: STATUS_LABELS[tone] ?? step.state_label };
}

/** Von mehreren Aufgaben eines Schritts die dringendste; erledigt erst, wenn alle erledigt sind. */
export function mostUrgent(tasks: TaskStatus[]): TaskStatus | null {
    const order: StepStatus[] = [
        'overdue',
        'due_soon',
        'running',
        'open',
        'planned',
        'done',
    ];
    const rank = (task: TaskStatus) => order.indexOf(statusOf(task));
    const first = [...tasks].sort((a, b) => rank(a) - rank(b))[0] ?? null;

    // eine Aufgabe erledigt, eine noch nicht begonnen: der Schritt ist in Bearbeitung
    return first !== null &&
        statusOf(first) === 'open' &&
        tasks.some((task) => task.state === 'done')
        ? { ...first, state: 'running', state_label: 'In Bearbeitung' }
        : first;
}

/** Schritt im Ablauf der Schulverwaltung Primar (#901). Was die Person sehen darf, bestimmt allein der Server. */
export type TimelineStep = {
    key: string;
    number: number;
    label: string;
    office: string;
    own: boolean;
    dates: ScheduleEntry[];
    state: {
        tone: TimelineTone;
        label: string;
        link: { href: string; label: string } | null;
    } | null;
};

/** Termin in Kurzform für die zugeklappte Zeile: «bis …» bei einer Frist, «ab …» bei mehreren Terminen. */
export function shortDate(dates: ScheduleEntry[]): string | null {
    if (dates.length === 0) {
        return null;
    }
    const first = [...dates].sort((a, b) => a.date.localeCompare(b.date))[0];
    if (dates.length > 1) {
        return `ab ${formatDate(first.date)}`;
    }

    return first.until === null && first.key.endsWith('_due_on')
        ? `bis ${formatDate(first.date)}`
        : formatRange(first.date, first.until);
}

/** Zu Beginn aufgeklappt: die eigene offene Aufgabe, sonst der nächste Schritt, dessen Termine nicht vorbei sind. */
export function currentStep(
    steps: TimelineStep[],
    today: string,
): string | null {
    const own = steps.find((s) => s.state !== null && s.state.tone !== 'done');
    const next = steps.find(
        (s) =>
            s.state === null &&
            s.dates.some((d) => (d.until ?? d.date) >= today),
    );

    return (own ?? next)?.key ?? null;
}
