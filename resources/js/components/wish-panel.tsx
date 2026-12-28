import { useForm } from '@inertiajs/react';
import { Button, Combobox, Field, Input, cn } from '@eduksx/ui';
import { CircleCheck, Info, X } from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import {
    ConflictAlert,
    WishHouseField,
    WishOriginFields,
    WishOutcomeFields,
    WishTeacherField,
    assignHint,
    wishDetail,
    wishOrigin,
} from '@/components/placement-wishes';
import type { Option } from '@/components/placement-wishes';
import { SaveButton } from '@/components/save-button';
import { WishKindIcon } from '@/components/wish-parts';
import { FOCUS_RING } from '@/lib/focus';
import type { WishEntry, WishOptions } from '@/types/wishes';

type PanelProps = {
    /** nach dem Speichern */
    onSaved: () => void;
    onClose: () => void;
    /** offene Eingaben: Die Seite fragt vor dem Wechsel nach */
    onDirty: (dirty: boolean) => void;
    /** Überschrift beim Öffnen fokussieren (nicht beim Laden der Seite) */
    focus: boolean;
};

/** Karte rechts neben der Liste: Titel mit Schliessen, Felder, Knöpfe */
function Panel({
    title,
    subject,
    dirty,
    processing,
    onSubmit,
    onClose,
    onDirty,
    focus,
    children,
}: Omit<PanelProps, 'onSaved'> & {
    title: string;
    subject?: ReactNode;
    dirty: boolean;
    processing: boolean;
    onSubmit: () => void;
    children: ReactNode;
}) {
    const id = useId();
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (!focus) {
            return;
        }
        // nach dem Schliessen der Rückfrage, die den Fokus sonst zurückholt
        const timer = window.setTimeout(() => heading.current?.focus(), 50);

        return () => window.clearTimeout(timer);
    }, [focus]);
    useEffect(() => {
        onDirty(dirty);

        return () => onDirty(false);
    }, [dirty, onDirty]);

    return (
        <section
            aria-labelledby={id}
            // bleibt neben einer langen Liste sichtbar
            className="min-w-0 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6 lg:sticky lg:top-16 lg:max-h-[calc(100dvh-7.5rem)] lg:overflow-y-auto"
        >
            <form
                noValidate
                className="flex flex-col gap-5"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    onSubmit();
                }}
            >
                <div className="flex min-h-10 items-center justify-between gap-3">
                    <div className="min-w-0">
                        <h2
                            id={id}
                            ref={heading}
                            tabIndex={-1}
                            className={cn(
                                'scroll-mt-20 rounded-sm font-title text-2xl font-bold',
                                FOCUS_RING,
                            )}
                        >
                            {title}
                        </h2>
                        {subject ? (
                            <p className="wrap-anywhere">{subject}</p>
                        ) : null}
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`${title} schliessen`}
                        disabled={processing}
                        onClick={onClose}
                    >
                        <X className="size-5" aria-hidden />
                    </Button>
                </div>
                {children}
                <ButtonRow className="ml-auto max-sm:w-full">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={onClose}
                    >
                        Abbrechen
                    </Button>
                    <SaveButton changed={dirty} loading={processing} />
                </ButtonRow>
            </form>
        </section>
    );
}

/** Wunsch erfassen oder ändern (`wish`) */
export function WishFormPanel({
    wish,
    options,
    onSaved,
    ...panel
}: PanelProps & { wish: WishEntry | null; options: WishOptions }) {
    const form = useForm({
        student_id: wish?.student_id ?? '',
        lock_version: wish?.lock_version ?? 0,
        kind: wish && !wish.legacy ? wish.kind : '',
        secondary_school_house_id: wish?.secondary_school_house_id ?? '',
        target_student_id: wish?.target_student_id ?? '',
        teacher_name: wish?.teacher_name ?? '',
        received_on: wish?.received_on ?? '',
        ...wishOrigin(wish),
    });
    const fromParents = wish?.from_parents ?? false;
    const [missingChild, setMissingChild] = useState(false);
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;

    const submit = () => {
        const done = { preserveScroll: true, onSuccess: onSaved };
        if (wish !== null) {
            form.put(`/verwaltung/wuensche/${wish.id}`, done);
        } else if (data.student_id === '') {
            setMissingChild(true);
        } else {
            form.post(`/verwaltung/kinder/${data.student_id}/wuensche`, done);
        }
    };

    return (
        <Panel
            {...panel}
            title={
                fromParents
                    ? 'Kind zuordnen'
                    : wish
                      ? 'Wunsch ändern'
                      : 'Wunsch erfassen'
            }
            subject={wish ? `${wish.student}, Klasse ${wish.class}` : null}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={submit}
        >
            <ConflictAlert errors={errors} />
            {wish === null ? (
                <Field
                    label="Kind"
                    required
                    error={
                        missingChild ? 'Bitte zuerst das Kind wählen.' : null
                    }
                >
                    <Combobox
                        options={options.students}
                        value={data.student_id || null}
                        placeholder="Kind suchen oder auswählen"
                        emptyText="Kein Kind gefunden"
                        onChange={(id) => {
                            setMissingChild(false);
                            setData((old) => ({
                                ...old,
                                student_id: id ?? '',
                                target_student_id:
                                    old.target_student_id === id
                                        ? ''
                                        : old.target_student_id,
                            }));
                        }}
                    />
                </Field>
            ) : null}
            {wish?.legacy ? (
                <InfoBox>
                    {`Bisheriger Freitext «${wishDetail(wish)}»: Beim Speichern ersetzt ihn die Auswahl.`}
                </InfoBox>
            ) : null}
            {fromParents && wish ? <InfoBox>{assignHint(wish)}</InfoBox> : null}
            <KindTiles
                kinds={
                    fromParents
                        ? options.kinds.filter((k) => k.value === wish?.kind)
                        : options.kinds
                }
                value={data.kind}
                error={errors.kind}
                onChange={(kind) => setData('kind', kind)}
            />
            {data.kind === 'school_house' ? (
                <WishHouseField
                    value={data.secondary_school_house_id}
                    houses={options.houses}
                    error={errors.secondary_school_house_id}
                    onChange={(v) => setData('secondary_school_house_id', v)}
                />
            ) : null}
            {data.kind === 'with_student' ||
            data.kind === 'not_with_student' ? (
                <Field
                    label="Zweites Kind"
                    required
                    error={errors.target_student_id}
                >
                    <Combobox
                        options={options.students.filter(
                            (s) => s.value !== data.student_id,
                        )}
                        value={data.target_student_id || null}
                        placeholder="Kind suchen oder auswählen"
                        emptyText="Kein Kind gefunden"
                        onChange={(id) =>
                            setData('target_student_id', id ?? '')
                        }
                    />
                </Field>
            ) : null}
            {data.kind === 'with_teacher' ? (
                <WishTeacherField
                    value={data.teacher_name}
                    teachers={options.teachers}
                    error={errors.teacher_name}
                    onChange={(v) => setData('teacher_name', v)}
                />
            ) : null}
            {fromParents ? null : (
                <>
                    <WishOriginFields
                        data={data}
                        kind={data.kind}
                        reasons={options.reasons}
                        errors={errors}
                        onChange={(key, value) => setData(key, value)}
                        idPrefix="wunsch"
                    />
                    <Field
                        label="Eingegangen am"
                        required={data.source === 'email'}
                        error={errors.received_on}
                    >
                        <Input
                            type="date"
                            value={data.received_on}
                            onChange={(e) =>
                                setData('received_on', e.target.value)
                            }
                        />
                    </Field>
                    <InfoBox>{options.content_hint}</InfoBox>
                </>
            )}
        </Panel>
    );
}

/** Ergebnis setzen, nur mit «Zuteilung lesen» */
export function WishOutcomePanel({
    wish,
    outcomes,
    onSaved,
    ...panel
}: PanelProps & { wish: WishEntry; outcomes: Option[] }) {
    const form = useForm({
        lock_version: wish.lock_version,
        outcome: wish.outcome,
        outcome_reason: wish.outcome_reason ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Panel
            {...panel}
            title="Ergebnis setzen"
            subject={`${wish.student}, Klasse ${wish.class}: ${wish.kind_label} – ${wishDetail(wish)}`}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={() =>
                form.put(`/verwaltung/wuensche/${wish.id}/ergebnis`, {
                    preserveScroll: true,
                    onSuccess: onSaved,
                })
            }
        >
            <ConflictAlert errors={errors} />
            <WishOutcomeFields
                outcome={form.data.outcome}
                reason={form.data.outcome_reason}
                outcomes={outcomes}
                errors={errors}
                onChange={(outcome, outcome_reason) =>
                    form.setData((old) => ({ ...old, outcome, outcome_reason }))
                }
            />
        </Panel>
    );
}

/** Art des Wunsches als Kacheln mit Symbol; die Auswahl zeigt Rahmen, Fläche und Häkchen. */
function KindTiles({
    kinds,
    value,
    error,
    onChange,
}: {
    kinds: Option[];
    value: string;
    error?: string;
    onChange: (kind: string) => void;
}) {
    const id = useId();

    return (
        <fieldset aria-describedby={error ? `${id}-fehler` : undefined}>
            <legend className="mb-2 text-sm font-medium">
                Art des Wunsches
            </legend>
            <div className="grid grid-cols-1 gap-3 min-[26rem]:grid-cols-2">
                {kinds.map((kind) => {
                    const checked = value === kind.value;

                    return (
                        <label
                            key={kind.value}
                            className={cn(
                                'relative flex min-h-16 cursor-pointer items-center gap-3 rounded-lg border px-4 py-3 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                                checked
                                    ? 'border-value-emerald-border bg-value-emerald-soft pr-9 font-semibold text-value-emerald-foreground'
                                    : 'border-input hover:bg-muted',
                            )}
                        >
                            <input
                                type="radio"
                                className="sr-only"
                                name={`${id}-art`}
                                value={kind.value}
                                checked={checked}
                                aria-invalid={error ? true : undefined}
                                onChange={() => onChange(kind.value)}
                            />
                            <WishKindIcon
                                kind={kind.value}
                                className="size-6 shrink-0 text-primary-mark"
                            />
                            <span className="min-w-0">{kind.label}</span>
                            {checked ? (
                                <CircleCheck
                                    className="absolute top-2 right-2 size-5"
                                    aria-hidden
                                />
                            ) : null}
                        </label>
                    );
                })}
            </div>
            {error ? (
                <p
                    id={`${id}-fehler`}
                    role="alert"
                    className="mt-2 text-sm text-destructive-foreground"
                >
                    {error}
                </p>
            ) : null}
        </fieldset>
    );
}

function InfoBox({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-3 rounded-lg bg-info-soft px-4 py-3 text-sm text-foreground">
            <Info className="mt-0.5 size-5 shrink-0 text-info" aria-hidden />
            <span className="min-w-0 wrap-anywhere">{children}</span>
        </p>
    );
}
