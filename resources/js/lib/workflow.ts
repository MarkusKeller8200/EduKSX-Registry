import { daysBetween, todayIso } from '@eduksx/ui';

/** Schritt des Übertritts als Aufgabe (App\Transition\Assistant\Assistant::tasks). */
export type Task = {
    number: number;
    total: number;
    key: string;
    label: string;
    office: string;
    state: 'open' | 'running' | 'done' | 'planned';
    state_label: string;
    overdue: boolean;
    due_soon: boolean;
    deadline: string | null;
    link: { href: string; label: string } | null;
    current: boolean;
};

/** Schritt im Ablauf, zusätzlich mit genauen Zahlen und Hinweis. */
export type Step = Task & { progress: string | null; note: string | null };

export type WorkflowPage = {
    round: { id: string; name: string; status: string; status_label: string };
    rounds: { id: string; school_year: string }[];
    /** Übertrittsdaten gelöscht, Statistik festgehalten: keine Schritte mehr (#669) */
    archived: boolean;
    steps: Step[];
    offices: string[];
};

/** Angaben, aus denen sich Farbe und Text des Stands ergeben */
export type TaskStatus = Pick<
    Task,
    'state' | 'state_label' | 'overdue' | 'due_soon'
>;

/** Was die Farbe eines Schritts bestimmt: Die Frist geht dem Stand vor. */
export type StepStatus = Task['state'] | 'due_soon' | 'overdue';

export const statusOf = (step: TaskStatus): StepStatus =>
    step.overdue ? 'overdue' : step.due_soon ? 'due_soon' : step.state;

/** Text, wenn die Frist dem Stand vorgeht; sonst gilt die Bezeichnung vom Server */
export const STATUS_LABELS: Partial<Record<StepStatus, string>> = {
    due_soon: 'Frist nähert sich',
    overdue: 'Überfällig',
};

/** Offene Schritte mit Frist nach Datum, unabhängig von der Reihenfolge im Ablauf. */
export const upcoming = <T extends Task>(
    steps: T[],
): (T & { deadline: string })[] =>
    steps
        .filter(
            (s): s is T & { deadline: string } =>
                s.deadline !== null &&
                (s.state === 'open' || s.state === 'running'),
        )
        .sort((a, b) => a.deadline.localeCompare(b.deadline));

const urgency = (step: Task): number =>
    step.overdue ? 0 : step.due_soon ? 1 : 2;

/** Überfälliges und nahe Fristen zuerst, sonst wie im Ablauf. */
export const byUrgency = <T extends Task>(steps: T[]): T[] =>
    [...steps].sort((a, b) => urgency(a) - urgency(b) || a.number - b.number);

/** Abstand zur Frist in Worten, z. B. «in 3 Tagen» */
export function deadlineText(deadline: string): string {
    const days = daysBetween(todayIso(), deadline);
    if (days < 0) {
        return days === -1 ? 'seit gestern' : `seit ${-days} Tagen`;
    }

    return days === 0 ? 'heute' : days === 1 ? 'morgen' : `in ${days} Tagen`;
}
