import { Link } from '@inertiajs/react';
import { buttonClasses, cn, todayIso } from '@eduksx/ui';
import { useState } from 'react';
import {
    TimelineFacts,
    WorkflowTimeline,
} from '@/components/workflow-timeline';
import { formatRange } from '@/lib/schedule-format';
import { currentStep, shortDate } from '@/lib/workflow-timeline';
import type { TimelineStep } from '@/lib/workflow-timeline';

/** Zeitachse der Schulverwaltung Primar (#901): Schritte mit Terminen, ein Stand nur zu den eigenen. */
export function PrimaryTimeline({ steps }: { steps: TimelineStep[] }) {
    const [open, setOpen] = useState(() => currentStep(steps, todayIso()));

    return (
        <WorkflowTimeline
            open={open}
            onOpen={setOpen}
            items={steps.map((step) => ({
                ...step,
                date:
                    step.state === null && open !== step.key
                        ? shortDate(step.dates)
                        : null,
                details: <StepDetails step={step} />,
            }))}
        />
    );
}

function StepDetails({ step }: { step: TimelineStep }) {
    const link = step.state?.link ?? null;

    return (
        <>
            {step.dates.length > 0 ? (
                <TimelineFacts
                    facts={step.dates.map((date) => ({
                        key: date.key,
                        label: date.label,
                        value: formatRange(date.date, date.until),
                    }))}
                />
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
        </>
    );
}
