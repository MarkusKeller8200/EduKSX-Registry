import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Field,
    Input,
    NativeSelect,
    Textarea,
    cn,
} from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import {
    Check,
    ChevronDown,
    CircleCheck,
    EyeOff,
    ListChecks,
    Pencil,
    Send,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    PORTAL_BUTTON,
    PortalIcon,
    PortalNote,
    PortalStatus,
} from '@/components/parent-portal';
import { FOCUS_RING } from '@/lib/focus';
import type {
    DetailArea,
    DetailChoices,
    DetailRow,
    DetailStatus,
} from '@/types/parent-details';
import { msg, useParentText } from '@/lib/parent-language';

const STATUS: Record<
    DetailStatus,
    { icon: LucideIcon; color: ValueColor; label: string }
> = {
    check: { icon: ListChecks, color: 'amber', label: msg('Zu prüfen') },
    confirmed: { icon: CircleCheck, color: 'emerald', label: msg('Bestätigt') },
    submitted: {
        icon: Send,
        color: 'sky',
        label: msg('Korrektur eingereicht'),
    },
    hidden: { icon: EyeOff, color: 'slate', label: msg('Nicht angezeigt') },
};

/** Gleicher Text aus jedem Grund: Er verrät nicht, warum die Angaben fehlen (Auflage 2214). */
export const HIDDEN_TEXT = msg(
    'Diese Angaben zeigt der Elternzugang nicht allen erziehungsberechtigten Personen. Bei Fragen wenden Sie sich bitte an das Sekretariat.',
);

/** Aufklappbarer Bereich der Seite «Angaben» (#841, U121): Titel und Stand immer sichtbar. */
export function DetailCard({
    title,
    icon,
    color,
    status,
    open,
    onToggle,
    children,
}: {
    title: string;
    icon: LucideIcon;
    color: ValueColor;
    status?: ReactNode;
    open: boolean;
    onToggle: () => void;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={`${id}-titel`}
            className="min-w-0 rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <h2 id={`${id}-titel`}>
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={`${id}-inhalt`}
                    onClick={onToggle}
                    className={cn(
                        'flex w-full cursor-pointer items-center gap-4 rounded-xl p-4 text-left hover:bg-muted/50 sm:px-6',
                        FOCUS_RING,
                    )}
                >
                    <PortalIcon icon={icon} color={color} />
                    <span className="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <span className="font-title text-xl font-bold wrap-anywhere hyphens-auto">
                            {title}
                        </span>
                        {status}
                    </span>
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-6 shrink-0 transition-transform',
                            open && 'rotate-180',
                        )}
                    />
                </button>
            </h2>
            <div
                id={`${id}-inhalt`}
                hidden={!open}
                className="border-t border-border p-4 sm:p-6"
            >
                <div className="flex flex-col gap-5">{children}</div>
            </div>
        </section>
    );
}

export function DetailStatusLabel({ status }: { status: DetailStatus }) {
    const { t } = useParentText();
    const { icon, color, label } = STATUS[status];

    return (
        <PortalStatus as="span" icon={icon} color={color}>
            {t(label)}
        </PortalStatus>
    );
}

/** Angaben eines Bereichs: lesen, bestätigen oder alle auf einmal korrigieren. */
export function DetailAreaContent({
    area,
    choices,
    onConfirmed,
    onEditing,
    children,
}: {
    area: DetailArea;
    choices: DetailChoices;
    onConfirmed: () => void;
    onEditing: (editing: boolean) => void;
    children?: ReactNode;
}) {
    const { t, ts } = useParentText();
    const [editing, setEditingState] = useState(false);
    const setEditing = (on: boolean) => {
        setEditingState(on);
        onEditing(on);
    };
    const [confirming, setConfirming] = useState(false);
    const correct = useRef<HTMLDivElement>(null);
    const [closed, setClosed] = useState(false);

    // «Abbrechen» verschwindet mit dem Formular: Fokus zurück auf «Korrigieren»
    useEffect(() => {
        if (closed) {
            correct.current
                ?.querySelector<HTMLButtonElement>('button[data-correct]')
                ?.focus();
            setClosed(false);
        }
    }, [closed]);

    if (area.status === 'hidden') {
        return <PortalNote>{t(HIDDEN_TEXT)}</PortalNote>;
    }
    if (editing) {
        return (
            <CorrectionForm
                area={area}
                choices={choices}
                onDone={() => setEditing(false)}
                onCancel={() => {
                    setEditing(false);
                    setClosed(true);
                }}
            />
        );
    }
    const rows = area.rows.filter((row) => row.type !== 'note' || row.pending);

    return (
        <>
            <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                {rows.map((row) => (
                    <DetailValue key={`${row.field}-${row.label}`} row={row} />
                ))}
            </dl>
            <div
                ref={correct}
                className="grid gap-3 sm:w-fit sm:auto-cols-fr sm:grid-flow-col"
            >
                {area.status === 'check' ? (
                    <Button
                        size="lg"
                        className={PORTAL_BUTTON}
                        icon={<Check className="size-5" aria-hidden />}
                        loading={confirming}
                        aria-label={t('Angaben stimmen: {0}', ts(area.title))}
                        onClick={() =>
                            router.post(
                                '/eltern/angaben/bestaetigen',
                                { area: area.key },
                                {
                                    preserveScroll: true,
                                    onStart: () => setConfirming(true),
                                    onSuccess: onConfirmed,
                                    onFinish: () => setConfirming(false),
                                },
                            )
                        }
                    >
                        {t('Angaben stimmen')}
                    </Button>
                ) : null}
                <Button
                    data-correct
                    size="lg"
                    variant="outline"
                    className={PORTAL_BUTTON}
                    icon={<Pencil className="size-5" aria-hidden />}
                    aria-label={t('Korrigieren: {0}', ts(area.title))}
                    onClick={() => setEditing(true)}
                >
                    {t('Korrigieren')}
                </Button>
            </div>
            {children}
        </>
    );
}

/** Feste Werte aus einer Liste; alles andere hat jemand eingetragen und bleibt, wie es ist. */
const fixed = ({ type, value }: DetailRow): boolean =>
    type === 'gender' ||
    type === 'relationship' ||
    ['Ja', 'Nein', 'Erfasst (hier nicht angezeigt)'].includes(value ?? '');

function DetailValue({ row }: { row: DetailRow }) {
    const { t, ts } = useParentText();
    return (
        <div className="flex min-w-0 flex-col">
            <dt className="text-sm text-muted-foreground">{ts(row.label)}</dt>
            {row.type === 'note' ? null : (
                <dd className="font-medium wrap-anywhere">
                    {(fixed(row) ? ts(row.value) : row.value) ??
                        t('Nicht erfasst')}
                </dd>
            )}
            {row.pending ? (
                <dd className="mt-1 rounded-md bg-info-soft px-2 py-1 text-sm wrap-anywhere text-foreground">
                    {row.reported === null
                        ? t('Gemeldet, die Schule prüft')
                        : t(
                              'Neu gemeldet: {0}',
                              fixed(row) ? ts(row.reported) : row.reported,
                          )}
                </dd>
            ) : null}
        </div>
    );
}

/** Eigene Angaben: Browser und Hilfsmittel dürfen sie ausfüllen (WCAG 1.3.5). */
const AUTOCOMPLETE: Record<string, string> = {
    last_name: 'family-name',
    first_name: 'given-name',
    email: 'email',
    mobile_phone: 'tel',
    street_address: 'street-address',
    postal_code: 'postal-code',
    locality: 'address-level2',
    born_on: 'bday',
};

function CorrectionForm({
    area,
    choices,
    onDone,
    onCancel,
}: {
    area: DetailArea;
    choices: DetailChoices;
    onDone: () => void;
    onCancel: () => void;
}) {
    const { t, ts } = useParentText();
    const rows = area.rows.filter((row) => row.correctable);
    const form = useForm<{ values: Record<string, string> }>({ values: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const element = useRef<HTMLFormElement>(null);
    const target = area.key === 'guardians' ? 'guardian' : 'student';

    useEffect(() => {
        element.current
            ?.querySelector<HTMLElement>('input, select, textarea')
            ?.focus();
    }, []);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ values }) => ({
            target,
            values:
                Object.keys(values).length === 0
                    ? { [rows[0].field]: '' }
                    : values,
        }));
        form.post('/eltern/angaben/korrektur', {
            preserveScroll: true,
            onSuccess: onDone,
            onError: () =>
                setTimeout(
                    () =>
                        element.current
                            ?.querySelector<HTMLElement>(
                                '[aria-invalid="true"]',
                            )
                            ?.focus(),
                    0,
                ),
        });
    };

    return (
        <form
            ref={element}
            onSubmit={submit}
            noValidate
            className="flex flex-col gap-5"
            aria-label={t('{0} korrigieren', ts(area.title))}
        >
            <p>
                {t(
                    'Füllen Sie nur aus, was nicht stimmt oder fehlt. Die Schule prüft Ihre Meldung. Bis dahin gilt die bisherige Angabe.',
                )}
            </p>
            <div className="flex flex-col divide-y divide-border">
                {rows.map((row) => (
                    <div
                        key={row.field}
                        className="grid gap-x-8 gap-y-2 py-4 first:pt-0 sm:grid-cols-2"
                    >
                        <div className="min-w-0">
                            {row.type === 'note' ? (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Freie Mitteilung an die Schule. Bitte keine Angaben zur Gesundheit.',
                                    )}
                                </p>
                            ) : (
                                <>
                                    <p className="text-sm text-muted-foreground">
                                        {t('{0} bisher', ts(row.label))}
                                    </p>
                                    <p className="font-medium wrap-anywhere">
                                        {(fixed(row)
                                            ? ts(row.value)
                                            : row.value) ?? t('Nicht erfasst')}
                                    </p>
                                </>
                            )}
                            {row.pending ? (
                                <p className="text-sm wrap-anywhere">
                                    {row.reported === null
                                        ? t('Schon gemeldet.')
                                        : t(
                                              'Schon gemeldet: {0}.',
                                              fixed(row)
                                                  ? ts(row.reported)
                                                  : row.reported,
                                          )}{' '}
                                    {t('Eine neue Meldung ersetzt sie.')}
                                </p>
                            ) : null}
                        </div>
                        <Field
                            label={
                                row.type === 'note'
                                    ? ts(row.label)
                                    : t('{0} neu', ts(row.label))
                            }
                            error={ts(errors[`values.${row.field}`])}
                            hint={
                                row.type === 'email' &&
                                target === 'guardian' &&
                                row.field === 'email'
                                    ? t(
                                          'Eine neue Adresse müssen Sie danach nochmals bestätigen.',
                                      )
                                    : undefined
                            }
                        >
                            <DetailInput
                                row={row}
                                choices={choices}
                                autoComplete={
                                    target === 'guardian'
                                        ? AUTOCOMPLETE[row.field]
                                        : 'off'
                                }
                                value={form.data.values[row.field] ?? ''}
                                onChange={(value) =>
                                    form.setData('values', {
                                        ...form.data.values,
                                        [row.field]: value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                ))}
            </div>
            {errors.report ? (
                <Alert variant="destructive" announce>
                    {ts(errors.report)}
                </Alert>
            ) : null}
            <div className="grid gap-3 sm:w-fit sm:auto-cols-fr sm:grid-flow-col">
                <Button
                    type="submit"
                    size="lg"
                    className={PORTAL_BUTTON}
                    loading={form.processing}
                >
                    {t('Korrektur senden')}
                </Button>
                <Button
                    type="button"
                    size="lg"
                    variant="outline"
                    className={PORTAL_BUTTON}
                    onClick={onCancel}
                >
                    {t('Abbrechen')}
                </Button>
            </div>
        </form>
    );
}

const TYPES: Partial<Record<DetailRow['type'], string>> = {
    tel: 'tel',
    email: 'email',
    birth: 'date',
    past: 'date',
};

/** Eingabe je Art; `Field` ergänzt id, Fehler und Hinweis. */
function DetailInput({
    row,
    choices,
    value,
    onChange,
    ...props
}: {
    row: DetailRow;
    choices: DetailChoices;
    value: string;
    onChange: (value: string) => void;
    autoComplete?: string;
}) {
    const { t, ts } = useParentText();
    const list = useId();
    const suggestions =
        row.type === 'country' || row.type === 'language'
            ? choices.suggestions?.[row.type]
            : undefined;
    if (row.type === 'note') {
        return (
            <Textarea
                {...props}
                value={value}
                rows={3}
                maxLength={300}
                onChange={(e) => onChange(e.target.value)}
            />
        );
    }
    if (row.type === 'gender' || row.type === 'relationship') {
        const options =
            row.type === 'gender'
                ? [
                      { value: 'female', label: msg('weiblich') },
                      { value: 'male', label: msg('männlich') },
                  ]
                : choices.relationships;

        return (
            <NativeSelect
                {...props}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">{t('Keine Änderung')}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {ts(option.label)}
                    </option>
                ))}
            </NativeSelect>
        );
    }

    return (
        <>
            <Input
                {...props}
                type={TYPES[row.type] ?? 'text'}
                inputMode={row.type === 'ahv' ? 'numeric' : undefined}
                placeholder={row.type === 'ahv' ? '756.…' : undefined}
                list={suggestions ? list : undefined}
                value={value}
                maxLength={254}
                onChange={(e) => onChange(e.target.value)}
            />
            {suggestions ? (
                <datalist id={list}>
                    {suggestions.map((name) => (
                        <option key={name} value={name} />
                    ))}
                </datalist>
            ) : null}
        </>
    );
}
