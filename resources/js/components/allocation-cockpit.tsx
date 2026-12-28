import { Link } from '@inertiajs/react';
import { Card, buttonClasses, cn } from '@eduksx/ui';
import type { LucideIcon } from '@eduksx/ui/lucide';
import {
    ArrowRight,
    CalendarDays,
    ChevronDown,
    CircleCheck,
    ClipboardCheck,
    FileText,
    ListChecks,
    Mail,
    MessagesSquare,
    PenLine,
    Scale,
    Users,
} from '@eduksx/ui/lucide';
import { useId } from 'react';
import { EmptyResult } from '@/components/empty-result';
import { ICON_TONES, IconCard } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import {
    COUNTED_NOTE,
    NotSigningNote,
    SignatureList,
} from '@/components/signature-overview';
import { SignatureReminder } from '@/components/signature-reminder';
import {
    TaskDetails,
    TaskLinks,
    taskDeadline,
} from '@/components/task-details';
import { TaskFilters } from '@/components/task-filters';
import { TaskProgress, TaskStatusBadge } from '@/components/task-status';
import { useTaskList } from '@/hooks/use-task-list';
import { taskMeasure } from '@/lib/allocation';
import { FOCUS_RING } from '@/lib/focus';
import { deadlineText } from '@/lib/workflow';
import type { AllocationPage, AllocationTask } from '@/types/allocation';
import { formatDate } from '@/types/shared';

const ICONS: Record<string, { icon: LucideIcon; tone: IconTone }> = {
    invite_teachers: { icon: Mail, tone: 'teal' },
    parent_conversations: { icon: MessagesSquare, tone: 'violet' },
    submit_classes: { icon: FileText, tone: 'sky' },
    review_forms: { icon: ClipboardCheck, tone: 'violet' },
    plan_second_decision: { icon: CalendarDays, tone: 'teal' },
    appeals_and_requests: { icon: Scale, tone: 'amber' },
    school_assignment: { icon: Users, tone: 'emerald' },
};
const iconOf = (task: AllocationTask) =>
    ICONS[task.key] ?? { icon: ListChecks, tone: 'teal' as const };

/** Zuteilung als Cockpit (#758): was jetzt ansteht, die weiteren Aufgaben und die Unterschriften je Klasse. */
export function AllocationCockpit({
    round,
    tasks,
    planned_talks: plannedTalks,
    signatures,
    can_remind: canRemind,
}: AllocationPage) {
    const current = tasks.find((t) => t.current);

    return (
        <div className="flex flex-col gap-5">
            {current ? (
                <CurrentTask task={current} />
            ) : (
                <Card className="flex flex-row items-center gap-3 p-4 sm:p-5">
                    <CircleCheck
                        className="size-6 shrink-0 text-value-emerald-foreground"
                        aria-hidden
                    />
                    <p className="font-semibold">
                        Alle Aufgaben der Zuteilung sind abgeschlossen.
                    </p>
                </Card>
            )}
            <TaskOverview
                tasks={tasks}
                roundId={round.id}
                plannedTalks={plannedTalks}
            />
            <IconCard
                icon={PenLine}
                tone="sky"
                title="Unterschriften der Eltern"
                action={
                    <span className="flex items-center gap-2">
                        <CalendarDays className="size-4" aria-hidden />
                        {signatures.due_on
                            ? `Frist ${formatDate(signatures.due_on)}, ${deadlineText(signatures.due_on)}`
                            : 'Keine Frist'}
                    </span>
                }
            >
                {signatures.classes.length === 0 ? (
                    <p className="text-sm">Noch keine Klassen.</p>
                ) : (
                    <SignatureList classes={signatures.classes} />
                )}
                {canRemind ? (
                    <SignatureReminder
                        roundId={round.id}
                        signatures={signatures}
                    />
                ) : null}
                <p className="text-sm text-muted-foreground">{COUNTED_NOTE}</p>
                <NotSigningNote paperHint={signatures.paper_hint} />
            </IconCard>
        </div>
    );
}

function CurrentTask({ task }: { task: AllocationTask }) {
    const { icon: Icon } = iconOf(task);

    return (
        <section
            aria-labelledby="aktuelle-aufgabe"
            className="flex flex-wrap items-center gap-x-6 gap-y-4 rounded-xl border border-primary-mark bg-secondary p-4 text-secondary-foreground sm:p-6"
        >
            <Icon
                className="hidden size-11 shrink-0 sm:block"
                strokeWidth={1.5}
                aria-hidden
            />
            <div className="flex min-w-0 flex-1 basis-80 flex-col gap-2">
                <p className="text-sm font-semibold tracking-widest uppercase">
                    Aktuell · {task.office}
                </p>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h2
                        id="aktuelle-aufgabe"
                        className="font-title text-2xl font-bold wrap-anywhere hyphens-auto"
                    >
                        {task.label}
                    </h2>
                    <TaskStatusBadge
                        status={task.status}
                        label={task.status_label}
                    />
                </div>
                <p>
                    {taskMeasure(task)} · {taskDeadline(task)}
                </p>
                {task.reason ? (
                    <p className="font-semibold">{task.reason}</p>
                ) : null}
                {task.measure ? (
                    <TaskProgress
                        done={task.measure.done}
                        total={task.measure.total}
                        status={task.status}
                        className="max-w-md"
                    />
                ) : null}
            </div>
            {task.links.length > 0 ? <TaskLinks task={task} primary /> : null}
        </section>
    );
}

/** eine Zeile: Aufgabe, Zuständig, Stand, Status, Frist, Pfeil */
const COLUMNS =
    '@4xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1.2fr)_minmax(0,1.5fr)_10.5rem_6rem_1.25rem]';

function TaskOverview({
    tasks,
    roundId,
    plannedTalks,
}: {
    tasks: AllocationTask[];
    roundId: string;
    plannedTalks: number | null;
}) {
    const list = useTaskList(tasks);
    const titleId = useId();

    return (
        <Card
            role="region"
            aria-labelledby={titleId}
            className="@container flex min-w-0 flex-col gap-4 p-4 sm:p-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id={titleId} className="font-title text-2xl font-bold">
                    Weitere Aufgaben
                </h2>
                <Link
                    href={`/verwaltung/einschulungen/${roundId}/ablauf`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Gesamter Ablauf
                    <ArrowRight className="size-4" aria-hidden />
                </Link>
            </div>
            <TaskFilters list={list} />
            <div>
                {/* am Schluss Platz für den direkten Link neben der Zeile */}
                <div
                    aria-hidden
                    className={cn(
                        'hidden gap-x-4 rounded-lg bg-muted py-2 pr-16 pl-3 text-sm font-semibold @4xl:grid',
                        COLUMNS,
                    )}
                >
                    <span className="pl-12">Aufgabe</span>
                    <span>Zuständig</span>
                    <span>Stand</span>
                    <span>Status</span>
                    <span>Frist</span>
                </div>
                {list.tasks.length === 0 ? (
                    <div className="py-6">
                        <EmptyResult
                            text="Keine weiteren Aufgaben für diese Auswahl."
                            onReset={() => list.setOffice('')}
                        />
                    </div>
                ) : (
                    <ul
                        aria-labelledby={titleId}
                        className="flex flex-col divide-y divide-border"
                    >
                        {list.tasks.map((task) => (
                            <TaskRow
                                key={task.key}
                                task={task}
                                open={list.open === task.key}
                                onToggle={() => list.toggle(task.key)}
                                roundId={roundId}
                                plannedTalks={plannedTalks}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </Card>
    );
}

function TaskRow({
    task,
    open,
    onToggle,
    roundId,
    plannedTalks,
}: {
    task: AllocationTask;
    open: boolean;
    onToggle: () => void;
    roundId: string;
    plannedTalks: number | null;
}) {
    const detailsId = useId();
    const { icon: Icon, tone } = iconOf(task);
    const link = task.links[0];

    return (
        <li>
            <div className="flex items-start gap-1 @4xl:items-center">
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={detailsId}
                    onClick={onToggle}
                    className={cn(
                        'relative grid min-h-16 min-w-0 flex-1 cursor-pointer items-center gap-x-4 gap-y-1.5 rounded-lg py-2 pr-8 pl-3 text-left hover:bg-muted/60 @4xl:pr-3',
                        COLUMNS,
                        FOCUS_RING,
                    )}
                >
                    <span className="flex min-w-0 items-center gap-3">
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-9 shrink-0 items-center justify-center rounded-lg',
                                ICON_TONES[tone],
                            )}
                        >
                            <Icon className="size-5" />
                        </span>
                        <span className="min-w-0 font-semibold wrap-anywhere hyphens-auto">
                            {task.label}
                        </span>
                    </span>
                    <span className="min-w-0 wrap-anywhere hyphens-auto">
                        <span className="text-muted-foreground @4xl:sr-only">
                            Zuständig:{' '}
                        </span>
                        {task.office}
                    </span>
                    <span className="flex min-w-0 flex-col gap-1">
                        <span className="text-sm wrap-anywhere">
                            {taskMeasure(task)}
                        </span>
                        {task.measure ? (
                            <TaskProgress
                                done={task.measure.done}
                                total={task.measure.total}
                                status={task.status}
                            />
                        ) : null}
                    </span>
                    <span>
                        <TaskStatusBadge
                            status={task.status}
                            label={task.status_label}
                        />
                    </span>
                    <span className="tabular-nums">
                        <span className="text-muted-foreground @4xl:sr-only">
                            Frist:{' '}
                        </span>
                        {task.deadline ? formatDate(task.deadline) : 'Keine'}
                    </span>
                    <ChevronDown
                        className={cn(
                            'absolute top-4 right-2 size-5 transition-transform motion-reduce:transition-none @4xl:static',
                            open && 'rotate-180',
                        )}
                        aria-hidden
                    />
                </button>
                {link ? (
                    <Link
                        href={link.href}
                        aria-label={`${task.label}: ${link.label} öffnen`}
                        title={`${link.label} öffnen`}
                        className={cn(
                            buttonClasses({ variant: 'ghost', size: 'icon' }),
                            'mt-2 size-11 shrink-0 @4xl:mt-0',
                        )}
                    >
                        <ArrowRight className="size-5" aria-hidden />
                    </Link>
                ) : (
                    <span aria-hidden className="size-11 shrink-0" />
                )}
            </div>
            <div
                id={detailsId}
                hidden={!open}
                className="mb-3 rounded-lg border border-border bg-muted/40 p-4 sm:ml-3"
            >
                <TaskDetails
                    task={task}
                    roundId={roundId}
                    plannedTalks={plannedTalks}
                />
            </div>
        </li>
    );
}
