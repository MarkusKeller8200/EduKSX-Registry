import { AlertDialog, Button } from '@eduksx/ui';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { InputWindow } from '@/components/input-window';
import { SaveButton } from '@/components/save-button';
import { useBackGuard } from '@/hooks/use-back-guard';

/**
 * Bearbeiten in einem Fenster (`InputWindow`): Die Seite bleibt dahinter sichtbar. Speichern per Knopf oder Eingabetaste;
 * wer mit Änderungen schliesst (Esc, Klick daneben, «Abbrechen», Zurück-Taste), wird gefragt, ob sie verworfen werden.
 */
export function EditSheet({
    open,
    onClose,
    title,
    description,
    changed,
    loading,
    onSave,
    onSaveMore,
    saveLabel = 'Speichern',
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: ReactNode;
    changed: boolean;
    loading: boolean;
    onSave: () => void;
    /** «Speichern und weitere erfassen»: speichert und lässt das Fenster offen (#724) */
    onSaveMore?: () => void;
    /** Beschriftung des Hauptknopfs, wenn nicht gespeichert, sondern entschieden wird */
    saveLabel?: string;
    children: ReactNode;
}) {
    const formId = useId();
    /** Rückfrage offen; `go` geht nach dem Verwerfen weiter, bei der Zurück-Taste */
    const [discard, setDiscard] = useState<{ go?: () => void } | null>(null);
    useBackGuard(open && changed, (go) => setDiscard({ go }));
    const close = () => {
        if (loading) {
            return;
        }
        if (changed) {
            setDiscard({});
        } else {
            onClose();
        }
    };

    return (
        <>
            <InputWindow
                open={open}
                onOpenChange={(next) => (next ? undefined : close())}
                title={title}
                description={description}
                size="lg"
                footer={
                    <>
                        <Button variant="outline" onClick={close}>
                            Abbrechen
                        </Button>
                        {onSaveMore ? (
                            <Button
                                variant="outline"
                                disabled={!changed || loading}
                                onClick={onSaveMore}
                            >
                                Speichern und weitere erfassen
                            </Button>
                        ) : null}
                        <SaveButton
                            form={formId}
                            changed={changed}
                            loading={loading}
                        >
                            {saveLabel}
                        </SaveButton>
                    </>
                }
            >
                <form
                    id={formId}
                    noValidate
                    className="flex flex-col gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (changed && !loading) {
                            onSave();
                        }
                    }}
                >
                    {children}
                </form>
            </InputWindow>
            <AlertDialog
                open={discard !== null}
                onOpenChange={(next) => (next ? undefined : setDiscard(null))}
                title="Änderungen verwerfen?"
                description="Die Eingaben sind noch nicht gespeichert."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    setDiscard(null);
                    onClose();
                    discard?.go?.();
                }}
            />
        </>
    );
}

/** Meldungen, die in der Detailansicht kein eigenes Feld haben, z. B. bei inzwischen geänderten Angaben. */
export function SheetError({
    errors,
    fields,
}: {
    errors: Record<string, string | undefined>;
    /** Felder, die ihre Meldung selbst zeigen */
    fields: readonly string[];
}) {
    const messages = Object.entries(errors).filter(
        ([key, message]) => message !== undefined && !fields.includes(key),
    );

    return messages.length > 0 ? (
        <div role="alert" className="text-sm text-destructive-foreground">
            {messages.map(([key, message]) => (
                <p key={key}>{message}</p>
            ))}
        </div>
    ) : null;
}
