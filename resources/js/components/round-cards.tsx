import { Link } from '@inertiajs/react';
import { Card, buttonClasses, cn } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CalendarDays,
    CircleAlert,
    CircleCheck,
    GraduationCap,
    KeyRound,
    Lock,
    Pencil,
    Presentation,
    Users,
    Workflow,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ICON_TONES } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { StateBadge } from '@/components/state-badge';
import type { StateTone } from '@/components/state-badge';
import { needsClosing, roundState } from '@/lib/rounds';
import type { RoundSummary } from '@/lib/rounds';
import { formatDate } from '@/types/shared';

const STATES: Record<
    ReturnType<typeof roundState>,
    { tone: StateTone; icon: LucideIcon }
> = {
    held: { tone: 'orange', icon: Lock },
    draft: { tone: 'blue', icon: Pencil },
    open: { tone: 'green', icon: CircleCheck },
    closed: { tone: 'gray', icon: Lock },
};

function RoundBadges({ round }: { round: RoundSummary }) {
    const { tone, icon: Icon } = STATES[roundState(round)];

    return (
        <span className="flex flex-wrap items-center gap-2">
            {needsClosing(round) ? (
                <StateBadge tone="orange" icon={<CircleAlert />}>
                    Bitte abschliessen
                </StateBadge>
            ) : null}
            <StateBadge tone={tone} icon={<Icon />}>
                {round.status_label}
            </StateBadge>
        </span>
    );
}

/** Anzahl Lernende; nach dem Löschen der Übertrittsdaten ein Strich mit Erklärung */
function Students({ count }: { count: number | null }) {
    return count === null ? (
        <>
            <span aria-hidden>–</span>
            <span className="block font-sans text-sm font-normal text-muted-foreground">
                Übertrittsdaten gelöscht
            </span>
        </>
    ) : (
        count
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
        // <dt> und <dd> stehen direkt in der Gruppe, sonst gehören sie nicht zur Liste (WCAG 1.3.1); darum liegt das Symbol im <dt>
        <div className="group/figure relative flex min-h-20 min-w-0 flex-col justify-center border-t border-border py-4 pl-16 sm:odd:border-r sm:odd:pr-6 sm:even:pl-22">
            <dt className="text-sm text-muted-foreground">
                <span
                    aria-hidden
                    className={cn(
                        'absolute top-1/2 left-0 flex size-12 -translate-y-1/2 items-center justify-center rounded-xl sm:group-even/figure:left-6',
                        ICON_TONES[tone],
                    )}
                >
                    <Icon className="size-6" />
                </span>
                {label}
            </dt>
            <dd className="font-title text-2xl leading-tight font-bold tabular-nums">
                {children}
            </dd>
        </div>
    );
}

/** Karte eines laufenden oder vorbereiteten Schuljahrs (#925): Stand, Fristen, Umfang und die zwei Wege weiter. */
export function RoundCard({ round }: { round: RoundSummary }) {
    const page = `/verwaltung/einschulungen/${round.id}`;
    const headingId = `einschulung-${round.id}`;

    return (
        <Card
            role="group"
            aria-labelledby={headingId}
            className="min-w-0 p-4 sm:p-6"
        >
            <div>
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3 pb-4">
                    <span
                        aria-hidden
                        className={cn(
                            'flex size-12 shrink-0 items-center justify-center rounded-xl',
                            ICON_TONES.violet,
                        )}
                    >
                        <GraduationCap className="size-7" />
                    </span>
                    <h3
                        id={headingId}
                        className="mr-auto min-w-0 font-title text-2xl font-bold wrap-anywhere"
                    >
                        {round.name}
                    </h3>
                    <RoundBadges round={round} />
                </div>
                <dl className="grid sm:grid-cols-2">
                    <Figure icon={CalendarDays} tone="amber" label="Frist ZE1">
                        {formatDate(round.submission_due_on)}
                    </Figure>
                    <Figure
                        icon={KeyRound}
                        tone="sky"
                        label="Zugänge gültig bis"
                    >
                        {formatDate(round.links_valid_until_on)}
                    </Figure>
                    <Figure icon={Presentation} tone="violet" label="Klassen">
                        {round.classes_count}
                    </Figure>
                    <Figure icon={Users} tone="teal" label="Lernende">
                        <Students count={round.students_count} />
                    </Figure>
                </dl>
                <div className="flex flex-col gap-3 border-t border-border pt-5">
                    <ButtonRow className="max-sm:flex-col sm:w-fit">
                        <Link
                            href={page}
                            aria-label={`Einschulung öffnen: ${round.name}`}
                            className={buttonClasses()}
                        >
                            Einschulung öffnen
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                        <Link
                            href={`${page}/ablauf`}
                            aria-label={`Ablauf anzeigen: ${round.name}`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            <Workflow className="size-4" aria-hidden />
                            Ablauf anzeigen
                        </Link>
                    </ButtonRow>
                    <p className="text-sm text-muted-foreground">
                        Im Ablauf sehen Sie den Stand der einzelnen Schritte.
                    </p>
                </div>
            </div>
        </Card>
    );
}

/** Abgeschlossene Schuljahre als kompakte Liste; sie lassen sich nur noch ansehen. */
export function EarlierRoundList({ rounds }: { rounds: RoundSummary[] }) {
    return (
        <ul className="divide-y divide-border px-4 sm:px-5">
            {rounds.map((round) => {
                const page = `/verwaltung/einschulungen/${round.id}`;

                return (
                    <li
                        key={round.id}
                        className="flex flex-wrap items-center gap-x-6 gap-y-3 py-4"
                    >
                        <div className="min-w-0 flex-1 basis-72">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <h3 className="font-semibold wrap-anywhere">
                                    {round.name}
                                </h3>
                                <RoundBadges round={round} />
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {round.classes_count === 1
                                    ? '1 Klasse'
                                    : `${round.classes_count} Klassen`}
                                {' · '}
                                {round.students_count === null
                                    ? 'Übertrittsdaten gelöscht'
                                    : `${round.students_count} Lernende`}
                                {' · '}
                                Frist ZE1 {formatDate(round.submission_due_on)}
                                {' · '}
                                Zugänge gültig bis{' '}
                                {formatDate(round.links_valid_until_on)}
                            </p>
                        </div>
                        <ButtonRow className="sm:w-fit">
                            <Link
                                href={page}
                                aria-label={`Ansehen: ${round.name}`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Ansehen
                            </Link>
                            <Link
                                href={`${page}/ablauf`}
                                aria-label={`Ablauf anzeigen: ${round.name}`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Ablauf anzeigen
                            </Link>
                        </ButtonRow>
                    </li>
                );
            })}
        </ul>
    );
}
