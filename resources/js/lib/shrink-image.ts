/**
 * Bild vor dem Hochladen verkleinern: ein Foto vom Handy ist sonst zu gross. Das Ergebnis ist ein JPEG ohne Metadaten
 * (z. B. ohne Aufnahmeort), richtig gedreht. Der Server prüft und schreibt das Bild trotzdem neu.
 */
export async function shrinkImage(
    file: File,
    maxWidth: number,
    maxHeight: number,
): Promise<File> {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(
        1,
        maxWidth / bitmap.width,
        maxHeight / bitmap.height,
    );
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    const context = canvas.getContext('2d');
    if (context === null) {
        throw new Error('Canvas nicht verfügbar');
    }
    // JPEG kennt keine Transparenz: weisser statt schwarzer Grund
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.85),
    );
    if (blob === null) {
        throw new Error('Bild nicht lesbar');
    }

    return new File([blob], 'bild.jpg', { type: 'image/jpeg' });
}
