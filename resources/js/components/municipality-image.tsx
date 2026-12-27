import { router } from '@inertiajs/react';
import { AlertDialog, Button, Field, Input } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { EditSheet } from '@/components/edit-sheet';
import { shrinkImage } from '@/lib/shrink-image';

/**
 * Eigenes Bild der Schulgemeinde für den Seitenkopf: wählen, Vorschau, speichern oder zurück zum Standardbild. Das Bild
 * wird im Browser verkleinert, damit auch ein Foto vom Handy passt.
 */
export function MunicipalityImageSheet({
    base,
    imageUrl,
    open,
    onClose,
}: {
    base: string;
    imageUrl: string | null;
    open: boolean;
    onClose: () => void;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [reset, setReset] = useState(false);
    /** Zählt jede Auswahl: ein spät verkleinertes Bild ersetzt keine neuere Auswahl */
    const choice = useRef(0);
    // Speicher der Vorschau freigeben, sobald sie ersetzt oder geschlossen wird
    useEffect(
        () => () => {
            if (preview !== null) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );
    const close = () => {
        choice.current += 1;
        setFile(null);
        setPreview(null);
        setError(undefined);
        onClose();
    };
    const choose = async (chosen: File | undefined) => {
        const current = (choice.current += 1);
        setError(undefined);
        setFile(null);
        setPreview(null);
        if (chosen === undefined) {
            return;
        }
        try {
            const small = await shrinkImage(chosen, 1600, 1200);
            if (current === choice.current) {
                setFile(small);
                setPreview(URL.createObjectURL(small));
            }
        } catch {
            if (current === choice.current) {
                setError(
                    'Das Bild lässt sich nicht lesen. Bitte ein PNG oder JPEG wählen.',
                );
            }
        }
    };
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: close,
        onError: (errors: Record<string, string>) =>
            setError(errors.image ?? Object.values(errors)[0]),
    };
    const shown = preview ?? imageUrl;

    return (
        <>
            <EditSheet
                open={open}
                onClose={close}
                title="Bild der Schulgemeinde"
                description="Steht im Kopf dieser Seite. Ohne eigenes Bild erscheint die gezeichnete Schullandschaft."
                changed={file !== null}
                loading={busy}
                onSave={() =>
                    router.post(`${base}/bild`, { image: file }, options)
                }
            >
                <Field
                    label="Bilddatei"
                    hint="PNG oder JPEG, am besten im Querformat mit dem Schulhaus rechts. Nur Bilder, die die Schule verwenden darf, und keine erkennbaren Personen."
                    error={error}
                >
                    <Input
                        type="file"
                        accept="image/png,image/jpeg"
                        onChange={(e) => void choose(e.target.files?.[0])}
                    />
                </Field>
                {shown !== null ? (
                    <figure className="flex flex-col gap-1.5">
                        <img
                            src={shown}
                            alt=""
                            className="aspect-[5/2] w-full rounded-lg border border-border object-cover object-[85%_50%]"
                        />
                        <figcaption className="text-sm text-muted-foreground">
                            {preview !== null ? 'Vorschau' : 'Aktuelles Bild'}
                        </figcaption>
                    </figure>
                ) : null}
                {imageUrl !== null ? (
                    <Button
                        type="button"
                        variant="outline"
                        className="self-start"
                        disabled={busy}
                        onClick={() => setReset(true)}
                    >
                        Standardbild verwenden …
                    </Button>
                ) : null}
            </EditSheet>
            <AlertDialog
                open={reset}
                onOpenChange={setReset}
                title="Eigenes Bild entfernen?"
                description="Das eigene Bild wird gelöscht. Danach erscheint die gezeichnete Schullandschaft."
                confirmLabel="Entfernen"
                tone="destructive"
                onConfirm={() => {
                    setReset(false);
                    router.delete(`${base}/bild`, options);
                }}
            />
        </>
    );
}
