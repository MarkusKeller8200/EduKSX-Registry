import { cn } from '@eduksx/ui';
import {
    Check,
    ChevronDown,
    Circle,
    CircleAlert,
    CircleDashed,
    Clock,
    Hourglass,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { useId } from 'react';
import { FOCUS_RING } from '@/lib/focus';
import type { TimelineStatus } from '@/lib/workflow-timeline';

const EMERALD = {
    marker: 'border-value-emerald-foreground bg-value-emerald-soft text-value-emerald-foreground',
    text: 'text-value-emerald-foreground',
};
const SKY = {
    marker: 'border-value-sky-foreground bg-value-sky-soft text-value-sky-foreground',
    text: 'text-value-sky-foreground',
};
const ORANGE = {
    marker: 'border-value-orange-foreground bg-value-orange-soft text-value-orange-foreground',
    text: 'text-value-orange-foreground',
};
const ROSE = {
    marker: 'border-value-rose-foreground bg-value-rose-soft text-value-rose-foreground',
    text: 'text-value-rose-foreground',
};
const NEUTRAL = {
    marker: 'border-value-slate-foreground bg-card text-foreground',
    text: 'text-muted-foreground',
};

const TONES: Record<
    TimelineStatus,
    { icon: ReactNode; marker: string; text: string }
> = {
    done: { icon: <Check />, ...EMERALD },
    running: { icon: <Clock />, ...SKY },
    open: { icon: <Circle />, ...NEUTRAL },
    planned: { icon: <CircleDashed />, ...NEUTRAL },
    action: { icon: <CircleAlert />, ...ORANGE },
    due_soon: { icon: <Hourglass />, ...ORANGE },
    overdue: { icon: <TriangleAlert />, ...ROSE },
};

/** Eine Zeile der Zeitachse. Was die Person sehen darf, bestimmt allein der Server. */
export type TimelineItem = {
    key: string;
    number: number;
    label: string;
    /** Zuständigkeit oder Art, unter der Bezeichnung */
    office: ReactNode;
    /** Stand rechts als Symbol und Text; `null` = bevorstehend oder nur zur Information */
    state: { tone: TimelineStatus; label: string } | null;
    /** Termin rechts, neben dem Stand oder allein */
    date?: string | null;
    /** aktueller Schritt im Ablauf */
    current?: boolean;
    details: ReactNode;
};

/**
 * Aufklappbare Zeitachse des Übertritts (#901, #902), für Schulverwaltung Primar, Sekundarschule und Klassenlehrperson
 * gleich aufgebaut: Nummer, Schritt, Zuständigkeit und Stand; aufgeklappt Termine, Fortschritt und Einstieg. Immer
 * höchstens ein Schritt ist offen. Der Stand steht als Text mit Symbol, nie nur als Farbe.
 */
export function WorkflowTimeline({
    items,
    open,
    onOpen,
    label = 'Schritte des Ablaufs',
    itemName = 'Schritt',
    heading: Heading = 'h2',
}: {
    items: TimelineItem[];
    open: string | null;
    onOpen: (key: string | null) => void;
    label?: string;
    /** Wort vor der Nummer für Bildschirmleser */
    itemName?: string;
    /** h3, wenn die Zeitachse unter einem eigenen Titel steht */
    heading?: 'h2' | 'h3';
}) {
    const id = useId();

    return (
        <ol className="flex flex-col" aria-label={label}>
            {items.map((item, index) => {
                const expanded = open === item.key;
                const tone =
                    item.state === null ? null : TONES[item.state.tone];
                const panel = `${id}-${item.key}`;

                return (
                    <li
                        key={item.key}
                        aria-current={item.current ? 'step' : undefined}
                        className="relative flex gap-3 pb-3 last:pb-0 sm:gap-4"
                    >
                        {index < items.length - 1 ? (
                            <span
                                aria-hidden
                                className="absolute top-8 bottom-0 left-[1.0625rem] w-0.5 translate-y-3 bg-border"
                            />
                        ) : null}
                        <span
                            aria-hidden
                            className={cn(
                                'relative mt-3 flex size-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold tabular-nums',
                                expanded
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : (tone ?? NEUTRAL).marker,
                            )}
                        >
                            {item.number}
                        </span>
                        <div
                            className={cn(
                                'min-w-0 flex-1 rounded-xl border bg-card text-card-foreground',
                                expanded ? 'border-primary' : 'border-border',
                            )}
                        >
                            <Heading>
                                <button
                                    type="button"
                                    id={`schritt-${item.key}`}
                                    aria-expanded={expanded}
                                    aria-controls={panel}
                                    onClick={() =>
                                        onOpen(expanded ? null : item.key)
                                    }
                                    className={cn(
                                        'flex w-full cursor-pointer items-center gap-3 px-4 py-3 text-left',
                                        FOCUS_RING,
                                        'rounded-xl',
                                    )}
                                >
                                    <span className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-6 gap-y-1">
                                        <span className="flex min-w-0 flex-col">
                                            <span className="font-semibold wrap-anywhere hyphens-auto">
                                                <span className="sr-only">
                                                    {itemName} {item.number}
                                                    :{' '}
                                                </span>
                                                {item.label}
                                            </span>
                                            <span className="text-sm text-muted-foreground">
                                                {item.office}
                                            </span>
                                        </span>{' '}
                                        <span className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                            {item.date ? (
                                                <span className="tabular-nums">
                                                    {item.date}
                                                </span>
                                            ) : null}
                                            {item.state !== null &&
                                            tone !== null ? (
                                                <span
                                                    className={cn(
                                                        'flex items-center gap-2 font-medium [&_svg]:size-4 [&_svg]:shrink-0',
                                                        tone.text,
                                                    )}
                                                >
                                                    <span aria-hidden>
                                                        {tone.icon}
                                                    </span>
                                                    {item.state.label}
                                                </span>
                                            ) : null}
                                        </span>
                                    </span>
                                    <ChevronDown
                                        aria-hidden
                                        className={cn(
                                            'size-5 shrink-0 transition-transform motion-reduce:transition-none',
                                            expanded && 'rotate-180',
                                        )}
                                    />
                                </button>
                            </Heading>
                            <div
                                id={panel}
                                hidden={!expanded}
                                className="px-4 pb-4"
                            >
                                <div className="flex flex-col gap-3 text-sm">
                                    {item.details}
                                </div>
                            </div>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

/** Termine und Angaben des aufgeklappten Schritts, eine Zeile je Eintrag. */
export function TimelineFacts({
    facts,
}: {
    facts: { key: string; label: string; value: ReactNode }[];
}) {
    return (
        <dl className="divide-y divide-border border-y border-border">
            {facts.map(({ key, label, value }) => (
                <div
                    key={key}
                    className="grid gap-x-6 py-2 sm:grid-cols-[3fr_2fr]"
                >
                    <dt>{label}</dt>
                    <dd className="font-medium tabular-nums">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
