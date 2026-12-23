import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Field,
    NativeSelect,
} from '@eduksx/ui';
import type { FormEvent } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';

type ImportUrls = {
    mapping: string;
    preview: string;
    errors: string;
    apply: string;
    discard: string;
};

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
    };
    columns: string[];
    droppedColumns: string[];
    knownIgnoredColumns: string[];
    emptyColumns: string[];
    groups: Record<string, string>;
    fields: ImportField[];
    suggestion: Record<string, number | null>;
    uncertain: string[];
};

/**
 * V4 Import – Spalten zuordnen: je Zielfeld eine Spalte der Datei. Der Vorschlag kommt aus dem Profil der Gemeinde
 * bzw. den Spaltennamen; unsichere Zuordnungen sind mit «!» markiert und müssen bestätigt oder geändert werden
 * (#159 Teil B). BISTA-Pflichtfelder sind gekennzeichnet.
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
    const used = new Set(Object.values(form.data.map).filter((v) => v !== ''));
    const ignored = [
        ...droppedColumns,
        ...columns.filter(
            (column, index) =>
                !used.has(String(index)) && !emptyColumns.includes(column),
        ),
    ];
    const unknownIgnored = ignored.filter(
        (column) => !knownIgnoredColumns.includes(column),
    );

    // «!» gilt, solange der Vorschlag unverändert und nicht bestätigt ist
    const isOpen = (field: ImportField) =>
        uncertain.includes(field.key) &&
        form.data.map[field.key] !== '' &&
        form.data.map[field.key] === initial[field.key] &&
        !form.data.confirmed.includes(field.key);
    const openCount = fields.filter(isOpen).length;

    const toggleConfirmed = (key: string, checked: boolean) =>
        form.setData(
            'confirmed',
            checked
                ? [...form.data.confirmed, key]
                : form.data.confirmed.filter((k) => k !== key),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const map: Record<string, number | null> = {};
            for (const [key, value] of Object.entries(data.map)) {
                map[key] = value === '' ? null : Number(value);
            }

            return { map, confirmed: data.confirmed };
        });
        form.post(urls.mapping);
    };

    return (
        <ImportFrame layout={layout}>
            <Head title="Spalten zuordnen" />
            <PageBand
                title="Spalten zuordnen"
                badges={
                    <>
                        <Badge variant="outline">{run.municipality}</Badge>
                        <Badge variant="outline">{run.round.name}</Badge>
                        <Badge variant="outline">{run.row_count} Zeilen</Badge>
                    </>
                }
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => router.post(urls.discard)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            type="submit"
                            form="spalten-zuordnen"
                            loading={form.processing}
                        >
                            Weiter: Vorschau
                        </Button>
                    </>
                }
            />
            {run.denied_groups.length > 0 ? (
                <Alert variant="warning">
                    Mit deiner Rolle lassen sich diese Angaben nicht
                    importieren: {run.denied_groups.join(', ')}. Diese Spalten
                    und Spalten mit unklarem Namen wurden nicht gespeichert.
                    Fehlt eine andere Spalte, sie in der Datei eindeutig
                    benennen und die Liste neu hochladen. Sollen auch die
                    genannten Angaben mitkommen, diesen Import verwerfen und die
                    Liste von einer Person mit diesem Recht hochladen lassen:
                    Bei schon erfassten Kindern trägt ein Import nichts nach.
                </Alert>
            ) : null}
            {openCount > 0 ? (
                <Alert variant="warning">
                    {openCount === 1
                        ? '1 Zuordnung ist unsicher (!).'
                        : `${openCount} Zuordnungen sind unsicher (!).`}{' '}
                    Bitte die Spalte prüfen und bestätigen oder eine andere
                    wählen.
                </Alert>
            ) : null}
            <form
                id="spalten-zuordnen"
                onSubmit={submit}
                className="flex flex-col gap-6"
                noValidate
            >
                <PageSection
                    number={2}
                    title="Spalten zuordnen"
                    panel={false}
                    description={
                        <>
                            <p>
                                Übernommen werden nur die Felder unten. Nicht
                                zugeordnete Spalten werden nach diesem Schritt
                                verworfen.
                                {ignored.length > 0
                                    ? ` Nicht übernommen: ${ignored
                                          .map((column) =>
                                              unknownIgnored.includes(column)
                                                  ? `${column} (!)`
                                                  : column,
                                          )
                                          .join(', ')}.`
                                    : ''}
                            </p>
                            <p>
                                BISTA = Pflichtfeld für die Bildungsstatistik.
                                Fehlt es, wird das Kind übernommen, aber als
                                unvollständig markiert.
                            </p>
                        </>
                    }
                >
                    {Object.entries(groups).map(([group, title]) => {
                        const groupFields = fields.filter(
                            (field) => field.group === group,
                        );
                        const mapped = groupFields.filter(
                            (field) => form.data.map[field.key] !== '',
                        ).length;
                        const attention = groupFields.some(
                            (field) =>
                                isOpen(field) ||
                                errors[`map.${field.key}`] !== undefined ||
                                (field.required &&
                                    form.data.map[field.key] === ''),
                        );

                        return (
                            <details
                                key={group}
                                open={attention || group === 'student'}
                                className="rounded-lg border border-border bg-card p-4"
                            >
                                <summary className="cursor-pointer font-medium">
                                    {title}{' '}
                                    <span className="text-sm font-normal text-muted-foreground">
                                        · {mapped} von {groupFields.length}{' '}
                                        zugeordnet
                                    </span>
                                    {groupFields.some(isOpen) ? (
                                        <span
                                            className="ml-2 font-bold text-warning"
                                            aria-label="unsichere Zuordnung"
                                        >
                                            !
                                        </span>
                                    ) : null}
                                </summary>
                                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                    {groupFields.map((field) => (
                                        <div
                                            key={field.key}
                                            className="flex flex-col gap-2"
                                        >
                                            <Field
                                                label={
                                                    isOpen(field)
                                                        ? `! ${field.label}`
                                                        : field.label
                                                }
                                                required={field.required}
                                                error={
                                                    errors[`map.${field.key}`]
                                                }
                                                hint={
                                                    field.bista
                                                        ? 'BISTA-Pflichtfeld'
                                                        : undefined
                                                }
                                            >
                                                <NativeSelect
                                                    value={
                                                        form.data.map[
                                                            field.key
                                                        ] ?? ''
                                                    }
                                                    placeholder={
                                                        field.required
                                                            ? 'Spalte wählen'
                                                            : 'Nicht vorhanden'
                                                    }
                                                    onChange={(e) =>
                                                        form.setData('map', {
                                                            ...form.data.map,
                                                            [field.key]:
                                                                e.target.value,
                                                        })
                                                    }
                                                >
                                                    {columns.map(
                                                        (column, index) => (
                                                            <option
                                                                key={column}
                                                                value={String(
                                                                    index,
                                                                )}
                                                            >
                                                                {column}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </Field>
                                            {uncertain.includes(field.key) &&
                                            form.data.map[field.key] !== '' &&
                                            form.data.map[field.key] ===
                                                initial[field.key] ? (
                                                <div className="flex items-center gap-2">
                                                    <Checkbox
                                                        label="Zuordnung geprüft"
                                                        checked={form.data.confirmed.includes(
                                                            field.key,
                                                        )}
                                                        onChange={(e) =>
                                                            toggleConfirmed(
                                                                field.key,
                                                                e.target
                                                                    .checked,
                                                            )
                                                        }
                                                    />
                                                    {isOpen(field) ? (
                                                        <Badge variant="warning">
                                                            unsicher
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                            ) : null}
                                        </div>
                                    ))}
                                </div>
                            </details>
                        );
                    })}
                </PageSection>
            </form>
        </ImportFrame>
    );
}
