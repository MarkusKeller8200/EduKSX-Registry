import { Link } from '@inertiajs/react';
import { Card, buttonClasses, cn } from '@eduksx/ui';
import { ArrowRight, List } from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import { DateTile } from '@/components/date-tile';
import {
    NoStudents,
    OwnerBadge,
    TaskProgress,
} from '@/components/teacher-task-parts';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange } from '@/lib/schedule-format';
import { STEP_LINKS, nextTask } from '@/lib/teacher-workflow';
import type { TeacherStep, TeacherTask } from '@/lib/teacher-workflow';

/** Schritt aus der Adresse (`?schritt=…`), sonst der mit der nächsten eigenen Aufgabe, sonst der erste eigene. */
function initialStep(
    steps: TeacherStep[],
    tasks: TeacherTask[],
): string | undefined {
    const wanted = new URLSearchParams(window.location.search).get('schritt');
    const next = nextTask(tasks)?.key;

    return (
        steps.find((s) => s.key === wanted) ??
        steps.find((s) => next !== undefined && s.tasks.includes(next)) ??
        steps.find((s) => s.owner === 'own') ??
        steps[0]
    )?.key;
}

/**
 * «Alle Schritte» (#674): links die Schritte mit Zuständigkeit, rechts der gewählte mit Terminen, Stand der eigenen Klasse
 * und Aktionen. Auf schmalen Bildschirmen öffnet er sich direkt unter seiner Zeile.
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
    const selected = steps.find((s) => s.key === key);
    const titleId = useId();

    const select = (next: string) => {
        setKey(next);
        const url = new URL(window.location.href);
        url.searchParams.set('schritt', next);
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };
    const details = (step: TeacherStep) => (
        <StepDetails
            step={step}
            total={steps.length}
            tasks={tasks.filter((t) => step.tasks.includes(t.key))}
            students={students}
            notEntering={notEntering}
        />
    );

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <Card className="flex flex-col gap-3 p-4 sm:p-5">
                <h2
                    id={titleId}
                    className="flex items-center gap-3 rounded-lg bg-value-teal-soft px-4 py-3 font-title text-2xl font-bold text-value-teal-foreground"
                >
                    <List aria-hidden className="size-6 shrink-0" />
                    {steps.length} Schritte
                </h2>
                <ol
                    aria-labelledby={titleId}
                    className="flex flex-col divide-y divide-border"
                >
                    {steps.map((step) => {
                        const active = step.key === key;

                        return (
                            <li key={step.key}>
                                <button
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() => select(step.key)}
                                    className={cn(
                                        'flex min-h-14 w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left',
                                        active
                                            ? 'bg-value-teal-soft font-semibold text-value-teal-foreground ring-1 ring-value-teal-border'
                                            : 'hover:bg-muted/60',
                                        FOCUS_RING,
                                    )}
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'flex size-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold tabular-nums',
                                            active
                                                ? 'border-value-teal-foreground bg-value-teal-foreground text-card'
                                                : 'border-value-slate bg-value-slate-soft text-value-slate-foreground',
                                        )}
                                    >
                                        {step.number}
                                    </span>
                                    <span className="min-w-0 flex-1 wrap-anywhere hyphens-auto">
                                        <span className="sr-only">
                                            Schritt {step.number}:{' '}
                                        </span>
                                        {step.label}
                                    </span>
                                    <span className="sr-only">
                                        , zuständig:{' '}
                                    </span>
                                    <OwnerBadge owner={step.owner} />
                                </button>
                                {active ? (
                                    <div className="my-2 rounded-lg border border-value-teal-border p-4 lg:hidden">
                                        {details(step)}
                                    </div>
                                ) : null}
                            </li>
                        );
                    })}
                </ol>
            </Card>
            {selected ? (
                <Card
                    aria-live="polite"
                    className="hidden p-5 lg:sticky lg:top-4 lg:block"
                >
                    {details(selected)}
                </Card>
            ) : null}
        </div>
    );
}

function StepDetails({
    step,
    total,
    tasks,
    students,
    notEntering,
}: {
    step: TeacherStep;
    total: number;
    tasks: TeacherTask[];
    students: number;
    notEntering: number;
}) {
    const counted = tasks.filter((t) => t.progress !== null);
    const links = STEP_LINKS[step.key] ?? [];

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-1">
                <p className="text-sm font-semibold tracking-widest text-value-teal-foreground uppercase">
                    Schritt {step.number} von {total}
                </p>
                <h2 className="font-title text-2xl font-bold wrap-anywhere hyphens-auto">
                    {step.label}
                </h2>
            </div>
            {step.dates.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Noch kein Termin festgelegt.
                </p>
            ) : (
                <ul className="flex flex-col divide-y divide-border">
                    {step.dates.map((entry) => (
                        <li
                            key={entry.key}
                            className="flex items-center gap-4 py-2"
                        >
                            <DateTile date={entry.date} until={entry.until} />
                            <span className="flex min-w-0 flex-col">
                                <span
                                    aria-hidden
                                    className="font-semibold tabular-nums"
                                >
                                    {formatRange(entry.date, entry.until)}
                                </span>
                                <span className="wrap-anywhere hyphens-auto">
                                    {entry.label}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {counted.length === 0 ? null : students === 0 ? (
                <NoStudents notEntering={notEntering} />
            ) : (
                <section className="flex flex-col gap-3 border-t border-border pt-4">
                    <h3 className="font-semibold">Stand Ihrer Klasse</h3>
                    <ul className="flex flex-col gap-3">
                        {counted.map((task) => (
                            <li key={task.key} className="flex flex-col gap-1">
                                <span>{task.label}</span>
                                <TaskProgress task={task} students={students} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {links.length === 0 ? (
                <p className="border-t border-border pt-4">
                    In diesem Schritt müssen Sie nichts erledigen.
                </p>
            ) : (
                <div className="flex flex-col gap-2">
                    {links.map((link, index) => (
                        <Link
                            key={link.href}
                            href={link.href}
                            className={cn(
                                buttonClasses({
                                    variant:
                                        index === 0 ? 'default' : 'outline',
                                }),
                                'w-full',
                            )}
                        >
                            {link.label}
                            <ArrowRight aria-hidden className="size-4" />
                        </Link>
                    ))}
                </div>
            )}
        </div>
    );
}
