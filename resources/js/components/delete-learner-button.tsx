import { Button } from '@eduksx/ui';
import { useState } from 'react';
import { DeleteLearnersDialog } from '@/components/delete-learners-dialog';

/** Knopf «Person löschen» mit Sicherheitsabfrage, siehe `DeleteLearnersDialog` (#256, Story 22-8, R9). */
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

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                Person löschen
                <span className="sr-only">: {name}</span>
            </Button>
            {open ? (
                <DeleteLearnersDialog
                    learners={[{ id: learnerId, name }]}
                    onClose={() => setOpen(false)}
                />
            ) : null}
        </>
    );
}
