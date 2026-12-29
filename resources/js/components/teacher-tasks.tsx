import { Link } from '@inertiajs/react';
import { buttonClasses, cn } from '@eduksx/ui';
import { ArrowRight, MessageCircle } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { NoStudents, TaskProgress } from '@/components/teacher-task-parts';
import { TextLink } from '@/components/text-link';
import {
    TimelineFacts,
    WorkflowTimeline,
} from '@/components/workflow-timeline';
import {
    CHECKLIST,
    KIND_LABELS,
    TASK_LINKS,
    nextTask,
    progressText,
    statusInfo,
    taskDate,
} from '@/lib/teacher-workflow';
import type { TeacherTask } from '@/lib/teacher-workflow';
import { timelineState } from '@/lib/workflow-timeline';

/**
 * «Meine Aufgaben» (#674, #902) in der gemeinsamen Zeitachse, nach Datum. Die nächste offene Aufgabe ist aufgeklappt und führt
 * zur Seite, auf der sie erledigt wird.
 */
export function TeacherTasks({
    tasks,
    students,
    notEntering,
}: {
    tasks: TeacherTask[];
    students: number;
    notEntering: number;
}) {
    const next = nextTask(tasks);
    const [open, setOpen] = useState<string | null>(
        next?.key ?? tasks[0]?.key ?? null,
    );

    return (
        <>
            {students === 0 ? <NoStudents notEntering={notEntering} /> : null}
            <WorkflowTimeline
                label="Meine Termine und Fristen"
                itemName="Aufgabe"
                open={open}
                onOpen={setOpen}
                items={tasks.map((task, index) => {
                    const status = statusInfo(task);

                    return {
                        key: task.key,
                        number: index + 1,
                        label: task.label,
                        office: (
                            <>
                                {KIND_LABELS[task.kind]}
                                {task === next ? (
                                    <>
                                        {' · '}
                                        <span className="font-semibold text-value-teal-foreground">
                                            Als Nächstes
                                        </span>
                                    </>
                                ) : null}
                            </>
                        ),
                        state: status === null ? null : timelineState(status),
                        date:
                            open === task.key
                                ? null
                                : [progressText(task, students), taskDate(task)]
                                      .filter((text) => text !== null)
                                      .join(' · '),
                        current: task === next,
                        details: (
                            <>
                                <TimelineFacts
                                    facts={[
                                        {
                                            key: 'date',
                                            label: KIND_LABELS[task.kind],
                                            value: taskDate(task),
                                        },
                                    ]}
                                />
                                <TaskProgress task={task} students={students} />
                                <Link
                                    href={TASK_LINKS[task.key].href}
                                    className={cn(buttonClasses(), 'w-fit')}
                                >
                                    {TASK_LINKS[task.key].label}
                                    <ArrowRight
                                        aria-hidden
                                        className="size-4"
                                    />
                                </Link>
                            </>
                        ),
                    };
                })}
            />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <TextLink href={CHECKLIST.href}>{CHECKLIST.label}</TextLink>
                <Link
                    href="/uebertritt/gespraeche"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    <MessageCircle aria-hidden className="size-4" />
                    Gespräche planen
                </Link>
            </div>
        </>
    );
}
