import { Link } from '@inertiajs/react';
import {
    Alert,
    Card,
    StatCount,
    StatCountLegend,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import {
    ArrowRight,
    CalendarDays,
    ChartColumn,
    ChevronRight,
    CircleCheck,
    Layers,
    ListChecks,
    School,
    Send,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateTile } from '@/components/date-tile';
import { ICON_TONES, IconCard } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { RoundProgress } from '@/components/round-progress';
import StatBars, { visibleMax } from '@/components/stat-bars';
import { StepStatusBadge } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import { byUrgency, deadlineText, upcoming } from '@/lib/workflow';
import type { Task } from '@/lib/workflow';
import type { DashboardPage } from '@/types/dashboard';
import type { RoundStatistics } from '@/types/statistics';

const TASKS_SHOWN = 5;

const DIVISION_COLORS: Record<string, string> = {
    A: 'var(--chart-4)',
    B: 'var(--chart-2)',
    C: 'var(--value-violet)',
    none: 'var(--value-slate)',
};

/**
 * Dashboard (#662): Kennzahlen, nächster Schritt, Verteilung, Bearbeitungsstand, offene Arbeiten und Fristen. Der Inhalt folgt
 * dem Fortschritt: ohne Kinder keine Diagramme, nach dem Abschluss keine Aufgaben. Alle Zahlen kommen fertig vom Server.
 */
export function DashboardOverview({
    roundId,
    statistics,
    progress,
    tasks,
    closed,
}: Pick<DashboardPage, 'progress' | 'tasks' | 'closed'> & {
    roundId: string;
    statistics: RoundStatistics;
}) {
    const municipalities = statistics.tables.find((t) => t.key === 'students');
    const empty = statistics.students_total === 0;
    const current = tasks?.find((t) => t.current);

    return (
        <div className="flex flex-col gap-5">
            <ul className="grid gap-4 sm:grid-cols-3">
                <Figure icon={School} tone="teal" label="Schulgemeinden">
                    {municipalities?.rows.length ?? 0}
                </Figure>
                <Figure icon={Layers} tone="violet" label="Klassen">
                    {statistics.classes_count}
                </Figure>
                <Figure icon={Users} tone="amber" label="Kinder">
                    <StatCount value={statistics.students_total} />
                </Figure>
            </ul>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Es gibt keine offenen
                    Arbeiten mehr.
                </Alert>
            ) : null}
            <ArchivedNotice statistics={statistics} />
            {current ? <NextStep task={current} /> : null}
            {empty ? (
                <Alert variant="info">
                    Noch keine Kinder erfasst. Verteilung und Bearbeitungsstand
                    erscheinen, sobald die ersten Klassenlisten importiert sind.
                </Alert>
            ) : (
                <>
                    <Distribution statistics={statistics} />
                    {progress.length > 0 ? (
                        <IconCard
                            icon={CircleCheck}
                            title="Bearbeitungsstand"
                            action={
                                <TextLink
                                    href={`/verwaltung/statistik?einschulung=${roundId}`}
                                >
                                    Zur Statistik
                                </TextLink>
                            }
                        >
                            <RoundProgress items={progress} />
                        </IconCard>
                    ) : null}
                </>
            )}
            {tasks !== null ? (
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <OpenTasks roundId={roundId} tasks={tasks} />
                    <Deadlines roundId={roundId} tasks={tasks} />
                </div>
            ) : null}
            {empty ? null : <StatCountLegend />}
        </div>
    );
}

function Figure({
    icon: Icon,
    tone,
    label,
    children,
}: {
    icon: LucideIcon;
    tone: IconTone;
    label: string;
    children: ReactNode;
}) {
    return (
        <li>
            <Card className="flex h-full flex-row items-center justify-start gap-4 p-4 sm:p-5">
                <span
                    aria-hidden
                    className={cn(
                        'flex size-14 shrink-0 items-center justify-center rounded-xl',
                        ICON_TONES[tone],
                    )}
                >
                    <Icon className="size-7" />
                </span>
                <span className="font-title text-2xl font-bold wrap-anywhere">
                    {children} {label}
                </span>
            </Card>
        </li>
    );
}

function NextStep({ task }: { task: Task }) {
    return (
        <section
            aria-labelledby="naechster-schritt"
            className="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-xl border border-primary-mark bg-secondary p-4 text-secondary-foreground sm:px-6"
        >
            <Send className="size-7 shrink-0" aria-hidden />
            <h2
                id="naechster-schritt"
                className="text-sm font-semibold tracking-[0.12em] uppercase"
            >
                Nächster Schritt
            </h2>
            <p className="min-w-0 flex-1 basis-60 text-lg font-semibold wrap-anywhere">
                {task.label}
            </p>
            {task.link ? (
                <Link href={task.link.href} className={buttonClasses()}>
                    {task.link.label}
                    <ArrowRight className="size-4" aria-hidden />
                </Link>
            ) : (
                <span className="text-sm">Zuständig: {task.office}</span>
            )}
        </section>
    );
}

/** Kinder je Schulgemeinde und je Abteilung; die Abteilungen fehlen ohne das Recht dazu. */
function Distribution({ statistics }: { statistics: RoundStatistics }) {
    const municipalities = statistics.tables.find((t) => t.key === 'students');
    const division = statistics.tables.find((t) => t.key === 'division');
    // laufend: Total je Abteilung; festgehalten (#615): eine Zeile «Total Sek»
    const totals = division?.totals ?? division?.rows[0]?.cells;
    const assigned =
        division?.columns.some(
            (c) => c.key !== 'none' && totals?.[c.key] !== 0,
        ) ?? false;

    return (
        <div className={cn('grid gap-5', division && 'xl:grid-cols-2')}>
            {municipalities ? (
                <IconCard icon={ChartColumn} title="Kinder je Schulgemeinde">
                    <StatBars
                        title="Kinder je Schulgemeinde"
                        hideTitle
                        max={visibleMax(
                            municipalities.rows.map((r) => r.cells.students),
                        )}
                        bars={municipalities.rows.map((r) => ({
                            label: r.label,
                            value: r.cells.students,
                            color: 'var(--chart-4)',
                        }))}
                    />
                </IconCard>
            ) : null}
            {division && totals ? (
                <IconCard icon={Layers} tone="violet" title="Abteilungen">
                    {assigned ? (
                        <StatBars
                            title="Kinder je Abteilung"
                            hideTitle
                            max={visibleMax(Object.values(totals))}
                            bars={division.columns.map((c) => ({
                                label: c.label,
                                value: totals[c.key],
                                color: DIVISION_COLORS[c.key],
                            }))}
                        />
                    ) : (
                        <p className="text-sm">
                            Noch keine Zuteilung. Die Verteilung erscheint mit
                            den ersten Zuteilungsentscheiden.
                        </p>
                    )}
                </IconCard>
            ) : null}
        </div>
    );
}

function OpenTasks({ roundId, tasks }: { roundId: string; tasks: Task[] }) {
    return (
        <IconCard
            icon={ListChecks}
            title="Offene Arbeiten"
            action={
                <TextLink href={`/verwaltung/einschulungen/${roundId}/ablauf`}>
                    Zum Ablauf
                </TextLink>
            }
        >
            {tasks.length === 0 ? (
                <p className="text-sm">Alle Schritte sind abgeschlossen.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-border">
                    {byUrgency(tasks)
                        .slice(0, TASKS_SHOWN)
                        .map((task) => (
                            <li key={task.key}>
                                {/* ohne eigene Seite führt der Weg in den Ablauf */}
                                <Row
                                    href={
                                        task.link?.href ??
                                        stepHref(roundId, task)
                                    }
                                    task={task}
                                    detail={task.office}
                                />
                            </li>
                        ))}
                </ul>
            )}
            {tasks.length > TASKS_SHOWN ? (
                <p className="text-sm text-muted-foreground">
                    {tasks.length - TASKS_SHOWN} weitere im Ablauf
                </p>
            ) : null}
        </IconCard>
    );
}

function Deadlines({ roundId, tasks }: { roundId: string; tasks: Task[] }) {
    const deadlines = upcoming(tasks);

    return (
        <IconCard
            icon={CalendarDays}
            title="Nächste Fristen"
            action={
                <TextLink
                    href={`/verwaltung/terminplan?einschulung=${roundId}`}
                >
                    Zum Terminplan
                </TextLink>
            }
        >
            {deadlines.length === 0 ? (
                <p className="text-sm">Keine offenen Fristen.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-border">
                    {deadlines.map((task) => (
                        <li key={task.key}>
                            <Row
                                href={stepHref(roundId, task)}
                                task={task}
                                detail={deadlineText(task.deadline)}
                                date={task.deadline}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </IconCard>
    );
}

const stepHref = (roundId: string, task: Task) =>
    `/verwaltung/einschulungen/${roundId}/ablauf?schritt=${task.key}`;

function Row({
    href,
    task,
    detail,
    date,
}: {
    href: string;
    task: Task;
    detail: string;
    date?: string;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'flex items-center gap-3 rounded-lg px-1 py-2 hover:bg-muted/60',
                FOCUS_RING,
            )}
        >
            {date ? <DateTile date={date} /> : null}
            <span className="flex min-w-0 flex-1 flex-col items-start justify-between gap-x-3 gap-y-1 sm:flex-row sm:items-center">
                <span className="flex min-w-0 flex-col">
                    <span className="font-semibold wrap-anywhere hyphens-auto">
                        {task.label}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {detail}
                    </span>
                </span>
                <StepStatusBadge step={task} />
            </span>
            <ChevronRight className="size-4 shrink-0" aria-hidden />
        </Link>
    );
}
