import { Head, Link } from '@inertiajs/react';
import { Alert, Badge, ToggleGroup } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { List, SquareCheck } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { OverviewLayout, RoundSelect } from '@/components/overview-layout';
import type { OverviewArea, OverviewRound } from '@/components/overview-layout';
import { PictureBand } from '@/components/picture-band';
import { PrimaryOverviewHero } from '@/components/primary-overview-hero';
import { WorkflowTimeline } from '@/components/workflow-timeline';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange } from '@/lib/schedule-format';
import type { TimelineStep, TimelineTone } from '@/lib/workflow-timeline';
import { formatDate } from '@/types/shared';

type View = 'schritte' | 'aufgaben';

type Summary = { tone: TimelineTone; text: string; date: string | null };

const VARIANTS = {
    done: 'success',
    action: 'warning',
    overdue: 'destructive',
} as const;

function initialView(): View {
    return new URLSearchParams(window.location.search).get('ansicht') ===
        'aufgaben'
        ? 'aufgaben'
        : 'schritte';
}

/**
 * Überblick › Ablauf für die Schulverwaltung Primar (#564, #901): Stand der eigenen Datenlieferung, alle Schritte oder nur
 * die eigenen. «Campus» zeigt die gemeinsame Zeitachse, «Klassisch» die Schritte untereinander.
 */
export default function OwnWorkflow({
    area,
    rounds,
    round,
    municipality,
    summary,
    steps,
}: {
    area: OverviewArea;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    municipality: string | null;
    summary: Summary | null;
    steps: TimelineStep[];
}) {
    const classic = useStil() === 'klassisch';
    const [view, setView] = useState(initialView);
    const own = steps.filter((step) => step.own);
    const shown = view === 'aufgaben' ? own : steps;
    const show = (next: View) => {
        setView(next);
        const url = new URL(window.location.href);
        url.searchParams.set('ansicht', next);
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <OverviewLayout area={area}>
            <Head title="Ablauf" />
            {round === null || classic ? (
                <PictureBand
                    title="Ablauf"
                    page="primary_workflow"
                    classicBadges={
                        round !== null ? (
                            <Badge variant="outline">{round.name}</Badge>
                        ) : undefined
                    }
                >
                    Die Schritte des Übertritts mit den Terminen und Ihrem
                    Stand.
                </PictureBand>
            ) : (
                <PrimaryOverviewHero
                    title="Ablauf des Übertritts"
                    page="primary_workflow"
                    url="/primar/ablauf"
                    municipality={municipality}
                    rounds={rounds}
                    round={round}
                />
            )}
            {round === null ? (
                <Alert variant="info">
                    Zurzeit gibt es keine Einschulung für Sie.
                </Alert>
            ) : (
                <>
                    {classic ? (
                        <RoundSelect
                            url="/primar/ablauf"
                            rounds={rounds}
                            round={round}
                        />
                    ) : null}
                    {summary !== null ? (
                        <Alert variant={VARIANTS[summary.tone]}>
                            <span className="font-medium">{summary.text}</span>
                            {summary.date !== null ? (
                                <span className="tabular-nums">
                                    {' '}
                                    {formatDate(summary.date)}
                                </span>
                            ) : null}
                        </Alert>
                    ) : null}
                    <ToggleGroup<View>
                        label="Ansicht des Ablaufs"
                        value={view}
                        onChange={show}
                        className="w-fit"
                        options={[
                            {
                                value: 'schritte',
                                label: `Alle Schritte (${steps.length})`,
                                icon: <List />,
                            },
                            {
                                value: 'aufgaben',
                                label: `Meine Aufgaben (${own.length})`,
                                icon: <SquareCheck />,
                            },
                        ]}
                    />
                    {classic ? (
                        <ClassicSteps steps={shown} total={steps.length} />
                    ) : (
                        <WorkflowTimeline
                            key={`${round.id}-${view}`}
                            steps={shown}
                        />
                    )}
                </>
            )}
        </OverviewLayout>
    );
}

function ClassicSteps({
    steps,
    total,
}: {
    steps: TimelineStep[];
    total: number;
}) {
    return (
        <ol className="flex flex-col gap-4" aria-label="Schritte des Ablaufs">
            {steps.map((step) => (
                <li
                    key={step.key}
                    className="rounded-lg border border-border bg-card p-4"
                >
                    <h2 className="text-lg font-semibold">
                        Schritt {step.number} von {total}: {step.label}
                    </h2>
                    <dl className="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                        <dt className="font-medium">Zuständig</dt>
                        <dd>{step.office}</dd>
                        {step.dates.map((date) => (
                            <div key={date.key} className="contents">
                                <dt className="font-medium">{date.label}</dt>
                                <dd>{formatRange(date.date, date.until)}</dd>
                            </div>
                        ))}
                        {step.state !== null ? (
                            <>
                                <dt className="font-medium">Ihr Stand</dt>
                                <dd>
                                    {step.state.label}
                                    {step.state.link !== null ? (
                                        <>
                                            {' · '}
                                            <Link
                                                href={step.state.link.href}
                                                className={`text-link underline ${FOCUS_RING}`}
                                            >
                                                {step.state.link.label}
                                            </Link>
                                        </>
                                    ) : null}
                                </dd>
                            </>
                        ) : null}
                    </dl>
                </li>
            ))}
        </ol>
    );
}
