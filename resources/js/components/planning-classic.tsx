import { Link } from '@inertiajs/react';
import {
    Badge,
    Button,
    TableCell,
    TableRow,
    buttonClasses,
    todayIso,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { DeadlineBadge } from '@/components/deadline-badge';
import { PageSection } from '@/components/page-layout';
import {
    PlanningTable,
    type Planning,
    type PlanningEdit,
} from '@/components/planning-checklist';
import { when } from '@/components/planning-overview';
import {
    DataDeletionText,
    Facts,
    accessText,
    type DataDeletion,
} from '@/components/planning-settings';
import { useSectionJump } from '@/hooks/use-section-jump';
import { isDeadline, isPast } from '@/lib/schedule-dates';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';
import type { PlanningRound } from '@/types/planning-round';
import { formatDate } from '@/types/shared';

/**
 * «Vorbereitung und Planung» im Stil «Klassisch»: Planung bestätigen, Termine und Angaben untereinander auf einer Seite.
 * Eröffnen, Abschliessen, Wiederöffnen und Erinnern stehen im Kopfband.
 */
export function PlanningClassic({
    round,
    planning,
    nextStep,
    nextStepLink,
    entries,
    dataDeletion,
    schedule,
    onEditPlanning,
    onEditRound,
    onDelete,
}: {
    round: PlanningRound;
    planning: Planning;
    nextStep: string | null;
    nextStepLink: { href: string; label: string } | null;
    entries: ScheduleEntry[];
    dataDeletion: DataDeletion | null;
    /** Terminplan mit Hinweisen, wie im Reiter «Terminplan» */
    schedule: ReactNode;
    onEditPlanning: (edit: PlanningEdit) => void;
    /** fehlt ohne Recht und nach dem Abschluss */
    onEditRound?: (part: 'year' | 'deadlines') => void;
    onDelete: () => void;
}) {
    useSectionJump({ terminplan: 'terminplan', einstellungen: 'angaben' });
    const today = todayIso();
    const next = entries.filter((e) => !isPast(e, today)).slice(0, 3);
    const page = `/verwaltung/einschulungen/${round.id}`;
    const draft = round.status === 'draft';
    // «Schuljahr eröffnen» führt auf diese Seite
    const link =
        nextStepLink !== null && nextStepLink.href !== page
            ? nextStepLink
            : null;
    let number = 0;

    return (
        <>
            {nextStep !== null ? (
                <PageSection
                    number={(number += 1)}
                    title="Nächster Schritt"
                    columns={1}
                >
                    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <p className="min-w-0 flex-1 basis-60 font-medium wrap-anywhere">
                            {nextStep}
                        </p>
                        <ButtonRow className="sm:w-fit">
                            <Link
                                href={`${page}/ablauf`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Zum Ablauf
                            </Link>
                            {link !== null ? (
                                <Link
                                    href={link.href}
                                    className={buttonClasses()}
                                >
                                    {link.label}
                                </Link>
                            ) : null}
                        </ButtonRow>
                    </div>
                </PageSection>
            ) : null}
            <PageSection
                number={(number += 1)}
                id="planung"
                title="Planung bestätigen"
                description={
                    draft
                        ? 'Eröffnen lässt sich die Einschulung, wenn alle fünf Punkte bestätigt sind.'
                        : 'Stand der Planung. Die Einschulung läuft unabhängig davon weiter.'
                }
                panel={false}
            >
                <PlanningTable
                    roundId={round.id}
                    lockVersion={round.lock_version}
                    draft={draft}
                    planning={planning}
                    onEdit={onEditPlanning}
                    onOpenSchedule={() =>
                        document.getElementById('terminplan')?.scrollIntoView()
                    }
                />
            </PageSection>
            <PageSection
                number={(number += 1)}
                id="angaben"
                title="Angaben"
                description="Schuljahr, Status, Fristen und Erinnerung."
                columns={1}
            >
                <Facts
                    rows={[
                        ['Bezeichnung', round.name],
                        ['Schuljahr', round.school_year],
                        [
                            'Status',
                            <Badge key="status" variant="outline">
                                {round.status_label}
                            </Badge>,
                        ],
                        ['Zugang für andere', accessText(round)],
                        [
                            'Zugänge gültig bis',
                            formatDate(round.links_valid_until_on),
                        ],
                        [
                            'Frist Zuteilungsentscheid 1',
                            formatDate(round.submission_due_on),
                        ],
                        [
                            'Frist Zuteilungsentscheid 2',
                            formatDate(round.second_submission_due_on),
                        ],
                        [
                            'Frist Einteilungsgesuche',
                            formatDate(round.placement_requests_due_on),
                        ],
                        [
                            'Erinnerung',
                            round.reminder_days_before === null
                                ? 'keine automatische'
                                : `${round.reminder_days_before} Tage vor der Frist`,
                        ],
                        [
                            'Formulare offen',
                            String(round.open_students_count ?? '–'),
                        ],
                    ]}
                />
                {onEditRound ? (
                    <ButtonRow className="sm:w-fit">
                        <Button
                            variant="outline"
                            onClick={() => onEditRound('year')}
                        >
                            Schuljahr bearbeiten …
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => onEditRound('deadlines')}
                        >
                            Fristen bearbeiten …
                        </Button>
                    </ButtonRow>
                ) : null}
            </PageSection>
            <PageSection
                number={(number += 1)}
                title="Nächste Termine"
                panel={false}
            >
                <ClassicTable
                    title="Die nächsten drei Termine"
                    empty={
                        entries.length === 0
                            ? 'Noch keine Termine erfasst.'
                            : 'Alle Termine sind vorbei.'
                    }
                    minWidth="min-w-[36rem]"
                    columns={[
                        { label: 'Datum', width: 'w-52' },
                        { label: 'Termin' },
                        { label: 'Wann', width: 'w-40' },
                    ]}
                >
                    {next.map((entry) => (
                        <TableRow key={entry.key}>
                            <TableCell>
                                {formatRange(entry.date, entry.until)}
                            </TableCell>
                            <TableCell>
                                <span className="mr-2">{entry.label}</span>
                                {isDeadline(entry.key) ? (
                                    <DeadlineBadge />
                                ) : null}
                            </TableCell>
                            <TableCell>{when(entry, today)}</TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            </PageSection>
            <PageSection
                number={(number += 1)}
                id="terminplan"
                title="Terminplan"
                description="Termine nach der Handreichung der Volksschule."
                panel={false}
            >
                {schedule}
            </PageSection>
            {dataDeletion !== null ? (
                <PageSection
                    number={(number += 1)}
                    title="Übertrittsdaten löschen"
                    columns={1}
                >
                    <DataDeletionText
                        dataDeletion={dataDeletion}
                        onDelete={onDelete}
                    />
                </PageSection>
            ) : null}
        </>
    );
}
