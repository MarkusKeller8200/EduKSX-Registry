import { router } from '@inertiajs/react';
import { AlertDialog, Button, Checkbox } from '@eduksx/ui';
import { useState } from 'react';

/**
 * Person der Schullaufbahn löschen (#256, Story 22-8, R9): Knopf mit Bestätigung (Häkchen) wie «nicht eintretend».
 * Ohne frischen zweiten Faktor führt die Anfrage zur Bestätigung; danach die Aktion wiederholen.
 */
export function DeleteLearnerButton({
    learnerId,
    name,
}: {
    learnerId: string;
    name: string;
}) {
    const [open, setOpen] = useState(false);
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
            router.delete(`/verwaltung/schullaufbahn/${learnerId}`, {
                data: { confirm: true },
                onSuccess: () => resolve(),
                onError: (e) => {
                    showError(
                        e.learner ??
                            e.confirm ??
                            'Das hat nicht geklappt. Bitte erneut versuchen.',
                    );
                    reject(new Error('fehlgeschlagen'));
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
                aria-label={`${name} löschen`}
            >
                Person löschen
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
                        label="Ich bestätige: Es besteht keine Archivpflicht. Die Person wird mit ihrer ganzen Schullaufbahn endgültig gelöscht."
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
