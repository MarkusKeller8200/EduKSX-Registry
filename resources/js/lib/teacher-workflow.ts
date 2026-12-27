import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';
import type { Task, TaskStatus } from '@/lib/workflow';

/** Aufgabe der Klassenlehrperson (App\Transition\Overview\TeacherWorkflow::tasks); Fortschritt nur als Summe der Klasse. */
export type TeacherTask = {
    key: string;
    label: string;
    kind: 'deadline' | 'range' | 'disagreement';
    date: string | null;
    until: string | null;
    /** null: kein Fortschritt erfasst */
    progress: { done: number; total: number } | null;
    /** null: keine Kinder oder kein Fortschritt */
    state: Task['state'] | null;
    state_label: string | null;
    overdue: boolean;
    due_soon: boolean;
};

export type StepOwner = 'own' | 'parents' | 'school';

export type TeacherStep = {
    key: string;
    number: number;
    label: string;
    owner: StepOwner;
    dates: ScheduleEntry[];
    /** Schlüssel der eigenen Aufgaben in diesem Schritt */
    tasks: string[];
};

export type TeacherWorkflowPage = {
    round: string;
    class: { name: string; students: number; not_entering: number };
    tasks: TeacherTask[];
    steps: TeacherStep[];
};

export const OWNER_LABELS: Record<StepOwner, string> = {
    own: 'Ich',
    parents: 'Eltern',
    school: 'Sekundarschule',
};

export const KIND_LABELS: Record<TeacherTask['kind'], string> = {
    deadline: 'Frist',
    range: 'Zeitraum',
    disagreement: 'Bei Uneinigkeit',
};

export type WorkflowLink = { href: string; label: string };

export const CHECKLIST: WorkflowLink = {
    href: '/uebertritt/uebersicht',
    label: 'Zur Checkliste',
};
const DECISIONS: WorkflowLink = {
    href: '/uebertritt/uebersicht#filter=abschluss',
    label: 'Zuteilungsentscheide erfassen',
};
const SIGNATURES: WorkflowLink = {
    href: '/uebertritt/unterschriften',
    label: 'Unterschriften prüfen',
};
const TALKS: WorkflowLink = {
    href: '/uebertritt/gespraeche',
    label: 'Gespräche planen',
};
const PLACEMENTS: WorkflowLink = {
    href: '/uebertritt/zuteilung',
    label: 'Voraussichtliche Zuteilung',
};

const FORMS: WorkflowLink = {
    href: '/uebertritt/uebersicht#filter=formular',
    label: 'Formulare ausfüllen',
};

/** Seite, auf der die Klassenlehrperson die Aufgabe erledigt */
export const TASK_LINKS: Record<string, WorkflowLink> = {
    preliminary_talk: PLACEMENTS,
    recommendation: FORMS,
    conversation: {
        href: '/uebertritt/uebersicht#filter=gespraech',
        label: 'Gespräche erfassen',
    },
    first_decision: DECISIONS,
    second_decision: DECISIONS,
    signature: SIGNATURES,
};

/** Aktionen eines Schritts, die wichtigste zuerst; Schritte der anderen Stellen haben keine. */
export const STEP_LINKS: Record<string, WorkflowLink[]> = {
    talks: [TALKS, PLACEMENTS, FORMS],
    decision: [DECISIONS],
    signatures: [SIGNATURES],
};

/** Stand für die Anzeige, sobald es etwas zu zählen gibt. */
export const statusInfo = (task: TeacherTask): TaskStatus | null =>
    task.state === null || task.state_label === null
        ? null
        : {
              state: task.state,
              state_label: task.state_label,
              overdue: task.overdue,
              due_soon: task.due_soon,
          };

/** Nächste Aufgabe nach Datum, die noch nicht erledigt ist. */
export const nextTask = (tasks: TeacherTask[]): TeacherTask | undefined =>
    tasks.find((t) => t.state === 'open' || t.state === 'running');

/** Datum, Zeitraum oder «ab …», solange das Ende eines Zeitraums fehlt. */
export function taskDate({ kind, date, until }: TeacherTask): string {
    if (date === null) {
        return 'Ohne Datum';
    }

    return kind === 'range' && until === null
        ? `ab ${formatRange(date, null)}`
        : formatRange(date, until);
}

/** Fortschritt in Worten; ohne Kinder in der Klasse steht der Hinweis der Seite statt einer Zahl. */
export function progressText(
    task: TeacherTask,
    students: number,
): string | null {
    if (task.progress === null || students === 0) {
        return null;
    }
    const { done, total } = task.progress;

    return total === 0 ? 'Kein Kind betroffen' : `${done} von ${total}`;
}
