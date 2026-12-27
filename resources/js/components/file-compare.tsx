import { Badge, Collapsible } from '@eduksx/ui';
import type { ReactNode } from 'react';
import {
    FILE_LABELS,
    FileIcon,
    SensitiveNote,
    lastExport,
} from '@/components/transfer-files';
import { kinder } from '@/lib/kinder';
import type {
    ExportCounts,
    FileField,
    FileKind,
    Transfer,
} from '@/types/closing';

function Facts({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="flex flex-col gap-4">
            {rows.map(([label, value]) => (
                <div key={label}>
                    <dt className="font-title font-bold">{label}</dt>
                    <dd className="text-sm text-muted-foreground">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Alle Spalten einer Datei in ihrer Reihenfolge; sensible und immer leere sind gekennzeichnet. */
function FieldList({ kind, fields }: { kind: FileKind; fields: FileField[] }) {
    return (
        <Collapsible
            title={`${FILE_LABELS[kind]}: alle ${fields.length} Felder`}
        >
            <ol className="grid list-decimal gap-x-10 gap-y-1 pl-8 text-sm sm:grid-cols-2">
                {fields.map((field) => (
                    <li key={field.name} className="wrap-anywhere">
                        {field.name}
                        {field.sensitive ? (
                            <Badge variant="warning" className="ml-2">
                                sensibel
                            </Badge>
                        ) : null}
                        {field.empty ? (
                            <span className="text-muted-foreground">
                                {' '}
                                (bleibt leer)
                            </span>
                        ) : null}
                    </li>
                ))}
            </ol>
        </Collapsible>
    );
}

function CompareCard({
    icon,
    title,
    subtitle,
    children,
}: {
    icon: 'list' | 'import';
    title: string;
    subtitle: string;
    children: ReactNode;
}) {
    return (
        <article className="flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6">
            <div className="flex items-center gap-4 border-b border-border pb-5">
                <FileIcon kind={icon} />
                <div className="min-w-0 border-l border-border pl-4">
                    <h3 className="font-title text-2xl font-bold wrap-anywhere">
                        {title}
                    </h3>
                    <p className="text-sm text-muted-foreground">{subtitle}</p>
                </div>
            </div>
            {children}
        </article>
    );
}

/** «Dateien vergleichen» (#644): Felder, Anzahl, offene Einteilungen, sensible Angaben und letzter Export; keine Werte. */
export function FileCompare({
    fields,
    counts,
    transfer,
    importFiles,
    classAssignment,
}: {
    fields: Record<FileKind, FileField[]>;
    counts: ExportCounts;
    transfer: Transfer;
    importFiles: { available: boolean } | null;
    classAssignment: boolean;
}) {
    const records =
        counts.exportable === 0
            ? 'Noch keine'
            : `${kinder(counts.exportable)} mit massgebender Abteilung`;
    const incomplete =
        counts.exportable === 0
            ? 'Noch keine Kinder enthalten.'
            : counts.without_house > 0 || counts.without_class > 0
              ? `${kinder(counts.without_house)} ohne Schulhaus, ${kinder(counts.without_class)} ohne Klasse. Diese Felder bleiben leer.`
              : 'Alle enthaltenen Kinder haben Schulhaus und Klasse.';
    const left = [
        counts.not_entering > 0
            ? `${kinder(counts.not_entering)} «nicht eintretend» oder «nicht einzuteilen»`
            : null,
        counts.without_placement > 0
            ? `${kinder(counts.without_placement)} ohne massgebende Abteilung`
            : null,
    ].filter(Boolean);

    return (
        <section
            aria-labelledby="vergleich-titel"
            className="flex flex-col gap-5"
        >
            <h2
                id="vergleich-titel"
                className="font-title text-2xl font-bold sm:text-3xl"
            >
                CSV-Dateien im Vergleich
            </h2>
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <CompareCard
                    icon="list"
                    title={FILE_LABELS.list}
                    subtitle={`${fields.list.length} Spalten · aktueller Stand`}
                >
                    <Facts
                        rows={[
                            ['Kennungen', 'Registry-ID, Escola-ID'],
                            ['Personalien', 'Nachname, Vorname, Geburtsdatum'],
                            ['Primarstufe', 'Primarschule, Klasse Primar'],
                            [
                                'Sekundarstufe',
                                'Abteilung, Schulhaus Sek, Klasse Sek',
                            ],
                            ['Datensätze', records],
                            ['Letzter Export', lastExport(transfer, 'list')],
                        ]}
                    />
                    <p className="rounded-lg border border-info bg-info-soft p-4 text-sm text-foreground">
                        {classAssignment
                            ? incomplete
                            : 'Schulhaus und Klasse der Sek bleiben leer, weil die Klasseneinteilung nicht über die Registry läuft.'}
                    </p>
                    <FieldList kind="list" fields={fields.list} />
                </CompareCard>
                <CompareCard
                    icon="import"
                    title="CMI und Escola"
                    subtitle={`Importdateien · CSV mit ${fields.cmi.length} bzw. ${fields.escola.length} Feldern`}
                >
                    <Facts
                        rows={[
                            [
                                'Umfang',
                                'Alle Angaben der Gemeindelisten, auch zu den Erziehungsberechtigten',
                            ],
                            [
                                'Einteilung',
                                !classAssignment
                                    ? 'Schulhaus Sek und Klasse Sek bleiben leer. Die Abteilung steht nur in der CMI-Datei.'
                                    : 'Klasse Sek. Schulhaus Sek und Abteilung stehen nur in der CMI-Datei.',
                            ],
                            ['Letzte Spalte', 'Registry-ID'],
                            [
                                'Datensätze',
                                importFiles?.available === false
                                    ? `${records}, verfügbar nach Abschluss der Klasseneinteilung`
                                    : records,
                            ],
                            [
                                'Letzter Export',
                                `CMI: ${lastExport(transfer, 'cmi')} · Escola: ${lastExport(transfer, 'escola')}`,
                            ],
                        ]}
                    />
                    <SensitiveNote title="Sensible Daten enthalten">
                        <p>
                            AHV-Nummer, Konfession, ISR, Gesundheit und
                            Ernährung, dazu Sprache und Herkunft.
                        </p>
                    </SensitiveNote>
                    <div className="flex flex-col gap-2">
                        <FieldList kind="cmi" fields={fields.cmi} />
                        <FieldList kind="escola" fields={fields.escola} />
                    </div>
                </CompareCard>
            </div>
            {left.length > 0 ? (
                <p className="text-sm text-muted-foreground">
                    In keiner Datei enthalten: {left.join(' und ')}.
                </p>
            ) : null}
        </section>
    );
}
