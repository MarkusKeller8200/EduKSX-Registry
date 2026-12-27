import { Link } from '@inertiajs/react';
import { Card, NativeSelect, buttonClasses, cn } from '@eduksx/ui';
import { ArrowRight } from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import { DateTile } from '@/components/date-tile';
import { StepMarker, StepStatusBadge } from '@/components/step-status';
import { TextLink } from '@/components/text-link';
import { useShowStep } from '@/hooks/use-show-step';
import { FOCUS_RING } from '@/lib/focus';
import { deadlineText, upcoming } from '@/lib/workflow';
import type { Step } from '@/lib/workflow';
import { formatDate } from '@/types/shared';

/** Schritt aus der Adresse (`?schritt=…`), sonst der aktuelle, sonst der erste. */
function initialStep(steps: Step[]): string | undefined {
    const wanted = new URLSearchParams(window.location.search).get('schritt');

    return (
        steps.find((s) => s.key === wanted) ??
        steps.find((s) => s.current) ??
        steps[0]
    )?.key;
}

/**
 * Prozessübersicht (#664): links alle Schritte, rechts der gewählte mit Stelle, Stand, Frist und Einstieg, darunter die
 * Fristen nach Datum. Auf schmalen Bildschirmen öffnet sich der Schritt direkt unter seiner Zeile.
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
    // die Auswahl bleibt innerhalb der gewählten Stelle
    const selected = shown.find((s) => s.key === key) ?? shown[0];
    const done = steps.filter((s) => s.state === 'done').length;
    const deadlines = closed ? [] : upcoming(steps);
    const show = useShowStep(setOffice);
    const titleId = useId();

    const select = (next: string) => {
        setKey(next);
        const url = new URL(window.location.href);
        url.searchParams.set('schritt', next);
        // der Zustand von Inertia bleibt am Eintrag des Verlaufs
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)]">
            <Card className="flex flex-col gap-3 p-4 sm:p-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id={titleId} className="font-title text-2xl font-bold">
                        {done} von {steps.length} erledigt
                    </h2>
                    <div className="w-full sm:w-60">
                        <NativeSelect
                            aria-label="Schritte einer Stelle zeigen"
                            value={office}
                            onChange={(e) => setOffice(e.target.value)}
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
                <ol aria-labelledby={titleId} className="flex flex-col">
                    {shown.map((step) => {
                        const active = step.key === selected?.key;

                        return (
                            <li
                                key={step.key}
                                aria-current={step.current ? 'step' : undefined}
                                className="group relative"
                            >
                                {/* Linie von Kreis zu Kreis */}
                                <span
                                    aria-hidden
                                    className="absolute top-0 bottom-0 left-[1.6875rem] w-0.5 bg-border group-first:top-7 group-last:bottom-auto group-last:h-7 group-only:hidden"
                                />
                                <button
                                    type="button"
                                    id={`schritt-${step.key}`}
                                    aria-pressed={active}
                                    onClick={() => select(step.key)}
                                    className={cn(
                                        'relative flex min-h-14 w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left',
                                        active
                                            ? 'bg-value-teal-soft font-semibold text-value-teal-foreground ring-1 ring-value-teal-border'
                                            : 'hover:bg-muted/60',
                                        FOCUS_RING,
                                    )}
                                >
                                    <StepMarker step={step} selected={active} />
                                    <span className="flex min-w-0 flex-1 flex-col items-start justify-between gap-x-3 gap-y-1 sm:flex-row sm:items-center">
                                        <span className="min-w-0 wrap-anywhere hyphens-auto">
                                            <span className="sr-only">
                                                Schritt {step.number}:{' '}
                                            </span>
                                            {step.label}
                                        </span>
                                        <StepStatusBadge step={step} />
                                    </span>
                                </button>
                                {active ? (
                                    <div className="relative my-2 rounded-lg border border-value-teal-border bg-value-teal-soft p-4 lg:hidden">
                                        <StepDetails step={step} />
                                    </div>
                                ) : null}
                            </li>
                        );
                    })}
                </ol>
            </Card>
            <div className="flex flex-col gap-5 lg:sticky lg:top-4">
                {selected ? (
                    <Card
                        aria-live="polite"
                        className="hidden border-value-teal-border bg-value-teal-soft p-5 lg:block"
                    >
                        <StepDetails step={selected} />
                    </Card>
                ) : null}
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
        <div className="flex flex-col items-start gap-3">
            <p className="text-sm font-semibold tracking-widest text-value-teal-foreground uppercase">
                Schritt {step.number} von {step.total}
            </p>
            <h2 className="font-title text-2xl font-bold wrap-anywhere hyphens-auto">
                {step.label}
            </h2>
            <StepStatusBadge step={step} />
            {step.progress ? (
                <p className="font-semibold">{step.progress}</p>
            ) : null}
            <dl className="grid w-full grid-cols-[max-content_1fr] gap-x-6 gap-y-1">
                <dt className="text-muted-foreground">Zuständig</dt>
                <dd>{step.office}</dd>
                <dt className="text-muted-foreground">Frist</dt>
                <dd>
                    {step.deadline
                        ? `${formatDate(step.deadline)}${step.state === 'done' ? '' : ` (${deadlineText(step.deadline)})`}`
                        : 'Keine Frist'}
                </dd>
            </dl>
            {step.note ? (
                <p className="w-full border-t border-border pt-3">
                    {step.note}
                </p>
            ) : null}
            {step.link ? (
                <Link href={step.link.href} className={buttonClasses()}>
                    {step.link.label}
                    <ArrowRight className="size-4" aria-hidden />
                </Link>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Für diesen Schritt steht Ihnen zurzeit keine Seite offen.
                </p>
            )}
        </div>
    );
}
