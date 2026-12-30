import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Checkbox, NativeSelect } from '@eduksx/ui';
import { useState } from 'react';
import { useBackGuard } from '@/hooks/use-back-guard';
import type { ReactNode } from 'react';
import { InputWindow } from '@/components/input-window';
import { SLOTS_URL } from '@/components/slot-edit-sheet';
import { SlotBadge } from '@/components/slot-look';
import { clock } from '@/lib/day-time';
import { weekday } from '@/lib/schedule-items';
import { problemsOf } from '@/lib/slot-plan';
import type { Problem, SlotContext, Span } from '@/lib/slot-plan';
import { formatDate } from '@/types/shared';

/** Höchstzahl in einem Schritt (ConversationSlots::MAX_STARTS) */
const MAX_STARTS = 60;

/** Zusätzliche Pause nach einem Gespräch der Serie */
export type Breaks = {
    /** nur an diesem Tag wählbar, gilt für alle Tage der Serie */
    date: string;
    values: Record<number, number>;
    onChange: (index: number, minutes: number | null) => void;
};

const BREAK_MINUTES = [5, 10, 15, 20, 30, 45, 60, 90];

const windows = (count: number) =>
    count === 1 ? '1 Fenster' : `${count} Fenster`;

/**
 * Mehrere Terminfenster entwerfen (#680): links die Angaben, rechts sofort die Vorschau. Fenster mit einer Kollision sind abgewählt;
 * überschneidende lassen sich nicht anlegen, bei den übrigen entscheidet die Lehrperson. Angelegt wird erst auf Knopfdruck,
 * freigegeben nur, was hier entsteht (Auflage 1851).
 */
export function SlotDraftSheet({
    title,
    description,
    spans,
    place,
    context,
    breaks,
    emptyText,
    note,
    changed,
    onClose,
    children,
}: {
    title: string;
    description: string;
    /** entworfene Fenster, nach Tag und Zeit geordnet, alle gleich lang */
    spans: Span[];
    place: string;
    context: SlotContext;
    breaks?: Breaks;
    emptyText: string;
    /** Hinweis über der Vorschau */
    note?: ReactNode;
    /** Angaben links geändert: vor dem Schliessen nachfragen */
    changed: boolean;
    onClose: () => void;
    /** Angaben links */
    children: ReactNode;
}) {
    const [choice, setChoice] = useState<Record<string, boolean>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<'create' | 'release' | null>(null);

    const rows = spans.map((span) => {
        const problems = problemsOf(span, context);
        const key = `${span.date} ${span.start}`;

        return {
            span,
            key,
            problems,
            chosen:
                !problems.some((p) => p.blocking) &&
                (choice[key] ?? problems.length === 0),
        };
    });
    const chosen = rows.filter((row) => row.chosen);
    const days = [...new Set(spans.map((span) => span.date))];
    const tooMany = chosen.length > MAX_STARTS;

    const submit = (release: boolean) =>
        router.post(
            SLOTS_URL,
            {
                starts: chosen.map(({ span }) => ({
                    date: span.date,
                    time: clock(span.start),
                })),
                duration: chosen[0].span.duration,
                place,
                release,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(release ? 'release' : 'create'),
                onFinish: () => setBusy(null),
                onError: setErrors,
                onSuccess: onClose,
            },
        );
    /** Rückfrage offen; `go` geht nach dem Verwerfen weiter, bei der Zurück-Taste */
    const [discard, setDiscard] = useState<{ go?: () => void } | null>(null);
    const dirty = changed || Object.keys(choice).length > 0;
    useBackGuard(dirty, (go) => setDiscard({ go }));
    const close = () => {
        if (busy !== null) {
            return;
        }
        if (dirty) {
            setDiscard({});
        } else {
            onClose();
        }
    };
    const disabled = chosen.length === 0 || tooMany || busy !== null;

    return (
        <>
            <InputWindow
                open
                onOpenChange={(next) => (next ? undefined : close())}
                title={title}
                description={description}
                size="lg"
                className="w-[64rem]! max-w-full! lg:max-w-[calc(100%-2rem)]!"
                footer={
                    <>
                        <Button
                            variant="outline"
                            disabled={busy !== null}
                            onClick={close}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            variant="outline"
                            loading={busy === 'create'}
                            disabled={disabled}
                            onClick={() => submit(false)}
                        >
                            {windows(chosen.length)} anlegen
                        </Button>
                        <Button
                            loading={busy === 'release'}
                            disabled={disabled}
                            onClick={() => submit(true)}
                        >
                            Anlegen und freigeben
                        </Button>
                    </>
                }
            >
                <div className="grid gap-6 lg:grid-cols-[5fr_6fr]">
                    <div className="flex min-w-0 flex-col gap-5">
                        {children}
                    </div>
                    <section
                        aria-label="Vorschau"
                        className="flex min-w-0 flex-col gap-3 rounded-xl border border-border bg-muted/50 p-4"
                    >
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 className="font-title text-lg font-bold">
                                Vorschau
                            </h3>
                            <p role="status" className="text-sm font-semibold">
                                {chosen.length === spans.length
                                    ? windows(chosen.length)
                                    : `${chosen.length} von ${spans.length} Fenstern gewählt`}
                            </p>
                        </div>
                        {Object.values(errors).map((message) => (
                            <Alert key={message} variant="destructive" announce>
                                {message}
                            </Alert>
                        ))}
                        {tooMany ? (
                            <Alert variant="warning">
                                In einem Schritt lassen sich höchstens{' '}
                                {MAX_STARTS} Fenster anlegen.
                            </Alert>
                        ) : null}
                        {note}
                        {spans.length === 0 ? (
                            <p className="text-sm">{emptyText}</p>
                        ) : null}
                        {days.map((date) => (
                            <section
                                key={date}
                                className="flex flex-col gap-1.5"
                            >
                                <h4 className="text-sm font-semibold">
                                    {weekday(date)}, {formatDate(date)}
                                </h4>
                                <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                                    {rows
                                        .filter((row) => row.span.date === date)
                                        .map((row, index, all) => (
                                            <DraftRow
                                                key={row.key}
                                                span={row.span}
                                                problems={row.problems}
                                                chosen={row.chosen}
                                                onChoose={(value) =>
                                                    setChoice({
                                                        ...choice,
                                                        [row.key]: value,
                                                    })
                                                }
                                                breakAfter={
                                                    breaks?.date === date &&
                                                    index < all.length - 1 ? (
                                                        <BreakSelect
                                                            value={
                                                                breaks.values[
                                                                    index
                                                                ]
                                                            }
                                                            label={`Pause nach ${clock(row.span.start + row.span.duration)} Uhr`}
                                                            onChange={(
                                                                minutes,
                                                            ) =>
                                                                breaks.onChange(
                                                                    index,
                                                                    minutes,
                                                                )
                                                            }
                                                        />
                                                    ) : null
                                                }
                                            />
                                        ))}
                                </ul>
                            </section>
                        ))}
                    </section>
                </div>
            </InputWindow>
            <AlertDialog
                open={discard !== null}
                onOpenChange={(next) => (next ? undefined : setDiscard(null))}
                title="Eingaben verwerfen?"
                description="Es ist noch kein Fenster angelegt."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    onClose();
                    discard?.go?.();
                }}
            />
        </>
    );
}

function DraftRow({
    span,
    problems,
    chosen,
    onChoose,
    breakAfter,
}: {
    span: Span;
    problems: Problem[];
    chosen: boolean;
    onChoose: (value: boolean) => void;
    breakAfter: ReactNode;
}) {
    return (
        <li className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 px-3 py-1.5">
            <Checkbox
                className="tabular-nums"
                label={`${clock(span.start)} bis ${clock(span.start + span.duration)}`}
                checked={chosen}
                disabled={problems.some((p) => p.blocking)}
                onChange={(e) => onChoose(e.target.checked)}
            />
            {problems.map((problem) => (
                <SlotBadge key={problem.text} look="conflict">
                    {problem.text}
                </SlotBadge>
            ))}
            {breakAfter ? <span className="ml-auto">{breakAfter}</span> : null}
        </li>
    );
}

function BreakSelect({
    value,
    label,
    onChange,
}: {
    value: number | undefined;
    label: string;
    onChange: (minutes: number | null) => void;
}) {
    return (
        <NativeSelect
            aria-label={label}
            className="w-auto"
            value={value === undefined ? '' : String(value)}
            onChange={(e) =>
                onChange(e.target.value === '' ? null : Number(e.target.value))
            }
        >
            <option value="">Pause wie üblich</option>
            {BREAK_MINUTES.map((minutes) => (
                <option key={minutes} value={minutes}>
                    {minutes} Min. Pause danach
                </option>
            ))}
        </NativeSelect>
    );
}
