import { Avatar, Badge, SearchField, cn } from '@eduksx/ui';
import {
    Bell,
    CalendarCheck,
    ChevronDown,
    CircleCheck,
    CircleDashed,
    CircleDot,
    CircleMinus,
    Gavel,
    Layers,
    Landmark,
    MailOpen,
    Scale,
    X,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EmptyResult } from '@/components/empty-result';
import { TextLink } from '@/components/text-link';
import { STEP_HEADING, type BoardCasesState } from '@/hooks/use-board-cases';
import {
    FILTERS,
    STEP_TITLES,
    filterKeys,
    isAppeal,
    stepDetail,
    type FilterKey,
} from '@/lib/board-case';
import { FOCUS_RING } from '@/lib/focus';
import type { BoardCase, BoardStep, StepKey } from '@/types/board-case';
import { formatDate } from '@/types/shared';

const CARD =
    'rounded-xl border border-border bg-card text-card-foreground shadow-card';

const FILTER_ICONS: Record<FilterKey, LucideIcon> = {
    all: Layers,
    referral: Landmark,
    hearing: Bell,
    appeal: Scale,
};

/** Filter mit Anzahl und Suche nach dem Kind. */
export function BoardFilters({
    state,
    canWrite,
}: {
    state: BoardCasesState;
    canWrite: boolean;
}) {
    return (
        <div
            className={cn(
                CARD,
                'flex flex-wrap items-center gap-x-4 gap-y-3 p-3 sm:px-4',
            )}
        >
            <div
                role="group"
                aria-label="Fälle filtern"
                className="flex flex-wrap gap-2"
            >
                {filterKeys(canWrite).map((key) => {
                    const Icon = FILTER_ICONS[key];
                    const active = state.filter === key;

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={active}
                            onClick={() => state.setFilter(key)}
                            className={cn(
                                'inline-flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-4',
                                FOCUS_RING,
                                active
                                    ? 'border-primary-mark bg-secondary font-semibold text-secondary-foreground'
                                    : 'border-transparent hover:bg-muted',
                            )}
                        >
                            <Icon
                                className="size-5 shrink-0 text-primary-mark"
                                aria-hidden
                            />
                            {FILTERS[key].label}
                            <span className="font-semibold tabular-nums">
                                {state.counts[key]}
                            </span>
                        </button>
                    );
                })}
            </div>
            <div className="min-w-56 flex-1">
                <SearchField
                    value={state.search}
                    onValueChange={state.setSearch}
                    placeholder="Kind suchen"
                    aria-label="Kind suchen"
                />
            </div>
        </div>
    );
}

/** Verfahren je Kind (#706): ein Kind aufgeklappt mit dem Verlauf, die übrigen als Zeile. */
export function BoardCaseList({
    state,
    canWrite,
}: {
    state: BoardCasesState;
    canWrite: boolean;
}) {
    return (
        <section
            aria-labelledby="verlauf-titel"
            className={cn(CARD, 'flex min-w-0 flex-col gap-4 p-4 sm:p-5')}
        >
            <h2 id="verlauf-titel" className="font-title text-2xl font-bold">
                Verfahrensverlauf
            </h2>
            <p role="status" className="sr-only">
                {state.shown.length === 1
                    ? '1 Fall'
                    : `${state.shown.length} Fälle`}
            </p>
            {state.shown.length === 0 ? (
                <EmptyResult
                    text="Kein Fall passt zu Suche und Filter."
                    onReset={state.reset}
                />
            ) : (
                <ul className="flex flex-col gap-3">
                    {state.shown.map((row) => (
                        <li key={row.id}>
                            <CaseEntry
                                row={row}
                                expanded={row.id === state.current?.id}
                                step={state.currentStep?.key ?? null}
                                onExpand={() => state.selectCase(row.id)}
                                onStep={
                                    canWrite
                                        ? (key) => state.selectStep(row.id, key)
                                        : null
                                }
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function CaseEntry({
    row,
    expanded,
    step,
    onExpand,
    onStep,
}: {
    row: BoardCase;
    expanded: boolean;
    step: StepKey | null;
    onExpand: () => void;
    onStep: ((key: StepKey) => void) | null;
}) {
    const panelId = `verlauf-${row.id}`;
    const main = row.steps.filter((s) => !isAppeal(s.key));
    const appeal = row.steps.filter((s) => isAppeal(s.key));

    return (
        <>
            <h3>
                <button
                    type="button"
                    aria-expanded={expanded}
                    aria-controls={expanded ? panelId : undefined}
                    onClick={onExpand}
                    className={cn(
                        'flex w-full cursor-pointer items-center gap-4 rounded-lg px-4 py-3 text-left',
                        FOCUS_RING,
                        expanded
                            ? 'bg-info-soft text-foreground'
                            : 'border border-border hover:bg-muted',
                    )}
                >
                    <Avatar name={row.display_name} size="lg" colored />
                    <span className="min-w-0 flex-1">
                        <span className="wrap-anywhere">
                            <span className="text-lg font-semibold">
                                {row.display_name}
                            </span>
                            {` · Klasse ${row.class}`}
                        </span>
                        {expanded ? null : (
                            <span className="block text-sm text-muted-foreground">
                                {row.status_label}
                            </span>
                        )}
                    </span>
                    {expanded ? null : (
                        <ChevronDown className="size-5 shrink-0" aria-hidden />
                    )}
                </button>
            </h3>
            {expanded ? (
                <div id={panelId} className="flex flex-col gap-4 pt-3">
                    <StepList
                        row={row}
                        steps={main}
                        selected={step}
                        onStep={onStep}
                    />
                    <AppealSteps
                        // geöffnet, sobald ein Rekurs erfasst ist
                        key={`${row.id}-${row.board.appeal_filed_on}`}
                        row={row}
                        steps={appeal}
                        selected={step}
                        onStep={onStep}
                    />
                    <dl className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-t border-border pt-4">
                        <dt className="font-semibold">Massgebende Abteilung</dt>
                        <dd
                            className={cn(
                                'wrap-anywhere',
                                row.placement === null
                                    ? 'text-muted-foreground'
                                    : 'font-semibold',
                            )}
                        >
                            {row.placement ?? 'Noch offen'}
                        </dd>
                    </dl>
                    <TextLink href={`/verwaltung/kinder/${row.id}`}>
                        Übertrittsformular öffnen
                    </TextLink>
                </div>
            ) : null}
        </>
    );
}

function AppealSteps({
    row,
    steps,
    selected,
    onStep,
}: {
    row: BoardCase;
    steps: BoardStep[];
    selected: StepKey | null;
    onStep: ((key: StepKey) => void) | null;
}) {
    const [open, setOpen] = useState(row.board.appeal_filed_on !== null);

    return (
        <details
            open={open}
            onToggle={(e) => setOpen(e.currentTarget.open)}
            className="group rounded-lg bg-muted"
        >
            <summary
                className={cn(
                    'flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-lg px-4 font-semibold [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <Scale className="size-5 shrink-0" aria-hidden />
                {row.board.appeal_filed_on === null
                    ? 'Rekurs (falls eingereicht)'
                    : 'Rekurs'}
                <ChevronDown
                    className="ml-auto size-5 shrink-0 transition-transform group-open:rotate-180"
                    aria-hidden
                />
            </summary>
            <div className="mx-1 mb-1 rounded-md bg-card p-1">
                <StepList
                    row={row}
                    steps={steps}
                    selected={selected}
                    onStep={onStep}
                />
            </div>
        </details>
    );
}

const MARKS: Record<
    BoardStep['state'],
    { icon: LucideIcon; className: string; text: string }
> = {
    done: { icon: CircleCheck, className: 'text-success', text: 'erledigt' },
    current: { icon: CircleDot, className: 'text-warning', text: 'offen' },
    upcoming: {
        icon: CircleDashed,
        className: 'text-muted-foreground',
        text: 'noch nicht erfasst',
    },
    skipped: {
        icon: CircleMinus,
        className: 'text-muted-foreground',
        text: 'nicht erfasst',
    },
};

function StepList({
    row,
    steps,
    selected,
    onStep,
}: {
    row: BoardCase;
    steps: BoardStep[];
    selected: StepKey | null;
    onStep: ((key: StepKey) => void) | null;
}) {
    return (
        <ol className="flex flex-col">
            {steps.map((step, index) => {
                const mark = MARKS[step.state];
                const detail = stepDetail(row, step);
                const planned = step.key === 'hearing' && row.hearing !== null;
                const content = (
                    <>
                        <mark.icon
                            className={cn(
                                'size-7 shrink-0 self-start rounded-full bg-card',
                                mark.className,
                            )}
                            aria-hidden
                        />
                        <span className="min-w-0 flex-1">
                            <span
                                className={cn(
                                    'block wrap-anywhere',
                                    step.state !== 'upcoming' &&
                                        step.state !== 'skipped' &&
                                        'font-semibold',
                                )}
                            >
                                {step.label}
                            </span>
                            {detail ? (
                                <span className="block text-sm wrap-anywhere">
                                    {detail}
                                </span>
                            ) : null}
                        </span>
                        {step.date !== null ? (
                            <span className="shrink-0 tabular-nums">
                                <span className="sr-only">{`${mark.text} am `}</span>
                                {formatDate(step.date)}
                            </span>
                        ) : step.state === 'current' ? (
                            <Badge variant="warning" colored>
                                {planned ? 'Geplant' : 'Offen'}
                            </Badge>
                        ) : step.state === 'skipped' ? (
                            <span className="shrink-0 text-sm text-muted-foreground">
                                {step.key === 'hearing' && row.hearing_absence
                                    ? 'Nicht durchgeführt'
                                    : 'Nicht erfasst'}
                            </span>
                        ) : (
                            <span className="sr-only">{mark.text}</span>
                        )}
                    </>
                );
                const line = cn(
                    'relative flex min-h-14 w-full items-center gap-4 rounded-lg px-3 py-3 text-left',
                    step.state === 'current' && 'bg-warning-soft',
                );

                return (
                    <li key={step.key} className="relative">
                        {index < steps.length - 1 ? (
                            // Verbindung zum nächsten Schritt, hinter den Zeichen
                            <span
                                aria-hidden
                                className={cn(
                                    'absolute top-9 -bottom-4 left-[1.5625rem] z-10 w-0.5 -translate-x-1/2',
                                    step.state === 'done'
                                        ? 'bg-success'
                                        : 'bg-border',
                                )}
                            />
                        ) : null}
                        {onStep !== null && step.open ? (
                            <button
                                type="button"
                                aria-current={
                                    selected === step.key ? 'true' : undefined
                                }
                                onClick={() => onStep(step.key)}
                                className={cn(
                                    line,
                                    'cursor-pointer',
                                    FOCUS_RING,
                                    step.state !== 'current' &&
                                        'hover:bg-muted',
                                    selected === step.key &&
                                        'ring-1 ring-primary-mark ring-inset',
                                )}
                            >
                                {content}
                            </button>
                        ) : (
                            <div className={line}>{content}</div>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

const STEP_ICONS: Record<StepKey, LucideIcon> = {
    referral: Landmark,
    hearing: CalendarCheck,
    decision: Gavel,
    notice: MailOpen,
    appeal: Scale,
    appeal_decision: Scale,
};

/** Titel über den Eingaben: planen, solange ein Termin möglich ist, sonst festhalten */
export const stepTitle = (row: BoardCase, key: StepKey) =>
    key === 'hearing' && row.hearing_open !== true
        ? 'Anhörung festhalten'
        : STEP_TITLES[key];

/** Bereich neben dem Verlauf mit den Eingaben des gewählten Schritts. */
export function StepPanel({
    row,
    step,
    onClose,
    children,
}: {
    row: BoardCase;
    step: BoardStep | null;
    onClose: () => void;
    children: ReactNode;
}) {
    const Icon = step === null ? CircleCheck : STEP_ICONS[step.key];

    return (
        <section
            aria-labelledby={STEP_HEADING}
            className={cn(
                CARD,
                'flex min-w-0 flex-col gap-5 p-4 sm:p-5 lg:sticky lg:top-20',
            )}
        >
            <div className="flex flex-col gap-1">
                <div className="flex items-center gap-3">
                    <Icon
                        className="size-8 shrink-0 text-primary-mark"
                        aria-hidden
                    />
                    <h2
                        id={STEP_HEADING}
                        tabIndex={-1}
                        className={cn(
                            'min-w-0 flex-1 scroll-mt-20 rounded-sm font-title text-2xl font-bold wrap-anywhere hyphens-auto',
                            FOCUS_RING,
                        )}
                    >
                        {step === null
                            ? row.current_step === null
                                ? 'Kein offener Schritt'
                                : 'Schritt wählen'
                            : stepTitle(row, step.key)}
                    </h2>
                    {step === null ? null : (
                        <button
                            type="button"
                            aria-label="Eingaben schliessen"
                            onClick={onClose}
                            className={cn(
                                'inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg hover:bg-muted',
                                FOCUS_RING,
                            )}
                        >
                            <X className="size-6" aria-hidden />
                        </button>
                    )}
                </div>
                <p className="wrap-anywhere">
                    {step?.key === 'hearing'
                        ? `Gespräch mit den Eltern von ${row.display_name}`
                        : `${row.display_name} · Klasse ${row.class}`}
                </p>
            </div>
            {step === null ? (
                <p>
                    Wählen Sie im Verlauf einen Schritt, um Angaben zu erfassen
                    oder zu ändern.
                    {row.board.decided_on !== null &&
                    row.board.appeal_filed_on === null
                        ? ' Geht ein Rekurs ein, öffnen Sie «Rekurs (falls eingereicht)».'
                        : ''}
                </p>
            ) : (
                children
            )}
        </section>
    );
}

/** Seite ohne Fälle */
export function NoCases() {
    return (
        <section
            aria-labelledby="keine-faelle"
            className={cn(
                CARD,
                'flex flex-col items-center gap-4 px-5 py-10 text-center',
            )}
        >
            <span className="inline-flex size-16 items-center justify-center rounded-full bg-secondary text-primary-mark">
                <Gavel className="size-8" aria-hidden />
            </span>
            <h2 id="keine-faelle" className="font-title text-3xl font-bold">
                Keine Fälle bei der Schulpflege
            </h2>
            <p className="max-w-xl text-balance">
                Hier erscheinen Kinder, deren Eltern dem Zuteilungsentscheid 2
                nicht zugestimmt haben.
            </p>
        </section>
    );
}
