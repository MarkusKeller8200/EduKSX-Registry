import { Link } from '@inertiajs/react';
import { Card, NativeSelect, buttonClasses, cn } from '@eduksx/ui';
import { ArrowRight } from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import { DateTile } from '@/components/date-tile';
import { StepStatusBadge } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import {
    TimelineFacts,
    WorkflowTimeline,
} from '@/components/workflow-timeline';
import { useShowStep } from '@/hooks/use-show-step';
import { FOCUS_RING } from '@/lib/focus';
import { deadlineText, upcoming } from '@/lib/workflow';
import type { Step } from '@/lib/workflow';
import { timelineState } from '@/lib/workflow-timeline';
import { formatDate } from '@/types/shared';

/** Schritt aus der Adresse (`?schritt=…`), sonst der aktuelle, sonst der erste. */
function initialStep(steps: Step[]): string | null {
    const wanted = new URLSearchParams(window.location.search).get('schritt');

    return (
        (
            steps.find((s) => s.key === wanted) ??
            steps.find((s) => s.current) ??
            steps[0]
        )?.key ?? null
    );
}

/**
 * Prozessübersicht (#664, #902): die gemeinsame Zeitachse mit Stelle, Stand, Frist und Einstieg je Schritt, daneben die
 * Fristen nach Datum. Ein Klick auf eine Frist öffnet ihren Schritt.
 */
export function WorkflowBoard({
    roundId,
    closed,
    steps,
    offices,
}: {
    roundId: string;
    closed: boolean;
    steps: Step[];
    offices: string[];
}) {
    const [office, setOffice] = useState('');
    const [key, setKey] = useState(() => initialStep(steps));
    const shown =
        office === '' ? steps : steps.filter((s) => s.office === office);
    const done = steps.filter((s) => s.state === 'done').length;
    const deadlines = closed ? [] : upcoming(steps);
    const show = useShowStep(setOffice);
    const titleId = useId();

    const select = (next: string | null) => {
        setKey(next);
        const url = new URL(window.location.href);
        if (next === null) {
            url.searchParams.delete('schritt');
        } else {
            url.searchParams.set('schritt', next);
        }
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)]">
            <section aria-labelledby={titleId} className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id={titleId} className="font-title text-2xl font-bold">
                        {done} von {steps.length} erledigt
                    </h2>
                    <div className="w-full sm:w-60">
                        <NativeSelect
                            aria-label="Schritte einer Stelle zeigen"
                            value={office}
                            onChange={(e) => {
                                const next = e.target.value;
                                setOffice(next);
                                // offen bleibt nur ein Schritt der gewählten Stelle
                                const own = steps.filter(
                                    (s) => s.office === next,
                                );
                                if (
                                    next !== '' &&
                                    !own.some((s) => s.key === key)
                                ) {
                                    setKey(own[0]?.key ?? null);
                                }
                            }}
                        >
                            <option value="">Alle Stellen</option>
                            {offices.map((o) => (
                                <option key={o} value={o}>
                                    {o}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </div>
                <WorkflowTimeline
                    heading="h3"
                    open={key}
                    onOpen={select}
                    items={shown.map((step) => ({
                        key: step.key,
                        number: step.number,
                        label: step.label,
                        office: step.office,
                        state: timelineState(step),
                        date:
                            step.deadline !== null &&
                            step.state !== 'done' &&
                            step.key !== key
                                ? `bis ${formatDate(step.deadline)}`
                                : null,
                        current: step.current,
                        details: <StepDetails step={step} />,
                    }))}
                />
            </section>
            <div className="lg:sticky lg:top-4">
                <Card className="flex flex-col gap-3 p-4 sm:p-5">
                    <h2 className="font-title text-2xl font-bold">
                        Nächste Fristen
                    </h2>
                    {deadlines.length === 0 ? (
                        <p className="text-sm">Keine offenen Fristen.</p>
                    ) : (
                        <>
                            <p className="text-sm text-muted-foreground">
                                Nach Datum. Einzelne Schritte laufen
                                gleichzeitig.
                            </p>
                            <ul className="flex flex-col divide-y divide-border">
                                {deadlines.map((step) => (
                                    <li key={step.key}>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                select(step.key);
                                                show(step.key);
                                            }}
                                            className={cn(
                                                'flex w-full items-center gap-3 rounded-lg px-1 py-2 text-left hover:bg-muted/60',
                                                FOCUS_RING,
                                            )}
                                        >
                                            <DateTile date={step.deadline} />
                                            <span className="flex min-w-0 flex-1 flex-col items-start justify-between gap-x-3 gap-y-1 sm:flex-row sm:items-center">
                                                <span className="flex min-w-0 flex-col">
                                                    <span className="font-semibold wrap-anywhere hyphens-auto">
                                                        {step.label}
                                                    </span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {deadlineText(
                                                            step.deadline,
                                                        )}
                                                    </span>
                                                </span>
                                                <StepStatusBadge step={step} />
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                    <TextLink
                        href={`/verwaltung/terminplan?einschulung=${roundId}`}
                    >
                        Zum Terminplan
                    </TextLink>
                </Card>
            </div>
        </div>
    );
}

function StepDetails({ step }: { step: Step }) {
    return (
        <>
            {step.progress ? (
                <p className="text-base font-semibold">{step.progress}</p>
            ) : null}
            <TimelineFacts
                facts={[
                    {
                        key: 'deadline',
                        label: 'Frist',
                        value: step.deadline
                            ? `${formatDate(step.deadline)}${step.state === 'done' ? '' : ` (${deadlineText(step.deadline)})`}`
                            : 'Keine Frist',
                    },
                ]}
            />
            {step.note ? <p>{step.note}</p> : null}
            {step.link ? (
                <Link
                    href={step.link.href}
                    className={cn(buttonClasses(), 'w-fit')}
                >
                    {step.link.label}
                    <ArrowRight className="size-4" aria-hidden />
                </Link>
            ) : (
                <p className="text-muted-foreground">
                    Für diesen Schritt steht Ihnen zurzeit keine Seite offen.
                </p>
            )}
        </>
    );
}
