import { Head, Link } from '@inertiajs/react';
import { Alert, Card, TableCell, TableRow, cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    ChevronRight,
    CircleHelp,
    FileCheck,
    ListChecks,
    MessagesSquare,
    Signature,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { ClassHeader } from '@/components/class-header';
import { ClassicTable } from '@/components/classic-table';
import { FigureCard } from '@/components/figure-card';
import { ICON_TONES, IconCard } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';
import { StepStatusBadge } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import TransitionLayout from '@/layouts/transition-layout';
import { FOCUS_RING } from '@/lib/focus';
import { kindern } from '@/lib/kinder';
import { formatRange } from '@/lib/schedule-format';
import { deadlineText } from '@/lib/workflow';
import type { CockpitPage, CockpitTask } from '@/types/cockpit';
import { formatDate } from '@/types/shared';

const TASK_ICONS: Record<
    CockpitTask['key'],
    { icon: LucideIcon; tone: IconTone }
> = {
    list: { icon: Users, tone: 'violet' },
    talks: { icon: MessagesSquare, tone: 'teal' },
    decision: { icon: FileCheck, tone: 'sky' },
    signatures: { icon: Signature, tone: 'amber' },
};

/** Startseite der Klassenlehrperson (#673): Kennzahlen, Aufgaben mit Frist und der nächste Termin der eigenen Klasse. */
export default function ClassCockpit(props: CockpitPage) {
    const classic = useStil() === 'klassisch';

    return (
        <TransitionLayout>
            <Head title="Meine Klasse – Übertritt" />
            <ClassHeader class={props.class} view="overview" />
            {props.queries > 0 ? (
                <Alert variant="warning" title="Rückfrage der Verwaltung">
                    Zu {kindern(props.queries)} gibt es eine Rückfrage.{' '}
                    <TextLink href="/uebertritt/klasse">
                        Zur Klassenliste
                    </TextLink>
                </Alert>
            ) : null}
            {props.figures.students === 0 ? (
                <Alert variant="warning" title="Noch keine Kinder erfasst">
                    Sobald die Schulverwaltung die Klassenliste erfasst hat,
                    erscheinen hier Ihre Kinder und der Fortschritt.
                </Alert>
            ) : null}
            {classic ? <Classic {...props} /> : <Campus {...props} />}
        </TransitionLayout>
    );
}

const figuresOf = ({ figures }: CockpitPage) => [
    {
        key: 'students',
        icon: Users,
        tone: 'violet' as const,
        label: figures.students === 1 ? 'Kind' : 'Kinder',
        value: figures.students,
        href: '/uebertritt/klasse',
    },
    {
        key: 'talks',
        icon: CalendarDays,
        tone: 'teal' as const,
        label:
            figures.planned_talks === 1
                ? 'Gespräch geplant'
                : 'Gespräche geplant',
        value: figures.planned_talks,
        href: '/uebertritt/gespraeche',
    },
    {
        key: 'decisions',
        icon: FileCheck,
        tone: 'sky' as const,
        label:
            figures.submitted === 1
                ? 'Zuteilungsentscheid abgeschlossen'
                : 'Zuteilungsentscheide abgeschlossen',
        value: figures.submitted,
        href: '/uebertritt/zuteilungsentscheid',
    },
    {
        key: 'signatures',
        icon: Signature,
        tone: 'amber' as const,
        label:
            figures.missing_signatures === 1
                ? 'Unterschrift ausstehend'
                : 'Unterschriften ausstehend',
        value: figures.missing_signatures,
        href: '/uebertritt/unterschriften',
    },
];

const progressText = (task: CockpitTask): string =>
    task.total === 0 ? 'Noch keine Kinder' : `${task.done} von ${task.total}`;

function Campus(props: CockpitPage) {
    return (
        <>
            <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {figuresOf(props).map(({ key, value, ...figure }) => (
                    <FigureCard key={key} {...figure}>
                        {value}
                    </FigureCard>
                ))}
            </ul>
            <div className="grid items-start gap-5 xl:grid-cols-[2fr_1fr]">
                <IconCard icon={ListChecks} title="Meine Aufgaben">
                    <ul className="flex flex-col divide-y divide-border">
                        {props.tasks.map((task) => (
                            <li key={task.key}>
                                <TaskRow task={task} />
                            </li>
                        ))}
                    </ul>
                </IconCard>
                <NextDate next={props.next} />
            </div>
        </>
    );
}

function TaskRow({ task }: { task: CockpitTask }) {
    const { icon: Icon, tone } = TASK_ICONS[task.key];

    return (
        <Link
            href={task.href}
            className={cn(
                'grid grid-cols-[auto_1fr_auto] items-center gap-x-4 gap-y-2 rounded-lg px-1 py-3 hover:bg-muted/60 lg:grid-cols-[auto_minmax(0,1fr)_9rem_10rem_auto]',
                FOCUS_RING,
            )}
        >
            <span
                aria-hidden
                className={cn(
                    'flex size-11 items-center justify-center rounded-lg',
                    ICON_TONES[tone],
                )}
            >
                <Icon className="size-6" />
            </span>
            <span className="flex min-w-0 flex-col">
                <span className="font-semibold wrap-anywhere hyphens-auto">
                    {task.label}
                </span>
                <span className="text-sm text-muted-foreground">
                    {task.deadline
                        ? `Frist ${formatDate(task.deadline)}, ${deadlineText(task.deadline)}`
                        : 'Ohne Frist'}
                </span>
            </span>
            <span className="col-start-2 flex flex-col gap-1 lg:col-start-auto">
                <span className="text-sm font-semibold tabular-nums">
                    {progressText(task)}
                </span>
                {task.total > 0 ? (
                    <Bar done={task.done} total={task.total} />
                ) : null}
            </span>
            <span className="col-start-2 lg:col-start-auto">
                {task.total > 0 ? <StepStatusBadge step={task} /> : null}
            </span>
            <ChevronRight
                className="col-start-3 row-start-1 size-4 lg:col-start-auto"
                aria-hidden
            />
        </Link>
    );
}

/** Balken als Schmuck; die Zahlen stehen als Text daneben. */
function Bar({ done, total }: { done: number; total: number }) {
    return (
        <span
            aria-hidden
            className="block h-2 overflow-hidden rounded-full bg-muted"
        >
            <span
                className="block h-full rounded-full bg-primary-mark"
                style={{ width: `${(done / total) * 100}%` }}
            />
        </span>
    );
}

function NextDate({ next }: Pick<CockpitPage, 'next'>) {
    return (
        <Card className="flex flex-col items-start gap-3 bg-secondary p-5 text-secondary-foreground">
            <CalendarDays className="size-10" aria-hidden />
            {next ? (
                <>
                    <p className="text-sm font-semibold tracking-widest uppercase">
                        {next.office}
                    </p>
                    <h2 className="font-title text-xl font-bold wrap-anywhere hyphens-auto">
                        {next.step}
                    </h2>
                    <p>
                        {next.entry.label}:{' '}
                        <strong>
                            {formatRange(next.entry.date, next.entry.until)}
                        </strong>
                    </p>
                </>
            ) : (
                <>
                    <h2 className="font-title text-xl font-bold">
                        Nächster Termin
                    </h2>
                    <p>Im Terminplan stehen keine weiteren Termine.</p>
                </>
            )}
            <TextLink href="/uebertritt/terminplan">Zum Terminplan</TextLink>
            <Link
                href="/uebertritt/leitfaden"
                className={cn(
                    'inline-flex items-center gap-2 rounded-sm text-sm underline underline-offset-4',
                    FOCUS_RING,
                )}
            >
                <CircleHelp className="size-4" aria-hidden />
                Leitfaden zum Übertritt
            </Link>
        </Card>
    );
}

/** Stil «Klassisch»: nummerierte Abschnitte untereinander, Aufgaben als Tabelle. */
function Classic(props: CockpitPage) {
    return (
        <>
            <PageSection number={1} title="Meine Klasse" columns={1}>
                <dl className="grid grid-cols-[1fr_auto_auto] items-center gap-x-6 gap-y-2 sm:max-w-2xl">
                    {figuresOf(props).map(({ key, label, value, href }) => (
                        <div key={key} className="contents">
                            <dt>{label}</dt>
                            <dd className="text-right font-semibold tabular-nums">
                                {value}
                            </dd>
                            <dd>
                                <TextLink href={href}>
                                    Öffnen
                                    <span className="sr-only">: {label}</span>
                                </TextLink>
                            </dd>
                        </div>
                    ))}
                </dl>
            </PageSection>
            <PageSection number={2} title="Meine Aufgaben" panel={false}>
                <ClassicTable
                    title="Aufgaben mit Frist"
                    minWidth="min-w-[44rem]"
                    columns={[
                        { label: 'Aufgabe' },
                        { label: 'Frist', width: 'w-[14rem]' },
                        { label: 'Fortschritt', width: 'w-[10rem]' },
                        { label: 'Stand', width: 'w-[12rem]' },
                    ]}
                    empty="Keine Aufgaben."
                >
                    {props.tasks.map((task) => (
                        <TableRow key={task.key}>
                            <TableCell>
                                <TextLink href={task.href}>
                                    {task.label}
                                </TextLink>
                            </TableCell>
                            <TableCell>
                                {task.deadline
                                    ? `${formatDate(task.deadline)} (${deadlineText(task.deadline)})`
                                    : 'keine'}
                            </TableCell>
                            <TableCell>{progressText(task)}</TableCell>
                            <TableCell>
                                {task.total > 0 ? (
                                    <StepStatusBadge step={task} />
                                ) : (
                                    '–'
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            </PageSection>
            <PageSection number={3} title="Nächster Termin" columns={1}>
                <p>
                    {props.next
                        ? `${props.next.entry.label}: ${formatRange(props.next.entry.date, props.next.entry.until)} (${props.next.office})`
                        : 'Im Terminplan stehen keine weiteren Termine.'}
                </p>
                <div className="flex flex-wrap gap-x-6">
                    <TextLink href="/uebertritt/terminplan">
                        Zum Terminplan
                    </TextLink>
                    <TextLink href="/uebertritt/leitfaden">
                        Leitfaden zum Übertritt
                    </TextLink>
                </div>
            </PageSection>
        </>
    );
}
