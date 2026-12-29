/** Format der Titelbilder wie `App\Models\TitleImage::FORMAT`; gespeichert wird doppelt so gross, damit es scharf bleibt. */
export const TITLE_FORMAT = 1000 / 230;
const WIDTH = 2000;
const HEIGHT = 460;

export type Crop = {
    /** 1 = so viel wie möglich vom Bild */
    zoom: number;
    /** Lage in Prozent: 0 links bzw. oben, 100 rechts bzw. unten */
    x: number;
    y: number;
};

export const CROP_START: Crop = { zoom: 1, x: 50, y: 50 };

type Size = { width: number; height: number };

/** Ausschnitt des Bildes in dessen Pixeln */
export function cropBox({ width, height }: Size, { zoom, x, y }: Crop) {
    const w = Math.min(width, height * TITLE_FORMAT) / zoom;
    const h = w / TITLE_FORMAT;

    return {
        left: ((width - w) * x) / 100,
        top: ((height - h) * y) / 100,
        width: w,
        height: h,
    };
}

/** Lage nach dem Ziehen; `dx` und `dy` als Anteil an Breite und Höhe des Rahmens. Ohne Spielraum bleibt die Lage. */
export function dragCrop(size: Size, crop: Crop, dx: number, dy: number): Crop {
    const box = cropBox(size, crop);
    const move = (from: number, delta: number, part: number, whole: number) =>
        whole - part < 1
            ? from
            : Math.min(
                  100,
                  Math.max(0, from - (delta * part * 100) / (whole - part)),
              );

    return {
        ...crop,
        x: move(crop.x, dx, box.width, size.width),
        y: move(crop.y, dy, box.height, size.height),
    };
}

export function drawCrop(
    canvas: HTMLCanvasElement,
    image: ImageBitmap,
    crop: Crop,
): void {
    canvas.width = WIDTH;
    canvas.height = HEIGHT;
    const context = canvas.getContext('2d');
    if (context === null) {
        return;
    }
    const box = cropBox(image, crop);
    // JPEG kennt keine Transparenz: weisser statt schwarzer Grund
    context.fillStyle = '#fff';
    context.fillRect(0, 0, WIDTH, HEIGHT);
    context.imageSmoothingQuality = 'high';
    context.drawImage(
        image,
        box.left,
        box.top,
        box.width,
        box.height,
        0,
        0,
        WIDTH,
        HEIGHT,
    );
}

/** Der gezeichnete Ausschnitt als JPEG ohne Metadaten; das Original verlässt den Browser nie. */
export async function cropFile(canvas: HTMLCanvasElement): Promise<File> {
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.88),
    );
    if (blob === null) {
        throw new Error('Bild nicht lesbar');
    }

    return new File([blob], 'titelbild.jpg', { type: 'image/jpeg' });
}
