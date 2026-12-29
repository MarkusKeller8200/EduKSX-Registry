/**
 * PDF im Browser öffnen (pdf.js, gebündelt): Decoder und Schriften von der eigenen Adresse, keine Skripte und keine
 * XFA-Formulare aus dem PDF (Auflage 770). Der Aufrufer räumt mit `task.destroy()` auf.
 */
export async function openPdf(data: ArrayBuffer) {
    const pdfjs = await import('pdfjs-dist');
    const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

    return {
        pdfjs,
        task: pdfjs.getDocument({
            data: new Uint8Array(data),
            wasmUrl: '/vendor/pdfjs/wasm/',
            standardFontDataUrl: '/vendor/pdfjs/standard_fonts/',
            enableXfa: false,
            useSystemFonts: false,
            stopAtErrors: false,
        }),
    };
}

export type PdfDocument = Awaited<
    Awaited<ReturnType<typeof openPdf>>['task']['promise']
>;
