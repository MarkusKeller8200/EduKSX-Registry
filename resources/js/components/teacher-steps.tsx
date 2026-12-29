import { Link } from '@inertiajs/react';
import { buttonClasses, cn } from '@eduksx/ui';
import { ArrowRight } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { NoStudents, TaskProgress } from '@/components/teacher-task-parts';
import {
    TimelineFacts,
    WorkflowTimeline,
} from '@/components/workflow-timeline';
import { formatRange } from '@/lib/schedule-format';
import {
    OWNER_LABELS,
    STEP_LINKS,
    nextTask,
    statusInfo,
} from '@/lib/teacher-workflow';
import type { TeacherStep, TeacherTask } from '@/lib/teacher-workflow';
import { mostUrgent, shortDate, timelineState } from '@/lib/workflow-timeline';

/** Schritt aus der Adresse (`?schritt=…`), sonst der mit der nächsten eigenen Aufgabe, sonst der erste eigene. */
function initialStep(
    steps: TeacherStep[],
    tasks: TeacherTask[],
): string | null {
    const wanted = new URLSearchParams(window.location.search).get('schritt');
    const next = nextTask(tasks)?.key;

    return (
        (
            steps.find((s) => s.key === wanted) ??
            steps.find((s) => next !== undefined && s.tasks.includes(next)) ??
            steps.find((s) => s.owner === 'own') ??
            steps[0]
        )?.key ?? null
    );
}

/**
 * «Alle Schritte» (#674, #902): die gemeinsame Zeitachse mit Zuständigkeit; aufgeklappt Termine, Stand der eigenen Klasse und
 * Aktionen. Einen Stand gibt es nur zu den eigenen Schritten, bei den übrigen steht der Termin.
 */
export function TeacherSteps({
    steps,
    tasks,
    students,
    notEntering,
}: {
    steps: TeacherStep[];
    tasks: TeacherTask[];
    students: number;
    notEntering: number;
}) {
    const [key, setKey] = useState(() => initialStep(steps, tasks));

    const select = (next: string | null) => {
        setKey(next);
        const url = new URL(window.location.href);
        url.searchParams.set('ansicht', 'schritte');
        if (next === null) {
            url.searchParams.delete('schritt');
        } else {
            url.searchParams.set('schritt', next);
        }
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <WorkflowTimeline
            open={key}
            onOpen={select}
            items={steps.map((step) => {
                const own = tasks.filter((t) => step.tasks.includes(t.key));
                const status = mostUrgent(
                    own.map(statusInfo).filter((info) => info !== null),
                );

                return {
                    key: step.key,
                    number: step.number,
                    label: step.label,
                    office: (
                        <>
                            <span className="sr-only">Zuständig: </span>
                            {OWNER_LABELS[step.owner]}
                        </>
                    ),
                    state: status === null ? null : timelineState(status),
                    date:
                        status === null && key !== step.key
                            ? shortDate(step.dates)
                            : null,
                    details: (
                        <StepDetails
                            step={step}
                            tasks={own}
                            students={students}
                            notEntering={notEntering}
                        />
                    ),
                };
            })}
        />
    );
}

function StepDetails({
    step,
    tasks,
    students,
    notEntering,
}: {
    step: TeacherStep;
    tasks: TeacherTask[];
    students: number;
    notEntering: number;
}) {
    const counted = tasks.filter((t) => t.progress !== null);
    const links = STEP_LINKS[step.key] ?? [];

    return (
        <>
            {step.dates.length === 0 ? (
                <p className="text-muted-foreground">
                    Noch kein Termin festgelegt.
                </p>
            ) : (
                <TimelineFacts
                    facts={step.dates.map((entry) => ({
                        key: entry.key,
                        label: entry.label,
                        value: formatRange(entry.date, entry.until),
                    }))}
                />
            )}
            {counted.length === 0 ? null : students === 0 ? (
                <NoStudents notEntering={notEntering} />
            ) : (
                <section className="flex flex-col gap-3">
                    <h3 className="font-semibold">Stand Ihrer Klasse</h3>
                    <ul className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        {counted.map((task) => (
                            <li key={task.key} className="flex flex-col gap-1">
                                <span>{task.label}</span>
                                <TaskProgress task={task} students={students} />
                            </li>
                        ))}
                        {tasks
                            .filter((task) => task.progress === null)
                            .map((task) => (
                                <li
                                    key={task.key}
                                    className="flex flex-col gap-1"
                                >
                                    <span>{task.label}</span>
                                    <span className="text-muted-foreground">
                                        Wird nicht gezählt
                                    </span>
                                </li>
                            ))}
                    </ul>
                </section>
            )}
            {links.length === 0 ? (
                <p>In diesem Schritt müssen Sie nichts erledigen.</p>
            ) : (
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    {links.map((link, index) => (
                        <Link
                            key={link.href}
                            href={link.href}
                            className={cn(
                                buttonClasses({
                                    variant:
                                        index === 0 ? 'default' : 'outline',
                                }),
                                'sm:min-w-56',
                            )}
                        >
                            {link.label}
                            <ArrowRight aria-hidden className="size-4" />
                        </Link>
                    ))}
                </div>
            )}
        </>
    );
}
