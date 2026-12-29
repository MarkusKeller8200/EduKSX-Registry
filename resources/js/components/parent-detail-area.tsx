import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Combobox,
    DatePicker,
    Field,
    FieldRow,
    Input,
    NativeSelect,
    Textarea,
    cn,
    parseDate,
} from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import {
    Check,
    ChevronDown,
    CircleCheck,
    EyeOff,
    House,
    Info,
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
import { MUNICIPALITY_LIMIT, searchMunicipalities } from '@/lib/municipalities';
import { formatNumber, numberState } from '@/lib/social-security-number';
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
    info: { icon: Info, color: 'slate', label: msg('Zur Information') },
    hidden: { icon: EyeOff, color: 'slate', label: msg('Nicht angezeigt') },
};

/** Gleicher Text aus jedem Grund: Er verrät nicht, warum die Angaben fehlen (Auflage 2214). */
export const HIDDEN_TEXT = msg(
    'Diese Angaben zeigt der Elternzugang nicht allen erziehungsberechtigten Personen, zum Beispiel wenn erfasste Adressen fehlen oder voneinander abweichen. Bei Fragen wenden Sie sich bitte an das Sekretariat.',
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

/** Hängen voneinander ab und stehen darum zusammen in einer Eingabe. */
const ORIGIN = ['nationality_code', 'place_of_origin', 'origin_country'];

/** Angaben eines Bereichs: lesen, bestätigen oder eine einzelne Angabe ändern. */
export function DetailAreaContent({
    area,
    choices,
    own,
    onConfirmed,
    onEditing,
    children,
}: {
    area: DetailArea;
    choices: DetailChoices;
    /** eigene Angaben der Person, für «Meine Adresse übernehmen» */
    own?: DetailArea;
    onConfirmed: () => void;
    onEditing: (editing: boolean) => void;
    children?: ReactNode;
}) {
    const { t, ts } = useParentText();
    const [editing, setEditing] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const list = useRef<HTMLDListElement>(null);
    const [closed, setClosed] = useState<string | null>(null);
    const edit = (field: string | null) => {
        setClosed(field === null ? editing : null);
        setEditing(field);
        onEditing(field !== null);
    };

    const [adopting, setAdopting] = useState(false);

    // Die Eingabe verschwindet beim Schliessen: Fokus zurück auf den Stift dieser Angabe
    useEffect(() => {
        if (closed) {
            list.current
                ?.querySelector<HTMLButtonElement>(`[data-edit="${closed}"]`)
                ?.focus();
            setClosed(null);
        }
    }, [closed]);

    if (area.status === 'hidden') {
        return <PortalNote>{t(HIDDEN_TEXT)}</PortalNote>;
    }
    // Heimatort und Herkunftsland folgen der Nationalität
    const rows = area.rows
        .filter((row) => !ORIGIN.includes(row.field) || row.field === ORIGIN[0])
        .flatMap((row) =>
            row.field === ORIGIN[0]
                ? ORIGIN.flatMap((field) =>
                      area.rows.filter((other) => other.field === field),
                  )
                : [row],
        );
    const origin = editing !== null && ORIGIN.includes(editing);

    const address = (from?: DetailArea) =>
        ['street_address', 'postal_code', 'locality'].map(
            (field) => from?.rows.find((row) => row.field === field) ?? null,
        );
    const mine = address(own).map((row) => row?.value ?? '');
    const child = address(area);
    const adoptable =
        area.key === 'contact' &&
        mine[0] !== '' &&
        child.every((row) => row !== null && !row.value && !row.pending);

    return (
        <>
            {adoptable && editing === null ? (
                <PortalNote>
                    <p>
                        {t('Für das Kind ist noch keine Adresse erfasst.')}{' '}
                        {t(
                            'Ihre Adresse: {0}',
                            `${mine[0]}, ${mine[1]} ${mine[2]}`,
                        )}
                    </p>
                    <Button
                        size="lg"
                        variant="outline"
                        className={cn(PORTAL_BUTTON, 'mt-3')}
                        loading={adopting}
                        icon={<House className="size-5" aria-hidden />}
                        onClick={() =>
                            router.post(
                                '/eltern/angaben/adresse',
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setAdopting(true),
                                    onFinish: () => setAdopting(false),
                                    // der Knopf verschwindet: weiter bei den Angaben
                                    onSuccess: () => list.current?.focus(),
                                },
                            )
                        }
                    >
                        {t('Meine Adresse übernehmen')}
                    </Button>
                </PortalNote>
            ) : null}
            <dl
                ref={list}
                tabIndex={-1}
                className="grid gap-x-8 sm:grid-cols-2"
            >
                {rows.map((row) =>
                    origin && ORIGIN.includes(row.field) ? (
                        row.field === ORIGIN[0] ? (
                            <OriginEditor
                                key="origin"
                                rows={rows.filter((r) =>
                                    ORIGIN.includes(r.field),
                                )}
                                choices={choices}
                                onClose={() => edit(null)}
                            />
                        ) : null
                    ) : editing !== null && row.field === editing ? (
                        <DetailEditor
                            key={row.field}
                            row={row}
                            choices={choices}
                            onClose={() => edit(null)}
                        />
                    ) : (
                        <DetailValue
                            key={`${row.field}-${row.label}`}
                            row={row}
                            onEdit={() => edit(row.field)}
                        />
                    ),
                )}
            </dl>
            {area.status === 'check' && editing === null && !adoptable ? (
                <Button
                    size="lg"
                    className={cn(PORTAL_BUTTON, 'sm:self-start')}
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
            {children}
        </>
    );
}

/** Feste Werte aus einer Liste; alles andere hat jemand eingetragen und bleibt, wie es ist. */
const fixed = ({ type, value }: DetailRow): boolean =>
    type === 'gender' ||
    type === 'relationship' ||
    type === 'authority' ||
    ['Ja', 'Nein', 'Erfasst (hier nicht angezeigt)'].includes(value ?? '');

function DetailValue({ row, onEdit }: { row: DetailRow; onEdit: () => void }) {
    const { t, ts } = useParentText();
    return (
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 border-b border-border py-2">
            <dt className="text-sm text-muted-foreground">{ts(row.label)}</dt>
            <dd className="font-medium wrap-anywhere">
                {row.type === 'note' ? (
                    <span className="font-normal text-muted-foreground">
                        {t('Freie Mitteilung an die Schule')}
                    </span>
                ) : (
                    ((fixed(row) ? ts(row.value) : row.value) ?? (
                        <>
                            <span aria-hidden>–</span>
                            <span className="sr-only">
                                {t('Nicht erfasst')}
                            </span>
                        </>
                    ))
                )}
            </dd>
            <dd className="col-start-2 row-span-2 row-start-1 flex size-11 items-center">
                {row.correctable ? (
                    <button
                        type="button"
                        data-edit={row.field}
                        aria-label={t('{0} ändern', ts(row.label))}
                        title={t('{0} ändern', ts(row.label))}
                        onClick={onEdit}
                        className={cn(
                            'text-primary-text grid size-11 cursor-pointer place-items-center rounded-lg border border-border hover:bg-muted',
                            FOCUS_RING,
                        )}
                    >
                        <Pencil className="size-5" aria-hidden />
                    </button>
                ) : null}
            </dd>
            {row.pending ? (
                <dd className="col-span-2 mt-1 rounded-md bg-info-soft px-2 py-1 text-sm wrap-anywhere text-foreground">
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

/** Heutiger Wert so, wie ihn das Eingabefeld braucht. */
function initial(row: DetailRow, choices: DetailChoices): string {
    const value = row.value ?? '';
    switch (row.type) {
        case 'ahv':
        case 'note':
            return '';
        case 'birth':
        case 'past':
            return parseDate(value) ?? '';
        case 'gender':
            return GENDERS.find(({ label }) => label === value)?.value ?? '';
        case 'authority':
            return (
                choices.authorities.find(({ label }) => label === value)
                    ?.value ?? ''
            );
        case 'relationship':
            return (
                choices.relationships.find(({ label }) => label === value)
                    ?.value ?? ''
            );
        default:
            return value;
    }
}

const GENDERS = [
    { value: 'female', label: msg('weiblich') },
    { value: 'male', label: msg('männlich') },
    { value: 'diverse', label: msg('divers') },
];

/** Rahmen der Eingabe für eine Angabe oder für die Angaben zur Herkunft. */
function EditorForm({
    label,
    target,
    values,
    onClose,
    children,
}: {
    label: string;
    target: DetailRow['target'];
    /** nur, was sich geändert hat */
    values: Record<string, string>;
    onClose: () => void;
    children: (errors: Record<string, string | undefined>) => ReactNode;
}) {
    const { t, ts } = useParentText();
    const form = useForm<{ values: Record<string, string> }>({ values: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const element = useRef<HTMLFormElement>(null);

    useEffect(() => {
        element.current
            ?.querySelector<HTMLElement>('input, select, textarea')
            ?.focus();
    }, []);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(() => ({ target, values }));
        form.post('/eltern/angaben/korrektur', {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <div className="my-2 min-w-0 rounded-lg border-2 border-primary bg-muted/40 p-4 sm:col-span-2">
            <dt className="sr-only">{label}</dt>
            <dd>
                <form
                    ref={element}
                    onSubmit={submit}
                    noValidate
                    aria-label={t('{0} ändern', label)}
                    className="flex flex-col gap-4"
                >
                    {children(errors)}
                    {(errors.values ?? errors.report) ? (
                        <Alert variant="destructive" announce>
                            {ts(errors.values ?? errors.report)}
                        </Alert>
                    ) : null}
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Die Schule prüft Ihre Meldung. Bis dahin gilt die bisherige Angabe.',
                        )}
                    </p>
                    <div className="grid gap-3 sm:w-fit sm:auto-cols-fr sm:grid-flow-col">
                        <Button
                            type="submit"
                            size="lg"
                            className={PORTAL_BUTTON}
                            loading={form.processing}
                        >
                            {t('Änderung senden')}
                        </Button>
                        <Button
                            type="button"
                            size="lg"
                            variant="outline"
                            className={PORTAL_BUTTON}
                            onClick={onClose}
                        >
                            {t('Abbrechen')}
                        </Button>
                    </div>
                </form>
            </dd>
        </div>
    );
}

function DetailEditor({
    row,
    choices,
    onClose,
}: {
    row: DetailRow;
    choices: DetailChoices;
    onClose: () => void;
}) {
    const { t, ts } = useParentText();
    const before = initial(row, choices);
    const [value, setValue] = useState(before);
    const state = row.type === 'ahv' ? numberState(value) : null;
    const problem =
        state === 'country'
            ? t('Die AHV-Nummer beginnt mit 756.')
            : state === 'check_digit'
              ? t(
                    'Die Prüfziffer stimmt nicht. Bitte vergleichen Sie die Nummer mit der Krankenkassenkarte.',
                )
              : undefined;
    const changed =
        value.trim() !== '' &&
        (value !== before || row.pending) &&
        (state === null || state === 'valid');

    return (
        <EditorForm
            label={ts(row.label)}
            target={row.target}
            values={changed ? { [row.field]: value } : {}}
            onClose={onClose}
        >
            {(errors) => (
                <Field
                    label={ts(row.label)}
                    className="sm:max-w-md"
                    error={problem ?? ts(errors[`values.${row.field}`])}
                    hint={
                        row.type === 'note'
                            ? t('Bitte keine Angaben zur Gesundheit.')
                            : row.target === 'guardian' && row.field === 'email'
                              ? t(
                                    'Eine neue Adresse müssen Sie danach nochmals bestätigen.',
                                )
                              : row.type === 'ahv'
                                ? state === 'valid'
                                    ? t('Die Prüfziffer stimmt.')
                                    : t(
                                          '13 Ziffern, sie stehen auf der Krankenkassenkarte.',
                                      )
                                : undefined
                    }
                >
                    <DetailInput
                        row={row}
                        choices={choices}
                        autoComplete={
                            row.target === 'guardian'
                                ? AUTOCOMPLETE[row.field]
                                : 'off'
                        }
                        value={value}
                        onChange={(next) =>
                            setValue(
                                row.type === 'ahv' ? formatNumber(next) : next,
                            )
                        }
                    />
                </Field>
            )}
        </EditorForm>
    );
}

const SWITZERLAND = 'Schweiz';

/** Häufigste Nationalitäten nach der Schweiz, in der Reihenfolge der Schule */
const FREQUENT = [
    'Deutschland',
    'Italien',
    'Portugal',
    'Spanien',
    'Österreich',
    'Frankreich',
    'Grossbritannien',
    'Türkei',
    'Serbien',
    'Eritrea',
];

const OTHER = 'other';

/** Nationalität, Heimatort und Herkunftsland: Das Land bestimmt, was es sonst noch braucht. */
function OriginEditor({
    rows,
    choices,
    onClose,
}: {
    rows: DetailRow[];
    choices: DetailChoices;
    onClose: () => void;
}) {
    const { t, ts } = useParentText();
    const current = (field: string) =>
        rows.find((row) => row.field === field)?.value ?? '';
    const [before] = useState(() => ORIGIN.map(current));
    const listed = (name: string) =>
        name === '' || name === SWITZERLAND || FREQUENT.includes(name);
    const [choice, setChoice] = useState(listed(before[0]) ? before[0] : OTHER);
    const [country, setCountry] = useState(before[0]);
    const [place, setPlace] = useState(before[1]);
    const [origin, setOrigin] = useState(before[2]);
    const swiss = country === SWITZERLAND;
    const pick = (name: string) => {
        setCountry(name);
        setPlace(name === SWITZERLAND ? '' : name);
        setOrigin(name === SWITZERLAND ? '' : name);
    };
    const countries = (choices.suggestions?.country ?? [])
        .toSorted((a, b) => a.localeCompare(b, 'de'))
        .map((name) => ({ value: name, label: ts(name) }));
    const values = Object.fromEntries(
        [country, place, origin].flatMap((value, index) =>
            value !== '' && (value !== before[index] || rows[index]?.pending)
                ? [[ORIGIN[index], value]]
                : [],
        ),
    );

    return (
        <EditorForm
            label={t('Nationalität und Heimatort')}
            target="student"
            // Schweiz ohne Heimatort wäre unvollständig, der frühere Heimatort bliebe stehen
            values={swiss && place === '' ? {} : values}
            onClose={onClose}
        >
            {(errors) => (
                <>
                    <FieldRow>
                        <Field
                            label={t('Nationalität')}
                            error={ts(errors[`values.${ORIGIN[0]}`])}
                        >
                            <NativeSelect
                                value={choice}
                                onChange={(e) => {
                                    setChoice(e.target.value);
                                    pick(
                                        e.target.value === OTHER
                                            ? ''
                                            : e.target.value,
                                    );
                                }}
                            >
                                {choice === '' ? (
                                    <option value="">
                                        {t('Bitte auswählen')}
                                    </option>
                                ) : null}
                                <option value={SWITZERLAND}>
                                    {ts(SWITZERLAND)}
                                </option>
                                {FREQUENT.map((name) => (
                                    <option key={name} value={name}>
                                        {ts(name)}
                                    </option>
                                ))}
                                <option value={OTHER}>{t('Weitere …')}</option>
                            </NativeSelect>
                        </Field>
                        {choice === OTHER ? (
                            <Field label={t('Weitere Nationalität')}>
                                <Combobox
                                    options={countries}
                                    value={country || null}
                                    placeholder={t('Land suchen')}
                                    limit={MUNICIPALITY_LIMIT}
                                    onChange={(name) => pick(name ?? '')}
                                />
                            </Field>
                        ) : null}
                    </FieldRow>
                    <FieldRow>
                        <Field
                            label={t('Heimatort')}
                            error={ts(errors[`values.${ORIGIN[1]}`])}
                            hint={
                                swiss
                                    ? t('PLZ oder erste Buchstaben eingeben')
                                    : country === ''
                                      ? undefined
                                      : t(
                                            'Ausserhalb der Schweiz gilt das Land.',
                                        )
                            }
                        >
                            {swiss ? (
                                <Combobox
                                    onSearch={searchMunicipalities}
                                    selected={
                                        place
                                            ? { value: place, label: place }
                                            : null
                                    }
                                    value={place || null}
                                    limit={MUNICIPALITY_LIMIT}
                                    placeholder={t('Gemeinde suchen')}
                                    emptyText={t('Keine Gemeinde gefunden')}
                                    onChange={(name) => setPlace(name ?? '')}
                                />
                            ) : (
                                <Input value={place} disabled readOnly />
                            )}
                        </Field>
                        <Field
                            label={t('Herkunftsland')}
                            error={ts(errors[`values.${ORIGIN[2]}`])}
                            hint={
                                swiss
                                    ? t('Braucht es bei der Schweiz nicht.')
                                    : undefined
                            }
                        >
                            {swiss ? (
                                <Input value="–" disabled readOnly />
                            ) : (
                                <Combobox
                                    options={countries}
                                    value={origin || null}
                                    placeholder={t('Land suchen')}
                                    limit={MUNICIPALITY_LIMIT}
                                    onChange={(name) => setOrigin(name ?? '')}
                                />
                            )}
                        </Field>
                    </FieldRow>
                </>
            )}
        </EditorForm>
    );
}

/** Datum mit Kalender; für das Kind öffnet er im üblichen Jahrgang statt im heutigen Monat. */
function BirthInput({
    value,
    onChange,
    month,
    ...props
}: {
    value: string;
    onChange: (value: string) => void;
    month?: string;
}) {
    const element = useRef<HTMLDivElement>(null);
    // DatePicker kennt keinen Startmonat: Jahr und Monat im geöffneten Kalender einstellen
    const start = () => {
        if (!month || value !== '') {
            return;
        }
        const [year, number] = month.split('-').map(Number);
        const set = (index: number, wanted: number) => {
            const select = element.current?.querySelectorAll<HTMLSelectElement>(
                '[role="dialog"] select',
            )[index];
            if (select && Number(select.value) !== wanted) {
                select.value = String(wanted);
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };
        setTimeout(() => {
            set(1, year);
            setTimeout(() => set(0, number), 0);
        }, 0);
    };

    return (
        <div
            ref={element}
            onClick={(event) => {
                if (
                    (event.target as HTMLElement).closest(
                        '[data-slot="date-picker-button"]',
                    )
                ) {
                    start();
                }
            }}
        >
            <DatePicker
                {...props}
                value={value || null}
                min={
                    month ? `${Number(month.slice(0, 4)) - 8}-01-01` : undefined
                }
                max={new Date().toISOString().slice(0, 10)}
                onChange={(next) => onChange(next ?? '')}
            />
        </div>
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
    if (row.type === 'birth' || row.type === 'past') {
        return (
            <BirthInput
                {...props}
                value={value}
                onChange={onChange}
                month={row.type === 'birth' ? choices.birthMonth : undefined}
            />
        );
    }
    if (
        row.type === 'gender' ||
        row.type === 'relationship' ||
        row.type === 'authority'
    ) {
        const options =
            row.type === 'gender'
                ? GENDERS
                : row.type === 'authority'
                  ? choices.authorities
                  : choices.relationships;

        return (
            <NativeSelect
                {...props}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                {value === '' ? (
                    <option value="">{t('Bitte auswählen')}</option>
                ) : null}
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
