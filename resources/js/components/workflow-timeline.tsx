import { Link } from '@inertiajs/react';
import { buttonClasses, cn, todayIso } from '@eduksx/ui';
import {
    Check,
    ChevronDown,
    CircleAlert,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { useId, useState } from 'react';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange } from '@/lib/schedule-format';
import { currentStep, shortDate } from '@/lib/workflow-timeline';
import type { TimelineStep, TimelineTone } from '@/lib/workflow-timeline';

export const TONES: Record<
    TimelineTone,
    { icon: ReactNode; marker: string; text: string }
> = {
    done: {
        icon: <Check />,
        marker: 'border-value-emerald-foreground bg-value-emerald-soft text-value-emerald-foreground',
        text: 'text-value-emerald-foreground',
    },
    action: {
        icon: <CircleAlert />,
        marker: 'border-value-orange-foreground bg-value-orange-soft text-value-orange-foreground',
        text: 'text-value-orange-foreground',
    },
    overdue: {
        icon: <TriangleAlert />,
        marker: 'border-value-rose-foreground bg-value-rose-soft text-value-rose-foreground',
        text: 'text-value-rose-foreground',
    },
};

/**
 * Aufklappbare Zeitachse des Übertritts (#901), für jede Gruppe gleich aufgebaut: Nummer, Schritt, Zuständigkeit und
 * Termin; aufgeklappt alle Termine und die eigene Aufgabe. Immer höchstens ein Schritt ist offen. Der Stand steht als
 * Text mit Symbol, nie nur als Farbe.
 */
export function WorkflowTimeline({ steps }: { steps: TimelineStep[] }) {
    const id = useId();
    const [open, setOpen] = useState(() => currentStep(steps, todayIso()));

    return (
        <ol className="flex flex-col" aria-label="Schritte des Ablaufs">
            {steps.map((step, index) => {
                const expanded = open === step.key;
                const tone =
                    step.state === null ? null : TONES[step.state.tone];
                const panel = `${id}-${step.key}`;

                return (
                    <li
                        key={step.key}
                        className="relative flex gap-3 pb-3 last:pb-0 sm:gap-4"
                    >
                        {index < steps.length - 1 ? (
                            <span
                                aria-hidden
                                className="absolute top-8 bottom-0 left-[1.0625rem] w-0.5 translate-y-3 bg-border"
                            />
                        ) : null}
                        <span
                            aria-hidden
                            className={cn(
                                'relative mt-3 flex size-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold tabular-nums',
                                expanded
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : (tone?.marker ??
                                          'border-value-slate-foreground bg-card text-foreground'),
                            )}
                        >
                            {step.number}
                        </span>
                        <div
                            className={cn(
                                'min-w-0 flex-1 rounded-xl border bg-card text-card-foreground',
                                expanded ? 'border-primary' : 'border-border',
                            )}
                        >
                            <h2>
                                <button
                                    type="button"
                                    aria-expanded={expanded}
                                    aria-controls={panel}
                                    onClick={() =>
                                        setOpen(expanded ? null : step.key)
                                    }
                                    className={cn(
                                        'flex w-full cursor-pointer items-center gap-3 px-4 py-3 text-left',
                                        FOCUS_RING,
                                        'rounded-xl',
                                    )}
                                >
                                    <span className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-6 gap-y-1">
                                        <span className="flex min-w-0 flex-col">
                                            <span className="font-semibold">
                                                <span className="sr-only">
                                                    Schritt {step.number}:{' '}
                                                </span>
                                                {step.label}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {step.office}
                                            </span>
                                        </span>
                                        {step.state !== null &&
                                        tone !== null ? (
                                            <span
                                                className={cn(
                                                    'flex items-center gap-2 text-sm font-medium [&_svg]:size-4 [&_svg]:shrink-0',
                                                    tone.text,
                                                )}
                                            >
                                                <span aria-hidden>
                                                    {tone.icon}
                                                </span>
                                                {step.state.label}
                                            </span>
                                        ) : expanded ? null : (
                                            <span className="text-sm tabular-nums">
                                                {shortDate(step.dates)}
                                            </span>
                                        )}
                                    </span>
                                    <ChevronDown
                                        aria-hidden
                                        className={cn(
                                            'size-5 shrink-0 transition-transform motion-reduce:transition-none',
                                            expanded && 'rotate-180',
                                        )}
                                    />
                                </button>
                            </h2>
                            <div
                                id={panel}
                                hidden={!expanded}
                                className="px-4 pb-4"
                            >
                                <StepDetails step={step} />
                            </div>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

function StepDetails({ step }: { step: TimelineStep }) {
    const link = step.state?.link ?? null;

    return (
        <div className="flex flex-col gap-3 text-sm">
            {step.dates.length > 0 ? (
                <dl className="divide-y divide-border border-y border-border">
                    {step.dates.map((date) => (
                        <div
                            key={date.key}
                            className="grid gap-x-6 py-2 sm:grid-cols-[3fr_2fr]"
                        >
                            <dt>{date.label}</dt>
                            <dd className="font-medium tabular-nums">
                                {formatRange(date.date, date.until)}
                            </dd>
                        </div>
                    ))}
                </dl>
            ) : link === null ? (
                <p className="text-muted-foreground">
                    Für diesen Schritt ist kein eigener Termin festgelegt.
                </p>
            ) : null}
            {link !== null ? (
                <Link href={link.href} className={cn(buttonClasses(), 'w-fit')}>
                    {link.label}
                </Link>
            ) : null}
        </div>
    );
}
