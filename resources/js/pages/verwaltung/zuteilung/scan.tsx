import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Dialog,
    Field,
    Input,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import {
    ACCEPT,
    formatCode,
    normalizeCode,
    readScans,
    releasePages,
    TooManyPages,
    UnsupportedFile,
} from '@/lib/scan-reader';
import type { ScanPage } from '@/lib/scan-reader';
import { formatDate } from '@/types/shared';

type Entry = {
    index: number;
    pages: number[];
    status:
        | 'ready'
        | 'confirmed'
        | 'scan_missing'
        | 'paper_only'
        | 'stale'
        | 'not_confirmable'
        | 'no_right'
        | 'unknown';
    status_label: string;
    selectable: boolean;
    /** false: Auf dem Blatt kann die AHV-Nummer stehen, nur das Papier zählt (#520) */
    stores_scan: boolean;
    student: {
        id: string;
        name: string;
        class: string | null;
        school: string;
    } | null;
    document: string | null;
    document_label: string | null;
    printed_on: string | null;
};

type Limits = { pages: number; file_mb: number; pages_per_document: number };

/** Hinweis je Stand in der Prüfliste */
const REASONS: Record<string, string> = {
    stale: 'Der Code gehört zu einem älteren Stand. Bitte das aktuelle Blatt drucken und unterschreiben lassen.',
    not_confirmable:
        'Das Dokument ist noch nicht abgeschlossen. Bitte das Blatt zu den Unterlagen des Kindes legen.',
    no_right:
        'Für dieses Dokument fehlt Ihnen das Recht. Bitte das Blatt der Schulleitung geben.',
    unknown:
        'Diesen Code gibt es nicht. Bitte den Code auf dem Blatt prüfen und von Hand eintragen.',
};

function pagesLabel(pages: number[]): string {
    return pages.length === 1
        ? `Seite ${pages[0]}`
        : `Seiten ${pages.join(', ')}`;
}

function entriesLabel(count: number): string {
    return `${count} ${count === 1 ? 'Eintrag' : 'Einträge'}`;
}

/**
 * Zuteilung › Scan einlesen (#231, Paket P, Auflagen 770–779): Stapel-Scan wählen, die Dokumentcodes werden im Browser
 * erkannt (nichts verlässt den Browser ausser den Codes), der Server ordnet sie Kind und Dokument zu. Für die gewählten
 * Einträge «Papier liegt vor» bestätigen und den Scan verschlüsselt ablegen (Löschfrist). Seiten ohne lesbaren Code und
 * Probleme stehen in der Prüfliste; zuordnen dort nur über den gedruckten Code.
 */
export default function ScanImport({
    entries,
    batch,
    limits,
}: {
    entries: Entry[];
    /** zufällige ID des geprüften Stapels; Ablegen nur mit ihr (kein Vertauschen über ein zweites Fenster) */
    batch: string | null;
    limits: Limits;
}) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>()
        .props;
    const [pages, setPages] = useState<ScanPage[]>([]);
    const pagesRef = useRef<ScanPage[]>([]);
    const [files, setFiles] = useState<File[]>([]);
    const [reading, setReading] = useState<string | null>(null);
    const [readError, setReadError] = useState<string | null>(null);
    const [checking, setChecking] = useState(false);
    const [excluded, setExcluded] = useState<Set<number>>(new Set());
    const [dialog, setDialog] = useState(false);
    const [checked, setChecked] = useState(false);
    const [tried, setTried] = useState(false);
    const [storing, setStoring] = useState<string | null>(null);
    const [summary, setSummary] = useState<string | null>(null);
    const [preview, setPreview] = useState<ScanPage | null>(null);
    const [manual, setManual] = useState<Record<number, string>>({});
    const [manualError, setManualError] = useState<Record<number, string>>({});

    // Vorschaubilder beim Verlassen freigeben (Auflage 771)
    useEffect(() => () => releasePages(pagesRef.current), []);

    const byNumber = new Map(pages.map((p) => [p.page, p]));
    const loaded = pages.length > 0;
    const assigned = entries.filter((e) =>
        ['ready', 'scan_missing', 'paper_only', 'confirmed'].includes(e.status),
    );
    const problems = entries.filter(
        (e) =>
            !['ready', 'scan_missing', 'paper_only', 'confirmed'].includes(
                e.status,
            ),
    );
    const known = new Set(entries.flatMap((e) => e.pages));
    const withoutCode = pages.filter((p) => !known.has(p.page) && !p.code);
    const selected = assigned.filter(
        (e) =>
            e.selectable &&
            !excluded.has(e.index) &&
            e.pages.every((n) => byNumber.has(n)),
    );

    const withoutScan = selected.filter((e) => !e.stores_scan).length;

    function check(list: ScanPage[]) {
        setChecking(true);
        setExcluded(new Set());
        setSummary(null);
        router.post(
            '/verwaltung/zuteilung/scan',
            {
                pages: list
                    .filter((p) => p.code)
                    .map((p) => ({ page: p.page, code: p.code ?? '' })),
            },
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setChecking(false),
            },
        );
    }

    async function read() {
        setReadError(null);
        setSummary(null);
        releasePages(pagesRef.current);
        pagesRef.current = [];
        setPages([]);
        setManual({});
        setManualError({});
        setReading('Datei wird geöffnet …');
        try {
            const list = await readScans(files, limits.pages, setReading);
            pagesRef.current = list;
            setPages(list);
            check(list);
        } catch (e) {
            setReadError(
                e instanceof TooManyPages
                    ? `Der Stapel hat mehr als ${limits.pages} Seiten. Bitte aufteilen.`
                    : e instanceof UnsupportedFile
                      ? `«${e.message}» lässt sich nicht einlesen. Erlaubt sind PDF, PNG und JPEG bis ${limits.file_mb} MB.`
                      : 'Der Scan liess sich nicht lesen. Ist die Datei beschädigt oder mit einem Passwort geschützt?',
            );
        } finally {
            setReading(null);
        }
    }

    function applyManual(page: number) {
        const code = normalizeCode(manual[page] ?? '');
        if (code === null) {
            setManualError({
                ...manualError,
                [page]: 'Diesen Code gibt es nicht. Bitte die Eingabe prüfen.',
            });

            return;
        }
        setManualError({ ...manualError, [page]: '' });
        const list = pages.map((p) =>
            p.page === page ? { ...p, code, manual: true } : p,
        );
        pagesRef.current = list;
        setPages(list);
        check(list);
    }

    function store(entry: Entry): Promise<boolean> {
        const files = entry.pages.map((n) => {
            const page = byNumber.get(n);

            return new File([page?.image ?? new Blob()], `seite-${n}.jpg`, {
                type: 'image/jpeg',
            });
        });

        return new Promise((resolve) => {
            router.post(
                `/verwaltung/zuteilung/scan/${entry.index}/ablegen`,
                {
                    confirm: true,
                    batch: batch ?? '',
                    page_numbers: entry.pages,
                    ...(entry.stores_scan ? { pages: files } : {}),
                },
                {
                    forceFormData: true,
                    preserveState: true,
                    preserveScroll: true,
                    onSuccess: () => resolve(true),
                    onError: () => resolve(false),
                },
            );
        });
    }

    async function storeAll() {
        const list = selected;
        let stored = 0;
        let paperOnly = 0;
        let failed = 0;
        for (const [i, entry] of list.entries()) {
            setStoring(`Eintrag ${i + 1} von ${list.length} wird abgelegt …`);
            if (await store(entry)) {
                if (entry.stores_scan) {
                    stored++;
                } else {
                    paperOnly++;
                }
            } else {
                failed++;
            }
        }
        setStoring(null);
        setDialog(false);
        setChecked(false);
        setTried(false);
        setSummary(
            [
                stored > 0 || paperOnly === 0
                    ? `Papier liegt vor, Scan abgelegt: ${entriesLabel(stored)}.`
                    : '',
                paperOnly > 0
                    ? `Papier liegt vor, Scan nicht gespeichert: ${entriesLabel(paperOnly)}. Dort kann die AHV-Nummer stehen; das Papier bitte aufbewahren.`
                    : '',
                failed > 0
                    ? `${failed} nicht möglich, siehe Meldung oben und Spalte «Stand».`
                    : '',
            ]
                .filter(Boolean)
                .join(' '),
        );
    }

    const problem = errors.pages ?? errors.scan ?? errors.confirm;

    return (
        <AdminLayout>
            <Head title="Zuteilung – Scan einlesen" />
            <PageBand
                title="Scan einlesen"
                back={{ href: '/verwaltung/zuteilung', label: 'Zuteilung' }}
            >
                Unterschriebene Blätter als Stapel scannen und hier einlesen.
                Die Registry erkennt den Dokumentcode jeder Seite, ordnet sie
                dem Kind zu und legt den Scan verschlüsselt ab.
            </PageBand>
            {problem ? (
                <Alert variant="destructive" announce>
                    {problem}
                </Alert>
            ) : null}
            {summary ? (
                <Alert variant="success" announce>
                    {summary}
                </Alert>
            ) : null}

            <PageSection
                number={1}
                title="Scan wählen"
                description={
                    <>
                        <p>
                            PDF, PNG oder JPEG, höchstens {limits.file_mb} MB je
                            Datei und {limits.pages} Seiten. Die Codes werden
                            hier im Browser gelesen; an die Registry gehen nur
                            die Codes und die Seiten der Einträge, die Sie
                            ablegen.
                        </p>
                        <p>
                            Abgelegte Scans werden nach der Löschfrist
                            automatisch gelöscht, ebenso wenn die Verwaltung das
                            Formular wieder öffnet. Die Datei auf dem Scanner
                            oder Laufwerk bitte danach löschen. Kann auf einem
                            Formular die AHV-Nummer stehen, wird nur das Papier
                            bestätigt und der Scan nicht gespeichert.
                        </p>
                    </>
                }
                columns={1}
            >
                <form
                    className="flex max-w-md flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void read();
                    }}
                >
                    <Field label="Datei" required>
                        <Input
                            type="file"
                            accept={ACCEPT}
                            multiple
                            onChange={(e) =>
                                setFiles(Array.from(e.target.files ?? []))
                            }
                        />
                    </Field>
                    <div>
                        <Button
                            type="submit"
                            disabled={files.length === 0}
                            loading={reading !== null || checking}
                        >
                            Einlesen
                        </Button>
                    </div>
                    <p role="status" className="text-sm empty:hidden">
                        {reading ??
                            (loaded
                                ? `${pages.length} ${pages.length === 1 ? 'Seite' : 'Seiten'} gelesen, davon ${pages.filter((p) => p.code).length} mit Code.`
                                : '')}
                    </p>
                    {readError ? (
                        <Alert variant="destructive" announce>
                            {readError}
                        </Alert>
                    ) : null}
                </form>
            </PageSection>

            {entries.length > 0 || withoutCode.length > 0 ? (
                <PageSection
                    number={2}
                    title="Zugeordnet"
                    description={
                        <p>
                            Kind und Dokument prüfen, Einträge bei Bedarf
                            abwählen, dann «Papier liegt vor» bestätigen. Jeder
                            Eintrag wird beim Ablegen erneut geprüft.
                        </p>
                    }
                    panel={false}
                >
                    {!loaded && assigned.some((e) => e.selectable) ? (
                        <Alert variant="info">
                            Die Seiten sind nicht mehr geladen. Zum Ablegen die
                            Datei bitte erneut einlesen.
                        </Alert>
                    ) : null}
                    {assigned.length === 0 ? (
                        <p className="text-sm">Noch keine Seite zugeordnet.</p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ablegen</TableHead>
                                    <TableHead>Seiten</TableHead>
                                    <TableHead>Kind</TableHead>
                                    <TableHead>Dokument</TableHead>
                                    <TableHead>Stand</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assigned.map((e) => (
                                    <TableRow key={e.index}>
                                        <TableCell>
                                            {e.selectable ? (
                                                <Checkbox
                                                    label={
                                                        <span className="sr-only">
                                                            {e.document_label}{' '}
                                                            von{' '}
                                                            {e.student?.name}{' '}
                                                            ablegen
                                                        </span>
                                                    }
                                                    checked={
                                                        !excluded.has(e.index)
                                                    }
                                                    disabled={!loaded}
                                                    onChange={(ev) => {
                                                        const next = new Set(
                                                            excluded,
                                                        );
                                                        if (ev.target.checked) {
                                                            next.delete(
                                                                e.index,
                                                            );
                                                        } else {
                                                            next.add(e.index);
                                                        }
                                                        setExcluded(next);
                                                    }}
                                                />
                                            ) : (
                                                '–'
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {pagesLabel(e.pages)}
                                        </TableCell>
                                        <TableCell>
                                            {e.student ? (
                                                <Link
                                                    href={`/verwaltung/kinder/${e.student.id}`}
                                                    className="inline-flex min-h-11 items-center underline underline-offset-4"
                                                >
                                                    {e.student.name}
                                                </Link>
                                            ) : (
                                                '–'
                                            )}
                                            <span className="block text-xs text-muted-foreground">
                                                {[
                                                    e.student?.school,
                                                    e.student?.class,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {e.document_label}
                                            <span className="block text-xs text-muted-foreground">
                                                gedruckt am{' '}
                                                {formatDate(e.printed_on)}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {e.status_label}
                                            {e.selectable && !e.stores_scan ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    AHV-Nummer möglich: Der Scan
                                                    wird nicht gespeichert.
                                                </span>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <div>
                        <Button
                            disabled={selected.length === 0 || checking}
                            onClick={() => setDialog(true)}
                        >
                            Papier liegt vor ({selected.length})
                        </Button>
                    </div>
                </PageSection>
            ) : null}

            {problems.length > 0 || withoutCode.length > 0 ? (
                <PageSection
                    number={3}
                    title="Prüfliste"
                    description={
                        <p>
                            Seiten ohne lesbaren Code und Seiten mit einem
                            Problem. Den Code unten auf dem Blatt von Hand
                            eintragen, dann wird die Seite erneut geprüft.
                        </p>
                    }
                    panel={false}
                >
                    <ul className="flex flex-col gap-4">
                        {[
                            ...withoutCode.map((p) => ({
                                key: `p${p.page}`,
                                pages: [p.page],
                                reason: 'Kein Dokumentcode erkannt.',
                                editable: true,
                            })),
                            ...problems.map((e) => ({
                                key: `e${e.index}`,
                                pages: e.pages,
                                reason:
                                    (e.student
                                        ? `${e.student.name}, ${e.document_label}: `
                                        : '') +
                                    (REASONS[e.status] ?? e.status_label),
                                editable: e.status === 'unknown',
                            })),
                        ].map((item) => {
                            const first = byNumber.get(item.pages[0]);

                            return (
                                <li
                                    key={item.key}
                                    className="flex flex-col gap-3 rounded-md border border-border p-3 sm:flex-row"
                                >
                                    {first ? (
                                        <button
                                            type="button"
                                            onClick={() => setPreview(first)}
                                            className="w-28 shrink-0 self-start rounded border border-border"
                                        >
                                            <img
                                                src={first.url}
                                                alt={`Vorschau ${pagesLabel(item.pages)}, vergrössern`}
                                                className="w-full"
                                            />
                                        </button>
                                    ) : null}
                                    <div className="flex flex-1 flex-col gap-2 text-sm">
                                        <p className="font-medium">
                                            {pagesLabel(item.pages)}
                                            {first ? ` (${first.file})` : ''}
                                        </p>
                                        <p>{item.reason}</p>
                                        {item.editable && first ? (
                                            <form
                                                className="flex flex-wrap items-end gap-2"
                                                onSubmit={(ev) => {
                                                    ev.preventDefault();
                                                    for (const n of item.pages) {
                                                        applyManual(n);
                                                    }
                                                }}
                                            >
                                                <Field
                                                    label="Dokumentcode"
                                                    hint="Zum Beispiel 7K4M-Q2PX-R9TB"
                                                    error={
                                                        manualError[
                                                            item.pages[0]
                                                        ] || undefined
                                                    }
                                                >
                                                    <Input
                                                        value={
                                                            manual[
                                                                item.pages[0]
                                                            ] ?? ''
                                                        }
                                                        onChange={(ev) =>
                                                            setManual({
                                                                ...manual,
                                                                ...Object.fromEntries(
                                                                    item.pages.map(
                                                                        (n) => [
                                                                            n,
                                                                            ev
                                                                                .target
                                                                                .value,
                                                                        ],
                                                                    ),
                                                                ),
                                                            })
                                                        }
                                                        maxLength={64}
                                                        autoComplete="off"
                                                        autoCapitalize="characters"
                                                        spellCheck={false}
                                                        className="font-mono"
                                                    />
                                                </Field>
                                                <Button
                                                    type="submit"
                                                    variant="secondary"
                                                    disabled={checking}
                                                >
                                                    Code übernehmen
                                                </Button>
                                            </form>
                                        ) : null}
                                        {first?.manual && first.code ? (
                                            <p className="text-xs text-muted-foreground">
                                                Von Hand eingetragen:{' '}
                                                {formatCode(first.code)}
                                            </p>
                                        ) : null}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </PageSection>
            ) : null}

            <Dialog
                open={preview !== null}
                onOpenChange={(open) => (open ? null : setPreview(null))}
                title={preview ? `Seite ${preview.page}` : ''}
                size="lg"
            >
                {preview ? (
                    <img
                        src={preview.url}
                        alt={`Seite ${preview.page} aus ${preview.file}`}
                        className="w-full"
                    />
                ) : null}
            </Dialog>

            <AlertDialog
                open={dialog}
                onOpenChange={(open) => {
                    if (storing === null) {
                        setDialog(open);
                    }
                }}
                title="Papier liegt vor?"
                description={`Für ${selected.length} ${selected.length === 1 ? 'Eintrag' : 'Einträge'} wird «Papier liegt vor» bestätigt und der Scan verschlüsselt abgelegt.${withoutScan > 0 ? ` Bei ${withoutScan} davon kann die AHV-Nummer auf dem Blatt stehen: Der Scan wird nicht gespeichert, das Papier bitte aufbewahren.` : ''} Ein erkannter Code beweist keine Unterschrift: Bestätigen Sie nur, wenn die Unterschriften der Eltern auf dem Papier geprüft sind. Eine laufende digitale Unterschrift dieser Dokumente wird zurückgezogen. Die Bestätigung wird mit Ihrem Namen protokolliert.`}
                confirmLabel="Bestätigen und ablegen"
                tone="default"
                onConfirm={() => {
                    if (!checked) {
                        setTried(true);

                        return Promise.reject(new Error('unchecked'));
                    }

                    return storeAll();
                }}
            >
                <Checkbox
                    label="Unterschriften der Eltern auf dem Papier geprüft"
                    checked={checked}
                    onChange={(e) => setChecked(e.target.checked)}
                    error={
                        tried && !checked
                            ? 'Bitte bestätigen, dass die Unterschriften geprüft sind.'
                            : undefined
                    }
                />
                <p role="status" className="mt-2 text-sm empty:hidden">
                    {storing ?? ''}
                </p>
            </AlertDialog>
        </AdminLayout>
    );
}
