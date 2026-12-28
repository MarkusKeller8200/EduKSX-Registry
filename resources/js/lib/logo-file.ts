/** Längste Seite in Pixel: über die ganze Breite von A4 sind das rund 240 Punkte je Zoll. */
const SIDE = 2000;

/** Bildpunkte je Einheit (96 je Zoll): Der Inhalt eines SVG ohne viewBox rechnet immer in Bildpunkten. */
const PIXELS: Record<string, number> = {
    px: 1,
    pt: 96 / 72,
    pc: 16,
    mm: 96 / 25.4,
    cm: 96 / 2.54,
    in: 96,
};

/** Breite und Höhe eines SVG aus viewBox bzw. width und height; ohne beides das Verhältnis 2:1 der Browser. */
function svgSize(root: Element): [number, number] {
    const box = (root.getAttribute('viewBox') ?? '')
        .trim()
        .split(/[\s,]+/)
        .map(Number);
    if (box.length === 4 && box[2] > 0 && box[3] > 0) {
        return [box[2], box[3]];
    }
    const side = (name: string) => {
        const match = /^\s*([\d.]+)(px|pt|pc|mm|cm|in)?\s*$/.exec(
            root.getAttribute(name) ?? '',
        );

        return match === null
            ? 0
            : parseFloat(match[1]) * PIXELS[match[2] ?? 'px'];
    };
    const [width, height] = [side('width'), side('height')];
    if (width > 0 && height > 0) {
        // ohne viewBox schneidet eine neue Grösse das Bild ab, statt es zu vergrössern
        root.setAttribute('viewBox', `0 0 ${width} ${height}`);
        return [width, height];
    }

    return [300, 150];
}

/** SVG mit fester Grösse, damit es scharf und in jedem Browser gleich gezeichnet wird. */
async function sizedSvg(file: File): Promise<Blob> {
    const document = new DOMParser().parseFromString(
        await file.text(),
        'image/svg+xml',
    );
    const root = document.documentElement;
    if (
        root.localName !== 'svg' ||
        document.querySelector('parsererror') !== null
    ) {
        throw new Error('Kein SVG');
    }
    const [width, height] = svgSize(root);
    const scale = SIDE / Math.max(width, height);
    root.setAttribute('width', String(Math.max(1, Math.round(width * scale))));
    root.setAttribute(
        'height',
        String(Math.max(1, Math.round(height * scale))),
    );

    return new Blob([new XMLSerializer().serializeToString(document)], {
        type: 'image/svg+xml',
    });
}

export function isSvg(file: File): boolean {
    return file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);
}

/**
 * Logo vor dem Hochladen: ein SVG wird zu einem PNG mit durchsichtigem Grund, ein zu grosses Bild kleiner. Als Bild geladen
 * führt der Browser im SVG keine Skripte aus und lädt nichts nach; das SVG selbst verlässt den Browser nie. Der Server
 * prüft und schreibt das Ergebnis trotzdem neu.
 */
export async function prepareLogo(file: File): Promise<File> {
    const svg = isSvg(file);
    const url = URL.createObjectURL(svg ? await sizedSvg(file) : file);
    try {
        const image = new Image();
        image.src = url;
        await image.decode();
        const longest = Math.max(image.naturalWidth, image.naturalHeight);
        if (!svg && longest <= SIDE) {
            return file;
        }
        const scale = Math.min(1, SIDE / longest);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
        const context = canvas.getContext('2d');
        if (context === null) {
            throw new Error('Canvas nicht verfügbar');
        }
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, type, 0.92),
        );
        if (blob === null) {
            throw new Error('Bild nicht lesbar');
        }

        return new File(
            [blob],
            type === 'image/png' ? 'logo.png' : 'logo.jpg',
            {
                type,
            },
        );
    } finally {
        URL.revokeObjectURL(url);
    }
}
