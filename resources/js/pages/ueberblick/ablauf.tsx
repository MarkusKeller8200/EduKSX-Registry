import { Head } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { OverviewLayout, RoundSelect } from '@/components/overview-layout';
import type { OverviewArea, OverviewRound } from '@/components/overview-layout';
import { PictureBand } from '@/components/picture-band';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';

type Step = {
    label: string;
    office: string;
    dates: ScheduleEntry[];
    status: string | null;
};

/** Überblick › Ablauf für die Schulverwaltung Primar (#564): Schritte, Fristen, eigener Stand. */
export default function OwnWorkflow({
    area,
    rounds,
    round,
    steps,
}: {
    area: OverviewArea;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    steps: Step[];
}) {
    return (
        <OverviewLayout area={area}>
            <Head title="Ablauf" />
            <PictureBand
                title="Ablauf"
                picture="signpost"
                eyebrow={round?.name}
                classicBadges={
                    round !== null ? (
                        <Badge variant="outline">{round.name}</Badge>
                    ) : undefined
                }
            >
                Die Schritte des Übertritts mit den Terminen und Ihrem Stand.
            </PictureBand>
            {round === null ? (
                <Alert variant="info">
                    Zurzeit gibt es keine Einschulung für Sie.
                </Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/primar/ablauf"
                        rounds={rounds}
                        round={round}
                    />
                    <ol
                        className="flex flex-col gap-4"
                        aria-label="Schritte des Ablaufs"
                    >
                        {steps.map((step, index) => (
                            <li
                                key={step.label}
                                className="rounded-lg border border-border bg-card p-4"
                            >
                                <h2 className="text-lg font-semibold">
                                    Schritt {index + 1} von {steps.length}:{' '}
                                    {step.label}
                                </h2>
                                <dl className="mt-2 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                    <dt className="font-medium">Zuständig</dt>
                                    <dd>{step.office}</dd>
                                    {step.dates.map((date) => (
                                        <div
                                            key={date.key}
                                            className="contents"
                                        >
                                            <dt className="font-medium">
                                                {date.label}
                                            </dt>
                                            <dd>
                                                {formatRange(
                                                    date.date,
                                                    date.until,
                                                )}
                                            </dd>
                                        </div>
                                    ))}
                                    {step.status !== null ? (
                                        <>
                                            <dt className="font-medium">
                                                Ihr Stand
                                            </dt>
                                            <dd>{step.status}</dd>
                                        </>
                                    ) : null}
                                </dl>
                            </li>
                        ))}
                    </ol>
                </>
            )}
        </OverviewLayout>
    );
}
