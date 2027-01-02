import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Field,
    FieldError,
    FileDrop,
    Input,
    NativeSelect,
    buttonClasses,
    DropdownMenu,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    Download,
    FileSpreadsheet,
    ShieldCheck,
} from '@eduksx/ui/lucide';
import { useState, type FormEvent } from 'react';
import DemoHint from '@/components/demo-hint';
import type { ImportLayout } from '@/components/import-frame';
import {
    EscolaList,
    EscolaListScope,
    SourceChoice,
    type EscolaListState,
    type ListSource,
} from '@/components/escola-list';
import ImportRuns, { type ImportRun } from '@/components/import-runs';
import { ImportWizard, WizardCard } from '@/components/import-wizard';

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
    /** Verwaltung Sek nur mit «Einschulungen lesen» (#572); Primar: eigene Importe */
    imports?: ImportRun[] | null;
    /** Auswahl der Einschulung, nur Verwaltung Sek (#572) */
    rounds?: { id: string; name: string }[];
    /** nach «Zurück» dieselbe Schulgemeinde */
    selectedMunicipality?: string | null;
    /** Aus Escola laden (#896): nur Primarschule mit Schalter und Kürzel, sonst null */
    escola?: EscolaListState | null;
};

/** Wert der Auswahl für eine noch nicht erfasste Schulgemeinde */
const NEW = 'neu';

const REQUIRED = [
    'Name und Vorname',
    'Geburtsdatum',
    'Mindestens eine erziehungsberechtigte Person',
];

/** Importassistent, Schritt 1 «Datei wählen» (Story A1, #24, #626). */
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
    selectedMunicipality = null,
    escola = null,
}: Props) {
    const [source, setSource] = useState<ListSource>(
        escola?.active ? 'escola' : 'datei',
    );
    // ohne Vorauswahl: Eine Liste soll nie versehentlich bei der ersten Schulgemeinde landen
    const form = useForm<{
        municipality: string;
        new_municipality_name: string;
        file: File | null;
    }>({
        municipality: municipalities.some((m) => m.id === selectedMunicipality)
            ? (selectedMunicipality ?? '')
            : '',
        new_municipality_name: '',
        file: null,
    });
    const classic = useStil() === 'klassisch';
    const errors = form.errors as Record<string, string | undefined>;
    const isNew = form.data.municipality === NEW;
    const ready =
        form.data.file !== null &&
        (fixedMunicipality !== null ||
            (isNew
                ? form.data.new_municipality_name.trim() !== ''
                : form.data.municipality !== ''));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!ready || round.closed) {
            return;
        }
        form.transform((data) => ({
            file: data.file,
            ...(fixedMunicipality !== null
                ? {}
                : isNew
                  ? { new_municipality_name: data.new_municipality_name }
                  : { sending_municipality_id: data.municipality }),
        }));
        form.post(urls.store, { forceFormData: true });
    };

    const columns = cn(
        'gap-6',
        classic
            ? 'flex flex-col'
            : 'grid items-stretch lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
    );
    const intro = (
        <>
            <p>
                <span className="block text-sm font-medium">Schulgemeinde</span>
                {fixedMunicipality}
            </p>
            {escola ? (
                <SourceChoice
                    value={source}
                    onChange={setSource}
                    // während einer Anmeldung zuerst abmelden oder abbrechen
                    disabled={round.closed || escola.active}
                />
            ) : null}
        </>
    );

    return (
        <ImportWizard
            layout={layout}
            round={round.name}
            step={0}
            tools={
                rounds.length > 1 && classic ? (
                    <DropdownMenu
                        label="Einschulung wählen"
                        align="end"
                        triggerClassName={buttonClasses({
                            variant: 'outline',
                            className: 'size-full',
                        })}
                        trigger={round.name}
                        items={rounds.map((r) => ({
                            id: r.id,
                            label:
                                r.id === round.id
                                    ? `${r.name} (gewählt)`
                                    : r.name,
                            onSelect: () =>
                                router.get(
                                    `/verwaltung/einschulungen/${r.id}/import`,
                                ),
                        }))}
                    />
                ) : rounds.length > 1 ? (
                    <Field label="Einschulung" className="max-w-72">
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
                ) : null
            }
        >
            <DemoHint>
                Demo: Bitte nur die erfundenen Beispieldateien aus dem
                Demo-Postfach importieren, nie echte Klassenlisten.
            </DemoHint>
            {round.closed ? (
                <Alert variant="warning">
                    Die Einschulung ist abgeschlossen. Ein Import ist nicht mehr
                    möglich.
                </Alert>
            ) : null}
            {escola && source === 'escola' && !round.closed ? (
                <div className={columns}>
                    <EscolaList escola={escola} intro={intro} />
                    <EscolaListScope
                        socialSecurityNumber={
                            escola?.social_security_number === true
                        }
                    />
                </div>
            ) : (
                <form onSubmit={submit} noValidate className={columns}>
                    <WizardCard
                        number={1}
                        title="Datei wählen"
                        note={
                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <ShieldCheck
                                    className="size-5 shrink-0"
                                    aria-hidden
                                />
                                Die Datei wird nur gelesen und nicht
                                gespeichert.
                            </p>
                        }
                        next={
                            <Button
                                type="submit"
                                loading={form.processing}
                                disabled={!ready || round.closed}
                            >
                                Weiter zur Spaltenzuordnung
                                <ArrowRight aria-hidden />
                            </Button>
                        }
                    >
                        {fixedMunicipality !== null ? (
                            intro
                        ) : (
                            <Field
                                label="Schulgemeinde"
                                error={errors.sending_municipality_id}
                                required
                            >
                                <NativeSelect
                                    value={form.data.municipality}
                                    placeholder="Bitte wählen"
                                    onChange={(e) =>
                                        form.setData(
                                            'municipality',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {municipalities.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                    <option value={NEW}>
                                        Neue Schulgemeinde erfassen …
                                    </option>
                                </NativeSelect>
                            </Field>
                        )}
                        {isNew ? (
                            <Field
                                label="Name der neuen Schulgemeinde"
                                error={errors.new_municipality_name}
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
                        <div className="flex flex-col gap-2">
                            <FileDrop
                                label="Klassenliste hier ablegen oder auswählen"
                                accept=".xlsx,.csv"
                                typeLabel={`Excel (.xlsx) oder CSV, höchstens ${maxRows.toLocaleString('de-CH')} Zeilen`}
                                maxSize={maxKilobytes * 1024}
                                files={form.data.file ? [form.data.file] : []}
                                onFilesChange={(files) => {
                                    form.clearErrors();
                                    form.setData('file', files.at(-1) ?? null);
                                }}
                                disabled={round.closed}
                            />
                            {errors.file ? (
                                <div role="alert">
                                    <FieldError>{errors.file}</FieldError>
                                </div>
                            ) : null}
                        </div>
                    </WizardCard>
                    <WizardCard number={2} title="Excel-Vorlage">
                        <div className="flex items-start gap-4">
                            <span
                                aria-hidden
                                className="flex size-14 shrink-0 items-center justify-center rounded-lg bg-muted text-link"
                            >
                                <FileSpreadsheet className="size-7" />
                            </span>
                            <div className="flex min-w-0 flex-col items-start gap-3">
                                <p className="text-sm text-muted-foreground">
                                    Enthält alle Spalten, auch die
                                    E-Mail-Adressen beider
                                    Erziehungsberechtigten.
                                </p>
                                {urls.template ? (
                                    <a
                                        href={urls.template}
                                        className={buttonClasses({
                                            variant: 'outline',
                                        })}
                                    >
                                        <Download aria-hidden />
                                        Vorlage herunterladen
                                    </a>
                                ) : null}
                            </div>
                        </div>
                        <div className="flex flex-col gap-3 border-t border-border pt-5">
                            <h3 className="text-lg font-semibold">
                                Pflichtangaben pro Kind
                            </h3>
                            <ul className="list-disc space-y-1 pl-5 marker:text-link">
                                {REQUIRED.map((text) => (
                                    <li key={text}>{text}</li>
                                ))}
                            </ul>
                            <h3 className="font-semibold">Optional</h3>
                            <ul className="list-disc space-y-1 pl-5 marker:text-link">
                                <li>Schulhaus, Klasse und Klassenlehrperson</li>
                            </ul>
                            <p className="text-sm text-muted-foreground">
                                Kinder ohne Klasse werden danach von Hand
                                zugeteilt.
                            </p>
                        </div>
                    </WizardCard>
                </form>
            )}
            {imports ? <ImportRuns imports={imports} /> : null}
        </ImportWizard>
    );
}
