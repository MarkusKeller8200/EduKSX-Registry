import { useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    FieldError,
    NativeSelect,
    ToggleGroup,
    cn,
} from '@eduksx/ui';
import { TextButton, useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    ChevronDown,
    CircleCheck,
    History,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { plural } from '@/lib/class-review';
import { ImportBack } from '@/components/import-back';
import type { ImportLayout } from '@/components/import-frame';
import {
    DeniedGroups,
    ImportWizard,
    WizardCard,
    type ImportUrls,
} from '@/components/import-wizard';
import { FOCUS_RING } from '@/lib/focus';

type ImportField = {
    key: string;
    label: string;
    group: string;
    required: boolean;
    bista: boolean;
};

type Props = {
    urls: ImportUrls;
    layout: ImportLayout;
    run: {
        id: string;
        round: { id: string; name: string };
        municipality: string;
        row_count: number;
        denied_groups: string[];
        number_off: boolean;
    };
    columns: string[];
    droppedColumns: string[];
    knownIgnoredColumns: string[];
    emptyColumns: string[];
    groups: Record<string, string>;
    fields: ImportField[];
    suggestion: Record<string, number | null>;
    uncertain: string[];
    /** Felder mit einer Spalte aus einem früheren Import dieser Schulgemeinde */
    remembered: string[];
};

type View = 'alle' | 'zugeordnet' | 'offen';

/** Aufklappbare Feldgruppe; sie bleibt offen, auch wenn der letzte Klärungsbedarf darin erledigt ist. */
function Group({
    initiallyOpen,
    children,
}: {
    initiallyOpen: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(initiallyOpen);

    return (
        <details
            open={open}
            onToggle={(e) => setOpen(e.currentTarget.open)}
            className="group rounded-lg border border-border"
        >
            {children}
        </details>
    );
}

/**
 * Importassistent, Schritt 2 «Spalten zuordnen» (#159 Teil B, #626): je Angabe eine Spalte der Liste. Der Vorschlag kommt aus
 * der gemerkten Zuordnung der Schulgemeinde bzw. den Spaltennamen; Unsicheres wird bestätigt oder geändert.
 */
export default function ImportMapping({
    urls,
    layout,
    run,
    columns,
    droppedColumns,
    knownIgnoredColumns,
    emptyColumns,
    groups,
    fields,
    suggestion,
    uncertain,
    remembered,
}: Props) {
    const initial: Record<string, string> = {};
    for (const field of fields) {
        const index = suggestion[field.key];
        initial[field.key] =
            index === null || index === undefined ? '' : String(index);
    }
    const form = useForm<{ map: Record<string, string>; confirmed: string[] }>({
        map: initial,
        confirmed: [],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const map = form.data.map;
    const used = new Set(Object.values(map).filter((v) => v !== ''));
    const ignored = [
        ...droppedColumns,
        ...columns.filter(
            (column, index) =>
                !used.has(String(index)) && !emptyColumns.includes(column),
        ),
    ];

    // unsicher, solange der Vorschlag unverändert und nicht bestätigt ist
    const isUncertain = (field: ImportField) =>
        uncertain.includes(field.key) &&
        map[field.key] !== '' &&
        map[field.key] === initial[field.key] &&
        !form.data.confirmed.includes(field.key);
    const isMissing = (field: ImportField) =>
        field.required && map[field.key] === '';
    const needsAttention = (field: ImportField) =>
        isUncertain(field) ||
        isMissing(field) ||
        errors[`map.${field.key}`] !== undefined;
    const open = fields.filter(needsAttention);
    const mapped = fields.filter((field) => map[field.key] !== '');
    // ohne diese Spalten kennen Briefe wie die Klassenzuteilung nur die Adresse des Kindes (#865)
    const parentAddress = fields.filter((field) =>
        /^guardian[12]_(street_address|postal_code|locality)$/.test(field.key),
    );
    const withoutParentAddress =
        parentAddress.length > 0 &&
        parentAddress.every((field) => map[field.key] === '');
    const recalled = fields.filter(
        (field) =>
            remembered.includes(field.key) &&
            map[field.key] !== '' &&
            map[field.key] === initial[field.key],
    );
    const inView = (target: View) =>
        target === 'offen' ? open : target === 'zugeordnet' ? mapped : fields;
    // zuerst, was zu klären ist, sonst was gefunden wurde
    const [view, setView] = useState<View>(
        open.length > 0 ? 'offen' : 'zugeordnet',
    );
    // Zeilen bleiben beim Bearbeiten stehen, bis der Filter gewechselt wird
    const [kept, setKept] = useState(() =>
        inView(view).map((field) => field.key),
    );
    const current = inView(view);
    const visible = fields.filter(
        (field) => kept.includes(field.key) || current.includes(field),
    );
    const changeView = (next: View) => {
        setView(next);
        setKept(inView(next).map((field) => field.key));
    };

    const classic = useStil() === 'klassisch';
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const values: Record<string, number | null> = {};
            for (const [key, value] of Object.entries(data.map)) {
                values[key] = value === '' ? null : Number(value);
            }

            return { map: values, confirmed: data.confirmed };
        });
        form.post(urls.mapping, { onError: () => setView('offen') });
    };

    const status = (field: ImportField) => {
        if (isMissing(field)) {
            return (
                <span className="flex items-center gap-2 text-sm">
                    <TriangleAlert
                        className="size-4 shrink-0 text-destructive-foreground"
                        aria-hidden
                    />
                    Spalte wählen
                </span>
            );
        }
        if (isUncertain(field)) {
            return (
                <span className="flex flex-wrap items-center gap-x-3 text-sm">
                    <span className="flex items-center gap-2">
                        <TriangleAlert
                            className="size-4 shrink-0 text-value-amber-foreground"
                            aria-hidden
                        />
                        Unsicher
                    </span>
                    <TextButton
                        aria-label={`Zuordnung «${field.label}» bestätigen`}
                        onClick={() => {
                            // der Knopf verschwindet: in derselben Zeile weiterfahren
                            document
                                .getElementById(`spalte-${field.key}`)
                                ?.focus();
                            form.setData('confirmed', [
                                ...form.data.confirmed,
                                field.key,
                            ]);
                        }}
                    >
                        Bestätigen
                    </TextButton>
                </span>
            );
        }
        if (map[field.key] === '') {
            return (
                <span className="text-sm text-muted-foreground">
                    Nicht in der Liste
                </span>
            );
        }
        const own = map[field.key] !== initial[field.key];
        const Icon = recalled.includes(field) ? History : CircleCheck;

        return (
            <span className="flex items-center gap-2 text-sm">
                <Icon className="size-4 shrink-0 text-link" aria-hidden />
                {own
                    ? 'Selbst gewählt'
                    : recalled.includes(field)
                      ? 'Gemerkt'
                      : form.data.confirmed.includes(field.key)
                        ? 'Bestätigt'
                        : 'Erkannt'}
            </span>
        );
    };

    return (
        <ImportWizard layout={layout} round={run.round.name} step={1}>
            <DeniedGroups
                groups={run.denied_groups}
                numberOff={run.number_off}
            />
            <form
                onSubmit={submit}
                noValidate
                className={cn(
                    'gap-6',
                    classic
                        ? 'flex flex-col'
                        : 'grid items-start lg:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)]',
                )}
            >
                <WizardCard
                    number={1}
                    title="Spalten zuordnen"
                    subtitle={`${run.municipality} · ${plural(run.row_count, 'Zeile', 'Zeilen')}`}
                    back={<ImportBack discardUrl={urls.discard} />}
                    note={
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {open.length === 0
                                ? null
                                : open.length === 1
                                  ? 'Noch 1 Zuordnung offen'
                                  : `Noch ${open.length} Zuordnungen offen`}
                        </p>
                    }
                    next={
                        <Button
                            type="submit"
                            loading={form.processing}
                            disabled={fields.some(
                                (field) =>
                                    isUncertain(field) || isMissing(field),
                            )}
                        >
                            Weiter zur Datenprüfung
                            <ArrowRight aria-hidden />
                        </Button>
                    }
                >
                    {recalled.length > 0 ? (
                        <Alert variant="info">
                            {recalled.length === 1
                                ? '1 Zuordnung ist'
                                : `${recalled.length} Zuordnungen sind`}{' '}
                            vom letzten Import von {run.municipality} gemerkt.
                        </Alert>
                    ) : null}
                    {withoutParentAddress ? (
                        <Alert variant="info">
                            Die Liste enthält keine Adresse der Eltern. Der
                            Import geht trotzdem. Der Brief «Klassenzuteilung»
                            geht dann an die Adresse des Kindes, getrennt
                            lebende Eltern erhalten keinen eigenen. In anderen
                            Briefen fehlt die Adresse.
                        </Alert>
                    ) : null}
                    <ToggleGroup<View>
                        label="Angaben filtern"
                        value={view}
                        onChange={changeView}
                        className="self-start"
                        options={[
                            { value: 'alle', label: `Alle ${fields.length}` },
                            {
                                value: 'zugeordnet',
                                label: `Zugeordnet ${mapped.length}`,
                            },
                            {
                                value: 'offen',
                                label: `Klärungsbedarf ${open.length}`,
                            },
                        ]}
                    />
                    {visible.length === 0 ? (
                        <p className="flex items-center gap-2 py-6">
                            <CircleCheck
                                className="size-5 text-link"
                                aria-hidden
                            />
                            {view === 'offen'
                                ? 'Alle Zuordnungen sind geklärt.'
                                : 'Noch keine Spalte zugeordnet.'}
                        </p>
                    ) : null}
                    <div className="flex flex-col gap-3">
                        {Object.entries(groups).map(([group, title]) => {
                            const shown = visible.filter(
                                (field) => field.group === group,
                            );
                            if (shown.length === 0) {
                                return null;
                            }
                            const all = fields.filter(
                                (field) => field.group === group,
                            );
                            const attention = all.some(needsAttention);

                            return (
                                <Group
                                    // je Ansicht neu: gefiltert ist alles aufgeklappt
                                    key={`${view}-${group}`}
                                    initiallyOpen={
                                        view !== 'alle' ||
                                        attention ||
                                        group === 'student'
                                    }
                                >
                                    <summary
                                        className={cn(
                                            'flex cursor-pointer list-none items-center gap-3 rounded-lg bg-muted/60 px-4 py-3 [&::-webkit-details-marker]:hidden',
                                            FOCUS_RING,
                                        )}
                                    >
                                        <h3 className="font-semibold">
                                            {title}
                                        </h3>
                                        <span className="text-sm text-muted-foreground">
                                            {
                                                all.filter(
                                                    (field) =>
                                                        map[field.key] !== '',
                                                ).length
                                            }{' '}
                                            von {all.length} zugeordnet
                                        </span>
                                        {attention ? (
                                            <Badge variant="warning">
                                                Klärungsbedarf
                                            </Badge>
                                        ) : null}
                                        <ChevronDown
                                            className="ml-auto size-5 shrink-0 transition-transform group-open:rotate-180"
                                            aria-hidden
                                        />
                                    </summary>
                                    <div
                                        aria-hidden
                                        className="hidden grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)] gap-4 border-t border-border px-4 pt-3 text-sm font-semibold sm:grid"
                                    >
                                        <span>Angabe</span>
                                        <span>Spalte der Liste</span>
                                        <span>Stand</span>
                                    </div>
                                    <ul className="divide-y divide-border px-4">
                                        {shown.map((field) => {
                                            const error =
                                                errors[`map.${field.key}`];
                                            const id = `spalte-${field.key}`;

                                            return (
                                                <li
                                                    key={field.key}
                                                    className="grid items-center gap-x-4 gap-y-2 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)]"
                                                >
                                                    <label
                                                        htmlFor={id}
                                                        className="wrap-anywhere"
                                                    >
                                                        <span className="font-medium">
                                                            {field.label}
                                                            {field.required ? (
                                                                <span
                                                                    aria-hidden
                                                                >
                                                                    {' '}
                                                                    *
                                                                </span>
                                                            ) : null}
                                                        </span>
                                                        {field.bista ? (
                                                            <span className="block text-sm text-muted-foreground">
                                                                für BISTA
                                                            </span>
                                                        ) : null}
                                                    </label>
                                                    <div className="min-w-0">
                                                        <NativeSelect
                                                            id={id}
                                                            required={
                                                                field.required
                                                            }
                                                            aria-invalid={
                                                                error !==
                                                                undefined
                                                            }
                                                            aria-describedby={
                                                                error
                                                                    ? `${id}-fehler`
                                                                    : undefined
                                                            }
                                                            value={
                                                                map[
                                                                    field.key
                                                                ] ?? ''
                                                            }
                                                            placeholder={
                                                                field.required
                                                                    ? 'Spalte wählen'
                                                                    : 'Nicht vorhanden'
                                                            }
                                                            onChange={(e) => {
                                                                form.clearErrors(
                                                                    `map.${field.key}` as never,
                                                                );
                                                                form.setData(
                                                                    'map',
                                                                    {
                                                                        ...map,
                                                                        [field.key]:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                );
                                                            }}
                                                        >
                                                            {columns.map(
                                                                (
                                                                    column,
                                                                    index,
                                                                ) => (
                                                                    <option
                                                                        key={`${index}-${column}`}
                                                                        value={String(
                                                                            index,
                                                                        )}
                                                                        disabled={
                                                                            used.has(
                                                                                String(
                                                                                    index,
                                                                                ),
                                                                            ) &&
                                                                            map[
                                                                                field
                                                                                    .key
                                                                            ] !==
                                                                                String(
                                                                                    index,
                                                                                )
                                                                        }
                                                                    >
                                                                        {column}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </NativeSelect>
                                                        {error ? (
                                                            <FieldError
                                                                id={`${id}-fehler`}
                                                            >
                                                                {error}
                                                            </FieldError>
                                                        ) : null}
                                                    </div>
                                                    {status(field)}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </Group>
                            );
                        })}
                    </div>
                </WizardCard>
                <WizardCard number={2} title="Nicht übernommen">
                    {ignored.length === 0 ? (
                        <p>Alle Spalten der Liste sind zugeordnet.</p>
                    ) : (
                        <>
                            <p className="text-sm text-muted-foreground">
                                Diese Spalten werden nach diesem Schritt
                                verworfen. Gehört eine davon zu einer Angabe,
                                lässt sie sich unter «Alle» zuordnen.
                            </p>
                            <ul
                                className={
                                    classic
                                        ? 'grid gap-x-8 gap-y-2 sm:grid-cols-2 lg:grid-cols-3'
                                        : 'flex flex-wrap gap-2'
                                }
                            >
                                {ignored.map((column, index) => (
                                    <li key={`${index}-${column}`}>
                                        <Badge
                                            variant={
                                                knownIgnoredColumns.includes(
                                                    column,
                                                )
                                                    ? 'outline'
                                                    : 'warning'
                                            }
                                        >
                                            {column}
                                            {knownIgnoredColumns.includes(
                                                column,
                                            )
                                                ? ''
                                                : ' (bitte prüfen)'}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                    <div className="border-t border-border pt-5 text-sm">
                        <h3 className="font-semibold">BISTA</h3>
                        <p className="text-muted-foreground">
                            Pflichtangaben für die Bildungsstatistik. Fehlt
                            eine, wird das Kind trotzdem importiert und als
                            unvollständig markiert.
                        </p>
                    </div>
                </WizardCard>
            </form>
        </ImportWizard>
    );
}
