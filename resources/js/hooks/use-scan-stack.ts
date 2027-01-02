import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { inTurn } from '@/lib/in-turn';
import { postJson } from '@/lib/post-json';
import {
    MAX_FILE_BYTES,
    TooManyPages,
    normalizeCode,
    readScans,
    releasePages,
} from '@/lib/scan-reader';
import type { ReadProgress, ScanPage } from '@/lib/scan-reader';
import type {
    IntakeState,
    Stack,
    StackEntry,
    StackLimits,
} from '@/types/document-intake';

const URL_SCAN = '/verwaltung/zuteilung/dokumenteneingang/scan';

/** Länger wartet der Browser bei zu vielen Anfragen nicht; dann ist die Grenze des Tages erreicht. */
const MAX_WAIT_SECONDS = 90;

const REASONS: Partial<Record<StackEntry['status'], string>> = {
    stale: 'Der Code gehört zu einem älteren Stand. Bitte das aktuelle Blatt drucken und unterschreiben lassen.',
    not_confirmable:
        'Das Dokument lässt sich nicht bestätigen: Es ist noch nicht abgeschlossen, oder die AHV-Nummer ist bei «Personaldaten» nicht eingeschaltet. Bitte das Blatt zu den Unterlagen des Kindes legen.',
    incomplete:
        'Zu diesem Blatt gehören Seite 1 und Seite 2, je einmal. Eine fehlende Seite zusätzlich einscannen; ist eine Seite doppelt, den Stapel ohne sie neu einlesen.',
    no_right:
        'Für dieses Dokument fehlt Ihnen das Recht. Bitte das Blatt der Schulleitung geben.',
    unknown: 'Diesen Code gibt es nicht. Bitte auf dem Blatt nachsehen.',
    confirmed:
        'Das Papier ist bereits bestätigt und der Scan abgelegt. Der gespeicherte Scan bleibt, dieser wird nicht übernommen.',
    paper_only:
        'Das Papier ist bereits bestätigt. Von diesem Blatt wird kein Scan gespeichert, weil darauf die AHV-Nummer stehen kann.',
    scan_missing: 'Das Papier ist bereits bestätigt, der Scan fehlt noch.',
};

/** Ein Blatt des Stapels: vom Server erkannt oder eine Seite ohne Code */
export type StackRow = {
    /** erste Seite; bleibt gleich, auch wenn der Stapel neu geprüft wird */
    key: number;
    pages: number[];
    state: IntakeState;
    entry: StackEntry | null;
    reason: string | null;
    /** lässt sich verarbeiten */
    ready: boolean;
    /** von der Person weggelassen */
    dropped: boolean;
    /** Verarbeiten gescheitert, Grund in `reason` */
    failed: boolean;
    /** Code von Hand möglich */
    editable: boolean;
    /** gleicher Code auf mehreren Seiten, noch nicht entschieden */
    duplicatePages: boolean;
};

export type StackSummary = { stored: number; paper: number; failed: number };

/** Ausnahme: braucht noch einen Entscheid der Person */
export const isException = (row: StackRow): boolean =>
    !row.dropped && ['unknown', 'existing', 'invalid'].includes(row.state);

/** Entscheide gelten genau für diese Seiten: Kommt eine Seite mit demselben Code dazu, wird neu gefragt (Auflage 1942) */
const pagesKey = (pages: number[]): string => pages.join(',');

const without = <T>(all: ReadonlySet<T>, values: T[]): Set<T> =>
    new Set([...all].filter((value) => !values.includes(value)));

const pause = (seconds: number, signal: AbortSignal): Promise<void> =>
    new Promise((resolve) => {
        const timer = setTimeout(resolve, seconds * 1000);
        signal.addEventListener('abort', () => {
            clearTimeout(timer);
            resolve();
        });
    });

/**
 * Stapel im Dokumenteneingang (#231, #707): Seiten im Browser lesen, Codes prüfen lassen, alle bereiten Blätter
 * verarbeiten und die Ausnahmen einzeln klären. Seiten und Dateinamen bleiben im Arbeitsspeicher (Auflagen 771, 1947).
 */
export function useScanStack(stack: Stack, limits: StackLimits) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>()
        .props;
    const [pages, setPages] = useState<ScanPage[]>([]);
    const [reading, setReading] = useState<ReadProgress | null>(null);
    const [readErrors, setReadErrors] = useState<string[]>([]);
    const [checking, setChecking] = useState(false);
    /** verarbeitete Blätter; eine erneute Prüfung enthält sie nicht mehr */
    const [processed, setProcessed] = useState<StackEntry[]>([]);
    const [failures, setFailures] = useState<Record<number, string>>({});
    const [dropped, setDropped] = useState<ReadonlySet<string>>(new Set());
    /** mehrere Seiten mit demselben Code bewusst als ein Dokument */
    const [combined, setCombined] = useState<ReadonlySet<string>>(new Set());
    const [storing, setStoring] = useState<{
        done: number;
        total: number;
    } | null>(null);
    /** der Server nimmt gerade keine weiteren Blätter an; es geht von selbst weiter */
    const [waiting, setWaiting] = useState(false);
    const [summary, setSummary] = useState<StackSummary | null>(null);
    const loaded = useRef<ScanPage[]>([]);
    const abort = useRef<AbortController | null>(null);
    const leaving = useRef(false);

    useEffect(
        () => () => {
            abort.current?.abort();
            releasePages(loaded.current);
        },
        [],
    );

    const busy = reading !== null || checking || storing !== null;

    const byNumber = new Map(pages.map((page) => [page.page, page]));
    const donePages = new Set(processed.flatMap((entry) => entry.pages));
    const entries = [
        ...processed,
        ...stack.entries.filter(
            (entry) => !entry.pages.some((page) => donePages.has(page)),
        ),
    ];
    const known = new Set(entries.flatMap((entry) => entry.pages));
    const blank = pages.filter((page) => page.blank);

    const entryRow = (entry: StackEntry): StackRow => {
        const key = entry.pages[0];
        const storable = ['recognized', 'paper_only'].includes(entry.state);
        const duplicatePages =
            storable &&
            entry.pages.length > 1 &&
            !entry.complete &&
            !combined.has(pagesKey(entry.pages));

        return {
            key,
            pages: entry.pages,
            state:
                failures[key] !== undefined
                    ? 'invalid'
                    : duplicatePages
                      ? 'existing'
                      : entry.state,
            failed: failures[key] !== undefined,
            entry,
            reason:
                failures[key] ??
                (duplicatePages
                    ? 'Mehrere Seiten tragen denselben Code. Bitte wählen, welche gelten.'
                    : entry.state === 'processed'
                      ? null
                      : (REASONS[entry.status] ?? null)),
            ready:
                storable &&
                !duplicatePages &&
                failures[key] === undefined &&
                entry.pages.every((page) => byNumber.has(page)),
            dropped: dropped.has(pagesKey(entry.pages)),
            editable: entry.state === 'unknown',
            duplicatePages,
        };
    };

    const pageRow = (page: ScanPage): StackRow => ({
        key: page.page,
        pages: [page.page],
        // Code gelesen, aber noch ohne Antwort, z. B. ohne Netz oder an der Grenze für Anfragen
        state: page.code === null ? 'unknown' : 'invalid',
        entry: null,
        reason:
            page.scan === null
                ? 'Diese Seite liess sich nicht lesen. Bitte erneut scannen oder unter «Papier zuordnen» erfassen.'
                : page.code === null
                  ? 'Kein Dokumentcode erkannt.'
                  : 'Der Code ist noch nicht geprüft.',
        ready: false,
        dropped: dropped.has(pagesKey([page.page])),
        failed: page.code !== null && !checking,
        editable: page.scan !== null && page.code === null,
        duplicatePages: false,
    });

    const rows = [
        ...entries.map(entryRow),
        ...pages
            .filter((page) => !known.has(page.page) && !page.blank)
            .map(pageRow),
    ].sort((a, b) => a.key - b.key);
    const selected = rows.filter((row) => row.ready && !row.dropped);
    const exceptions = rows.filter(isException);

    // Neuladen, Schliessen oder Öffnen der Kamera verwirft die gelesenen Seiten bzw. bricht die Verarbeitung ab
    const guard =
        reading !== null ||
        storing !== null ||
        (pages.length > 0 && (selected.length > 0 || exceptions.length > 0));
    useEffect(() => {
        if (!guard) {
            return;
        }
        const warn = (event: BeforeUnloadEvent) => {
            if (!leaving.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [guard]);

    const keep = (list: ScanPage[]) => {
        loaded.current = list;
        setPages(list);
    };

    /** Codes prüfen; ohne Codes das Ergebnis in der Sitzung löschen */
    const visit = (codes: { page: number; code: string }[]): Promise<void> =>
        inTurn(
            () =>
                new Promise((resolve) => {
                    const options = {
                        only: ['stack', 'errors'],
                        preserveState: true,
                        preserveScroll: true,
                        onFinish: () => resolve(),
                    };
                    if (codes.length === 0) {
                        router.delete(URL_SCAN, options);
                    } else {
                        router.post(URL_SCAN, { pages: codes }, options);
                    }
                }),
        );

    /** Codes aller noch nicht verarbeiteten Seiten prüfen */
    const check = (list: ScanPage[]): Promise<void> => {
        const codes = list.flatMap(({ page, code }) =>
            code !== null && !donePages.has(page) ? [{ page, code }] : [],
        );
        setFailures({});
        setChecking(true);

        return visit(codes).finally(() => setChecking(false));
    };

    const add = async (files: File[]): Promise<void> => {
        if (busy || files.length === 0) {
            return;
        }
        const allowed = files.filter(
            (file) =>
                file.size <= MAX_FILE_BYTES &&
                ['application/pdf', 'image/png', 'image/jpeg'].includes(
                    file.type,
                ),
        );
        const problems = files
            .filter((file) => !allowed.includes(file))
            .map(
                (file) =>
                    `«${file.name}» lässt sich nicht einlesen. Erlaubt sind PDF, PNG und JPEG bis ${limits.file_mb} MB.`,
            );
        setReadErrors(problems);
        setSummary(null);
        if (allowed.length === 0) {
            return;
        }
        const controller = new AbortController();
        abort.current = controller;
        setReading({ file: allowed[0].name, done: 0, total: 1 });
        try {
            const { pages: read, failed } = await readScans(allowed, {
                offset: loaded.current.length,
                maxPages: limits.pages,
                signal: controller.signal,
                onProgress: setReading,
            });
            if (controller.signal.aborted) {
                releasePages(read);

                return;
            }
            setReadErrors([
                ...problems,
                ...failed.map(
                    (name) =>
                        `«${name}» liess sich nicht lesen. Ist die Datei beschädigt oder mit einem Passwort geschützt?`,
                ),
            ]);
            if (read.length > 0) {
                const list = [...loaded.current, ...read];
                keep(list);
                void check(list);
            }
        } catch (error) {
            if (!controller.signal.aborted) {
                setReadErrors([
                    ...problems,
                    error instanceof TooManyPages
                        ? `Der Stapel hat mehr als ${limits.pages} Seiten. Bitte aufteilen.`
                        : 'Der Scan liess sich nicht lesen. Bitte erneut versuchen.',
                ]);
            }
        } finally {
            setReading(null);
        }
    };

    /** Antwort je Blatt: verarbeiteter Eintrag, Meldung oder null (Anmeldung beendet, Tagesgrenze, abgebrochen) */
    const store = async (
        row: StackRow,
        entry: StackEntry,
        signal: AbortSignal,
    ): Promise<StackEntry | string | null> => {
        const form = new FormData();
        form.set('confirm', '1');
        form.set('batch', stack.batch ?? '');
        for (const number of row.pages) {
            form.append('page_numbers[]', String(number));
            const image = byNumber.get(number)?.scan?.image;
            // Blatt mit möglicher AHV-Nummer: Das Bild verlässt den Browser nicht (Auflage 1530)
            if (entry.stores_scan && image) {
                form.append('pages[]', image, `seite-${number}.jpg`);
            }
        }
        while (!signal.aborted) {
            const result = await inTurn(() =>
                postJson<StackEntry & { errors?: Record<string, string[]> }>(
                    `${URL_SCAN}/${entry.index}/ablegen`,
                    form,
                ),
            ).catch(() => null);
            if (result?.status === 429) {
                const wait = result.retryAfter ?? MAX_WAIT_SECONDS;
                if (wait > MAX_WAIT_SECONDS) {
                    setReadErrors([
                        'Für heute sind genug Blätter verarbeitet. Bitte morgen weiterfahren.',
                    ]);

                    return null;
                }
                setWaiting(true);
                await pause(wait, signal);
                setWaiting(false);
                continue;
            }
            if (result?.status === 401 || result?.status === 419) {
                // Sitzung beendet: Namen nicht stehen lassen
                leaving.current = true;
                window.location.reload();

                return null;
            }
            if (result?.ok && result.data) {
                return result.data;
            }

            return (
                Object.values(result?.data?.errors ?? {})[0]?.[0] ??
                'Nicht verarbeitet. Bitte erneut versuchen.'
            );
        }

        return null;
    };

    const process = async (): Promise<StackSummary> => {
        const controller = new AbortController();
        abort.current = controller;
        const count: StackSummary = { stored: 0, paper: 0, failed: 0 };
        setSummary(null);
        for (const [i, row] of selected.entries()) {
            if (row.entry === null) {
                continue;
            }
            setStoring({ done: i, total: selected.length });
            const answer = await store(row, row.entry, controller.signal);
            if (answer === null) {
                break;
            }
            if (typeof answer === 'string') {
                count.failed++;
                setFailures((all) => ({ ...all, [row.key]: answer }));
            } else {
                count[answer.stores_scan ? 'stored' : 'paper']++;
                setProcessed((all) => [...all, answer]);
            }
        }
        setStoring(null);
        setSummary(count);

        return count;
    };

    /** Seiten ändern und den Stapel neu prüfen */
    const change = (
        numbers: number[],
        part: Partial<Pick<ScanPage, 'code' | 'blank'>>,
    ): Promise<void> => {
        const list = loaded.current.map((page) =>
            numbers.includes(page.page) ? { ...page, ...part } : page,
        );
        keep(list);

        return check(list);
    };

    return {
        rows,
        selected,
        exceptions,
        blank: blank.map((page) => page.page),
        /** Dateien des Stapels, ohne Wiederholung */
        files: [...new Set(pages.map((page) => page.file))],
        pageCount: pages.length,
        page: (number: number) => byNumber.get(number) ?? null,
        /** Die Seite wurde neu geladen: Das Ergebnis steht noch da, die Bilder nicht mehr */
        lost: pages.length === 0 && stack.entries.length > 0,
        busy,
        reading,
        checking,
        storing,
        waiting,
        summary,
        problems: [errors.pages, errors.scan, ...readErrors].filter(
            (text): text is string => text !== undefined,
        ),
        add,
        process,
        cancel: () => abort.current?.abort(),
        recheck: () => check(loaded.current),
        /** Code von Hand; false: Format oder Prüfzeichen stimmt nicht */
        setCode: async (row: StackRow, input: string): Promise<boolean> => {
            const code = normalizeCode(input);
            if (code === null) {
                return false;
            }
            setDropped((all) => without(all, [pagesKey(row.pages)]));
            await change(row.pages, { code });

            return true;
        },
        drop: (row: StackRow, value: boolean) =>
            setDropped((all) =>
                value
                    ? new Set([...all, pagesKey(row.pages)])
                    : without(all, [pagesKey(row.pages)]),
            ),
        /** Alle Seiten mit diesem Code gehören zusammen */
        combine: (row: StackRow) =>
            setCombined((all) => new Set([...all, pagesKey(row.pages)])),
        /** Nur diese Seite gilt; die übrigen zählen nicht mehr zum Stapel */
        keepOnly: (row: StackRow, number: number) => {
            const others = row.pages.filter((page) => page !== number);
            setDropped(
                (all) =>
                    new Set([
                        ...all,
                        ...others.map((page) => pagesKey([page])),
                    ]),
            );

            return change(others, { code: null });
        },
        showBlank: () =>
            keep(
                loaded.current.map((page) =>
                    page.blank ? { ...page, blank: false } : page,
                ),
            ),
        clear: () => {
            releasePages(loaded.current);
            keep([]);
            setProcessed([]);
            setFailures({});
            setDropped(new Set());
            setCombined(new Set());
            setSummary(null);
            setReadErrors([]);
            void visit([]);
        },
    };
}

export type ScanStack = ReturnType<typeof useScanStack>;
