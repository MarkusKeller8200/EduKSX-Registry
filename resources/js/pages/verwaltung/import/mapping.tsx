import { Head, router, useForm } from '@inertiajs/react';
import { Alert, Button, Field, NativeSelect } from '@eduksx/ui';
import type { FormEvent } from 'react';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';

type ImportUrls = {
    mapping: string;
    preview: string;
    errors: string;
    apply: string;
    discard: string;
};

type Props = {
    urls: ImportUrls;
    layout: ImportLayout;
    run: {
        id: string;
        round: { id: string; name: string };
        municipality: string;
        row_count: number;
    };
    columns: string[];
    droppedColumns: string[];
    groups: Record<string, string>;
    fields: { key: string; label: string; group: string; required: boolean }[];
    suggestion: Record<string, number | null>;
};

/** V4 Import – Spalten zuordnen: je Zielfeld eine Spalte der Datei (Vorschlag aus Profil bzw. Spaltennamen). */
export default function ImportMapping({
    urls,
    layout,
    run,
    columns,
    droppedColumns,
    groups,
    fields,
    suggestion,
}: Props) {
    const initial: Record<string, string> = {};
    for (const field of fields) {
        const index = suggestion[field.key];
        initial[field.key] =
            index === null || index === undefined ? '' : String(index);
    }
    const form = useForm<{ map: Record<string, string> }>({ map: initial });
    const errors = form.errors as Record<string, string | undefined>;
    const used = new Set(Object.values(form.data.map).filter((v) => v !== ''));
    const ignored = [
        ...droppedColumns,
        ...columns.filter((_, index) => !used.has(String(index))),
    ];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const map: Record<string, number | null> = {};
            for (const [key, value] of Object.entries(data.map)) {
                map[key] = value === '' ? null : Number(value);
            }

            return { map };
        });
        form.post(urls.mapping);
    };

    return (
        <ImportFrame layout={layout}>
            <Head title="Spalten zuordnen" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Spalten zuordnen
            </h1>
            <p className="text-sm">
                {run.municipality} · {run.round.name} · {run.row_count} Zeilen
            </p>
            <Alert variant="info">
                Übernommen werden nur die Felder unten. Nicht zugeordnete
                Spalten werden nach diesem Schritt verworfen.
                {ignored.length > 0
                    ? ` Nicht übernommen: ${ignored.join(', ')}.`
                    : ''}
            </Alert>
            <form
                onSubmit={submit}
                className="flex max-w-xl flex-col gap-4"
                noValidate
            >
                {Object.entries(groups).map(([group, title]) => (
                    <fieldset
                        key={group}
                        className="flex flex-col gap-4 rounded-md border border-border p-4"
                    >
                        <legend className="px-1 font-medium">{title}</legend>
                        {fields
                            .filter((field) => field.group === group)
                            .map((field) => (
                                <Field
                                    key={field.key}
                                    label={field.label}
                                    required={field.required}
                                    error={errors[`map.${field.key}`]}
                                >
                                    <NativeSelect
                                        value={form.data.map[field.key] ?? ''}
                                        placeholder={
                                            field.required
                                                ? 'Spalte wählen'
                                                : 'Nicht vorhanden'
                                        }
                                        onChange={(e) =>
                                            form.setData('map', {
                                                ...form.data.map,
                                                [field.key]: e.target.value,
                                            })
                                        }
                                    >
                                        {columns.map((column, index) => (
                                            <option
                                                key={column}
                                                value={String(index)}
                                            >
                                                {column}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            ))}
                    </fieldset>
                ))}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" loading={form.processing}>
                        Weiter: Vorschau
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() => router.post(urls.discard)}
                    >
                        Abbrechen
                    </Button>
                </div>
            </form>
        </ImportFrame>
    );
}
