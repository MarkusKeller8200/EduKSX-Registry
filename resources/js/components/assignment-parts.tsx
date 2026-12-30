import { Link, router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, cn } from '@eduksx/ui';
import {
    CircleCheck,
    Columns3,
    House,
    LayoutList,
    Pencil,
    Scale,
    TriangleAlert,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import { learners } from '@/lib/learners';
import type {
    AssignmentBoard,
    AssignmentCounts,
    HouseOption,
} from '@/types/class-assignment';
import { formatDate } from '@/types/shared';

export const assignmentPath = (roundId: string) =>
    `/verwaltung/einschulungen/${roundId}/klasseneinteilung`;

const FIGURES: {
    state: string;
    label: string;
    icon: LucideIcon;
    className: string;
    count: (
        c: Pick<AssignmentCounts, 'with_class' | 'house_only' | 'unassigned'>,
    ) => number;
}[] = [
    {
        state: 'all',
        label: 'Lernende',
        icon: Users,
        className: 'text-foreground',
        count: (c) => c.with_class + c.house_only + c.unassigned,
    },
    {
        state: 'with_class',
        label: 'Mit Klasse',
        icon: CircleCheck,
        className: 'bg-value-emerald-soft text-value-emerald-foreground',
        count: (c) => c.with_class,
    },
    {
        state: 'house_only',
        label: 'Nur Schulhaus',
        icon: House,
        className: 'bg-value-sky-soft text-value-sky-foreground',
        count: (c) => c.house_only,
    },
    {
        state: 'unassigned',
        label: 'Nicht eingeteilt',
        icon: TriangleAlert,
        className: 'bg-value-amber-soft text-value-amber-foreground',
        count: (c) => c.unassigned,
    },
];

/**
 * Kennzahlen der Klasseneinteilung in einer Leiste (#754, #755). Mit `onSelect` filtern sie die Liste, mit `path` führen sie
 * zur gefilterten Liste, sonst sind sie nur Text.
 */
export function AssignmentFigures({
    counts,
    active,
    onSelect,
    path,
    compact = false,
}: {
    /** eine Zeile hoch, damit die Liste früher beginnt (#860) */
    compact?: boolean;
    /** null = ohne Recht nicht sichtbar (Auflage 527) */
    counts: {
        with_class: number;
        house_only: number;
        unassigned: number | null;
    };
    active?: string;
    onSelect?: (state: string) => void;
    path?: string;
}) {
    const { unassigned } = counts;
    const shown = FIGURES.filter(
        ({ state }) =>
            unassigned !== null || (state !== 'all' && state !== 'unassigned'),
    );

    return (
        <ul
            aria-label="Kennzahlen der Einteilung"
            className={cn(
                'grid grid-cols-2 gap-2 rounded-xl border border-border bg-card text-card-foreground shadow-card sm:gap-3',
                compact ? 'p-2' : 'p-3',
                shown.length === 4 && 'lg:grid-cols-4',
            )}
        >
            {shown.map(({ state, label, icon: Icon, className, count }) => {
                const content = (
                    <>
                        <Icon
                            className={cn(
                                'size-6 shrink-0',
                                !compact && 'sm:size-8',
                            )}
                            aria-hidden
                        />
                        <span
                            className={cn(
                                'flex min-w-0 text-left',
                                compact
                                    ? 'flex-wrap items-baseline gap-x-2'
                                    : 'flex-col',
                            )}
                        >
                            <span
                                className={cn(
                                    'font-title leading-none font-bold tabular-nums',
                                    compact ? 'text-2xl' : 'text-3xl',
                                )}
                            >
                                {count({
                                    ...counts,
                                    unassigned: unassigned ?? 0,
                                })}
                            </span>
                            <span className="wrap-anywhere">{label}</span>
                        </span>
                    </>
                );
                const box = cn(
                    'flex h-full w-full items-center gap-3 rounded-lg px-2.5 sm:gap-4 sm:px-4',
                    compact ? 'py-1.5' : 'py-3',
                    className,
                );
                const interactive = cn(
                    box,
                    'border-2 hover:border-current',
                    active === state ? 'border-current' : 'border-transparent',
                    FOCUS_RING,
                );

                return (
                    <li key={state}>
                        {onSelect ? (
                            <button
                                type="button"
                                aria-pressed={active === state}
                                className={interactive}
                                onClick={() => onSelect(state)}
                            >
                                {content}
                            </button>
                        ) : path ? (
                            <Link
                                href={`${path}?state=${state}`}
                                className={interactive}
                            >
                                {content}
                            </Link>
                        ) : (
                            <span className={box}>{content}</span>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

const VIEWS = [
    { id: 'list', label: 'Listenansicht', icon: LayoutList, suffix: '' },
    {
        id: 'board',
        label: 'Visuelle Einteilung',
        icon: Columns3,
        suffix: '/planer',
    },
    { id: 'variants', label: 'Varianten', icon: Scale, suffix: '/varianten' },
] as const;

/** Wechsel zwischen den Ansichten von «Lernende einteilen» */
export function AssignmentViews({
    roundId,
    current,
    variants,
    houseId,
}: {
    roundId: string;
    /** «Varianten» öffnet jene dieses Schulhauses (#801) */
    houseId?: string;
    /** ohne Zugang zu den Varianten fehlt der Verweis */
    variants: boolean;
    current: (typeof VIEWS)[number]['id'];
}) {
    return (
        <nav aria-label="Ansichten von «Lernende einteilen»">
            <ul className="grid w-fit max-w-full gap-1 rounded-lg border border-border bg-card p-1 sm:auto-cols-fr sm:grid-flow-col">
                {VIEWS.filter((v) => variants || v.id !== 'variants').map(
                    ({ id, label, icon: Icon, suffix }) => (
                        <li key={id}>
                            <Link
                                href={`${assignmentPath(roundId)}${suffix}${id === 'variants' && houseId ? `?schulhaus=${houseId}` : ''}`}
                                aria-current={
                                    id === current ? 'page' : undefined
                                }
                                className={cn(
                                    'flex min-h-9 items-center justify-center gap-2 px-3 py-1.5 font-medium',
                                    id === current
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-muted',
                                    FOCUS_RING,
                                )}
                            >
                                <Icon className="size-4 shrink-0" aria-hidden />
                                {label}
                            </Link>
                        </li>
                    ),
                )}
            </ul>
        </nav>
    );
}

/** Lernende, die (noch) nicht einzuteilen sind, und Verfahren */
export function AssignmentNotes({ board }: { board: AssignmentBoard }) {
    const { counts, waiting_proceedings, not_placed = [], can_remove } = board;
    if (counts.placement_open === 0 && not_placed.length === 0 && can_remove) {
        return null;
    }

    return (
        <div className="flex flex-col gap-1 text-sm">
            {can_remove ? null : (
                <p>
                    Sie sehen die Lernenden Ihres Schulhauses und jene ohne
                    Schulhaus. In ein anderes Schulhaus wechseln ist möglich,
                    die Klasse wählt danach dessen Schulleitung. Eine Einteilung
                    ganz entfernen kann nur die Administration.
                </p>
            )}
            {counts.placement_open > 0 ? (
                <p>
                    {`Zuteilung noch offen: ${learners(counts.placement_open)}. Sie erscheinen hier, sobald die Zuteilung massgebend ist.`}
                    {waiting_proceedings > 0
                        ? ` Davon ${waiting_proceedings} mit offenem Verfahren bei der Schulpflege oder im Rekurs.`
                        : ''}
                </p>
            ) : null}
            {not_placed.length > 0 ? (
                <details>
                    <summary className="cursor-pointer">
                        {`Nicht einzuteilen (Eintritt an eine andere Schule): ${learners(not_placed.length)}`}
                    </summary>
                    <ul className="mt-1 list-disc pl-5">
                        {not_placed.map((s) => (
                            <li key={s.id}>
                                <Link
                                    href={`/verwaltung/kinder/${s.id}`}
                                    className="underline underline-offset-4"
                                >
                                    {`${s.family_name} ${s.given_name}`}
                                </Link>
                                {` (${s.primary_class})`}
                            </li>
                        ))}
                    </ul>
                </details>
            ) : null}
        </div>
    );
}

export function NoHousesNotice({
    roundId,
    houses,
}: {
    roundId: string;
    houses: HouseOption[];
}) {
    return houses.length === 0 ? (
        <Alert variant="warning" title="Noch kein Schulhaus der Sek erfasst">
            Zuerst die Schulhäuser und Klassen erfassen:{' '}
            <Link
                href={`/verwaltung/einschulungen/${roundId}/sek-klassen`}
                className="underline underline-offset-4"
            >
                Schulhäuser und Sek-Klassen
            </Link>
            .
        </Alert>
    ) : null;
}

/** Leiste am Schluss der Liste: wie viele noch fehlen und «Einteilung abschliessen» */
export function CompleteBar({ board }: { board: AssignmentBoard }) {
    const { round, counts, variant_count, can_letters, can_announce } = board;
    const [open, setOpen] = useState(false);
    const missing = counts.house_only + counts.unassigned;
    const reason =
        missing > 0
            ? board.can_complete
                ? 'Möglich, sobald alle Lernenden eine Klasse haben.'
                : null
            : counts.with_class === 0
              ? 'Es sind noch keine Lernenden eingeteilt.'
              : board.can_complete
                ? null
                : board.can_remove
                  ? 'Die Administration schliesst die Einteilung ab.'
                  : 'Die Administration schliesst ab, sobald alle Schulhäuser fertig sind.';

    if (round.completed_at) {
        return (
            <Alert variant="info">
                {`Einteilung abgeschlossen am ${formatDate(round.completed_at)} durch ${round.completed_by ?? '–'}. Umteilungen bleiben möglich und werden als «nach Abschluss geändert» markiert.`}
                {can_letters ? (
                    <>
                        {' '}
                        <TextLink href={`${assignmentPath(round.id)}/briefe`}>
                            Briefe an die Eltern drucken
                        </TextLink>
                    </>
                ) : null}
                {can_announce ? (
                    <>
                        {can_letters ? ' · ' : ' '}
                        <TextLink
                            href={`${assignmentPath(round.id)}/elternzugang`}
                        >
                            Im Elternzugang zeigen
                        </TextLink>
                    </>
                ) : null}
            </Alert>
        );
    }

    return (
        <section
            aria-label="Einteilung abschliessen"
            className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-xl border border-border bg-card px-4 py-4 text-card-foreground shadow-card sm:px-6"
        >
            <div className="flex items-center gap-3">
                <Pencil className="size-6 shrink-0 text-link" aria-hidden />
                <p>
                    <span className="block text-lg font-semibold">
                        {missing > 0
                            ? `${learners(missing)} ohne Klasse`
                            : board.can_remove
                              ? 'Alle Lernenden haben eine Klasse'
                              : 'Alle Lernenden, die Sie sehen, haben eine Klasse'}
                    </span>
                    {reason ? (
                        <span
                            id="abschluss-grund"
                            className="text-sm text-muted-foreground"
                        >
                            {reason}
                        </span>
                    ) : null}
                </p>
            </div>
            {board.can_complete ? (
                <Button
                    disabled={reason !== null}
                    aria-describedby={reason ? 'abschluss-grund' : undefined}
                    onClick={() => setOpen(true)}
                >
                    Einteilung abschliessen
                </Button>
            ) : null}
            <AlertDialog
                open={open}
                onOpenChange={setOpen}
                title="Einteilung abschliessen?"
                description={`Der Vermerk «abgeschlossen am … durch …» wird gesetzt. Umteilungen bleiben danach möglich und werden markiert.${
                    variant_count === 0
                        ? ''
                        : variant_count === 1
                          ? ' Die bestehende Variante wird gelöscht.'
                          : ` Die ${variant_count} bestehenden Varianten werden gelöscht.`
                } Ein Zugang für die Klassenlehrpersonen der Sek entsteht dadurch noch nicht.`}
                confirmLabel="Abschliessen"
                onConfirm={() => {
                    router.post(
                        `${assignmentPath(round.id)}/abschliessen`,
                        { lock_version: round.lock_version },
                        { preserveState: true, preserveScroll: true },
                    );
                    setOpen(false);
                }}
            />
        </section>
    );
}
