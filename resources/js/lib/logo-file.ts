/** Längste Seite in Pixel: über die ganze Breite von A4 sind das rund 240 Punkte je Zoll. */
const SIDE = 2000;

export function isSvg(file: File): boolean {
    return file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);
}

/**
 * Logo vor dem Hochladen neu zeichnen: Ein SVG wird zu einem scharfen PNG mit durchsichtigem Grund, ein zu grosses Bild
 * kleiner. Als Bild geladen führt der Browser im SVG keine Skripte aus und lädt nichts nach; das SVG selbst verlässt den
 * Browser nie, auch die Vorschau zeigt nur das Ergebnis. Der Server prüft und schreibt es trotzdem neu.
 */
export async function prepareLogo(file: File): Promise<File> {
    const url = URL.createObjectURL(
        isSvg(file) ? new Blob([file], { type: 'image/svg+xml' }) : file,
    );
    try {
        const image = new Image();
        image.src = url;
        await image.decode();
        const { naturalWidth: width, naturalHeight: height } = image;
        if (width === 0 || height === 0) {
            throw new Error('Bild ohne Grösse');
        }
        // ein SVG zeichnet der Browser in jeder Grösse scharf, ein Foto wird nie vergrössert
        const fit = SIDE / Math.max(width, height);
        const scale = isSvg(file) ? fit : Math.min(1, fit);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        const context = canvas.getContext('2d');
        if (context === null) {
            throw new Error('Canvas nicht verfügbar');
        }
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, type, 0.95),
        );
        if (blob === null) {
            throw new Error('Bild nicht lesbar');
        }

        return new File(
            [blob],
            type === 'image/png' ? 'logo.png' : 'logo.jpg',
            { type },
        );
    } finally {
        URL.revokeObjectURL(url);
    }
}
