import { router } from '@inertiajs/react';
import { AlertDialog, Button, Checkbox } from '@eduksx/ui';
import { useState } from 'react';

/**
 * Person der Schullaufbahn löschen (#256, Story 22-8, R9): Knopf mit Bestätigung (Häkchen) wie «nicht eintretend».
 * Archiviert wird in der Schulverwaltungsanwendung, nicht in der Registry (Auflage 977, Entscheid Markus 14.12.2026).
 * Ohne frischen zweiten Faktor führt die Anfrage zur Bestätigung; danach die Aktion wiederholen.
 */
export function DeleteLearnerButton({
    learnerId,
    name,
    onOpenChange,
}: {
    learnerId: string;
    name: string;
    /** Die Seite blendet den Fehler «learner» aus, solange der Dialog ihn selbst ansagt */
    onOpenChange?: (open: boolean) => void;
}) {
    const [open, setOpenState] = useState(false);
    const setOpen = (value: boolean) => {
        setOpenState(value);
        onOpenChange?.(value);
    };
    const [confirmed, setConfirmed] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const checkboxId = `delete-learner-confirm-${learnerId}`;
    // Fehler ansagen: Fokus auf die Bestätigung, deren Beschreibung den Fehler enthält
    const showError = (message: string) => {
        setError(message);
        window.requestAnimationFrame(() =>
            document.getElementById(checkboxId)?.focus(),
        );
    };

    const remove = () =>
        new Promise<void>((resolve, reject) => {
            if (!confirmed) {
                showError(
                    'Bitte bestätigen, dass die Person mit ihrer ganzen Schullaufbahn gelöscht wird.',
                );
                reject(new Error('nicht bestätigt'));

                return;
            }
            // Das Versprechen endet in jedem Fall, auch bei 403, 419, 500 oder Abbruch (sonst bleibt der Dialog hängen)
            let settled = false;
            let stepUp = false;
            router.delete(`/verwaltung/schullaufbahn/${learnerId}`, {
                data: { confirm: true },
                onSuccess: () => {
                    settled = true;
                    resolve();
                },
                onError: (e) => {
                    settled = true;
                    showError(
                        e.learner ??
                            e.confirm ??
                            'Das hat nicht geklappt. Bitte erneut versuchen.',
                    );
                    reject(new Error('fehlgeschlagen'));
                },
                // zweiter Faktor nochmals nötig: Das Fenster dazu öffnet sich, kein Fehler (#584)
                onHttpException: ({ status }) => {
                    stepUp = status === 423;
                },
                onFinish: () => {
                    if (!settled) {
                        if (!stepUp) {
                            showError(
                                'Das hat nicht geklappt. Bitte erneut versuchen.',
                            );
                        }
                        reject(new Error('abgebrochen'));
                    }
                },
            });
        });

    return (
        <>
            <Button
                variant="outline"
                onClick={() => {
                    setConfirmed(false);
                    setError(null);
                    setOpen(true);
                }}
            >
                Person löschen
                <span className="sr-only">: {name}</span>
            </Button>
            <AlertDialog
                open={open}
                onOpenChange={setOpen}
                title="Person endgültig löschen?"
                description="Das lässt sich nicht rückgängig machen."
                tone="destructive"
                confirmLabel="Endgültig löschen"
                onConfirm={remove}
            >
                <div className="flex flex-col gap-3 text-sm">
                    <p>{name}</p>
                    <div>
                        <p className="font-medium">Gelöscht werden:</p>
                        <ul className="list-disc pl-5">
                            <li>Name, Vorname und Geburtsdatum</li>
                            <li>alle Ereignisse der Schullaufbahn</li>
                            <li>Schulhaus und Klasse</li>
                            <li>sonderpädagogische Massnahmen</li>
                            <li>die Historie dieser Angaben</li>
                        </ul>
                    </div>
                    <p>
                        Angaben zum Übertritt bleiben bis zu ihrer eigenen
                        Frist.
                    </p>
                    <Checkbox
                        id={checkboxId}
                        label="Ich bestätige: Die Daten sind in die Schulverwaltungsanwendung übernommen. Die Person wird mit ihrer ganzen Schullaufbahn endgültig gelöscht."
                        checked={confirmed}
                        error={error ?? undefined}
                        onChange={(e) => {
                            setConfirmed(e.target.checked);
                            setError(null);
                        }}
                    />
                </div>
            </AlertDialog>
        </>
    );
}
