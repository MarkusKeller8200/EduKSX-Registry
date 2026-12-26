import { Head, Link, usePage } from '@inertiajs/react';
import { Alert, Badge, buttonClasses } from '@eduksx/ui';
import { RoundSelect } from '@/components/overview-layout';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { kinder } from '@/lib/kinder';
import type { SharedProps } from '@/types/shared';

/** Export der eingeteilten Lernenden (#116): nur Zahlen, nur mit Recht */
type ExportCounts = {
    exportable: number;
    not_entering: number;
    without_placement: number;
};

/** Importdateien für CMI und Escola (#142): nur ob verfügbar, nur mit Recht */
type EscolaFile = { available: boolean };

/** Zielsysteme der Importdateien (#142) */
const ESCOLA_FILE_FORMATS = [
    {
        format: 'cmi',
        label: 'Für CMI (103 Spalten)',
        hint: 'Spalten wie die Vorlage der Sek «SUS Eintritt (CMI Import)»; mit Sek-Schulhaus, Sek-Klasse und Abteilung.',
    },
    {
        format: 'escola',
        label: 'Für Escola (65 Spalten)',
        hint: 'Spalten wie der Escola-Export der Primar; Klasse = Sek-Klasse, ohne Abteilung.',
    },
] as const;

const EXPORT_COLUMNS = [
    'Registry-ID',
    'Escola-ID',
    'Nachname',
    'Vorname',
    'Geburtsdatum',
    'Abteilung',
    'Primarschule',
    'Klasse Primar',
    'Schulhaus Sek',
    'Klasse Sek',
];

/**
 * «Übertritt › Abschluss und Export» (#572): CSV-Export der eingeteilten Lernenden (#116) und Importdateien für CMI und
 * Escola (#142). Ohne «einschulung» in der Adresse die aktuelle Einschulung, auch eine abgeschlossene.
 */
export default function Closing({
    rounds,
    round,
    export: exportCounts,
    escola_file: escolaFile,
}: {
    rounds: { id: string; name: string }[];
    round: { id: string; name: string; status_label: string } | null;
    export: ExportCounts | null;
    escola_file: EscolaFile | null;
}) {
    const { features } = usePage<SharedProps>().props;
    // Klasseneinteilung ruht in der Januar-Fassung (#344): Dateien ohne Schulhaus und Klasse
    const classAssignment = features?.class_assignment === true;

    return (
        <AdminLayout>
            <Head title="Abschluss und Export" />
            <PageBand
                title="Abschluss und Export"
                badges={
                    round !== null ? (
                        <>
                            <Badge variant="outline">{round.name}</Badge>
                            <Badge variant="outline">
                                {round.status_label}
                            </Badge>
                        </>
                    ) : null
                }
            />
            {round === null ? (
                <Alert variant="info">
                    Noch keine Einschulung.{' '}
                    <Link
                        href="/verwaltung/einschulungen"
                        className="underline underline-offset-4"
                    >
                        Zu Vorbereitung und Planung
                    </Link>
                </Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/verwaltung/abschluss"
                        rounds={rounds}
                        round={round}
                    />
                    {exportCounts !== null ? (
                        <PageSection
                            title="Export der eingeteilten Lernenden (CSV)"
                            columns={1}
                            description={
                                <SectionNote>
                                    Die Spalten «Schulhaus Sek» und «Klasse Sek»
                                    kommen aus der Schulhaus- und
                                    Klasseneinteilung (Schritt 11). Sie bleiben
                                    leer für Kinder, die noch nicht eingeteilt
                                    sind, bzw. «Klasse Sek» für Kinder, deren
                                    Klasse noch offen ist.
                                </SectionNote>
                            }
                        >
                            {exportCounts.exportable === 0 ? (
                                <p>
                                    Noch kein Kind hat eine massgebende
                                    Abteilung. Der Export ist möglich, sobald
                                    Abteilungen festgelegt sind.
                                </p>
                            ) : (
                                <p>
                                    Für den Import in Escola. Die Datei enthält{' '}
                                    {kinder(exportCounts.exportable)} der
                                    Einschulung «{round.name}» mit massgebender
                                    Abteilung. Nicht enthalten: Kinder «nicht
                                    eintretend» oder «nicht einzuteilen» (
                                    {exportCounts.not_entering}) und Kinder ohne
                                    massgebende Abteilung (
                                    {exportCounts.without_placement}).
                                </p>
                            )}
                            <div className="text-sm">
                                <p id="export-columns">Spalten:</p>
                                <ul
                                    aria-labelledby="export-columns"
                                    className="list-disc pl-5"
                                >
                                    {EXPORT_COLUMNS.map((column) => (
                                        <li key={column}>{column}</li>
                                    ))}
                                </ul>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Die Datei zeigt den aktuellen Stand; die
                                Abteilung kann sich durch Schulpflege oder
                                Rekurs noch ändern.
                            </p>
                            {exportCounts.exportable > 0 ? (
                                <>
                                    <p
                                        id="export-privacy"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Die Datei enthält Personendaten. Nur auf
                                        schuleigenen Geräten bzw. Ablagen
                                        speichern, nicht per E-Mail versenden
                                        und nach dem Import löschen. Der
                                        Download wird protokolliert.
                                    </p>
                                    <div>
                                        <a
                                            href={`/verwaltung/einschulungen/${round.id}/export/einteilung.csv`}
                                            download
                                            aria-describedby="export-privacy"
                                            className={buttonClasses({
                                                variant: 'outline',
                                            })}
                                        >
                                            Export herunterladen (CSV)
                                        </a>
                                    </div>
                                </>
                            ) : null}
                        </PageSection>
                    ) : null}

                    {escolaFile !== null ? (
                        <PageSection
                            title="Importdateien für CMI und Escola (CSV)"
                            columns={1}
                            description={
                                <SectionNote>
                                    Alle Angaben der Gemeindelisten der
                                    eintretenden Kinder mit massgebender
                                    Abteilung, zum Einlesen in CMI oder Escola.{' '}
                                    {classAssignment
                                        ? 'Mit Sek-Schulhaus und Sek-Klasse.'
                                        : 'Die Spalten für Sek-Schulhaus und Sek-Klasse bleiben leer, weil die Klasseneinteilung nicht über die Registry läuft.'}{' '}
                                    Enthält auch AHV-Nummer und besondere
                                    Angaben (Konfession, ISR, Gesundheit,
                                    Ernährung). Die letzte Spalte ist die
                                    Registry-ID (eindeutige Kennung des Kindes).
                                </SectionNote>
                            }
                        >
                            {escolaFile.available ? (
                                <>
                                    <p
                                        id="escola-file-privacy"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Die Datei enthält besonders
                                        schützenswerte Personendaten. Nur auf
                                        schuleigenen Geräten bzw. Ablagen
                                        speichern, nicht per E-Mail versenden
                                        und nach dem Einlesen in CMI bzw. Escola
                                        löschen. Der Download wird
                                        protokolliert. Die PDFs eines Kindes
                                        tragen dieselbe Registry-ID im
                                        Dateinamen.
                                    </p>
                                    <ul className="flex flex-col gap-3">
                                        {ESCOLA_FILE_FORMATS.map((item) => (
                                            <li
                                                key={item.format}
                                                className="flex flex-col gap-1"
                                            >
                                                <div>
                                                    <a
                                                        href={`/verwaltung/einschulungen/${round.id}/export/${item.format}-import.csv`}
                                                        download
                                                        aria-describedby={`escola-file-${item.format} escola-file-privacy`}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    'outline',
                                                            },
                                                        )}
                                                    >
                                                        {item.label}
                                                    </a>
                                                </div>
                                                <p
                                                    id={`escola-file-${item.format}`}
                                                    className="text-sm text-muted-foreground"
                                                >
                                                    {item.hint}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            ) : (
                                <p>
                                    Die Importdateien stehen bereit, sobald die
                                    Klasseneinteilung abgeschlossen ist.
                                </p>
                            )}
                        </PageSection>
                    ) : null}
                </>
            )}
        </AdminLayout>
    );
}
