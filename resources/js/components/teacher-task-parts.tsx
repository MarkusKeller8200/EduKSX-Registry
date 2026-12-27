import { Alert, Progress, ValueBadge } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import {
    KIND_LABELS,
    OWNER_LABELS,
    progressText,
    statusInfo,
} from '@/lib/teacher-workflow';
import type { StepOwner, TeacherTask } from '@/lib/teacher-workflow';
import { statusOf } from '@/lib/workflow';

const OWNER_COLORS: Record<StepOwner, ValueColor> = {
    own: 'teal',
    parents: 'violet',
    school: 'slate',
};

const KIND_COLORS: Record<TeacherTask['kind'], ValueColor> = {
    deadline: 'amber',
    range: 'sky',
    disagreement: 'violet',
};

/** Zuständigkeit als Farbe und Text. */
export function OwnerBadge({ owner }: { owner: StepOwner }) {
    return (
        <ValueBadge color={OWNER_COLORS[owner]} className="whitespace-nowrap">
            {OWNER_LABELS[owner]}
        </ValueBadge>
    );
}

export function KindBadge({ kind }: { kind: TeacherTask['kind'] }) {
    return (
        <ValueBadge color={KIND_COLORS[kind]} className="whitespace-nowrap">
            {KIND_LABELS[kind]}
        </ValueBadge>
    );
}

/** «18 von 24» mit Balken; ohne betroffene Kinder nur der Text. */
export function TaskProgress({
    task,
    students,
}: {
    task: TeacherTask;
    students: number;
}) {
    const text = progressText(task, students);
    if (text === null) {
        return null;
    }
    const status = statusInfo(task);
    if (task.progress === null || status === null) {
        return <p className="text-sm text-muted-foreground">{text}</p>;
    }
    const shown = statusOf(status);

    return (
        <Progress
            label={text}
            value={task.progress.done}
            max={task.progress.total}
            showValue={false}
            tone={
                shown === 'done'
                    ? 'success'
                    : shown === 'overdue'
                      ? 'destructive'
                      : shown === 'due_soon'
                        ? 'warning'
                        : 'default'
            }
        />
    );
}

/** Hinweis statt Zahlen, wenn niemand aus der Klasse in die Sekundarschule eintritt. */
export function NoStudents({ notEntering }: { notEntering: number }) {
    return (
        <Alert variant="info">
            {notEntering > 0
                ? 'Aus Ihrer Klasse tritt kein Kind in die Sekundarschule ein. Sie müssen nichts erfassen.'
                : 'Noch keine Kinder erfasst. Bitte wenden Sie sich an die Schulverwaltung.'}
        </Alert>
    );
}
