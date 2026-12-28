/** Ort eines Eingabefensters auf grossen Bildschirmen (#810): beim Klick, wenn es Platz hat, sonst in der Mitte. */

export type Box = { left: number; right: number; top: number; bottom: number };

export type Place = {
    left: number;
    /** Abstand der Kante beim Auslöser zum oberen bzw. unteren Rand: So wächst das Fenster vom Auslöser weg */
    top: number | null;
    bottom: number | null;
    maxHeight: number;
};

const GAP = 8;
const MARGIN = 16;

/** Höher als das steht ein Fenster in der Mitte, auch wenn es beim Klick Platz hätte. */
export const SMALL_HEIGHT = 480;

/** Breitere Auslöser (z. B. ganze Zeilen) und höhere (Karten) zählen nicht als Ganzes, sondern dort, wo geklickt wurde. */
const WIDE = 400;
const TALL = 96;

export function anchorOf(
    box: Box,
    point: { x: number; y: number } | null,
): Box {
    if (point === null) {
        return box;
    }

    return {
        ...(box.right - box.left > WIDE
            ? { left: point.x, right: point.x }
            : { left: box.left, right: box.right }),
        ...(box.bottom - box.top > TALL
            ? { top: point.y, bottom: point.y }
            : { top: box.top, bottom: box.bottom }),
    };
}

/**
 * Unterhalb und linksbündig zum Auslöser; fehlt der Platz, oberhalb bzw. rechtsbündig. `null` heisst: in die Mitte, weil
 * das Fenster gross ist oder weder unten noch oben Platz hat.
 */
export function placeWindow(
    anchor: Box,
    size: { width: number; height: number },
    view: { width: number; height: number },
): Place | null {
    if (size.height > SMALL_HEIGHT || size.width > view.width - 2 * MARGIN) {
        return null;
    }
    const below = view.height - MARGIN - (anchor.bottom + GAP);
    const above = anchor.top - GAP - MARGIN;
    // Auslöser ausserhalb des sichtbaren Bereichs: kein Bezug zum Klick mehr
    if (anchor.bottom < 0 || anchor.top > view.height) {
        return null;
    }
    const under = below >= size.height;
    if (!under && above < size.height) {
        return null;
    }
    const wanted =
        anchor.left + size.width <= view.width - MARGIN
            ? anchor.left
            : anchor.right - size.width;
    const left = Math.max(
        MARGIN,
        Math.min(wanted, view.width - MARGIN - size.width),
    );

    return under
        ? { left, top: anchor.bottom + GAP, bottom: null, maxHeight: below }
        : {
              left,
              top: null,
              bottom: view.height - anchor.top + GAP,
              maxHeight: above,
          };
}
