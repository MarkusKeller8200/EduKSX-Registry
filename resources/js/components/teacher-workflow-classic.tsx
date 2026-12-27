import { Link } from '@inertiajs/react';
import { Alert, Badge, TableCell, TableRow, buttonClasses } from '@eduksx/ui';
import { ButtonRow } from '@/components/button-row';
import { ClassicTable } from '@/components/classic-table';
import { PageBand, PageSection } from '@/components/page-layout';
import { StepStatusBadge } from '@/components/step-status';
import {
    KindBadge,
    NoStudents,
    OwnerBadge,
} from '@/components/teacher-task-parts';
import { TextLink } from '@/components/text-link';
import { formatRange } from '@/lib/schedule-format';
import {
    STEP_LINKS,
    TASK_LINKS,
    nextTask,
    progressText,
    statusInfo,
} from '@/lib/teacher-workflow';
import type { TeacherWorkflowPage } from '@/lib/teacher-workflow';

/** Ablauf der Klassenlehrperson im Stil «Klassisch» (#674): zuerst die eigenen Aufgaben als Tabelle, darunter alle Schritte. */
export function TeacherWorkflowClassic({
    round,
    class: klass,
    tasks,
    steps,
}: TeacherWorkflowPage) {
    const next = round.closed ? undefined : nextTask(tasks);

    return (
        <>
            <PageBand
                title={`Ablauf Klasse ${klass.name}`}
                badges={<Badge variant="outline">{round.name}</Badge>}
                actions={
                    <ButtonRow>
                        <Link
                            href="/uebertritt/terminplan"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Zum Terminplan
                        </Link>
                        <Link
                            href="/uebertritt/gespraeche"
                            className={buttonClasses()}
                        >
                            Gespräche planen
                        </Link>
                    </ButtonRow>
                }
            >
                Der Fortschritt wird aus den erfassten Angaben berechnet. Sie
                müssen keine Aufgabe zusätzlich bestätigen.
            </PageBand>
            {round.closed ? <RoundClosed /> : null}
            {klass.students === 0 ? <NoStudents /> : null}
            <PageSection number={1} title="Meine Aufgaben" panel={false}>
                <ClassicTable
                    title="Meine Termine und Fristen"
                    minWidth="min-w-[56rem]"
                    actions={
                        <TextLink href="/uebertritt/klasse">
                            Zur Checkliste
                        </TextLink>
                    }
                    columns={[
                        { label: 'Datum', width: 'w-[14rem]' },
                        { label: 'Aufgabe' },
                        { label: 'Art', width: 'w-[9rem]' },
                        { label: 'Fortschritt', width: 'w-[10rem]' },
                        { label: 'Stand', width: 'w-[11rem]' },
                    ]}
                    empty="Keine Aufgaben."
                >
                    {tasks.map((task) => {
                        const status = statusInfo(task);

                        return (
                            <TableRow key={task.key}>
                                <TableCell>
                                    {task.date === null
                                        ? 'Ohne Datum'
                                        : formatRange(task.date, task.until)}
                                </TableCell>
                                <TableCell>
                                    <TextLink href={TASK_LINKS[task.key].href}>
                                        {task.label}
                                    </TextLink>
                                    {task === next ? (
                                        <span className="block text-sm">
                                            Als Nächstes
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    <KindBadge kind={task.kind} />
                                </TableCell>
                                <TableCell>
                                    {progressText(task, klass.students) ?? '–'}
                                </TableCell>
                                <TableCell>
                                    {status ? (
                                        <StepStatusBadge step={status} />
                                    ) : (
                                        '–'
                                    )}
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </ClassicTable>
            </PageSection>
            <PageSection number={2} title="Alle Schritte" panel={false}>
                <ol
                    className="flex flex-col gap-4"
                    aria-label="Schritte des Ablaufs"
                >
                    {steps.map((step) => (
                        <li
                            key={step.key}
                            className="rounded-lg border border-border bg-card p-4"
                        >
                            <h3 className="text-lg font-semibold">
                                Schritt {step.number} von {steps.length}:{' '}
                                {step.label}
                            </h3>
                            <dl className="mt-2 grid grid-cols-1 items-baseline gap-x-6 gap-y-1 text-sm sm:grid-cols-[16rem_1fr]">
                                <dt className="font-medium">Zuständig</dt>
                                <dd>
                                    <OwnerBadge owner={step.owner} />
                                </dd>
                                {step.dates.map((entry) => (
                                    <div key={entry.key} className="contents">
                                        <dt className="font-medium">
                                            {entry.label}
                                        </dt>
                                        <dd>
                                            {formatRange(
                                                entry.date,
                                                entry.until,
                                            )}
                                        </dd>
                                    </div>
                                ))}
                                {tasks
                                    .filter((t) => step.tasks.includes(t.key))
                                    .map((task) => ({
                                        task,
                                        text: progressText(
                                            task,
                                            klass.students,
                                        ),
                                    }))
                                    .filter(({ text }) => text !== null)
                                    .map(({ task, text }) => (
                                        <div
                                            key={task.key}
                                            className="contents"
                                        >
                                            <dt className="font-medium">
                                                Stand: {task.label}
                                            </dt>
                                            <dd>{text}</dd>
                                        </div>
                                    ))}
                                {STEP_LINKS[step.key] ? (
                                    <>
                                        <dt className="font-medium">
                                            Funktion
                                        </dt>
                                        <dd className="flex flex-wrap gap-x-4">
                                            {STEP_LINKS[step.key].map(
                                                (link) => (
                                                    <TextLink
                                                        key={link.href}
                                                        href={link.href}
                                                    >
                                                        {link.label}
                                                    </TextLink>
                                                ),
                                            )}
                                        </dd>
                                    </>
                                ) : null}
                            </dl>
                        </li>
                    ))}
                </ol>
            </PageSection>
        </>
    );
}

export function RoundClosed() {
    return (
        <Alert variant="info">
            Die Einschulung ist abgeschlossen. Der Ablauf ist nur noch lesbar.
        </Alert>
    );
}
