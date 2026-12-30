import { Button } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

/** «Bearbeiten» und «Löschen» je Zeile: nicht verfügbar = sichtbar und inaktiv, mit Grund darunter. */
export function RowActions({
    id,
    name,
    disabled,
    editBlocked = null,
    deleteBlocked,
    onEdit,
    onDelete,
}: {
    id: string;
    name: string;
    disabled: boolean;
    editBlocked?: string | null;
    deleteBlocked: string | null;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const reasonId = `aktionen-grund-${id}`;
    const reason = disabled ? null : (editBlocked ?? deleteBlocked);

    return (
        <>
            <ButtonRow stack={false} className={BUTTON_COLUMNS[2]}>
                <Button
                    variant="outline"
                    aria-label={`${name} bearbeiten`}
                    aria-describedby={
                        editBlocked !== null && reason !== null
                            ? reasonId
                            : undefined
                    }
                    disabled={disabled || editBlocked !== null}
                    onClick={onEdit}
                >
                    Bearbeiten …
                </Button>
                <Button
                    variant="outline"
                    aria-label={`${name} löschen`}
                    aria-describedby={
                        deleteBlocked !== null && reason !== null
                            ? reasonId
                            : undefined
                    }
                    disabled={disabled || deleteBlocked !== null}
                    onClick={onDelete}
                >
                    Löschen …
                </Button>
            </ButtonRow>
            {reason !== null ? (
                <p id={reasonId} className="mt-1 text-sm text-muted-foreground">
                    {editBlocked === null
                        ? `Löschen nicht möglich: ${reason}`
                        : reason}
                </p>
            ) : null}
        </>
    );
}
