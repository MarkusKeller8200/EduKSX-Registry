import { Badge, Button, cn } from '@eduksx/ui';
import { ArrowRight, Pencil } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { CAREER_KINDS } from '@/components/career-parts';
import { HouseLabel } from '@/components/house-label';
import { ICON_TONES } from '@/components/icon-card';
import { ActionMenu, menuItem } from '@/components/school-card';
import { StateBadge } from '@/components/state-badge';
import type {
    CareerEvent,
    CareerRow,
    ClassAssignment,
} from '@/lib/career-timeline';
import { formatDate } from '@/types/shared';

const CARD =
    'min-w-0 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card';

const className = (a: ClassAssignment) =>
    a.class_name ? `Klasse ${a.class_name}` : 'Klasse noch offen';

/** «Sek 1 → Sek 2»; Bildschirmleser hören «von … zu …» */
function Change({ from, to }: { from: string | null; to: string }) {
    return from === null ? (
        <>{to}</>
    ) : (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <span className="sr-only">von</span>
            {from}
            <ArrowRight className="size-4" aria-hidden />
            <span className="sr-only">zu</span>
            {to}
        </span>
    );
}

/** Einzelheiten eines Punkts, in «Campus» und auf dem Handy untereinander */
function RowDetails({ row }: { row: CareerRow }) {
    const { event, previous, assignment } = row;
    if (event === null) {
        return previous !== null && assignment !== null ? (
            <p>
                {row.kind === 'house' ? (
                    <Change
                        from={previous.school_house_name}
                        to={assignment.school_house_name}
                    />
                ) : row.kind === 'class' ? (
                    <Change
                        from={className(previous)}
                        to={className(assignment)}
                    />
                ) : null}
            </p>
        ) : null;
    }

    return (
        <>
            {event.placement ? (
                <p>
                    <Change from={row.from.placement} to={event.placement} />
                </p>
            ) : null}
            {event.division ? (
                <p>
                    <Change
                        from={
                            row.from.division
                                ? `Abteilung ${row.from.division}`
                                : null
                        }
                        to={`Abteilung ${event.division}`}
                    />
                </p>
            ) : null}
            {event.levels ? <p>{event.levels}</p> : null}
            {event.origin_school ? (
                <p>Herkunft: {event.origin_school}</p>
            ) : null}
            {event.destination_school ? (
                <p>Ziel: {event.destination_school}</p>
            ) : null}
            {event.note ? (
                <p className="mt-1 rounded-md bg-muted px-3 py-2 whitespace-pre-line text-foreground">
                    <span className="sr-only">Bemerkung: </span>
                    {event.note}
                </p>
            ) : null}
        </>
    );
}

function AssignmentCard({
    assignment,
    today,
    active,
    onCorrect,
}: {
    assignment: ClassAssignment;
    today: string;
    active: boolean;
    onCorrect: ((a: ClassAssignment) => void) | null;
}) {
    const { starts_on: start, ends_on: end } = assignment;
    const current = start <= today && (end === null || end >= today);

    return (
        <div className={cn(CARD, 'flex h-full flex-col gap-2')}>
            <div className="flex min-h-9 items-center justify-between gap-2">
                {current && active ? (
                    <StateBadge
                        tone="green"
                        icon={
                            <span className="block size-2 rounded-full bg-current" />
                        }
                    >
                        Aktuell
                    </StateBadge>
                ) : start > today ? (
                    <StateBadge
                        tone="blue"
                        icon={
                            <span className="block size-2 rounded-full bg-current" />
                        }
                    >
                        Geplant
                    </StateBadge>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        {assignment.school_year}
                    </span>
                )}
                {onCorrect ? (
                    <Button
                        variant="ghost"
                        onClick={() => onCorrect(assignment)}
                        aria-label={`Schulhaus ab ${formatDate(start)} korrigieren`}
                    >
                        <Pencil className="size-4" aria-hidden />
                        Korrigieren
                    </Button>
                ) : null}
            </div>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="text-lg font-semibold">
                    <HouseLabel name={assignment.school_house_name} />
                </span>
                <Badge variant="outline">{className(assignment)}</Badge>
            </div>
            <p className="text-sm text-muted-foreground">
                {end === null
                    ? `${start > today ? 'Ab' : 'Seit'} ${formatDate(start)}`
                    : `${formatDate(start)} bis ${formatDate(end)}`}
            </p>
        </div>
    );
}

/**
 * Schullaufbahn als Zeitleiste (#1004), neueste zuerst: links das Ereignis, rechts das Schulhaus und die Klasse ab dieser
 * Zeit. Auf dem Handy stehen beide untereinander. Welche Angaben erscheinen, bestimmt allein der Server.
 */
export function CareerTimeline({
    rows,
    today,
    active,
    showHouses,
    onEdit,
    onDelete,
    onCorrect,
}: {
    rows: CareerRow[];
    today: string;
    /** Person ist nicht ausgetreten */
    active: boolean;
    showHouses: boolean;
    /** null = ohne Recht */
    onEdit: ((event: CareerEvent) => void) | null;
    onDelete: ((event: CareerEvent) => void) | null;
    onCorrect: ((a: ClassAssignment) => void) | null;
}) {
    const columns = showHouses && 'lg:grid-cols-2';
    const head = (text: string): ReactNode => (
        <div className="rounded-lg bg-value-sky-soft px-4 py-2 font-semibold text-value-sky-foreground">
            {text}
        </div>
    );

    return (
        <div className="flex flex-col gap-3">
            {showHouses ? (
                <div
                    aria-hidden
                    className={cn('hidden gap-3 pl-10 lg:grid', columns)}
                >
                    {head('Ereignisse')}
                    {head('Schulhaus und Klasse')}
                </div>
            ) : null}
            <ol aria-label="Schullaufbahn, neueste zuerst">
                {rows.map((row, index) => {
                    const { icon: Icon, tone } = CAREER_KINDS[row.kind];
                    const event = row.event;
                    const name = `${row.label} vom ${formatDate(row.date)}`;
                    const items = event
                        ? [
                              ...(onEdit
                                  ? [
                                        menuItem(
                                            'edit',
                                            'Bearbeiten …',
                                            null,
                                            () => onEdit(event),
                                        ),
                                    ]
                                  : []),
                              ...(onDelete
                                  ? [
                                        menuItem(
                                            'delete',
                                            'Löschen …',
                                            null,
                                            () => onDelete(event),
                                            true,
                                        ),
                                    ]
                                  : []),
                          ]
                        : [];

                    return (
                        <li
                            key={row.key}
                            className={cn(
                                'relative grid gap-3 pl-10',
                                index < rows.length - 1 && 'pb-3',
                                columns,
                            )}
                        >
                            {index < rows.length - 1 ? (
                                <span
                                    aria-hidden
                                    className="absolute top-8 -bottom-5 left-[0.8125rem] w-0.5 bg-primary-mark"
                                />
                            ) : null}
                            <span
                                aria-hidden
                                className="absolute top-5 left-1 size-5 rounded-full border-4 border-card bg-primary-mark shadow-card"
                            />
                            <div className={cn(CARD, 'flex flex-col gap-2')}>
                                <div className="flex min-h-9 items-center gap-3">
                                    <span className="font-semibold tabular-nums">
                                        {formatDate(row.date)}
                                    </span>
                                    <span className="border-l border-border pl-3 text-sm text-muted-foreground">
                                        {row.school_year}
                                    </span>
                                    {items.length > 0 ? (
                                        <span className="ml-auto">
                                            <ActionMenu
                                                label={`Aktionen für ${name}`}
                                                items={items}
                                            />
                                        </span>
                                    ) : null}
                                </div>
                                <div className="flex gap-4">
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'flex size-12 shrink-0 items-center justify-center rounded-lg',
                                            ICON_TONES[tone],
                                        )}
                                    >
                                        <Icon className="size-6" />
                                    </span>
                                    <div className="min-w-0 flex-1 text-sm wrap-anywhere text-muted-foreground">
                                        <h3 className="text-lg font-semibold text-foreground">
                                            {row.label}
                                        </h3>
                                        <RowDetails row={row} />
                                    </div>
                                </div>
                            </div>
                            {!showHouses ? null : row.assignment ? (
                                <AssignmentCard
                                    assignment={row.assignment}
                                    today={today}
                                    active={active}
                                    onCorrect={onCorrect}
                                />
                            ) : (
                                <div
                                    className={cn(
                                        'flex items-center rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground',
                                        event?.event_type === 'exit' &&
                                            'max-lg:hidden',
                                    )}
                                >
                                    {row.continued
                                        ? `Unverändert: ${row.continued.school_house_name}, ${className(row.continued)}`
                                        : event?.event_type === 'exit'
                                          ? 'Mit dem Austritt endet die Zuteilung.'
                                          : 'Kein Schulhaus erfasst'}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
