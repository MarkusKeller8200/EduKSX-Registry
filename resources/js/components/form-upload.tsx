import { router } from '@inertiajs/react';
import { Alert, Button, FieldError, FileDrop } from '@eduksx/ui';
import { CircleCheck, TriangleAlert } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { UnusablePdf, inspectPdf } from '@/lib/form-pdf';
import { fit, recognise } from '@/lib/form-placement';
import type { Entry, Kind, Placement, Recognition } from '@/lib/form-placement';

/** Entwurf, den die Seite zeigt; ein anderer darf damit nicht überschrieben oder freigegeben werden (#940) */
export type SeenDraft = { draft: string | null; lock: number | null };

type Check = Recognition & { file: File; form: boolean; filled: boolean };

/** Neue Datei hochladen: im Browser ansehen, Felder wiedererkennen, als Entwurf übernehmen (#933). */
export function FormUpload({
    slug,
    entries,
    placement,
    minimum,
    seen,
    hasDraft,
    maxBytes,
    onUploaded,
    onClose,
}: {
    slug: string;
    entries: Entry[];
    placement: Placement;
    minimum: Record<Kind, readonly number[]>;
    seen: SeenDraft;
    hasDraft: boolean;
    maxBytes: number;
    /** Datei übernommen: Der Editor beginnt neu */
    onUploaded: () => void;
    onClose: () => void;
}) {
    const [check, setCheck] = useState<Check | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const kinds = new Map(entries.map((entry) => [entry.id, entry.kind]));

    const choose = async (file: File | undefined) => {
        setCheck(null);
        setError(null);
        if (file === undefined) {
            return;
        }
        if (file.size > maxBytes) {
            setError('Das PDF ist grösser als 5 MB.');

            return;
        }
        setBusy(true);
        try {
            const { widgets, filled } = await inspectPdf(file);
            const result = recognise(entries, placement, widgets);
            setCheck({
                ...result,
                placement: {
                    ...result.placement,
                    fields: Object.fromEntries(
                        Object.entries(result.placement.fields).map(
                            ([id, spot]) => [
                                id,
                                fit(spot, minimum[kinds.get(id) ?? 'text']),
                            ],
                        ),
                    ),
                },
                file,
                form: widgets.length > 0,
                filled,
            });
        } catch (problem) {
            setError(
                problem instanceof UnusablePdf
                    ? problem.message
                    : 'Diese Datei lässt sich nicht lesen. Speichern Sie das Formular noch einmal als PDF.',
            );
        } finally {
            setBusy(false);
        }
    };
    const send = () => {
        if (check === null) {
            return;
        }
        router.post(
            `/verwaltung/formulare/${slug}/datei`,
            {
                file: check.file,
                layout: JSON.stringify(check.placement),
                ...seen,
            },
            {
                forceFormData: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onUploaded,
                onError: (errors) =>
                    setError(
                        errors.file ??
                            errors.layout ??
                            'Das hat nicht geklappt. Versuchen Sie es noch einmal.',
                    ),
            },
        );
    };

    return (
        <InputWindow
            open
            onOpenChange={(open) => (open || busy ? undefined : onClose())}
            title="Neue Datei hochladen"
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        Abbrechen
                    </Button>
                    <Button
                        onClick={send}
                        disabled={check === null}
                        loading={busy}
                    >
                        Als Entwurf übernehmen
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-5">
                <Alert variant="info">
                    Laden Sie nur ein leeres Formular hoch, nie eines mit
                    Angaben zu einem Kind.
                    {hasDraft
                        ? ' Die Datei ersetzt den bisherigen Entwurf.'
                        : ''}
                </Alert>
                <FileDrop
                    label="PDF hierher ziehen oder auswählen"
                    accept="application/pdf,.pdf"
                    typeLabel="PDF"
                    maxSize={maxBytes}
                    files={check === null ? [] : [check.file]}
                    onFilesChange={(files) => void choose(files.at(-1))}
                    disabled={busy}
                />
                {error !== null ? (
                    <div role="alert">
                        <FieldError>{error}</FieldError>
                    </div>
                ) : null}
                {check === null ? (
                    <p className="text-sm text-muted-foreground">
                        A4 hoch, zwei Seiten. Aus Word: «Speichern unter» und
                        PDF wählen. Formularfelder im PDF sind möglich, aber
                        nicht nötig.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2 text-sm" role="status">
                        <Line ok>A4 hoch, 2 Seiten, ohne Passwort</Line>
                        <Line ok>
                            {check.form
                                ? `${check.found} Felder aus den Formularfeldern erkannt`
                                : 'Keine Formularfelder: Alle Felder stehen an der bisherigen Stelle'}
                        </Line>
                        {check.missing > 0 ? (
                            <Line>
                                {check.missing === 1
                                    ? '1 Feld danach von Hand platzieren'
                                    : `${check.missing} Felder danach von Hand platzieren`}
                            </Line>
                        ) : (
                            <Line>
                                Danach prüfen, ob die Felder am richtigen Ort
                                stehen
                            </Line>
                        )}
                        {check.filled ? (
                            <Line>
                                Ausgefüllte Formularfelder: Registry übernimmt
                                ihren Inhalt nicht
                            </Line>
                        ) : null}
                    </ul>
                )}
            </div>
        </InputWindow>
    );
}

function Line({
    ok = false,
    children,
}: {
    ok?: boolean;
    children: React.ReactNode;
}) {
    const Icon = ok ? CircleCheck : TriangleAlert;

    return (
        <li className="grid grid-cols-[auto_1fr] items-start gap-2">
            <Icon
                className={`mt-0.5 size-4 ${ok ? 'text-value-emerald-foreground' : ''}`}
                aria-hidden
            />
            <span>{children}</span>
        </li>
    );
}
