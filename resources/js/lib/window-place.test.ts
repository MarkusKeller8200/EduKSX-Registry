import { describe, expect, it } from 'vite-plus/test';
import { anchorOf, placeWindow } from '@/lib/window-place';

const view = { width: 1600, height: 900 };
const size = { width: 480, height: 300 };
const link = (left: number, top: number) => ({
    left,
    right: left + 120,
    top,
    bottom: top + 24,
});

describe('placeWindow', () => {
    it('steht unterhalb und linksbündig, wenn Platz ist', () => {
        expect(placeWindow(link(200, 100), size, view)).toEqual({
            left: 200,
            top: 132,
            bottom: null,
            maxHeight: 752,
        });
    });

    it('steht oberhalb, wenn unten der Platz fehlt', () => {
        expect(placeWindow(link(200, 800), size, view)).toEqual({
            left: 200,
            top: null,
            bottom: 108,
            maxHeight: 776,
        });
    });

    it('steht rechtsbündig, wenn rechts der Platz fehlt', () => {
        expect(placeWindow(link(1400, 100), size, view)?.left).toBe(1040);
    });

    it('bleibt auch ganz am Rand im Bild', () => {
        expect(placeWindow(link(1550, 100), size, view)?.left).toBe(1104);
    });

    it('steht in der Mitte, wenn es gross ist oder nirgends Platz hat', () => {
        expect(
            placeWindow(link(200, 100), { width: 480, height: 481 }, view),
        ).toBeNull();
        expect(
            placeWindow(link(200, 250), size, { width: 1600, height: 500 }),
        ).toBeNull();
    });

    it('steht in der Mitte, wenn es zu breit ist', () => {
        expect(
            placeWindow(link(200, 100), { width: 1580, height: 300 }, view),
        ).toBeNull();
    });

    it('steht in der Mitte, wenn der Auslöser nicht mehr sichtbar ist', () => {
        expect(placeWindow(link(200, -100), size, view)).toBeNull();
        expect(placeWindow(link(200, 950), size, view)).toBeNull();
    });
});

describe('anchorOf', () => {
    const row = { left: 100, right: 1500, top: 200, bottom: 240 };

    it('nimmt bei einer ganzen Zeile die Stelle des Klicks', () => {
        expect(anchorOf(row, { x: 700, y: 210 })).toEqual({
            left: 700,
            right: 700,
            top: 200,
            bottom: 240,
        });
    });

    it('nimmt mit der Tastatur und bei Knöpfen das Element', () => {
        expect(anchorOf(row, null)).toBe(row);
        expect(anchorOf(link(10, 10), { x: 50, y: 20 })).toEqual(link(10, 10));
    });
});
