import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Card,
    Collapsible,
    EmptyState,
    TableCell,
    TableRow,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    BookOpen,
    CalendarDays,
    ChevronRight,
    FileCheck,
    FileText,
    ListChecks,
    Mail,
    MessageCircle,
    MessagesSquare,
    ShieldCheck,
    Signature,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import { ClassChecklist } from '@/components/class-checklist';
import { ClassClosing } from '@/components/class-closing';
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
import { kinder } from '@/lib/kinder';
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
    second_decision: { icon: FileCheck, tone: 'violet' },
    signatures: { icon: Signature, tone: 'amber' },
};

/** Startseite der Klassenlehrperson (#673): Checkliste der eigenen Klasse, Klassenabschluss, Aufgaben mit Frist. */
export default function ClassOverview(props: CockpitPage) {
    const classic = useStil() === 'klassisch';
    const { class: klass, students } = props;
    const queries = students.filter((s) => s.checklist?.query === true);

    return (
        <TransitionLayout>
            <Head title="Übersicht – Übertritt" />
            <ClassHeader class={klass} page="teacher_class" />
            <Deadlines class={klass} />
            {queries.length > 0 ? (
                <Alert variant="warning" title="Rückfrage der Verwaltung">
                    Die Verwaltung hat eine Rückfrage zu{' '}
                    {queries.map((s, i) => (
                        <span key={s.id}>
                            {i > 0 ? ', ' : ''}
                            <TextLink
                                href={`/uebertritt/kinder/${s.id}`}
                                className="min-h-0"
                            >
                                {s.name}
                            </TextLink>
                        </span>
                    ))}
                    .
                </Alert>
            ) : null}
            {students.some((s) => s.locked) ? (
                <Alert variant="warning" title="Frist abgelaufen">
                    Offene Formulare sind nur noch lesbar. Für Änderungen oder
                    eine Fristverlängerung wenden Sie sich bitte an:{' '}
                    {klass.contact}.
                </Alert>
            ) : null}
            {classic ? <Classic {...props} /> : <Campus {...props} />}
        </TransitionLayout>
    );
}

/** Fristen links, Leitfaden und Gesprächsplanung rechts */
function Deadlines({ class: klass }: Pick<CockpitPage, 'class'>) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <ul className="flex flex-wrap gap-2">
                <li>
                    <Badge variant="info" className="gap-1.5 text-sm">
                        <CalendarDays className="size-4" aria-hidden />
                        ZE1 bis {formatDate(klass.due_on)}
                        {klass.extended ? ' (verlängert)' : ''}
                    </Badge>
                </li>
                {klass.second_due_on ? (
                    <li>
                        <Badge variant="info" className="gap-1.5 text-sm">
                            <CalendarDays className="size-4" aria-hidden />
                            ZE2 bei Uneinigkeit bis{' '}
                            {formatDate(klass.second_due_on)}
                        </Badge>
                    </li>
                ) : null}
            </ul>
            <ButtonRow>
                <Link
                    href="/uebertritt/leitfaden"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    <BookOpen className="size-4" aria-hidden />
                    Leitfaden
                </Link>
                <Link href="/uebertritt/gespraeche" className={buttonClasses()}>
                    <MessageCircle className="size-4" aria-hidden />
                    Gespräche planen
                </Link>
            </ButtonRow>
        </div>
    );
}

const figuresOf = ({ figures }: CockpitPage) => {
    const { checklist, students, to_sign: toSign } = figures;

    return [
        {
            key: 'conversation',
            icon: MessagesSquare,
            tone: 'teal' as const,
            label: 'Gespräche',
            hint:
                figures.planned_talks === 1
                    ? '1 Termin geplant'
                    : `${figures.planned_talks} Termine geplant`,
            value: `${checklist.conversation} von ${students}`,
            href: '#filter=gespraech',
        },
        {
            key: 'form',
            icon: FileText,
            tone: 'sky' as const,
            label: 'Formulare',
            hint: 'vollständig',
            value: `${checklist.form} von ${students}`,
            href: '#filter=formular',
        },
        {
            key: 'signature',
            icon: Signature,
            tone: 'violet' as const,
            label: 'Unterschriften',
            hint: `${toSign - checklist.signature} ausstehend`,
            value: `${checklist.signature} von ${toSign}`,
            href: '/uebertritt/unterschriften',
        },
        {
            key: 'submitted',
            icon: ShieldCheck,
            tone: 'amber' as const,
            label: 'Abschlüsse',
            hint: 'Zuteilungsentscheide',
            value: `${checklist.submitted} von ${students}`,
            href: '#filter=abschluss',
        },
    ];
};

/** Weitere Kennzahlen der Statistik (#915), führen zur gefilterten Checkliste */
const extrasOf = ({ figures }: CockpitPage) => [
    {
        key: 'not_entering',
        value: figures.not_entering,
        label: 'ohne Eintritt in die Sek',
        href: '#filter=ohne_eintritt',
    },
    {
        key: 'queries',
        value: figures.queries,
        label:
            figures.queries === 1
                ? 'Rückfrage der Verwaltung'
                : 'Rückfragen der Verwaltung',
        href: '#filter=rueckfrage',
    },
];

/** Klasse ohne Kinder: weder erledigt noch offen, sondern der Weg zur Schulverwaltung */
function EmptyClass({ class: klass }: Pick<CockpitPage, 'class'>) {
    return (
        <EmptyState
            icon={<ListChecks />}
            title={`Noch keine Kinder in der Klasse ${klass.name}`}
            description="Bitte wenden Sie sich an die Schulverwaltung."
            action={
                klass.contact_email ? (
                    <a
                        href={`mailto:${klass.contact_email}`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        <Mail className="size-4" aria-hidden />
                        Verwaltung kontaktieren
                    </a>
                ) : (
                    <p>{klass.contact}</p>
                )
            }
        />
    );
}

const progressText = (task: CockpitTask): string =>
    task.total === 0 ? 'Nichts nötig' : `${task.done} von ${task.total}`;

const LINK = cn(
    'inline-flex min-h-8 items-center rounded-sm text-sm font-semibold text-link underline decoration-1 underline-offset-4',
    FOCUS_RING,
);

function Campus(props: CockpitPage) {
    const { class: klass, students } = props;
    const empty = students.length === 0;

    return (
        <>
            <div className="flex flex-wrap items-center gap-3">
                <h2 className="font-title text-2xl font-bold">Checkliste</h2>
                <Badge variant="secondary" className="gap-1.5">
                    <Users className="size-4" aria-hidden />
                    {kinder(props.figures.students)}
                </Badge>
                {(empty ? [] : extrasOf(props)).map(
                    ({ key, value, label, href }) => (
                        <a
                            key={key}
                            href={href}
                            className={cn('rounded-full', FOCUS_RING)}
                        >
                            <Badge
                                variant="outline"
                                className="hover:border-ring"
                            >
                                {value} {label}
                            </Badge>
                        </a>
                    ),
                )}
                <TextLink href="/uebertritt/statistik">Zur Statistik</TextLink>
            </div>
            {empty ? (
                <EmptyClass class={klass} />
            ) : (
                <>
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {figuresOf(props).map(({ key, value, ...figure }) => (
                            <FigureCard key={key} {...figure}>
                                {value}
                            </FigureCard>
                        ))}
                    </ul>
                    <ClassChecklist
                        students={students}
                        items={props.checklist_items}
                        parentPreinfo={props.parent_preinfo}
                        classic={false}
                    />
                </>
            )}
            <Collapsible title="Klassenabschluss prüfen" defaultOpen={empty}>
                <ClassClosing class={klass} students={students} />
            </Collapsible>
            {empty ? null : (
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
            )}
        </>
    );
}

/** Link zur Seite oder mit `#filter=…` zur Checkliste auf derselben Seite */
function TaskLink({
    href,
    ...rest
}: {
    href: string;
    className?: string;
    children: ReactNode;
}) {
    return href.startsWith('#') ? (
        <a href={href} {...rest} />
    ) : (
        <Link href={href} {...rest} />
    );
}

function TaskRow({ task }: { task: CockpitTask }) {
    const { icon: Icon, tone } = TASK_ICONS[task.key];

    return (
        <TaskLink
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
                className="col-start-3 row-start-1 size-4 lg:col-start-5"
                aria-hidden
            />
        </TaskLink>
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
        </Card>
    );
}

/** Stil «Klassisch»: nummerierte Abschnitte untereinander, Stände als Text, Aufgaben als Tabelle. */
function Classic(props: CockpitPage) {
    const { class: klass, students } = props;
    const empty = students.length === 0;

    return (
        <>
            <PageSection number={1} title="Checkliste" columns={1}>
                {empty ? (
                    <EmptyClass class={klass} />
                ) : (
                    <dl className="grid grid-cols-[1fr_auto_auto] items-center gap-x-6 gap-y-2 sm:max-w-2xl">
                        {[
                            ...figuresOf(props),
                            ...extrasOf(props).map((e) => ({ ...e, hint: '' })),
                        ].map(({ key, label, hint, value, href }) => (
                            <div key={key} className="contents">
                                <dt>
                                    {label}{' '}
                                    <span className="text-sm text-muted-foreground">
                                        {hint}
                                    </span>
                                </dt>
                                <dd className="text-right font-semibold tabular-nums">
                                    {value}
                                </dd>
                                <dd>
                                    <TaskLink href={href} className={LINK}>
                                        Öffnen
                                        <span className="sr-only">
                                            : {label}
                                        </span>
                                    </TaskLink>
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
            </PageSection>
            {empty ? null : (
                <PageSection number={2} title="Kinder" panel={false}>
                    <ClassChecklist
                        students={students}
                        items={props.checklist_items}
                        parentPreinfo={props.parent_preinfo}
                        classic
                    />
                </PageSection>
            )}
            <PageSection
                number={empty ? 2 : 3}
                title="Klassenabschluss"
                panel={false}
            >
                <Collapsible
                    title="Klassenabschluss prüfen"
                    defaultOpen={empty}
                >
                    <ClassClosing class={klass} students={students} />
                </Collapsible>
            </PageSection>
            {empty ? null : (
                <>
                    <PageSection
                        number={4}
                        title="Meine Aufgaben"
                        panel={false}
                    >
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
                                        <TaskLink
                                            href={task.href}
                                            className={LINK}
                                        >
                                            {task.label}
                                        </TaskLink>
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
                    <PageSection number={5} title="Nächster Termin" columns={1}>
                        <p>
                            {props.next
                                ? `${props.next.entry.label}: ${formatRange(props.next.entry.date, props.next.entry.until)} (${props.next.office})`
                                : 'Im Terminplan stehen keine weiteren Termine.'}
                        </p>
                        <TextLink href="/uebertritt/terminplan">
                            Zum Terminplan
                        </TextLink>
                    </PageSection>
                </>
            )}
        </>
    );
}
