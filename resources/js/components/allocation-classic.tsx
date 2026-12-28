import { Link } from '@inertiajs/react';
import { Badge, TableCell, TableRow, buttonClasses } from '@eduksx/ui';
import { Fragment } from 'react';
import { ButtonRow } from '@/components/button-row';
import { ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { PageBand, PageSection } from '@/components/page-layout';
import { RoundPicker } from '@/components/round-picker';
import {
    COUNTED_NOTE,
    NotSigningNote,
    SignatureTable,
} from '@/components/signature-overview';
import { SignatureReminder } from '@/components/signature-reminder';
import {
    TaskDetails,
    TaskLinks,
    plannedTalksText,
    taskDeadline,
} from '@/components/task-details';
import { TaskFilters } from '@/components/task-filters';
import { TaskProgress, TaskStatusBadge } from '@/components/task-status';
import { TextButton } from '@/components/text-button';
import { TextLink } from '@/components/text-link';
import { useTaskList } from '@/hooks/use-task-list';
import { taskMeasure } from '@/lib/allocation';
import type { AllocationPage } from '@/types/allocation';
import { formatDate } from '@/types/shared';

/** Zuteilung im Stil «Klassisch» (#758): Kopfband, Abschnitte und Tabellen mit denselben Funktionen wie das Cockpit. */
export function AllocationClassic({
    round,
    rounds,
    tasks,
    planned_talks: plannedTalks,
    signatures,
    can_remind: canRemind,
    roundHref,
}: AllocationPage & { roundHref: (id: string) => string }) {
    const list = useTaskList(tasks);
    const current = tasks.find((t) => t.current);

    return (
        <>
            <PageBand
                title={`Zuteilung ${round.name}`}
                badges={
                    <>
                        <Badge variant="outline">{round.status_label}</Badge>
                        {plannedTalks !== null ? (
                            <Badge variant="outline">
                                {plannedTalksText(plannedTalks)}
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    <ButtonRow>
                        {rounds.length > 1 ? (
                            <RoundPicker
                                rounds={rounds}
                                current={round.id}
                                href={roundHref}
                            />
                        ) : null}
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Gesamter Ablauf
                        </Link>
                    </ButtonRow>
                }
            >
                Die Klassenlehrpersonen führen die Gespräche und füllen die
                Zuteilungsentscheide aus. Hier sehen Sie den Stand der
                Einschulung, nur als Zahlen.
            </PageBand>
            <PageSection number={1} title="Aktuelle Aufgabe" columns={1}>
                {current ? (
                    <>
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <h3 className="text-lg font-semibold">
                                {current.label}
                            </h3>
                            <TaskStatusBadge
                                status={current.status}
                                label={current.status_label}
                            />
                        </div>
                        <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                            <dt className="font-medium">Zuständig</dt>
                            <dd>{current.office}</dd>
                            <dt className="font-medium">Stand</dt>
                            <dd className="flex max-w-sm flex-col gap-1">
                                {taskMeasure(current)}
                                {current.measure ? (
                                    <TaskProgress
                                        done={current.measure.done}
                                        total={current.measure.total}
                                        status={current.status}
                                    />
                                ) : null}
                            </dd>
                            {current.reason ? (
                                <>
                                    <dt className="font-medium">Grund</dt>
                                    <dd>{current.reason}</dd>
                                </>
                            ) : null}
                            <dt className="font-medium">Frist</dt>
                            <dd>{taskDeadline(current)}</dd>
                        </dl>
                        {current.links.length > 0 ? (
                            <TaskLinks task={current} primary />
                        ) : null}
                    </>
                ) : (
                    <p className="text-sm">
                        Alle Aufgaben der Zuteilung sind abgeschlossen.
                    </p>
                )}
            </PageSection>
            <PageSection number={2} title="Weitere Aufgaben" panel={false}>
                <TaskFilters list={list} />
                <ClassicTable
                    title="Aufgaben der Zuteilung"
                    minWidth="min-w-[66rem]"
                    columns={[
                        { label: 'Aufgabe' },
                        { label: 'Zuständig', width: 'w-[13rem]' },
                        { label: 'Stand', width: 'w-[15rem]' },
                        { label: 'Status', width: 'w-[11rem]' },
                        { label: 'Frist', width: 'w-[7rem]' },
                        { label: 'Funktion', width: 'w-[11rem]' },
                    ]}
                    empty={
                        <EmptyResult
                            text="Keine weiteren Aufgaben für diese Auswahl."
                            onReset={() => list.setOffice('')}
                        />
                    }
                >
                    {list.tasks.map((task) => {
                        const open = list.open === task.key;

                        return (
                            <Fragment key={task.key}>
                                <TableRow>
                                    <TableCell>
                                        <span className="block font-semibold hyphens-auto">
                                            {task.label}
                                        </span>
                                        <TextButton
                                            aria-expanded={open}
                                            aria-label={`Einzelheiten zu ${task.label}`}
                                            onClick={() =>
                                                list.toggle(task.key)
                                            }
                                        >
                                            {open
                                                ? 'Einzelheiten schliessen'
                                                : 'Einzelheiten'}
                                        </TextButton>
                                    </TableCell>
                                    <TableCell>{task.office}</TableCell>
                                    <TableCell>
                                        {taskMeasure(task)}
                                        {task.measure ? (
                                            <TaskProgress
                                                done={task.measure.done}
                                                total={task.measure.total}
                                                status={task.status}
                                                className="mt-1"
                                            />
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        <TaskStatusBadge
                                            status={task.status}
                                            label={task.status_label}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        {task.deadline
                                            ? formatDate(task.deadline)
                                            : 'Keine'}
                                    </TableCell>
                                    <TableCell>
                                        {task.links[0] ? (
                                            <TextLink href={task.links[0].href}>
                                                {task.links[0].label}
                                            </TextLink>
                                        ) : (
                                            '–'
                                        )}
                                    </TableCell>
                                </TableRow>
                                {open ? (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="bg-muted/40"
                                        >
                                            <TaskDetails
                                                task={task}
                                                roundId={round.id}
                                                plannedTalks={plannedTalks}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ) : null}
                            </Fragment>
                        );
                    })}
                </ClassicTable>
            </PageSection>
            <PageSection
                number={3}
                title="Unterschriften der Eltern"
                panel={false}
                description={
                    <p>
                        {signatures.due_on
                            ? `Frist: ${formatDate(signatures.due_on)}. `
                            : 'Noch keine Frist im Terminplan. '}
                        {COUNTED_NOTE}
                    </p>
                }
            >
                <SignatureTable classes={signatures.classes} />
                {canRemind ? (
                    <SignatureReminder
                        roundId={round.id}
                        signatures={signatures}
                    />
                ) : null}
                <NotSigningNote />
            </PageSection>
        </>
    );
}
