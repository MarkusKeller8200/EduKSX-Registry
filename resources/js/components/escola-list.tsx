import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Field,
    FieldError,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import {
    ArrowRight,
    Check,
    Download,
    School,
    ShieldCheck,
    Upload,
} from '@eduksx/ui/lucide';
import { useState, type FormEvent, type ReactNode } from 'react';
import type { EscolaState } from '@/components/escola-login';
import { WizardCard } from '@/components/import-wizard';
import { postFile } from '@/lib/post-pdf';
import { ensureStepUp } from '@/lib/step-up';

export type EscolaListState = EscolaState & {
    /** Testbetrieb mit erfundenen Kindern */
    test: boolean;
    /** Anfang aller Adressen, z. B. `${url}/anmelden` */
    url: string;
    /** Die Schule führt die AHV-Nummer (#1081) */
    social_security_number: boolean;
    classes:
        | {
              id: number;
              name: string;
              school: string;
              teacher: string;
              mixed: boolean;
              students: number;
          }[]
        | null;
};

export type ListSource = 'datei' | 'escola';

/** Auswahl zwischen Datei und Escola (#896). */
export function SourceChoice({
    value,
    onChange,
    disabled,
}: {
    value: ListSource;
    onChange: (source: ListSource) => void;
    disabled: boolean;
}) {
    const options = [
        {
            id: 'datei',
            icon: Upload,
            title: 'Datei hochladen',
            text: 'Excel oder CSV von deinem Computer',
        },
        {
            id: 'escola',
            icon: School,
            title: 'Aus Escola laden',
            text: 'Mit deinem Escola-Konto der Primarschule',
        },
    ] as const;

    return (
        <fieldset disabled={disabled}>
            <legend className="mb-2 text-sm font-medium">
                Woher kommt die Klassenliste?
            </legend>
            <div className="grid gap-3 sm:grid-cols-2">
                {options.map(({ id, icon: Icon, title, text }) => (
                    <label
                        key={id}
                        className={cn(
                            'flex cursor-pointer items-center gap-4 rounded-lg border p-4 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring',
                            value === id
                                ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                : 'border-border',
                        )}
                    >
                        <input
                            type="radio"
                            name="quelle"
                            value={id}
                            checked={value === id}
                            onChange={() => onChange(id)}
                            className="size-4 shrink-0 accent-primary"
                        />
                        <span
                            aria-hidden
                            className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-muted text-link"
                        >
                            <Icon className="size-6" />
                        </span>
                        <span>
                            <span className="block font-semibold">{title}</span>
                            <span className="block text-sm text-muted-foreground">
                                {text}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

const LOADED = [
    'Name, Vorname, Geburtsdatum, Geschlecht',
    'Adresse, Nationalität, Erstsprache',
    'Schulhaus, Klasse, Klassenlehrperson',
    'Erziehungsberechtigte mit E-Mail und Telefon',
    'Notfallkontakte',
];

const NOT_LOADED = [
    'Kinder anderer Stufen',
    'Personen ohne bestätigtes Sorgerecht',
    'Zeugnisse, Absenzen und Dokumente',
];

/** Seitenkarte: was aus Escola kommt und was nicht. */
export function EscolaListScope({
    socialSecurityNumber,
}: {
    socialSecurityNumber: boolean;
}) {
    return (
        <WizardCard number={2} title="Was geladen wird">
            <ul className="flex flex-col gap-2 text-sm">
                {[
                    ...LOADED,
                    ...(socialSecurityNumber ? ['AHV-Nummer (abwählbar)'] : []),
                    'ISR, Gesundheit, Ernährung, Konfession, Bemerkungen (nur wenn du sie wählst)',
                ].map((text) => (
                    <li key={text} className="flex gap-2">
                        <Check
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0 text-success"
                        />
                        {text}
                    </li>
                ))}
            </ul>
            <div className="flex flex-col gap-2 border-t border-border pt-5">
                <h3 className="font-semibold">Wird nicht geladen</h3>
                <ul className="list-disc space-y-1 pl-5 text-sm marker:text-link">
                    {NOT_LOADED.map((text) => (
                        <li key={text}>{text}</li>
                    ))}
                </ul>
            </div>
            <p className="border-t border-border pt-5 text-sm text-muted-foreground">
                In Escola wird nichts geändert. Gehst du weiter zur
                Spaltenzuordnung, meldet die Registry dich dort ab, sonst nach
                15 Minuten.
            </p>
        </WizardCard>
    );
}

const options = { preserveScroll: true, preserveState: true } as const;

/** Passwort und Code nach jeder Antwort leeren, ausser der zweite Faktor der Registry ist nochmals nötig (423, #584). */
const clearAfter = (clear: () => void) => ({
    ...options,
    onSuccess: clear,
    onError: clear,
    onHttpException: ({ status }: { status: number }) => {
        if (status !== 423) {
            clear();
        }
    },
});

/** Schritt 1 des Imports aus Escola: anmelden, Code, Klassen wählen (#896). */
export function EscolaList({
    escola,
    intro,
}: {
    escola: EscolaListState;
    /** Schulgemeinde und Auswahl der Quelle, gleich in allen Zuständen */
    intro: ReactNode;
}) {
    // hier, weil die Klassenauswahl verschwindet, wenn die Anmeldung bei Escola mit dem Fehler endet
    const [failure, setFailure] = useState<string | null>(null);
    if (escola.authenticated) {
        return (
            <Classes
                escola={escola}
                intro={intro}
                failure={failure}
                onFailure={setFailure}
            />
        );
    }

    return escola.active ? (
        <Code escola={escola} intro={intro} />
    ) : (
        <Login
            escola={escola}
            intro={intro}
            failure={failure}
            onFailure={setFailure}
        />
    );
}

type Props = { escola: EscolaListState; intro: ReactNode };

function TestHint({ show }: { show: boolean }) {
    return show ? (
        <Alert variant="info">
            Testbetrieb mit erfundenen Kindern. Bitte kein echtes
            Escola-Passwort eingeben.
        </Alert>
    ) : null;
}

function Login({
    escola,
    intro,
    failure,
    onFailure,
}: Props & {
    failure: string | null;
    onFailure: (message: string | null) => void;
}) {
    const form = useForm({ username: '', password: '' });
    // Endet die Anmeldung mit einem Fehler, kommt er aus einem anderen Schritt (Code, Laden, Excel)
    const errors = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors;
    const ended = form.errors.username
        ? null
        : (errors.username ?? errors.code ?? errors.classes ?? failure);

    return (
        <form
            noValidate
            className="contents"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onFailure(null);
                form.post(
                    `${escola.url}/anmelden`,
                    clearAfter(() => form.reset('password')),
                );
            }}
        >
            <WizardCard
                number={1}
                title="Klassenliste wählen"
                note={
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <ShieldCheck className="size-5 shrink-0" aria-hidden />
                        Benutzername und Passwort gehen nur an Escola und werden
                        nicht gespeichert.
                    </p>
                }
                next={
                    <Button
                        type="submit"
                        loading={form.processing}
                        disabled={
                            form.data.username === '' ||
                            form.data.password === ''
                        }
                    >
                        Bei Escola anmelden
                        <ArrowRight aria-hidden />
                    </Button>
                }
            >
                {intro}
                <TestHint show={escola.test} />
                {ended ? (
                    <div role="alert">
                        <Alert variant="warning">{ended}</Alert>
                    </div>
                ) : null}
                <div className="flex flex-col gap-4 rounded-lg border border-border p-5">
                    <h3 className="text-lg font-semibold">
                        Anmeldung bei Escola
                    </h3>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Benutzername Escola"
                            error={form.errors.username}
                            required
                        >
                            <Input
                                autoComplete="username"
                                autoCapitalize="none"
                                spellCheck={false}
                                maxLength={100}
                                value={form.data.username}
                                onChange={(e) =>
                                    form.setData('username', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Passwort Escola"
                            error={form.errors.password}
                            required
                        >
                            <Input
                                type="password"
                                autoComplete="current-password"
                                maxLength={200}
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Danach fragt Escola nach dem Code des zweiten Faktors.
                    </p>
                </div>
            </WizardCard>
        </form>
    );
}

function Code({ escola, intro }: Props) {
    const form = useForm({ code: '' });
    const errors = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors;
    const [method, setMethod] = useState(escola.methods[0]?.id ?? '');

    return (
        <form
            noValidate
            className="contents"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                form.post(
                    `${escola.url}/code`,
                    clearAfter(() => form.reset('code')),
                );
            }}
        >
            <WizardCard
                number={1}
                title="Klassenliste wählen"
                back={
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.post(`${escola.url}/abmelden`, {}, options)
                        }
                    >
                        Abbrechen
                    </Button>
                }
                next={
                    <Button
                        type="submit"
                        loading={form.processing}
                        disabled={form.data.code.trim() === ''}
                    >
                        Code bestätigen
                        <ArrowRight aria-hidden />
                    </Button>
                }
            >
                {intro}
                <TestHint show={escola.test} />
                <div className="flex flex-col gap-4 rounded-lg border border-border p-5">
                    <h3 className="text-lg font-semibold">Code aus Escola</h3>
                    {escola.methods.length > 1 ? (
                        <div className="flex flex-wrap items-end gap-3">
                            <Field label="Woher kommt der Code?">
                                <NativeSelect
                                    value={method}
                                    onChange={(e) => setMethod(e.target.value)}
                                >
                                    {escola.methods.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        `${escola.url}/methode`,
                                        { method },
                                        options,
                                    )
                                }
                            >
                                Methode wählen
                            </Button>
                        </div>
                    ) : null}
                    <div className="flex flex-wrap items-end gap-3">
                        <Field
                            label="Code (zweiter Faktor)"
                            error={form.errors.code ?? errors.code}
                            required
                        >
                            <Input
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                autoFocus
                                maxLength={12}
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                            />
                        </Field>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    `${escola.url}/code/erneut`,
                                    {},
                                    options,
                                )
                            }
                        >
                            Code erneut senden
                        </Button>
                    </div>
                </div>
            </WizardCard>
        </form>
    );
}

const GROUPS = [
    {
        id: 'social_security_number',
        label: 'AHV-Nummer',
        hint: 'Für die Bildungsstatistik.',
    },
    {
        id: 'special_details',
        label: 'Besondere Angaben',
        hint: 'ISR, Gesundheit, Ernährung, Konfession und Bemerkungen. Bemerkungen sind freier Text und können Diagnosen enthalten.',
    },
];

function Classes({
    escola,
    intro,
    failure,
    onFailure,
}: Props & {
    failure: string | null;
    onFailure: (message: string | null) => void;
}) {
    const classes = escola.classes ?? [];
    const form = useForm<{ classes: number[]; with: string[] }>({
        classes: classes.filter((c) => !c.mixed).map((c) => c.id),
        // besonders schützenswerte Angaben nur mit ausdrücklicher Wahl (#1058)
        with: escola.social_security_number ? ['social_security_number'] : [],
    });
    const [downloading, setDownloading] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const chosen = classes.filter((c) => form.data.classes.includes(c.id));
    const children = chosen.reduce((sum, c) => sum + c.students, 0);
    const errors = form.errors as Record<string, string | undefined>;
    const error =
        errors.classes ??
        Object.entries(errors).find(([key]) => key.startsWith('classes.'))?.[1];

    const toggle = <K extends 'classes' | 'with'>(
        key: K,
        value: (typeof form.data)[K][number],
        on: boolean,
    ) => {
        const list = form.data[key] as (typeof value)[];
        form.setData({
            ...form.data,
            [key]: on ? [...list, value] : list.filter((v) => v !== value),
        });
    };

    const download = async () => {
        setDownloading(true);
        onFailure(null);
        setNotice(null);
        // die Datei kommt ausserhalb von Inertia: Bestätigung mit dem zweiten Faktor vorher einholen
        if (['fresh', 'confirmed'].includes(await ensureStepUp())) {
            const result = await postFile(
                `${escola.url}/excel`,
                form.data,
                'spreadsheetml',
                'klassenliste-escola.xlsx',
            );
            if (result.ok) {
                setNotice(result.message);
            } else {
                onFailure(
                    result.message ?? 'Die Datei konnte nicht erstellt werden.',
                );
                // die Anmeldung bei Escola kann beendet sein
                router.reload({ only: ['escola'] });
            }
        }
        setDownloading(false);
    };

    return (
        <form
            noValidate
            className="contents"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onFailure(null);
                setNotice(null);
                form.post(`${escola.url}/laden`, options);
            }}
        >
            <WizardCard
                number={1}
                title="Klassen wählen"
                back={
                    <Button
                        type="button"
                        variant="outline"
                        loading={downloading}
                        disabled={chosen.length === 0 || form.processing}
                        onClick={() => void download()}
                    >
                        <Download aria-hidden />
                        Als Excel herunterladen
                    </Button>
                }
                next={
                    <Button
                        type="submit"
                        loading={form.processing}
                        disabled={chosen.length === 0 || downloading}
                    >
                        Weiter zur Spaltenzuordnung
                        <ArrowRight aria-hidden />
                    </Button>
                }
            >
                {intro}
                <TestHint show={escola.test} />
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border px-4 py-3">
                    <p className="flex flex-wrap items-center gap-2">
                        <Badge variant="success">Angemeldet</Badge>
                        bei Escola
                        {escola.expires_at
                            ? ` bis ${new Date(
                                  escola.expires_at,
                              ).toLocaleTimeString('de-CH', {
                                  timeZone: 'Europe/Zurich',
                                  hour: '2-digit',
                                  minute: '2-digit',
                              })} Uhr`
                            : null}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            onFailure(null);
                            router.post(`${escola.url}/abmelden`, {}, options);
                        }}
                    >
                        Bei Escola abmelden
                    </Button>
                </div>
                {classes.length === 0 ? (
                    <Alert variant="warning">
                        Escola zeigt für dein Konto keine 6. Klassen.
                    </Alert>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-12">
                                    <span className="sr-only">Auswahl</span>
                                </TableHead>
                                <TableHead>Klasse</TableHead>
                                <TableHead>Schulhaus</TableHead>
                                <TableHead>Klassenlehrperson</TableHead>
                                <TableHead className="text-right">
                                    Kinder
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {classes.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell>
                                        <input
                                            type="checkbox"
                                            aria-label={`Klasse ${c.name}, ${c.school}`}
                                            className="size-4 accent-primary"
                                            checked={form.data.classes.includes(
                                                c.id,
                                            )}
                                            onChange={(e) =>
                                                toggle(
                                                    'classes',
                                                    c.id,
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="font-semibold">
                                        {c.name}
                                    </TableCell>
                                    <TableCell>{c.school}</TableCell>
                                    <TableCell>{c.teacher}</TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {c.students}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                <p aria-live="polite">
                    <strong>
                        {chosen.length === 1
                            ? '1 Klasse'
                            : `${chosen.length} Klassen`}
                        , {children === 1 ? '1 Kind' : `${children} Kinder`}
                    </strong>{' '}
                    gewählt
                </p>
                {classes.some((c) => c.mixed) ? (
                    <Alert variant="info">
                        Gemischte Klassen sind nicht vorgewählt. Wählst du eine,
                        lädt die Registry nur die Kinder der 6. Klasse. Kinder
                        ohne Stufe lässt sie weg und nennt dir die Anzahl.
                    </Alert>
                ) : null}
                <fieldset className="flex flex-col gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        Diese Angaben mitladen
                    </legend>
                    {GROUPS.filter(
                        ({ id }) =>
                            id !== 'social_security_number' ||
                            escola.social_security_number,
                    ).map((group) => (
                        <Checkbox
                            key={group.id}
                            label={group.label}
                            hint={group.hint}
                            checked={form.data.with.includes(group.id)}
                            onChange={(e) =>
                                toggle('with', group.id, e.target.checked)
                            }
                        />
                    ))}
                </fieldset>
                <Alert variant="warning">
                    Die Excel-Datei liegt danach unverschlüsselt auf deinem
                    Gerät und kann AHV-Nummern und Angaben zur Sonderschulung
                    (ISR) enthalten. Lösche sie nach dem Gebrauch und verschicke
                    sie nicht per E-Mail.
                </Alert>
                <div role="status">
                    {notice ? <Alert variant="info">{notice}</Alert> : null}
                </div>
                {error || failure ? (
                    <div role="alert">
                        <FieldError>{error ?? failure}</FieldError>
                    </div>
                ) : null}
            </WizardCard>
        </form>
    );
}
