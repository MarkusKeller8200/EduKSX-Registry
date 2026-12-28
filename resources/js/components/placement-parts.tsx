import { DOCUMENT_PATH } from '@/lib/document-path';
import { NativeSelect, cn } from '@eduksx/ui';
import {
    Check,
    Circle,
    Hourglass,
    Lock,
    PencilLine,
    X,
} from '@eduksx/ui/lucide';
import type { KeyboardEvent, ReactNode } from 'react';
import { StateBadge, type StateTone } from '@/components/state-badge';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import type {
    PlacementChoice,
    PlacementModel,
    PlacementState,
    PlacementStudent,
} from '@/types/placement';
import { formatDate } from '@/types/shared';

export const PLACEMENT_STATES: Record<
    PlacementState,
    { label: string; tone: StateTone; icon: ReactNode }
> = {
    open: { label: 'Offen', tone: 'gray', icon: <Circle /> },
    provisional: {
        label: 'Provisorisch',
        tone: 'blue',
        icon: <PencilLine />,
    },
    decided: { label: 'ZE1 erfasst', tone: 'green', icon: <Check /> },
    second_required: {
        label: 'ZE2 erforderlich',
        tone: 'orange',
        icon: <Hourglass />,
    },
    second_decided: { label: 'ZE2 erfasst', tone: 'green', icon: <Check /> },
    completed: { label: 'Abgeschlossen', tone: 'gray', icon: <Lock /> },
};

type RowProps = {
    student: PlacementStudent;
    model: PlacementModel;
    onChange: (part: Partial<PlacementChoice>) => void;
};

/** Behälter der Zeilen und Gruppe der Abteilungen je Kind; die Pfeiltasten springen von Gruppe zu Gruppe. */
export const ROWS_ATTRIBUTE = { 'data-placement-rows': '' };
/** Fokus nie unter dem stehenden Tabellenkopf oder der Fusszeile (WCAG 2.4.7) */
export const ROWS_CLASS =
    '[&_:is(a,button,input,select)]:scroll-mt-28 [&_:is(a,button,input,select)]:scroll-mb-16';
export const GROUP_ATTRIBUTE = { 'data-placement-group': '' };

/**
 * Tasten in der Auswahl der Abteilung: A, B, C wählen, Entf leert, Pfeil auf/ab geht zum nächsten Kind. Sie gelten nur,
 * solange der Fokus in der Auswahl steht (WCAG 2.1.4).
 */
export function placementKeys(
    event: KeyboardEvent<HTMLElement>,
    { model, onChange }: Omit<RowProps, 'student'>,
): void {
    if (event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }
    const target = event.target as HTMLElement;
    const { key } = event;
    const division = model.divisions.find(
        (d) => d.value.toLowerCase() === key.toLowerCase(),
    );
    if (division) {
        event.preventDefault();
        onChange({ division: division.value });
        optionOf(target.closest('[data-placement-group]'), division.value);
    } else if (key === 'Delete' || key === 'Backspace') {
        event.preventDefault();
        onChange({ division: '' });
    } else if (key === 'ArrowDown' || key === 'ArrowUp') {
        event.preventDefault();
        const groups = [
            ...(target
                .closest('[data-placement-rows]')
                ?.querySelectorAll('[data-placement-group]') ?? []),
        ].filter((group) => group.querySelector('[data-division]:enabled'));
        const at = groups.indexOf(
            target.closest('[data-placement-group]') as Element,
        );
        optionOf(
            groups[at + (key === 'ArrowDown' ? 1 : -1)],
            target.dataset.division,
        );
    }
}

function optionOf(
    group: Element | null | undefined,
    division: string | undefined,
): void {
    group?.querySelector<HTMLElement>(`[data-division="${division}"]`)?.focus();
}

/** Abteilung als zusammenhängende Schaltflächen; Pfeil links/rechts bewegt nur den Fokus, damit nichts ungewollt speichert. */
export function DivisionButtons({
    student,
    model,
    onChange,
    className,
}: RowProps & { className?: string }) {
    const { divisions } = model;
    const chosen = divisions.findIndex((d) => d.value === student.division);

    return (
        <div
            role="radiogroup"
            aria-label={`Abteilung ${student.name}`}
            aria-disabled={!student.editable}
            {...GROUP_ATTRIBUTE}
            onKeyDown={(event) => {
                const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
                if (step) {
                    event.preventDefault();
                    const at = divisions.findIndex(
                        (d) =>
                            d.value ===
                            (event.target as HTMLElement).dataset.division,
                    );
                    optionOf(event.currentTarget, divisions[at + step]?.value);
                } else {
                    placementKeys(event, { model, onChange });
                }
            }}
            className={cn(
                'grid auto-cols-fr grid-flow-col divide-x divide-input rounded-md border border-input',
                className,
            )}
        >
            {divisions.map((d, i) => {
                const checked = i === chosen;

                return (
                    <button
                        key={d.value}
                        type="button"
                        role="radio"
                        aria-checked={checked}
                        disabled={!student.editable}
                        tabIndex={i === Math.max(chosen, 0) ? 0 : -1}
                        data-division={d.value}
                        onClick={() => onChange({ division: d.value })}
                        className={cn(
                            'flex min-h-11 items-center justify-center gap-1.5 px-3 text-sm font-semibold first:rounded-l-[calc(var(--radius-md)-1px)] last:rounded-r-[calc(var(--radius-md)-1px)] focus-visible:relative focus-visible:z-1 md:min-h-9',
                            FOCUS_RING,
                            'rounded-none',
                            student.editable
                                ? checked
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-muted'
                                : checked
                                  ? 'bg-muted text-foreground'
                                  : 'bg-card font-normal text-muted-foreground',
                        )}
                    >
                        {d.label}
                        {checked ? (
                            student.editable ? (
                                <Check className="size-4" aria-hidden />
                            ) : (
                                <Lock className="size-4" aria-hidden />
                            )
                        ) : null}
                    </button>
                );
            })}
        </div>
    );
}

/** Stufe eines Niveaufachs; gesperrt als Text. */
export function LevelSelect({
    student,
    model,
    subject,
    onChange,
}: RowProps & { subject: PlacementModel['subjects'][number] }) {
    const level = student.levels[subject.value] ?? '';

    if (!student.editable) {
        return level === '' ? '–' : level;
    }

    return (
        <NativeSelect
            aria-label={`Stufe ${subject.label}, ${student.name}`}
            value={level}
            onChange={(e) =>
                onChange({
                    levels: {
                        ...student.levels,
                        [subject.value]: e.target.value,
                    },
                })
            }
        >
            <option value="">–</option>
            {model.levels.map((l) => (
                <option key={l.value} value={l.value}>
                    {l.label}
                </option>
            ))}
        </NativeSelect>
    );
}

export function PlacementBadge({ student }: { student: PlacementStudent }) {
    const { label, tone, icon } = PLACEMENT_STATES[student.state];

    return (
        <StateBadge tone={tone} icon={icon}>
            {label}
        </StateBadge>
    );
}

/** Auswahl eines Kindes leeren; ohne Auswahl bleibt der Platz frei. */
export function ClearButton({ student, onChange }: Omit<RowProps, 'model'>) {
    const filled =
        student.division !== '' ||
        Object.values(student.levels).some((level) => level !== '');

    return (
        <button
            type="button"
            title="Auswahl leeren"
            aria-label={`Auswahl leeren, ${student.name}`}
            onClick={(event) => {
                onChange({ division: '', levels: {} });
                // der Knopf verschwindet: Fokus zur Auswahl desselben Kindes
                event.currentTarget
                    .closest('tr, li')
                    ?.querySelector<HTMLElement>('[data-division]')
                    ?.focus();
            }}
            className={cn(
                'inline-flex size-11 shrink-0 items-center justify-center text-muted-foreground hover:bg-muted hover:text-foreground md:size-9',
                FOCUS_RING,
                !(student.editable && filled) && 'invisible',
            )}
        >
            <X className="size-4" aria-hidden />
        </button>
    );
}

export function ChildName({
    student,
    error,
}: {
    student: PlacementStudent;
    error: string | undefined;
}) {
    const locked =
        !student.editable &&
        (student.state === 'open' || student.state === 'provisional');

    return (
        <span className="flex flex-col">
            <span className="font-semibold wrap-anywhere">
                {student.name}
                {student.born_on ? `, ${formatDate(student.born_on)}` : ''}
            </span>
            {locked ? (
                <span className="text-sm text-muted-foreground">
                    Nur noch lesbar
                </span>
            ) : null}
            {error ? (
                <span role="alert" className="text-sm text-destructive">
                    {error}
                </span>
            ) : null}
        </span>
    );
}

/** Zum Gesprächsformular: bei «ZE2 erforderlich» direkt in den Schritt ZE2. */
export function TalkLink({ student }: { student: PlacementStudent }) {
    const second =
        student.state === 'second_required' ||
        student.state === 'second_decided';

    return (
        <TextLink
            href={`/uebertritt/kinder/${student.id}#schritt=${second ? DOCUMENT_PATH.ze2 : DOCUMENT_PATH.ze1}`}
        >
            Zum Gespräch
            <span className="sr-only">, {student.name}</span>
        </TextLink>
    );
}
