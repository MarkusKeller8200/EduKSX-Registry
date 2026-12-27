import { Link } from '@inertiajs/react';
import {
    NativeSelect,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { ArrowRight, ChevronRight, Files } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import {
    REVIEW_STATUS,
    REVIEW_STATUSES,
    ReviewBadge,
    isPending,
} from '@/components/review-badge';
import type { ReviewList } from '@/hooks/use-review-list';
import { FOCUS_RING } from '@/lib/focus';
import { reviewStudentUrl } from '@/lib/form-review';
import type { ReviewRow, ReviewSort, ReviewStatus } from '@/types/form-review';
import { formatDate } from '@/types/shared';

const SORTS: Record<ReviewSort, string> = {
    eingang: 'Eingang, älteste zuerst',
    'eingang-neu': 'Eingang, neuste zuerst',
    stand: 'Bearbeitungsstand',
    name: 'Name',
};

const FIGURE_ICON: Record<ReviewStatus, string> = {
    unreviewed: 'bg-value-sky-soft text-value-sky-foreground',
    query: 'bg-value-orange-soft text-value-orange-foreground',
    answered: 'bg-value-violet-soft text-value-violet-foreground',
    changed: 'bg-value-rose-soft text-value-rose-foreground',
    reviewed: 'bg-value-emerald-soft text-value-emerald-foreground',
};

type Props = {
    list: ReviewList;
    /** Prüfen erlaubt: Schreibrecht und laufende Einschulung */
    editable: boolean;
};

/** Kennzahlen als Schnellfilter: ein Klick zeigt diesen Status, ein zweiter wieder alle. */
export function ReviewFigures({ list }: { list: ReviewList }) {
    const { selection, select } = list;

    return (
        <div
            role="group"
            aria-label="Nach Prüfstatus filtern"
            className="grid grid-cols-2 gap-2 rounded-xl border border-border bg-card p-2 text-card-foreground shadow-card md:grid-cols-3 2xl:grid-cols-6"
        >
            <Figure
                icon={Files}
                iconClass="bg-value-teal-soft text-value-teal-foreground"
                label="Eingereicht"
                count={list.total}
                pressed={selection.status === null}
                onClick={() => select({ status: null })}
            />
            {REVIEW_STATUSES.map((state) => (
                <Figure
                    key={state}
                    icon={REVIEW_STATUS[state].icon}
                    iconClass={FIGURE_ICON[state]}
                    label={REVIEW_STATUS[state].label}
                    count={list.count(state)}
                    pressed={selection.status === state}
                    onClick={() =>
                        select({
                            status: selection.status === state ? null : state,
                        })
                    }
                />
            ))}
        </div>
    );
}

/** Kennzahl als Filterknopf; ohne `onClick` nur Angabe */
export function Figure({
    icon: Icon,
    iconClass,
    label,
    count,
    pressed = false,
    onClick,
}: {
    icon: LucideIcon;
    iconClass: string;
    label: string;
    count: number | string;
    pressed?: boolean;
    onClick?: () => void;
}) {
    const content = (
        <>
            <span
                aria-hidden
                className={cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-lg sm:size-12',
                    iconClass,
                )}
            >
                <Icon className="size-5 sm:size-6" />
            </span>
            <span className="flex min-w-0 flex-col">
                <span
                    className={cn(
                        'font-title leading-tight font-bold tabular-nums',
                        typeof count === 'number' ? 'text-2xl' : 'text-xl',
                    )}
                >
                    {count}
                </span>{' '}
                <span className="text-sm wrap-anywhere hyphens-auto">
                    {label}
                </span>
            </span>
        </>
    );
    const className =
        'flex min-w-0 items-center gap-3 rounded-lg border-2 p-2 text-left sm:p-3';
    if (onClick === undefined) {
        return (
            <div className={cn(className, 'border-transparent')}>{content}</div>
        );
    }

    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={cn(
                className,
                'cursor-pointer',
                FOCUS_RING,
                pressed
                    ? 'border-primary-mark bg-secondary text-secondary-foreground'
                    : 'border-transparent hover:bg-muted',
            )}
        >
            {content}
        </button>
    );
}

function Filters({ list }: { list: ReviewList }) {
    const { selection, select, choices } = list;

    return (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <SearchField
                value={list.search}
                onValueChange={list.setSearch}
                placeholder="Kind suchen"
                aria-label="Kind nach Vor- oder Nachname suchen"
            />
            <Choice
                label="Schulgemeinde"
                all="Alle Schulgemeinden"
                value={selection.gemeinde}
                choices={choices.municipalities}
                onChange={(gemeinde) =>
                    select({ gemeinde, schulhaus: null, klasse: null })
                }
            />
            <Choice
                label="Schulhaus"
                all="Alle Schulhäuser"
                value={selection.schulhaus}
                choices={choices.schools}
                onChange={(schulhaus) => select({ schulhaus, klasse: null })}
            />
            <Choice
                label="Klasse"
                all="Alle Klassen"
                value={selection.klasse}
                choices={choices.classes}
                onChange={(klasse) => select({ klasse })}
            />
            <Choice
                label="Prüfstatus"
                all={`Jeder Prüfstatus (${list.total})`}
                value={selection.status}
                choices={REVIEW_STATUSES.map((id) => ({
                    id,
                    label: `${REVIEW_STATUS[id].label} (${list.count(id)})`,
                }))}
                onChange={(status) =>
                    select({ status: status as ReviewStatus | null })
                }
            />
            <NativeSelect
                aria-label="Sortierung"
                value={selection.sortierung}
                onChange={(e) =>
                    select({ sortierung: e.target.value as ReviewSort })
                }
            >
                {Object.entries(SORTS).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </NativeSelect>
        </div>
    );
}

function Choice({
    label,
    all,
    value,
    choices,
    onChange,
}: {
    label: string;
    all: string;
    value: string | null;
    choices: { id: string; label: string }[];
    onChange: (value: string | null) => void;
}) {
    return (
        <NativeSelect
            aria-label={label}
            value={value ?? ''}
            onChange={(e) => onChange(e.target.value || null)}
        >
            <option value="">{all}</option>
            {choices.map((choice) => (
                <option key={choice.id} value={choice.id}>
                    {choice.label}
                </option>
            ))}
        </NativeSelect>
    );
}

/** Einstieg in den Prüfmodus. Nicht bei einer Suche: Sie steht nicht in der Adresse, der Prüfmodus folgte ihr nicht. */
function StartReview({ list, editable }: Props) {
    if (!editable || list.firstPending === null || list.search.trim() !== '') {
        return null;
    }

    return (
        <Link
            href={reviewStudentUrl(list.firstPending.id, list.selection)}
            className={buttonClasses({ className: 'max-sm:w-full' })}
        >
            Prüfung starten
            <ArrowRight className="size-4" aria-hidden />
        </Link>
    );
}

function Count({ list }: { list: ReviewList }) {
    return (
        <span role="status">
            {list.filtered
                ? `${list.shown.length} von ${list.rows.length}`
                : list.rows.length === 1
                  ? '1 Formular'
                  : `${list.rows.length} Formulare`}
        </span>
    );
}

const emptyText = (list: ReviewList): ReactNode =>
    list.rows.length === 0 ? (
        'Noch keine Formulare eingereicht. Sie erscheinen hier, sobald eine Klassenlehrperson ein Formular abschliesst.'
    ) : (
        <EmptyResult
            text="Kein Formular passt zu Suche und Filter."
            onReset={list.reset}
        />
    );

function Received({ row }: { row: ReviewRow }) {
    return row.reopened_at !== null ? (
        <span className="text-muted-foreground">
            offen seit {formatDate(row.reopened_at)}
        </span>
    ) : (
        formatDate(row.submitted_at)
    );
}

function OpenLink({
    row,
    list,
    editable,
}: Props & {
    row: ReviewRow;
}) {
    return (
        <Link
            href={reviewStudentUrl(row.id, list.selection)}
            className={cn(
                'inline-flex min-h-8 items-center gap-1 rounded-sm font-semibold text-link hover:underline hover:underline-offset-4',
                FOCUS_RING,
            )}
        >
            {editable && isPending(row.state) ? 'Prüfen' : 'Öffnen'}
            <span className="sr-only">
                {`: ${row.given_name} ${row.family_name}, Klasse ${row.class}`}
            </span>
            <ChevronRight className="size-4" aria-hidden />
        </Link>
    );
}

/** Prüfliste im Stil «Campus» und «Bühne» */
export function ReviewPanel({ list, editable }: Props) {
    return (
        <section
            aria-labelledby="formulare-titel"
            className="flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <div className="flex flex-wrap items-baseline gap-x-3">
                    <h2
                        id="formulare-titel"
                        className="font-title text-2xl font-bold"
                    >
                        Eingereichte Formulare
                    </h2>
                    <span className="text-sm text-muted-foreground">
                        <Count list={list} />
                    </span>
                </div>
                <StartReview list={list} editable={editable} />
            </div>
            <Filters list={list} />
            <Table scrollLabel="Eingereichte Formulare">
                <TableCaption className="sr-only">
                    Eingereichte Formulare
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">Kind</TableHead>
                        <TableHead scope="col" className="max-md:hidden">
                            Schulgemeinde
                        </TableHead>
                        <TableHead scope="col" className="max-md:hidden">
                            Klasse
                        </TableHead>
                        <TableHead scope="col" className="max-lg:hidden">
                            Abgeschlossen am
                        </TableHead>
                        <TableHead scope="col">Prüfstatus</TableHead>
                        <TableHead scope="col" className="max-sm:hidden">
                            Aktion
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {list.shown.length === 0 ? (
                        <TableEmpty colSpan={6}>{emptyText(list)}</TableEmpty>
                    ) : (
                        list.shown.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell className="wrap-anywhere">
                                    {row.given_name} {row.family_name}
                                    <span className="block text-sm text-muted-foreground md:hidden">
                                        {row.class}, {row.municipality}
                                    </span>
                                </TableCell>
                                <TableCell className="wrap-anywhere max-md:hidden">
                                    {row.municipality}
                                    <span className="block text-sm text-muted-foreground">
                                        {row.school}
                                    </span>
                                </TableCell>
                                <TableCell className="max-md:hidden">
                                    {row.class}
                                </TableCell>
                                <TableCell className="max-lg:hidden">
                                    <Received row={row} />
                                </TableCell>
                                <TableCell>
                                    <ReviewBadge state={row.state} />
                                    <span className="mt-1 block sm:hidden">
                                        <OpenLink
                                            row={row}
                                            list={list}
                                            editable={editable}
                                        />
                                    </span>
                                </TableCell>
                                <TableCell className="max-sm:hidden">
                                    <OpenLink
                                        row={row}
                                        list={list}
                                        editable={editable}
                                    />
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </section>
    );
}

/** Prüfliste im Stil «Klassisch»: dieselben Filter, der Status mit Anzahl als Auswahl statt als Kennzahl */
export function ReviewTable({ list, editable }: Props) {
    return (
        <>
            <Filters list={list} />
            <ClassicTable
                title="Eingereichte Formulare"
                note={<Count list={list} />}
                actions={<StartReview list={list} editable={editable} />}
                empty={emptyText(list)}
                columns={[
                    { label: 'Klasse', width: 'w-20' },
                    { label: 'Name' },
                    { label: 'Vorname' },
                    { label: 'Schulgemeinde' },
                    { label: 'Schulhaus' },
                    { label: 'Abgeschlossen am', width: 'w-40' },
                    { label: 'Prüfstatus', width: 'w-44' },
                    { label: 'Aktion', width: 'w-24' },
                ]}
            >
                {list.shown.map((row) => (
                    <TableRow key={row.id}>
                        <TableCell>{row.class}</TableCell>
                        <TableCell>{row.family_name}</TableCell>
                        <TableCell>{row.given_name}</TableCell>
                        <TableCell>{row.municipality}</TableCell>
                        <TableCell>{row.school}</TableCell>
                        <TableCell>
                            <Received row={row} />
                        </TableCell>
                        <TableCell>
                            <ReviewBadge state={row.state} />
                        </TableCell>
                        <TableCell>
                            <OpenLink
                                row={row}
                                list={list}
                                editable={editable}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </>
    );
}
