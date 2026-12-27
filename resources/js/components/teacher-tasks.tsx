import { Link } from '@inertiajs/react';
import { Card, buttonClasses, cn } from '@eduksx/ui';
import { CalendarDays, ChevronRight, MessageCircle } from '@eduksx/ui/lucide';
import { StepStatusBadge } from '@/components/step-status';
import {
    KindBadge,
    NoStudents,
    TaskProgress,
} from '@/components/teacher-task-parts';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange } from '@/lib/schedule-format';
import {
    CHECKLIST,
    TASK_LINKS,
    nextTask,
    statusInfo,
} from '@/lib/teacher-workflow';
import type { TeacherTask } from '@/lib/teacher-workflow';

/** «Meine Aufgaben» (#674): nach Datum, jede Zeile führt zur Seite, auf der die Aufgabe erledigt wird. */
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

    return (
        <Card className="flex flex-col gap-4 p-4 sm:p-5">
            <h2 className="flex items-center gap-3 rounded-lg bg-value-teal-soft px-4 py-3 font-title text-2xl font-bold text-value-teal-foreground">
                <CalendarDays aria-hidden className="size-6 shrink-0" />
                Meine Termine und Fristen
            </h2>
            {students === 0 ? <NoStudents notEntering={notEntering} /> : null}
            <ol className="flex flex-col divide-y divide-border">
                {tasks.map((task) => {
                    const status = statusInfo(task);

                    return (
                        <li key={task.key}>
                            <Link
                                href={TASK_LINKS[task.key].href}
                                className={cn(
                                    'grid items-center gap-x-5 gap-y-2 rounded-lg px-2 py-3 hover:bg-muted/60 sm:grid-cols-[11.5rem_minmax(0,1fr)] xl:grid-cols-[11.5rem_minmax(0,1fr)_12rem_11rem_1.25rem]',
                                    FOCUS_RING,
                                )}
                            >
                                <span className="font-semibold tabular-nums">
                                    {task.date === null
                                        ? 'Ohne Datum'
                                        : formatRange(task.date, task.until)}
                                </span>
                                <span className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="wrap-anywhere hyphens-auto">
                                        {task.label}
                                    </span>
                                    <KindBadge kind={task.kind} />
                                    {task === next ? (
                                        <span className="text-sm font-semibold text-value-teal-foreground">
                                            Als Nächstes
                                        </span>
                                    ) : null}
                                </span>
                                <span className="sm:col-start-2 xl:col-start-auto">
                                    <TaskProgress
                                        task={task}
                                        students={students}
                                    />
                                </span>
                                <span className="sm:col-start-2 xl:col-start-auto">
                                    {status ? (
                                        <StepStatusBadge step={status} />
                                    ) : null}
                                </span>
                                <ChevronRight
                                    aria-hidden
                                    className="hidden size-5 text-muted-foreground xl:block"
                                />
                            </Link>
                        </li>
                    );
                })}
            </ol>
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                <TextLink href={CHECKLIST.href}>Zur Checkliste</TextLink>
                <Link href="/uebertritt/gespraeche" className={buttonClasses()}>
                    <MessageCircle aria-hidden className="size-4" />
                    Gespräche planen
                </Link>
            </div>
        </Card>
    );
}
