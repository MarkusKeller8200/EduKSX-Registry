import { Alert, Spinner, cn } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { PAPER } from '@/lib/form-placement';
import { openPdf } from '@/lib/pdf-open';
import type { PdfDocument } from '@/lib/pdf-open';
import { fetchPdf } from '@/lib/post-pdf';

type Loaded = { key: string; doc: PdfDocument | null; error: string | null };

/** PDF laden und offen halten, solange die Seite es zeigt; `body` macht daraus ein POST (Vorschau ungespeicherter Stellen). */
export function usePdf(url: string, body: string | null = null) {
    const key = `${url}|${body ?? ''}`;
    const [loaded, setLoaded] = useState<Loaded | null>(null);

    useEffect(() => {
        const abort = new AbortController();
        let destroy: (() => Promise<void>) | null = null;
        void (async () => {
            const result = await fetchPdf(url, body, abort.signal);
            if (abort.signal.aborted) {
                return;
            }
            if (!(result instanceof Blob)) {
                setLoaded({
                    key,
                    doc: null,
                    error: result ?? 'Das Formular lässt sich nicht anzeigen.',
                });

                return;
            }
            const { task } = await openPdf(await result.arrayBuffer());
            destroy = () => task.destroy();
            try {
                const doc = await task.promise;
                if (!abort.signal.aborted) {
                    setLoaded({ key, doc, error: null });
                }
            } catch {
                if (!abort.signal.aborted) {
                    setLoaded({
                        key,
                        doc: null,
                        error: 'Das Formular lässt sich nicht anzeigen.',
                    });
                }
            }
        })();

        return () => {
            abort.abort();
            void destroy?.();
        };
    }, [key, url, body]);

    return loaded?.key === key
        ? { doc: loaded.doc, error: loaded.error }
        : { doc: null, error: null };
}

/** Eine Seite des Formulars in der Breite des Platzes; `children` liegen darüber (Masse in Prozent, siehe `area`). */
export function FormPaper({
    pdf,
    page,
    label,
    className,
    children,
    onDrawn,
}: {
    pdf: ReturnType<typeof usePdf>;
    page: number;
    label: string;
    className?: string;
    children?: ReactNode;
    /** gezeichnete Seite, z. B. um freie Stellen zu prüfen */
    onDrawn?: (canvas: HTMLCanvasElement) => void;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawn = useRef(onDrawn);
    const { doc, error } = pdf;

    useEffect(() => {
        drawn.current = onDrawn;
    }, [onDrawn]);

    useEffect(() => {
        const target = canvas.current;
        if (doc === null || target === null) {
            return;
        }
        let cancel: (() => void) | null = null;
        let stopped = false;
        void (async () => {
            const sheet = await doc.getPage(page);
            if (stopped) {
                return;
            }
            const width = Math.max(target.clientWidth, 200);
            // scharf auf dichten Bildschirmen, ohne sehr grosse Flächen
            const scale =
                (Math.min(width * window.devicePixelRatio, 2200) || width) /
                sheet.getViewport({ scale: 1 }).width;
            const viewport = sheet.getViewport({ scale });
            target.width = Math.round(viewport.width);
            target.height = Math.round(viewport.height);
            const task = sheet.render({
                canvas: target,
                viewport,
                annotationMode: 0,
            });
            cancel = () => task.cancel();
            await task.promise;
            if (!stopped) {
                drawn.current?.(target);
            }
        })().catch(() => undefined);

        return () => {
            stopped = true;
            cancel?.();
        };
    }, [doc, page]);

    return (
        <div
            className={cn(
                'relative w-full border border-border bg-white text-black shadow-card',
                className,
            )}
            style={{ aspectRatio: `${PAPER.w} / ${PAPER.h}` }}
        >
            <canvas
                ref={canvas}
                role="img"
                aria-label={label}
                className="absolute inset-0 size-full"
            />
            {error !== null ? (
                <div className="absolute inset-x-4 top-4">
                    <Alert variant="destructive">{error}</Alert>
                </div>
            ) : doc === null ? (
                <span className="absolute inset-0 flex items-center justify-center">
                    <Spinner label="Formular wird geladen" />
                </span>
            ) : (
                children
            )}
        </div>
    );
}
