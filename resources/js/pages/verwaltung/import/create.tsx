import { Head, router, useForm } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Input, NativeSelect } from '@eduksx/ui';
import type { FormEvent } from 'react';
import DemoHint from '@/components/demo-hint';
import { PageBand, PageSection } from '@/components/page-layout';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';
import ImportRuns, { type ImportRun } from '@/components/import-runs';

type Props = {
    round: { id: string; name: string; closed: boolean };
    municipalities: { id: string; name: string }[];
    /** Primar-Verwaltung (#111): Gemeinde fest, keine Auswahl */
    fixedMunicipality: string | null;
    /** template: Excel-Vorlage der Liste (#327) */
    urls: { store: string; back: string; template?: string };
    layout: ImportLayout;
    maxKilobytes: number;
    maxRows: number;
    /** nur Verwaltung Sek mit «Einschulungen lesen» (#572) */
    imports?: ImportRun[] | null;
    /** Auswahl der Einschulung, nur Verwaltung Sek (#572) */
    rounds?: { id: string; name: string }[];
};

/** V3 Import – Datei: Gemeinde wählen oder neu erfassen, Excel- oder CSV-Datei wählen (Story A1, #24). */
export default function ImportCreate({
    round,
    municipalities,
    fixedMunicipality,
    urls,
    layout,
    maxKilobytes,
    maxRows,
    imports,
    rounds = [],
}: Props) {
    const form = useForm<{
        sending_municipality_id: string;
        new_municipality_name: string;
        file: File | null;
    }>({
        sending_municipality_id: municipalities[0]?.id ?? '',
        new_municipality_name: '',
        file: null,
    });

    const title = layout === 'primary' ? 'Liste hochladen' : 'Liste einlesen';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(urls.store, {
            forceFormData: true,
        });
    };

    return (
        <ImportFrame layout={layout}>
            <Head title={title} />
            <PageBand
                title={title}
                back={{
                    href: urls.back,
                    label:
                        layout === 'primary'
                            ? 'Listen für die Sekundarschule'
                            : round.name,
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            Einschulung: {round.name}
                        </Badge>
                        {fixedMunicipality !== null ? (
                            <Badge variant="outline">
                                Schulgemeinde: {fixedMunicipality}
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    <Button
                        type="submit"
                        form="liste-einlesen"
                        loading={form.processing}
                        disabled={round.closed}
                    >
                        Weiter: Spalten zuordnen
                    </Button>
                }
            />
            <DemoHint>
                Demo: Bitte nur die erfundenen Beispieldateien aus dem
                Demo-Postfach importieren, nie echte Klassenlisten.
            </DemoHint>
            {rounds.length > 1 ? (
                <Field label="Einschulung">
                    <NativeSelect
                        value={round.id}
                        onChange={(e) =>
                            router.get(
                                `/verwaltung/einschulungen/${e.target.value}/import`,
                            )
                        }
                    >
                        {rounds.map((r) => (
                            <option key={r.id} value={r.id}>
                                {r.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            {round.closed ? (
                <Alert variant="warning">
                    Die Einschulung ist abgeschlossen. Ein Import ist nicht mehr
                    möglich.
                </Alert>
            ) : null}
            <form
                id="liste-einlesen"
                onSubmit={submit}
                className="flex flex-col gap-6"
                noValidate
            >
                <PageSection
                    number={1}
                    title="Datei wählen"
                    columns={1}
                    description={
                        <p>
                            Excel-Datei (.xlsx) oder CSV-Datei (Trennzeichen ;
                            oder ,), bis {maxKilobytes / 1024} MB und {maxRows}{' '}
                            Zeilen. Die Datei wird nur gelesen und nicht
                            gespeichert. Übernommen werden nur die zugeordneten
                            Spalten: Angaben zum Kind, zu den
                            Erziehungsberechtigten und zur Klassenlehrperson.
                            Nötig sind je Kind Name, Vorname, Geburtsdatum und
                            mindestens eine erziehungsberechtigte Person.
                            Schulhaus, Klasse und Klassenlehrperson sind
                            freiwillig; Kinder ohne Klasse werden danach von
                            Hand einer Klasse zugeteilt.
                            {urls.template ? (
                                <>
                                    {' '}
                                    Am einfachsten mit der{' '}
                                    <a
                                        href={urls.template}
                                        className="underline underline-offset-4"
                                    >
                                        Excel-Vorlage
                                    </a>
                                    : Sie enthält alle Spalten mit den
                                    E-Mail-Adressen beider
                                    Erziehungsberechtigten.
                                </>
                            ) : null}
                        </p>
                    }
                >
                    {fixedMunicipality === null ? (
                        <Field
                            label="Schulgemeinde"
                            error={form.errors.sending_municipality_id}
                        >
                            <NativeSelect
                                value={form.data.sending_municipality_id}
                                placeholder="Neue Schulgemeinde erfassen"
                                onChange={(e) =>
                                    form.setData(
                                        'sending_municipality_id',
                                        e.target.value,
                                    )
                                }
                            >
                                {municipalities.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    ) : null}
                    {fixedMunicipality === null &&
                    form.data.sending_municipality_id === '' ? (
                        <Field
                            label="Name der neuen Schulgemeinde"
                            error={form.errors.new_municipality_name}
                            required
                        >
                            <Input
                                maxLength={120}
                                value={form.data.new_municipality_name}
                                onChange={(e) =>
                                    form.setData(
                                        'new_municipality_name',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    ) : null}
                    <Field label="Datei" error={form.errors.file} required>
                        <Input
                            type="file"
                            accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            onChange={(e) =>
                                form.setData(
                                    'file',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                </PageSection>
            </form>
            {imports ? <ImportRuns imports={imports} /> : null}
        </ImportFrame>
    );
}
