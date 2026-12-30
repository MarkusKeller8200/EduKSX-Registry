import { router } from '@inertiajs/react';
import { AlertDialog, Checkbox } from '@eduksx/ui';
import { useId, useState } from 'react';

type Errors = { archived?: string; confirm?: string };

/**
 * Sicherheitsabfrage vor dem Löschen einer oder mehrerer Personen der Schullaufbahn (#256, #1006): Archivierung und
 * endgültige Löschung werden einzeln bestätigt (Auflage 2565). Archiviert wird in der Schulverwaltungsanwendung, nicht in
 * der Registry (Auflage 977). Ohne frischen zweiten Faktor führt die Anfrage zur Bestätigung; danach die Aktion wiederholen.
 *
 * Je Öffnen neu aufbauen, damit keine Bestätigung stehen bleibt.
 */
export function DeleteLearnersDialog({
    learners,
    onClose,
    onDeleted,
}: {
    learners: { id: string; name: string }[];
    onClose: () => void;
    onDeleted?: () => void;
}) {
    const id = useId();
    const [archived, setArchived] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const one = learners.length === 1;
    // Fehler ansagen: Fokus auf das Häkchen, dessen Beschreibung den Fehler enthält
    const showErrors = (next: Errors) => {
        setErrors(next);
        window.requestAnimationFrame(() =>
            document
                .getElementById(
                    `${id}-${next.archived ? 'archived' : 'confirm'}`,
                )
                ?.focus(),
        );
    };

    const remove = () =>
        new Promise<void>((resolve, reject) => {
            if (!archived || !confirmed) {
                showErrors({
                    archived: archived
                        ? undefined
                        : 'Bitte bestätigen, dass die Daten archiviert sind.',
                    confirm: confirmed
                        ? undefined
                        : 'Bitte die endgültige Löschung bestätigen.',
                });
                reject(new Error('nicht bestätigt'));

                return;
            }
            // Das Versprechen endet in jedem Fall, auch bei 403, 419, 500 oder Abbruch (sonst bleibt der Dialog hängen)
            let settled = false;
            let stepUp = false;
            const failed = 'Das hat nicht geklappt. Bitte erneut versuchen.';
            router.delete(
                one
                    ? `/verwaltung/schullaufbahn/${learners[0].id}`
                    : '/verwaltung/schullaufbahn/loeschvorschlag',
                {
                    data: {
                        archived: true,
                        confirm: true,
                        ...(one ? {} : { learners: learners.map((l) => l.id) }),
                    },
                    onSuccess: () => {
                        settled = true;
                        onDeleted?.();
                        resolve();
                    },
                    onError: (e) => {
                        settled = true;
                        showErrors(
                            e.archived
                                ? { archived: e.archived }
                                : {
                                      confirm:
                                          e.learner ??
                                          e.learners ??
                                          e.confirm ??
                                          failed,
                                  },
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
                                showErrors({ confirm: failed });
                            }
                            reject(new Error('abgebrochen'));
                        }
                    },
                },
            );
        });

    return (
        <AlertDialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                one
                    ? 'Person endgültig löschen?'
                    : `${learners.length} Personen endgültig löschen?`
            }
            description="Das lässt sich nicht rückgängig machen."
            tone="destructive"
            confirmLabel="Endgültig löschen"
            onConfirm={remove}
        >
            <div className="flex flex-col gap-3 text-sm">
                {one ? (
                    <p className="font-semibold">{learners[0].name}</p>
                ) : (
                    <ul
                        tabIndex={0}
                        aria-label="Betroffene Personen"
                        className="max-h-40 list-disc overflow-y-auto rounded-md border border-border py-2 pr-3 pl-7 font-semibold"
                    >
                        {learners.map((l) => (
                            <li key={l.id}>{l.name}</li>
                        ))}
                    </ul>
                )}
                <div>
                    <p className="font-medium">
                        {one
                            ? 'Gelöscht werden:'
                            : 'Je Person gelöscht werden:'}
                    </p>
                    <ul className="list-disc pl-5">
                        <li>Name, Vorname und Geburtsdatum</li>
                        <li>alle Ereignisse der Schullaufbahn</li>
                        <li>Schulhaus und Klasse</li>
                        <li>sonderpädagogische Massnahmen</li>
                        <li>die Historie dieser Angaben</li>
                    </ul>
                </div>
                <p>Angaben zum Übertritt bleiben bis zu ihrer eigenen Frist.</p>
                <Checkbox
                    id={`${id}-archived`}
                    label="Ich bestätige: Die Daten sind in die Schulverwaltungsanwendung übernommen und dort archiviert."
                    checked={archived}
                    error={errors.archived}
                    onChange={(e) => {
                        setArchived(e.target.checked);
                        setErrors({});
                    }}
                />
                <Checkbox
                    id={`${id}-confirm`}
                    label={
                        one
                            ? 'Die Person wird mit ihrer ganzen Schullaufbahn endgültig gelöscht.'
                            : 'Die Personen werden mit ihrer ganzen Schullaufbahn endgültig gelöscht.'
                    }
                    checked={confirmed}
                    error={errors.confirm}
                    onChange={(e) => {
                        setConfirmed(e.target.checked);
                        setErrors({});
                    }}
                />
            </div>
        </AlertDialog>
    );
}
