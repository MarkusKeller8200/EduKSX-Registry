import { Link, router } from '@inertiajs/react';
import {
    Button,
    TableCell,
    TableRow,
    buttonClasses,
    cn,
    formatDateTime,
} from '@eduksx/ui';
import {
    ArrowRight,
    Database,
    Download,
    FileCheck2,
    ShieldAlert,
    Table2,
} from '@eduksx/ui/lucide';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import type { MouseEvent, ReactNode } from 'react';
import { useId } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection, SectionNote } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { kinder } from '@/lib/kinder';
import { ensureStepUp } from '@/lib/step-up';
import type {
    ClosingEffects,
    ClosingRound,
    ExportCounts,
    FileKind,
    Transfer,
} from '@/types/closing';
import { formatDate } from '@/types/shared';

export const FILE_LABELS: Record<FileKind, string> = {
    list: 'Lernendenliste',
    cmi: 'CMI-Importdatei',
    escola: 'Escola-Importdatei',
};

/** Knöpfe im Stil «Klassisch» */
const FILE_BUTTONS: Record<FileKind, string> = {
    list: 'Liste (CSV)',
    cmi: 'CMI-Datei',
    escola: 'Escola-Datei',
};

const FILE_PATHS: Record<FileKind, string> = {
    list: 'einteilung.csv',
    cmi: 'cmi-import.csv',
    escola: 'escola-import.csv',
};

const DECISIONS_TEXT =
    'Je Klasse eine ZIP-Datei mit einem PDF je Kind für das Schülerdossier. Was fehlt, steht vor dem Herunterladen.';

/** Symbol einer Datei auf farbiger Fläche, rein schmückend. */
export function FileIcon({ kind }: { kind: 'list' | 'import' | 'documents' }) {
    const Icon = { list: Table2, import: Database, documents: FileCheck2 }[
        kind
    ];

    return (
        <span
            aria-hidden
            className={cn(
                'flex size-14 shrink-0 items-center justify-center rounded-xl sm:size-20',
                kind !== 'import'
                    ? 'bg-secondary text-secondary-foreground'
                    : 'bg-(--value-violet-soft) text-(--value-violet-foreground)',
            )}
        >
            <Icon className="size-7 sm:size-10" strokeWidth={1.5} />
        </span>
    );
}

/** Hinweis auf sensible Personendaten in den Importdateien. */
export function SensitiveNote({
    title,
    children,
    id,
}: {
    title?: string;
    children: ReactNode;
    id?: string;
}) {
    return (
        <div
            id={id}
            className="flex items-start gap-4 rounded-lg border border-warning bg-warning-soft p-4 text-sm text-foreground"
        >
            <ShieldAlert className="size-7 shrink-0 text-warning" aria-hidden />
            <div className="flex min-w-0 flex-col gap-1 border-l border-warning pl-4">
                {title ? (
                    <p className="font-title text-lg font-bold">{title}</p>
                ) : null}
                {children}
            </div>
        </div>
    );
}

export function lastExport(transfer: Transfer, kind: FileKind): string {
    const last = transfer.downloads[kind];

    return last === null
        ? 'noch nie'
        : `${formatDateTime(last.at)} (${kinder(last.count)}${last.number === null ? '' : last.number ? ', mit AHV-Nummer' : ', ohne AHV-Nummer'})`;
}

/**
 * Download mit frischem zweitem Faktor: Der Code wird vorher in einem Fenster abgefragt, sonst speicherte der Browser die
 * Bestätigungsseite als Datei. Danach den Zeitpunkt des letzten Exports neu laden.
 */
function DownloadButton({
    round,
    kind,
    label,
    ready,
    describedBy,
    className,
}: {
    round: ClosingRound;
    kind: FileKind;
    label: string;
    ready: boolean;
    describedBy: string;
    className?: string;
}) {
    const icon = <Download className="size-4" aria-hidden />;
    if (!ready) {
        return (
            <Button
                variant="outline"
                disabled
                aria-describedby={describedBy}
                className={className}
            >
                {icon}
                {label}
            </Button>
        );
    }
    const href = `/verwaltung/einschulungen/${round.id}/export/${FILE_PATHS[kind]}`;
    const start = async (event: MouseEvent<HTMLAnchorElement>) => {
        event.preventDefault();
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        const link = document.createElement('a');
        link.href = href;
        link.download = '';
        link.click();
        window.setTimeout(
            () => router.reload({ only: ['transfer', 'checklist'] }),
            2500,
        );
    };

    return (
        <a
            href={href}
            download
            aria-describedby={describedBy}
            onClick={(event) => void start(event)}
            className={buttonClasses({ variant: 'outline', className })}
        >
            {icon}
            {label}
        </a>
    );
}

function FileRow({
    icon,
    title,
    children,
    action,
}: {
    icon: 'list' | 'import' | 'documents';
    title: string;
    children: ReactNode;
    action: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-4 p-4 sm:p-6 lg:flex-row lg:items-center">
            <div className="flex min-w-0 flex-1 items-start gap-4 sm:gap-6">
                <FileIcon kind={icon} />
                <div className="flex min-w-0 flex-col gap-1.5">
                    <h3 className="font-title text-xl font-bold wrap-anywhere hyphens-auto sm:text-2xl">
                        {title}
                    </h3>
                    {children}
                </div>
            </div>
            <div className="flex flex-wrap gap-2 lg:justify-end">{action}</div>
        </div>
    );
}

/** Weg zum Bereich, der eine Voraussetzung erfüllt */
function NextLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <TextLink href={href} className="gap-1.5">
            {children}
            <ArrowRight className="size-4" aria-hidden />
        </TextLink>
    );
}

/**
 * Bereich «Datenübernahme» (#644): Lernendenliste und Importdateien für CMI und Escola. Was noch fehlt, steht bei der
 * Datei, mit Link zum zuständigen Bereich.
 */
export function TransferFiles({
    round,
    counts,
    importFiles,
    transfer,
    classAssignment,
    effects,
    compareUrl,
    signedDecisions,
}: {
    round: ClosingRound;
    counts: ExportCounts | null;
    /** null: kein Recht oder Einschulung gesperrt */
    importFiles: { available: boolean } | null;
    transfer: Transfer;
    /** Klasseneinteilung läuft über die Registry (#344) */
    classAssignment: boolean;
    effects: ClosingEffects | null;
    /** Ansicht «Dateien vergleichen» */
    compareUrl: string;
    /** Seite «Unterschriebene Entscheide» (#732) */
    signedDecisions: boolean;
}) {
    const id = useId();
    const placed = counts !== null && counts.exportable > 0;
    const importReady = placed && importFiles?.available === true;
    const base = `/verwaltung/einschulungen/${round.id}`;
    const decisionsUrl = `${base}/unterschriebene-entscheide`;
    const missing = [
        classAssignment && counts && counts.without_house > 0
            ? `${kinder(counts.without_house)} ohne Schulhaus`
            : null,
        classAssignment && counts && counts.without_class > 0
            ? `${kinder(counts.without_class)} ohne Klasse`
            : null,
        counts && counts.without_placement > 0
            ? `${kinder(counts.without_placement)} ohne Abteilung (nicht enthalten)`
            : null,
    ].filter(Boolean);
    // Spalte «LP» der CMI-Datei (#736, #870)
    const teacherHint =
        !classAssignment || counts === null || effects === null
            ? null
            : effects.class_teachers === 'deleted'
              ? `Seit dem ${formatDate(effects.work_deleted_on)} sind keine Klassenlehrpersonen der Sek mehr gespeichert: In der CMI-Datei bleibt die Spalte «LP» leer.`
              : [
                    counts.without_teacher > 0
                        ? `${kinder(counts.without_teacher)} ohne erfasste Klassenlehrperson der Sek: In der CMI-Datei bleibt die Spalte «LP» leer.`
                        : null,
                    effects.class_teachers === 'present'
                        ? `Die CMI-Datei enthält die Klassenlehrpersonen der Sek nur vor dem ${formatDate(effects.work_deleted_on)}, dann löscht die Registry sie.`
                        : null,
                ]
                    .filter(Boolean)
                    .join(' ') || null;
    const allocation = `/verwaltung/zuteilung?einschulung=${round.id}`;

    const classic = useStil() === 'klassisch';
    if (classic) {
        const protection = (
            <p id={`${id}-schutz`}>
                Alle Dateien enthalten Personendaten. Nur auf schuleigenen
                Geräten bzw. Ablagen speichern, nicht per E-Mail versenden und
                nach dem Einlesen löschen. Jeder Download wird protokolliert.
            </p>
        );
        const importText = round.held
            ? 'Gesperrt nach dem Zurückspielen einer Sicherung, bis der Stand bestätigt ist.'
            : importReady && counts !== null
              ? `${kinder(counts.exportable)} mit allen Angaben der Gemeindelisten${classAssignment ? ', Sek-Schulhaus und Sek-Klasse.' : '. Sek-Schulhaus und Sek-Klasse bleiben leer, weil die Klasseneinteilung nicht über die Registry läuft.'}`
              : importFiles?.available
                ? 'Verfügbar, sobald Abteilungen zugeteilt sind.'
                : 'Verfügbar nach Abschluss der Klasseneinteilung.';
        const importNext = round.held
            ? { href: base, label: 'Stand prüfen' }
            : importReady
              ? null
              : importFiles?.available
                ? { href: allocation, label: 'Zur Zuteilung' }
                : {
                      href: `${base}/klasseneinteilung`,
                      label: 'Zur Einteilung',
                  };
        const files: {
            kind: FileKind;
            ready: boolean;
            text: string;
            next: { href: string; label: string } | null;
        }[] = [
            ...(counts !== null
                ? [
                      {
                          kind: 'list' as const,
                          ready: placed,
                          text: placed
                              ? `${kinder(counts.exportable)} mit massgebender Abteilung, aktueller Stand.${missing.length > 0 ? ` Noch offen: ${missing.join(', ')}.` : ''}`
                              : 'Noch keinem Kind ist eine Abteilung zugeteilt.',
                          next: placed
                              ? null
                              : { href: allocation, label: 'Zur Zuteilung' },
                      },
                  ]
                : []),
            ...(importFiles !== null || round.held
                ? (['cmi', 'escola'] as const).map((kind) => ({
                      kind,
                      ready: importReady,
                      text:
                          kind === 'cmi' && importReady && teacherHint !== null
                              ? `${importText} ${teacherHint}`
                              : importText,
                      next: importNext,
                  }))
                : []),
        ];

        return (
            <PageSection
                number={1}
                title="Datenübernahme"
                panel={false}
                description={
                    <>
                        {importFiles !== null || round.held ? (
                            <div id={`${id}-sensibel`}>
                                <SectionNote>
                                    Die Importdateien für CMI und Escola
                                    enthalten sensible Personendaten. Die
                                    AHV-Nummer ist nicht dabei: Mit ihr lädt das
                                    Sekretariat die Dateien unter
                                    «Unterschriebene Entscheide».
                                </SectionNote>
                            </div>
                        ) : null}
                        {protection}
                    </>
                }
            >
                <ClassicTable
                    title="Dateien (CSV)"
                    empty=""
                    actions={
                        <ButtonRow stack={false} className={BUTTON_COLUMNS[2]}>
                            <Link
                                href={compareUrl}
                                className={buttonClasses({
                                    variant: 'outline',
                                    className: 'col-start-2',
                                })}
                            >
                                Vergleichen
                                <span className="sr-only"> der Dateien</span>
                            </Link>
                        </ButtonRow>
                    }
                    columns={[
                        { label: 'Datei', width: 'w-48' },
                        { label: 'Inhalt und Stand' },
                        { label: 'Letzter Export', width: 'w-48' },
                        { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                    ]}
                >
                    {files.map(({ kind, ready, text, next }) => (
                        <TableRow key={kind}>
                            <TableCell className="font-medium">
                                {FILE_LABELS[kind]}
                            </TableCell>
                            <TableCell id={`${id}-${kind}`}>{text}</TableCell>
                            <TableCell>{lastExport(transfer, kind)}</TableCell>
                            <TableCell>
                                <ButtonRow
                                    stack={false}
                                    className={BUTTON_COLUMNS[2]}
                                >
                                    {next !== null ? (
                                        <Link
                                            href={next.href}
                                            className={buttonClasses({
                                                variant: 'outline',
                                            })}
                                        >
                                            {next.label}
                                        </Link>
                                    ) : null}
                                    <DownloadButton
                                        round={round}
                                        kind={kind}
                                        label={FILE_BUTTONS[kind]}
                                        ready={ready}
                                        describedBy={`${id}-${kind}${kind === 'list' ? '' : ` ${id}-sensibel`} ${id}-schutz`}
                                        className="col-start-2"
                                    />
                                </ButtonRow>
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
                {signedDecisions ? (
                    <ClassicTable
                        title="Dokumente (PDF)"
                        empty=""
                        columns={[
                            { label: 'Dokumente', width: 'w-48' },
                            { label: 'Inhalt' },
                            { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                        ]}
                    >
                        {[
                            <TableRow key="entscheide">
                                <TableCell className="font-medium">
                                    Unterschriebene Entscheide
                                </TableCell>
                                <TableCell>{DECISIONS_TEXT}</TableCell>
                                <TableCell>
                                    <ButtonRow
                                        stack={false}
                                        className={BUTTON_COLUMNS[2]}
                                    >
                                        <Link
                                            href={decisionsUrl}
                                            className={buttonClasses({
                                                variant: 'outline',
                                                className: 'col-start-2',
                                            })}
                                        >
                                            Öffnen
                                            <span className="sr-only">
                                                : Unterschriebene Entscheide
                                            </span>
                                        </Link>
                                    </ButtonRow>
                                </TableCell>
                            </TableRow>,
                        ]}
                    </ClassicTable>
                ) : null}
            </PageSection>
        );
    }

    return (
        <section
            aria-labelledby={`${id}-titel`}
            className="divide-y divide-border rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <h2 id={`${id}-titel`} className="sr-only">
                Datenübernahme
            </h2>
            {counts !== null ? (
                <FileRow
                    icon="list"
                    title={FILE_LABELS.list}
                    action={
                        <DownloadButton
                            round={round}
                            kind="list"
                            label="CSV herunterladen"
                            ready={placed}
                            describedBy={`${id}-liste ${id}-schutz`}
                        />
                    }
                >
                    <div
                        id={`${id}-liste`}
                        className="flex flex-col gap-1 text-sm text-muted-foreground"
                    >
                        {placed ? (
                            <>
                                <p>
                                    {kinder(counts.exportable)} mit massgebender
                                    Abteilung, aktueller Stand.
                                </p>
                                {missing.length > 0 ? (
                                    <p>Noch offen: {missing.join(', ')}.</p>
                                ) : null}
                                <p>
                                    Letzter Export:{' '}
                                    {lastExport(transfer, 'list')}
                                </p>
                            </>
                        ) : (
                            <p>
                                Noch keinem Kind ist eine Abteilung zugeteilt.
                            </p>
                        )}
                    </div>
                    {placed ? null : (
                        <NextLink href={allocation}>Zur Zuteilung</NextLink>
                    )}
                </FileRow>
            ) : null}
            {importFiles !== null || round.held ? (
                <FileRow
                    icon="import"
                    title="Importdateien für CMI und Escola"
                    action={
                        <>
                            <DownloadButton
                                round={round}
                                kind="cmi"
                                label="CMI-Datei"
                                ready={importReady}
                                describedBy={`${id}-import ${id}-sensibel ${id}-schutz`}
                            />
                            <DownloadButton
                                round={round}
                                kind="escola"
                                label="Escola-Datei"
                                ready={importReady}
                                describedBy={`${id}-import ${id}-sensibel ${id}-schutz`}
                            />
                        </>
                    }
                >
                    <div
                        id={`${id}-import`}
                        className="flex flex-col gap-1 text-sm text-muted-foreground"
                    >
                        {round.held ? (
                            <p>
                                Gesperrt nach dem Zurückspielen einer Sicherung,
                                bis der Stand bestätigt ist.
                            </p>
                        ) : importReady ? (
                            <>
                                <p>
                                    {kinder(counts.exportable)} mit allen
                                    Angaben der Gemeindelisten
                                    {classAssignment
                                        ? ', Sek-Schulhaus und Sek-Klasse.'
                                        : '. Sek-Schulhaus und Sek-Klasse bleiben leer, weil die Klasseneinteilung nicht über die Registry läuft.'}
                                </p>
                                {teacherHint !== null ? (
                                    <p>{teacherHint}</p>
                                ) : null}
                                <p>
                                    Letzter Export für CMI:{' '}
                                    {lastExport(transfer, 'cmi')}
                                </p>
                                <p>
                                    Letzter Export für Escola:{' '}
                                    {lastExport(transfer, 'escola')}
                                </p>
                            </>
                        ) : importFiles?.available ? (
                            <p>Verfügbar, sobald Abteilungen zugeteilt sind.</p>
                        ) : (
                            <p>
                                Verfügbar nach Abschluss der Klasseneinteilung.
                            </p>
                        )}
                    </div>
                    {round.held ? (
                        <NextLink href={base}>Stand prüfen</NextLink>
                    ) : importReady ? null : importFiles?.available ? (
                        <NextLink href={allocation}>Zur Zuteilung</NextLink>
                    ) : (
                        <NextLink href={`${base}/klasseneinteilung`}>
                            Zur Klasseneinteilung
                        </NextLink>
                    )}
                </FileRow>
            ) : null}
            {signedDecisions ? (
                <FileRow
                    icon="documents"
                    title="Unterschriebene Entscheide"
                    action={
                        <Link
                            href={decisionsUrl}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Klasse wählen
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {DECISIONS_TEXT}
                    </p>
                </FileRow>
            ) : null}
            <div className="flex flex-col gap-3 p-4 sm:p-6">
                {importFiles !== null || round.held ? (
                    <SensitiveNote id={`${id}-sensibel`}>
                        <p className="font-semibold">
                            Die Importdateien enthalten sensible Personendaten.
                        </p>
                        <p>
                            Die AHV-Nummer ist nicht dabei. Mit ihr lädt das
                            Sekretariat die Dateien unter «Unterschriebene
                            Entscheide».
                        </p>
                    </SensitiveNote>
                ) : null}
                <p
                    id={`${id}-schutz`}
                    className="text-sm text-muted-foreground"
                >
                    Alle Dateien enthalten Personendaten. Nur auf schuleigenen
                    Geräten bzw. Ablagen speichern, nicht per E-Mail versenden
                    und nach dem Einlesen löschen. Jeder Download wird
                    protokolliert.
                </p>
            </div>
        </section>
    );
}
