import { PAPER } from '@/lib/form-placement';
import type { Rect, Widget } from '@/lib/form-placement';
import { openPdf } from '@/lib/pdf-open';

const MM = 25.4 / 72;

/** Grund, warum sich die Datei nicht verwenden lässt; der Server prüft unabhängig davon. */
export class UnusablePdf extends Error {}

/** Hochzuladendes PDF im Browser ansehen: zwei Seiten A4, kein Passwort, nichts neben dem Blatt; dazu seine Formularfelder. */
export async function inspectPdf(
    file: File,
): Promise<{ widgets: Widget[]; filled: boolean }> {
    const { task } = await openPdf(await file.arrayBuffer());
    try {
        const doc = await task.promise.catch((error: unknown) => {
            throw new UnusablePdf(
                error instanceof Error && error.name === 'PasswordException'
                    ? 'Das PDF ist mit einem Passwort geschützt. Speichern Sie es ohne Schutz.'
                    : 'Diese Datei lässt sich nicht als PDF öffnen.',
            );
        });
        if (doc.numPages !== 2) {
            throw new UnusablePdf(
                `Das PDF hat ${doc.numPages} ${doc.numPages === 1 ? 'Seite' : 'Seiten'}, das Formular braucht genau 2.`,
            );
        }
        const widgets: Widget[] = [];
        let filled = false;
        for (let number = 1; number <= 2; number++) {
            const page = await doc.getPage(number);
            const view = page.getViewport({ scale: 1 });
            if (
                Math.abs(view.width * MM - PAPER.w) > 2 ||
                Math.abs(view.height * MM - PAPER.h) > 2
            ) {
                throw new UnusablePdf(
                    `Seite ${number} ist nicht im Format A4 hoch.`,
                );
            }
            const text = await page.getTextContent();
            for (const item of text.items) {
                if (!('str' in item) || item.str.trim() === '') {
                    continue;
                }
                const [x, y] = view.convertToViewportPoint(
                    Number(item.transform[4]),
                    Number(item.transform[5]),
                );
                // bliebe in der Datei, ohne dass es jemand sieht (Auflage 2335)
                if (
                    x < -5 ||
                    y < -5 ||
                    x > view.width + 5 ||
                    y > view.height + 5
                ) {
                    throw new UnusablePdf(
                        `Auf Seite ${number} steht Text neben dem Blatt. Entfernen Sie ihn im Original.`,
                    );
                }
            }
            for (const annotation of await page.getAnnotations()) {
                if (annotation.subtype !== 'Widget' || annotation.pushButton) {
                    continue;
                }
                const rect = annotation.rect as number[];
                const [x1, y1] = view.convertToViewportPoint(
                    rect[0],
                    rect[1],
                ) as number[];
                const [x2, y2] = view.convertToViewportPoint(
                    rect[2],
                    rect[3],
                ) as number[];
                const box = Boolean(
                    annotation.checkBox || annotation.radioButton,
                );
                const value: unknown = annotation.fieldValue;
                filled ||= box
                    ? value === annotation.exportValue ||
                      (typeof value === 'string' &&
                          value !== 'Off' &&
                          value === annotation.buttonValue)
                    : typeof value === 'string' && value.trim() !== '';
                widgets.push({
                    page: number,
                    name: String(annotation.fieldName ?? ''),
                    label: String(annotation.alternativeText ?? ''),
                    box,
                    x: Math.min(x1, x2) * MM,
                    y: Math.min(y1, y2) * MM,
                    w: Math.abs(x2 - x1) * MM,
                    h: Math.abs(y2 - y1) * MM,
                });
            }
        }

        return { widgets, filled };
    } finally {
        await task.destroy();
    }
}

/** Liegt auf der gezeichneten Seite an dieser Stelle schon etwas? */
export function isCovered(canvas: HTMLCanvasElement, area: Rect): boolean {
    const scale = canvas.width / PAPER.w;
    const w = Math.max(1, Math.round(area.w * scale));
    const h = Math.max(1, Math.round(area.h * scale));
    const data = canvas
        .getContext('2d', { willReadFrequently: true })
        ?.getImageData(
            Math.round(area.x * scale),
            Math.round(area.y * scale),
            w,
            h,
        ).data;
    let dark = 0;
    for (let i = 0; data !== undefined && i < data.length; i += 4) {
        if (Math.min(data[i], data[i + 1], data[i + 2]) < 200) {
            dark++;
        }
    }

    return dark > w * h * 0.002;
}
