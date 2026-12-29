import { Link } from '@inertiajs/react';
import { Alert, buttonClasses, cn } from '@eduksx/ui';
import {
    ArrowRight,
    Check,
    Circle,
    FileText,
    ListChecks,
    MessageCircle,
    School,
    Users,
} from '@eduksx/ui/lucide';
import { ClassHeader } from '@/components/class-header';
import { FigureCard } from '@/components/figure-card';
import { IconCard } from '@/components/icon-card';
import { StateBadge } from '@/components/state-badge';
import { nextHint } from '@/lib/class-progress';
import type { ProgressItem } from '@/lib/class-progress';
import { FOCUS_RING } from '@/lib/focus';
import type { CockpitClass } from '@/types/cockpit';

export type TeacherProgress = {
    students: number;
    not_entering: number;
    queries: number;
    checklist: ProgressItem[];
    steps: ProgressItem[];
};

const OVERVIEW = '/uebertritt/uebersicht';

/**
 * Statistik der eigenen Klasse in «Campus» (#915): Kennzahlen, nächster offener Schritt, Fortschritt der Checkliste und Schritte
 * im Formular. Nur Summen und keine Prozentwerte (Auflage 1566); die Links führen zur gefilterten Übersicht.
 */
export function TeacherStatistics({
    class: klass,
    progress,
}: {
    class: CockpitClass;
    progress: TeacherProgress;
}) {
    const { students, checklist, steps } = progress;
    const hint = nextHint(checklist);
    const submitted = steps.find((s) => s.key === 'submitted');
    const allSubmitted =
        submitted !== undefined &&
        submitted.total > 0 &&
        submitted.done === submitted.total;

    return (
        <>
            <ClassHeader
                class={klass}
                page="teacher_statistics"
                title="Statistik meiner Klasse"
            />
            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <FigureCard
                    icon={Users}
                    tone="sky"
                    label="Lernende"
                    href={`${OVERVIEW}#filter=eintretend`}
                >
                    {students}
                </FigureCard>
                <FigureCard
                    icon={School}
                    tone="violet"
                    label="ohne Eintritt in die Sek"
                    href={`${OVERVIEW}#filter=ohne_eintritt`}
                >
                    {progress.not_entering}
                </FigureCard>
                <FigureCard
                    icon={MessageCircle}
                    tone="teal"
                    label={
                        progress.queries === 1
                            ? 'Rückfrage der Verwaltung'
                            : 'Rückfragen der Verwaltung'
                    }
                    href={`${OVERVIEW}#filter=rueckfrage`}
                >
                    {progress.queries}
                </FigureCard>
            </ul>

            {students === 0 ? (
                <Alert variant="info">
                    In dieser Klasse sind keine Lernenden zu bearbeiten.
                </Alert>
            ) : (
                <>
                    <Alert variant={hint === null ? 'success' : 'warning'}>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <span className="font-medium">
                                {hint?.text ??
                                    'Alle Schritte sind bei allen Lernenden erledigt.'}
                            </span>
                            <Link
                                href={hint?.href ?? OVERVIEW}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Zur Übersicht
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        </div>
                    </Alert>
                    <div className="grid items-start gap-5 lg:grid-cols-2">
                        <IconCard icon={ListChecks} title="Checkliste">
                            <ul className="flex flex-col gap-1">
                                {checklist.map((item) => (
                                    <li key={item.key}>
                                        <ProgressRow item={item} />
                                    </li>
                                ))}
                            </ul>
                        </IconCard>
                        <IconCard
                            icon={FileText}
                            tone="violet"
                            title="Schritte im Formular"
                            action={
                                allSubmitted ? (
                                    <StateBadge tone="green" icon={<Check />}>
                                        Alle Formulare abgeschlossen
                                    </StateBadge>
                                ) : undefined
                            }
                        >
                            <ul className="flex flex-col divide-y divide-border">
                                {steps.map((item) => (
                                    <li key={item.key}>
                                        <StepRow item={item} />
                                    </li>
                                ))}
                            </ul>
                        </IconCard>
                    </div>
                </>
            )}
        </>
    );
}

const complete = (item: ProgressItem): boolean => item.done >= item.total;

/** Ziel des Links, nur für Bildschirmleser */
function Target({ item }: { item: ProgressItem }) {
    return (
        <span className="sr-only">
            {complete(item)
                ? ', alle Lernenden anzeigen'
                : ', offene Lernende anzeigen'}
        </span>
    );
}

function Count({ item }: { item: ProgressItem }) {
    return (
        <span
            className={cn(
                'shrink-0 text-sm font-semibold tabular-nums',
                complete(item) ? '' : 'text-value-orange-foreground',
            )}
        >
            {item.total === 0
                ? 'Nichts nötig'
                : `${item.done} von ${item.total}`}
        </span>
    );
}

/** Balken als Schmuck, die Zahlen stehen als Text daneben. Die ganze Zeile führt zu den offenen Lernenden. */
function ProgressRow({ item }: { item: ProgressItem }) {
    return (
        <Link
            href={item.href ?? OVERVIEW}
            className={cn(
                'flex flex-col gap-1.5 px-1 py-2 hover:bg-muted/60',
                FOCUS_RING,
            )}
        >
            <span className="flex items-baseline justify-between gap-3">
                <span className="font-semibold">{item.label}</span>{' '}
                <Count item={item} />
            </span>
            <span
                aria-hidden
                className="block h-2.5 overflow-hidden rounded-full bg-muted"
            >
                <span
                    className={cn(
                        'block h-full rounded-full',
                        complete(item) ? 'bg-(--chart-4)' : 'bg-value-orange',
                    )}
                    style={{
                        width: `${item.total === 0 ? 0 : (item.done / item.total) * 100}%`,
                    }}
                />
            </span>
            <Target item={item} />
        </Link>
    );
}

function StepRow({ item }: { item: ProgressItem }) {
    const row = (
        <>
            <span
                aria-hidden
                className={cn(
                    'flex size-8 shrink-0 items-center justify-center rounded-full [&_svg]:size-4',
                    complete(item)
                        ? 'bg-value-emerald-soft text-value-emerald-foreground'
                        : 'bg-value-orange-soft text-value-orange-foreground',
                )}
            >
                {complete(item) ? <Check /> : <Circle />}
            </span>
            <span className="mr-auto font-semibold">{item.label}</span>{' '}
            <Count item={item} />
            {item.href === null ? null : <Target item={item} />}
        </>
    );
    const className = 'flex min-h-14 items-center gap-3 px-1 py-2';

    return item.href === null ? (
        <div className={className}>{row}</div>
    ) : (
        <Link
            href={item.href}
            className={cn(className, 'hover:bg-muted/60', FOCUS_RING)}
        >
            {row}
        </Link>
    );
}
