import { Link } from '@inertiajs/react';
import { Button, Card, buttonClasses, daysBetween, todayIso } from '@eduksx/ui';
import { ArrowRight, Send } from '@eduksx/ui/lucide';
import { DateTile } from '@/components/date-tile';
import {
    type Planning,
    PlanningChecklist,
    type PlanningEdit,
} from '@/components/planning-checklist';
import { DeadlineBadge } from '@/components/deadline-badge';
import { TextButton } from '@/components/text-button';
import { TextLink } from '@/components/text-link';
import { isDeadline, isPast } from '@/lib/schedule-dates';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';

/** Abstand zum Termin in Worten, z. B. «in 3 Tagen» */
export function when(entry: ScheduleEntry, today: string): string {
    const days = daysBetween(today, entry.date);
    if (days < 0) {
        return 'läuft';
    }

    return days === 0 ? 'heute' : days === 1 ? 'morgen' : `in ${days} Tagen`;
}

/** Reiter «Übersicht» der Planung (#619): nächster Schritt, Planung prüfen, die nächsten drei Termine. */
export function PlanningOverview({
    roundId,
    lockVersion,
    draft,
    planning,
    complete,
    nextStep,
    nextStepLink,
    entries,
    onEdit,
    onOpenSchedule,
    onOpen,
}: {
    roundId: string;
    lockVersion: number;
    draft: boolean;
    planning: Planning;
    /** alle Punkte der Planung bestätigt */
    complete: boolean;
    nextStep: string | null;
    nextStepLink: { href: string; label: string } | null;
    entries: ScheduleEntry[];
    onEdit: (edit: PlanningEdit) => void;
    onOpenSchedule: () => void;
    /** «Einschulung eröffnen»; fehlt ohne Recht und nach dem Eröffnen */
    onOpen?: () => void;
}) {
    const today = todayIso();
    const next = entries.filter((e) => !isPast(e, today)).slice(0, 3);
    const page = `/verwaltung/einschulungen/${roundId}`;
    // «Schuljahr eröffnen» führt auf diese Seite: Der Weg steht direkt darunter
    const link =
        nextStepLink !== null && nextStepLink.href !== page
            ? nextStepLink
            : null;

    return (
        <div className="flex flex-col gap-5">
            {nextStep !== null ? (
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
                        {nextStep}
                    </p>
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <TextLink
                            href={`${page}/ablauf`}
                            className="text-secondary-foreground"
                        >
                            Zum Ablauf
                        </TextLink>
                        {link !== null ? (
                            <Link href={link.href} className={buttonClasses()}>
                                {link.label}
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        ) : null}
                    </div>
                </section>
            ) : null}
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
                <PlanningChecklist
                    roundId={roundId}
                    lockVersion={lockVersion}
                    draft={draft}
                    planning={planning}
                    onEdit={onEdit}
                    onOpenSchedule={onOpenSchedule}
                    footer={
                        onOpen ? (
                            <>
                                {complete ? null : (
                                    <p
                                        id="eroeffnen-grund"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Zuerst alle Punkte bestätigen.
                                    </p>
                                )}
                                <Button
                                    disabled={!complete}
                                    aria-describedby={
                                        complete ? undefined : 'eroeffnen-grund'
                                    }
                                    onClick={onOpen}
                                >
                                    Einschulung eröffnen
                                </Button>
                            </>
                        ) : null
                    }
                />
                <Card className="flex flex-col gap-4 p-4 sm:p-5">
                    <h2 className="font-title text-2xl font-bold">
                        Nächste Termine
                    </h2>
                    {next.length === 0 ? (
                        <p className="text-sm">
                            {entries.length === 0
                                ? 'Noch keine Termine erfasst.'
                                : 'Alle Termine sind vorbei.'}
                        </p>
                    ) : (
                        <ol className="flex flex-col">
                            {next.map((entry) => (
                                <li
                                    key={entry.key}
                                    className="group flex items-center gap-3 py-2"
                                >
                                    <span
                                        aria-hidden
                                        className="relative flex w-4 shrink-0 items-center justify-center self-stretch"
                                    >
                                        <span className="absolute -inset-y-2 w-0.5 bg-border group-first:top-1/2 group-last:bottom-1/2" />
                                        <span className="relative size-3.5 rounded-full border-2 border-primary-mark bg-card" />
                                    </span>
                                    <DateTile date={entry.date} />
                                    <div className="flex min-w-0 flex-col items-start gap-0.5">
                                        <span className="font-semibold wrap-anywhere hyphens-auto">
                                            {entry.label}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                            {entry.until
                                                ? `${formatRange(entry.date, entry.until)}, `
                                                : null}
                                            {when(entry, today)}
                                            {isDeadline(entry.key) ? (
                                                <DeadlineBadge />
                                            ) : null}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                    <div className="border-t border-border pt-3">
                        <TextButton onClick={onOpenSchedule}>
                            {entries.length === 0
                                ? 'Zum Terminplan'
                                : `Alle ${entries.length} Termine`}
                        </TextButton>
                    </div>
                </Card>
            </div>
        </div>
    );
}
