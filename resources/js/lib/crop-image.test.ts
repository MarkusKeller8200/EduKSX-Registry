import { describe, expect, it } from 'vite-plus/test';
import { CROP_START, cropBox, dragCrop, TITLE_FORMAT } from './crop-image';

const PHOTO = { width: 4000, height: 3000 };

describe('Ausschnitt des Titelbilds', () => {
    it('nimmt ohne Vergrösserung die ganze Breite eines Fotos, in der Mitte', () => {
        const box = cropBox(PHOTO, CROP_START);
        expect(box).toMatchObject({ left: 0, width: 4000, height: 920 });
        expect(box.top).toBe(1040);
    });

    it('bleibt bei jeder Einstellung im Format und im Bild', () => {
        for (const size of [PHOTO, { width: 3000, height: 200 }]) {
            for (const zoom of [1, 2.5, 4]) {
                for (const at of [0, 100]) {
                    const box = cropBox(size, { zoom, x: at, y: at });
                    expect(box.width / box.height).toBeCloseTo(TITLE_FORMAT);
                    expect(box.left).toBeGreaterThanOrEqual(0);
                    expect(box.top).toBeGreaterThanOrEqual(0);
                    expect(box.left + box.width).toBeLessThanOrEqual(
                        size.width + 0.001,
                    );
                    expect(box.top + box.height).toBeLessThanOrEqual(
                        size.height + 0.001,
                    );
                }
            }
        }
    });

    it('folgt beim Ziehen dem Zeiger und bleibt am Rand stehen', () => {
        const crop = { zoom: 2, x: 50, y: 50 };
        const before = cropBox(PHOTO, crop);
        const after = cropBox(PHOTO, dragCrop(PHOTO, crop, 0.1, -0.1));
        expect(after.left).toBeCloseTo(before.left - before.width / 10);
        expect(after.top).toBeCloseTo(before.top + before.height / 10);
        expect(dragCrop(PHOTO, crop, 9, -9)).toMatchObject({ x: 0, y: 100 });
        // ohne Vergrösserung füllt das Foto die Breite: seitlich kein Spielraum
        expect(dragCrop(PHOTO, CROP_START, 0.3, 0).x).toBe(50);
    });
});
