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

/** Abgelegte Seite: lange Seite in Pixeln (A4 bei 150 dpi) und JPEG-Qualität */
const STORE_LONG_SIDE = 1754;
const STORE_QUALITY = 0.8;

export type ScanPage = {
    /** fortlaufend über alle Dateien, ab 1 */
    page: number;
    file: string;
    /** Code kompakt (12 Zeichen) oder null, wenn keiner erkannt */
    code: string | null;
    /** Code von Hand eingetragen (Prüfliste) */
    manual: boolean;
    /** Seite als JPEG für die Ablage und die Vorschau */
    image: Blob;
    url: string;
};

/**
 * Eingabe tolerant vereinheitlichen wie DocumentCode::normalize (Gross/klein, Trennzeichen, O → 0, I/L → 1) und das
 * Prüfzeichen prüfen. Gibt den kompakten Code oder null zurück.
 */
export function normalizeCode(input: string): string | null {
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
    return code.match(/.{1,4}/g)?.join('-') ?? code;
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

/** QR-Code im Bild suchen; gibt den vereinheitlichten Code oder null zurück */
function decode(canvas: HTMLCanvasElement): string | null {
    const ctx = context2d(canvas);
    const data = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const found = jsQR(data.data, data.width, data.height, {
        inversionAttempts: 'dontInvert',
    });

    return found ? normalizeCode(found.data) : null;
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
    context(canvas).drawImage(source, 0, 0, canvas.width, canvas.height);

    return canvas;
}

type Found = { code: string | null; image: Blob };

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
            code = decode(full);
        }

        return [{ code, image: await toJpeg(stored) }];
    } finally {
        bitmap.close();
    }
}

async function readPdf(
    file: File,
    maxPages: number,
    onPage: (done: number, total: number) => void,
): Promise<Found[]> {
    const pdfjs = await import('pdfjs-dist');
    const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
    const task = pdfjs.getDocument({
        data: new Uint8Array(await file.arrayBuffer()),
        // Decoder von der eigenen Adresse (Auflage 770); keine Skripte und Formulare aus dem PDF
        wasmUrl: '/vendor/pdfjs/wasm/',
        standardFontDataUrl: '/vendor/pdfjs/standard_fonts/',
        enableXfa: false,
        useSystemFonts: false,
        stopAtErrors: false,
    });
    const doc = await task.promise;
    try {
        if (doc.numPages > maxPages) {
            throw new TooManyPages();
        }
        const found: Found[] = [];
        for (let n = 1; n <= doc.numPages; n++) {
            const page = await doc.getPage(n);
            const base = page.getViewport({ scale: 1 });
            const scale = STORE_LONG_SIDE / Math.max(base.width, base.height);
            const viewport = page.getViewport({ scale });
            const canvas = canvasOf(viewport.width, viewport.height);
            context(canvas);
            await page.render({
                canvas,
                viewport,
                annotationMode: pdfjs.AnnotationMode.DISABLE,
            }).promise;
            let code = decode(canvas);
            if (code === null) {
                // zweiter Versuch doppelt so fein (kleiner oder unscharfer QR-Code)
                const fine = page.getViewport({ scale: scale * 2 });
                const large = canvasOf(fine.width, fine.height);
                context(large);
                await page.render({
                    canvas: large,
                    viewport: fine,
                    annotationMode: pdfjs.AnnotationMode.DISABLE,
                }).promise;
                code = decode(large);
                large.width = 0;
            }
            found.push({ code, image: await toJpeg(canvas) });
            page.cleanup();
            onPage(n, doc.numPages);
        }

        return found;
    } finally {
        await task.destroy();
    }
}

export class TooManyPages extends Error {}

export class UnsupportedFile extends Error {}

/**
 * Dateien lesen (PDF, PNG, JPEG; höchstens 50 MB je Datei und maxPages Seiten). Die Seiten werden über alle Dateien
 * fortlaufend nummeriert.
 */
export async function readScans(
    files: File[],
    maxPages: number,
    onProgress: (text: string) => void,
): Promise<ScanPage[]> {
    const pages: ScanPage[] = [];
    for (const file of files) {
        if (file.size > MAX_FILE_BYTES) {
            throw new UnsupportedFile(file.name);
        }
        let found: Found[];
        if (file.type === 'application/pdf') {
            found = await readPdf(
                file,
                maxPages - pages.length,
                (done, total) =>
                    onProgress(`${file.name}: Seite ${done} von ${total}`),
            );
        } else if (file.type === 'image/png' || file.type === 'image/jpeg') {
            onProgress(file.name);
            found = await readImage(file);
        } else {
            throw new UnsupportedFile(file.name);
        }
        for (const item of found) {
            if (pages.length >= maxPages) {
                throw new TooManyPages();
            }
            pages.push({
                page: pages.length + 1,
                file: file.name,
                code: item.code,
                manual: false,
                image: item.image,
                url: URL.createObjectURL(item.image),
            });
        }
    }

    return pages;
}

/** Vorschaubilder freigeben (Auflage 771) */
export function releasePages(pages: ScanPage[]): void {
    for (const page of pages) {
        URL.revokeObjectURL(page.url);
    }
}
