/**
 * Scan einlesen (#231, Auflagen 770, 771, 778): Seiten eines Stapel-Scans im Browser lesen und den Dokumentcode (#199)
 * aus dem QR-Code erkennen. pdf.js und jsQR sind gebündelt, die Decoder liegen unter /vendor/pdfjs (kein CDN, kein
 * externer Dienst). Die Seiten bleiben im Arbeitsspeicher (keine Ablage im Browser); zum Server gehen nur die
 * Codes und für die bestätigten Einträge die Seiten als JPEG.
 */
import jsQR from 'jsqr';

/** Crockford-Zeichensatz wie App\Transition\Form\DocumentCode */
const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
const CHECK_SYMBOLS = `${ALPHABET}*~$=U`;
const LENGTH = 11;

export const MAX_FILE_BYTES = 50 * 1024 * 1024;
export const ACCEPT = 'application/pdf,image/png,image/jpeg';

/** Leere Seite: weniger dunkle Bildpunkte als dieser Anteil, ohne Rand (Schatten des Scanners) */
const BLANK_SHARE = 0.0003;
const BLANK_DARKNESS = 180;
const BLANK_MARGIN = 0.03;

/** Abgelegte Seite: lange Seite in Pixeln (A4 bei 150 dpi) und JPEG-Qualität */
const STORE_LONG_SIDE = 1754;
const STORE_QUALITY = 0.8;

/** Letzter Leseversuch gröber (A4 bei 100 dpi): glättet blasse, verrauschte und rein schwarz-weisse Scans (#844) */
const COARSE_LONG_SIDE = 1170;

export type ScanPage = {
    /** fortlaufend über alle Dateien, ab 1 */
    page: number;
    file: string;
    /** Code kompakt (12 Zeichen, bei mehrseitigen Blättern mit «/Seite») oder null, wenn keiner erkannt */
    code: string | null;
    /** ohne Code und fast ohne dunkle Bildpunkte, z. B. eine leere Rückseite */
    blank: boolean;
    /** Seite als JPEG für die Ablage und die Vorschau; null: Seite liess sich nicht lesen */
    scan: { image: Blob; url: string } | null;
};

export type ReadProgress = { file: string; done: number; total: number };

/**
 * Eingabe tolerant vereinheitlichen wie DocumentCode::normalize (Gross/klein, Trennzeichen, O → 0, I/L → 1) und das
 * Prüfzeichen prüfen. Gibt den kompakten Code oder null zurück; bei mehrseitigen Blättern mit der Seite dahinter («…/2», #825).
 */
export function normalizeCode(input: string): string | null {
    // Seite nach dem Code wie DocumentCode::PAGE
    const paged = /^(.{12,16})[^0-9A-Z]([1-9])$/i.exec(input.trim());
    const whole = paged === null ? null : normalizeCode(paged[1]);
    if (paged !== null && whole !== null) {
        return `${whole}/${paged[2]}`;
    }
    const code = input
        .toUpperCase()
        .replace(/O/g, '0')
        .replace(/[IL]/g, '1')
        .replace(/[^0-9A-Z*~$=]/g, '');
    if (code.length !== LENGTH + 1) {
        return null;
    }
    // 55 Bit: BigInt, damit nichts gerundet wird
    let value = 0n;
    for (let i = 0; i < LENGTH; i++) {
        const digit = ALPHABET.indexOf(code[i]);
        if (digit < 0) {
            return null;
        }
        value = (value << 5n) | BigInt(digit);
    }
    const check = CHECK_SYMBOLS.indexOf(code[LENGTH]);

    return check >= 0 && BigInt(check) === value % 37n ? code : null;
}

/** Anzeige in Vierergruppen */
export function formatCode(code: string): string {
    const [value, part] = code.split('/');
    const groups = value.match(/.{1,4}/g)?.join('-') ?? value;

    return part ? `${groups} (Seite ${part})` : groups;
}

function canvasOf(width: number, height: number): HTMLCanvasElement {
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width));
    canvas.height = Math.max(1, Math.round(height));

    return canvas;
}

function context(canvas: HTMLCanvasElement): CanvasRenderingContext2D {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) {
        throw new Error('Canvas nicht verfügbar.');
    }
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    return ctx;
}

const imageData = (canvas: HTMLCanvasElement): ImageData =>
    context2d(canvas).getImageData(0, 0, canvas.width, canvas.height);

/** QR-Code im Bild suchen; gibt den vereinheitlichten Code oder null zurück */
export function findCode(data: ImageData): string | null {
    const found = jsQR(data.data, data.width, data.height, {
        inversionAttempts: 'dontInvert',
    });

    return found ? normalizeCode(found.data) : null;
}

const decode = (canvas: HTMLCanvasElement) => findCode(imageData(canvas));

/** Letzter Leseversuch: die feine Seite verkleinert */
function decodeCoarse(canvas: HTMLCanvasElement): string | null {
    const scale = Math.min(
        1,
        COARSE_LONG_SIDE / Math.max(canvas.width, canvas.height),
    );
    const coarse = canvasOf(canvas.width * scale, canvas.height * scale);
    const ctx = context(coarse);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(canvas, 0, 0, coarse.width, coarse.height);
    const code = decode(coarse);
    coarse.width = 0;

    return code;
}

function isBlank(canvas: HTMLCanvasElement): boolean {
    const { data, width, height } = imageData(canvas);
    const [left, top] = [width * BLANK_MARGIN, height * BLANK_MARGIN].map(
        Math.ceil,
    );
    const limit = width * height * BLANK_SHARE;
    let dark = 0;
    for (let y = top; y < height - top; y++) {
        for (let x = left; x < width - left; x++) {
            const i = (y * width + x) * 4;
            if (
                0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2] <
                BLANK_DARKNESS
            ) {
                dark++;
            }
        }
        if (dark > limit) {
            return false;
        }
    }

    return true;
}

function context2d(canvas: HTMLCanvasElement): CanvasRenderingContext2D {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) {
        throw new Error('Canvas nicht verfügbar.');
    }

    return ctx;
}

function toJpeg(canvas: HTMLCanvasElement): Promise<Blob> {
    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) =>
                blob ? resolve(blob) : reject(new Error('Seite nicht lesbar.')),
            'image/jpeg',
            STORE_QUALITY,
        );
    });
}

/** Bild auf die Ablagegrösse bringen (nie vergrössern) */
function storeCanvas(
    source: CanvasImageSource,
    width: number,
    height: number,
): HTMLCanvasElement {
    const scale = Math.min(1, STORE_LONG_SIDE / Math.max(width, height));
    const canvas = canvasOf(width * scale, height * scale);
    const ctx = context(canvas);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);

    return canvas;
}

type Found = Pick<ScanPage, 'code' | 'blank'> & { image: Blob | null };

const found = async (
    canvas: HTMLCanvasElement,
    code: string | null,
): Promise<Found> => ({
    code,
    blank: code === null && isBlank(canvas),
    image: await toJpeg(canvas),
});

async function readImage(file: File): Promise<Found[]> {
    const bitmap = await createImageBitmap(file);
    try {
        const stored = storeCanvas(bitmap, bitmap.width, bitmap.height);
        let code = decode(stored);
        if (
            code === null &&
            Math.max(bitmap.width, bitmap.height) >
                Math.max(stored.width, stored.height)
        ) {
            const full = canvasOf(bitmap.width, bitmap.height);
            context(full).drawImage(bitmap, 0, 0);
            code = decode(full) ?? decodeCoarse(full);
        } else if (code === null) {
            code = decodeCoarse(stored);
        }

        return [await found(stored, code)];
    } finally {
        bitmap.close();
    }
}

type PdfDocument = Awaited<
    ReturnType<(typeof import('pdfjs-dist'))['getDocument']>['promise']
>;

async function readPdfPage(
    doc: PdfDocument,
    number: number,
    annotationMode: number,
): Promise<Found> {
    const page = await doc.getPage(number);
    const render = async (scale: number): Promise<HTMLCanvasElement> => {
        const viewport = page.getViewport({ scale });
        const canvas = canvasOf(viewport.width, viewport.height);
        context(canvas);
        await page.render({ canvas, viewport, annotationMode }).promise;

        return canvas;
    };
    try {
        const base = page.getViewport({ scale: 1 });
        const scale = STORE_LONG_SIDE / Math.max(base.width, base.height);
        const canvas = await render(scale);
        const result = await found(canvas, decode(canvas));
        if (result.code !== null) {
            return result;
        }
        // sehr blasse Seite: sieht leer aus, trägt aber vielleicht einen Code (#844)
        if (result.blank) {
            const code = decodeCoarse(canvas);

            return { ...result, code, blank: code === null };
        }
        // zweiter Versuch doppelt so fein (kleiner oder unscharfer QR-Code)
        const large = await render(scale * 2);
        const code = decode(large) ?? decodeCoarse(large);
        large.width = 0;

        return { ...result, code };
    } finally {
        page.cleanup();
    }
}

/** Dokument öffnen, ohne eine Seite zu lesen */
async function openPdf(file: File) {
    const pdfjs = await import('pdfjs-dist');
    const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

    return {
        pdfjs,
        task: pdfjs.getDocument({
            data: new Uint8Array(await file.arrayBuffer()),
            // Decoder von der eigenen Adresse (Auflage 770); keine Skripte und Formulare aus dem PDF
            wasmUrl: '/vendor/pdfjs/wasm/',
            standardFontDataUrl: '/vendor/pdfjs/standard_fonts/',
            enableXfa: false,
            useSystemFonts: false,
            stopAtErrors: false,
        }),
    };
}

/** Seiten zählen, bevor das Lesen beginnt; eine unlesbare Datei zählt nicht (sie meldet sich beim Lesen). */
async function countPages(file: File): Promise<number> {
    if (file.type !== 'application/pdf') {
        return 1;
    }
    let task: Awaited<ReturnType<typeof openPdf>>['task'] | null = null;
    try {
        ({ task } = await openPdf(file));

        return (await task.promise).numPages;
    } catch {
        return 0;
    } finally {
        await task?.destroy();
    }
}

async function readPdf(
    file: File,
    maxPages: number,
    signal: AbortSignal,
    onPage: (done: number, total: number) => void,
): Promise<Found[]> {
    const { pdfjs, task } = await openPdf(file);
    try {
        const doc = await task.promise;
        if (doc.numPages > maxPages) {
            throw new TooManyPages();
        }
        const pages: Found[] = [];
        for (let n = 1; n <= doc.numPages; n++) {
            signal.throwIfAborted();
            onPage(n - 1, doc.numPages);
            // eine beschädigte Seite hält die übrigen nicht auf
            pages.push(
                await readPdfPage(doc, n, pdfjs.AnnotationMode.DISABLE).catch(
                    () => ({ code: null, blank: false, image: null }),
                ),
            );
            onPage(n, doc.numPages);
        }

        return pages;
    } finally {
        await task.destroy();
    }
}

export class TooManyPages extends Error {}

/**
 * Dateien lesen (PDF, PNG, JPEG), Seiten fortlaufend ab `offset + 1` und zusammen höchstens `maxPages`. Eine unlesbare
 * Datei steht mit Namen in `failed`, die übrigen werden trotzdem gelesen. Abbrechen verwirft alles.
 */
export async function readScans(
    files: File[],
    options: {
        offset: number;
        maxPages: number;
        signal: AbortSignal;
        onProgress: (progress: ReadProgress) => void;
    },
): Promise<{ pages: ScanPage[]; failed: string[] }> {
    const { offset, maxPages, signal, onProgress } = options;
    const pages: ScanPage[] = [];
    const failed: string[] = [];
    try {
        // zu grosser Stapel: gleich melden, nicht erst nach dem Lesen der ersten Dateien
        let expected = offset;
        for (const file of files.length > 1 ? files : []) {
            signal.throwIfAborted();
            expected += await countPages(file);
            if (expected > maxPages) {
                throw new TooManyPages();
            }
        }
        for (const file of files) {
            signal.throwIfAborted();
            onProgress({ file: file.name, done: 0, total: 1 });
            const free = maxPages - offset - pages.length;
            if (free < 1) {
                throw new TooManyPages();
            }
            const read =
                file.type === 'application/pdf'
                    ? readPdf(file, free, signal, (done, total) =>
                          onProgress({ file: file.name, done, total }),
                      )
                    : readImage(file);
            const list = await read.catch((error: unknown) => {
                if (error instanceof TooManyPages || signal.aborted) {
                    throw error;
                }
                failed.push(file.name);

                return [];
            });
            for (const { code, blank, image } of list) {
                pages.push({
                    page: offset + pages.length + 1,
                    file: file.name,
                    code,
                    blank,
                    scan:
                        image === null
                            ? null
                            : { image, url: URL.createObjectURL(image) },
                });
            }
        }
    } catch (error) {
        releasePages(pages);
        throw error;
    }

    return { pages, failed };
}

/** Vorschaubilder freigeben (Auflage 771) */
export function releasePages(pages: ScanPage[]): void {
    for (const { scan } of pages) {
        if (scan !== null) {
            URL.revokeObjectURL(scan.url);
        }
    }
}
