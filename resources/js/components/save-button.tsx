import { Button } from '@eduksx/ui';
import type { ButtonProps } from '@eduksx/ui';

/**
 * «Speichern» nur aktiv, wenn es etwas zu speichern gibt (#598). Ohne Änderung ist der Knopf inaktiv, bleibt aber mit der
 * Tastatur erreichbar (`aria-disabled` statt `disabled`): Nach dem Speichern geht der Fokus nicht verloren, und
 * Bildschirmleser nennen den Grund. Auch die Eingabetaste im Formular sendet dann nichts.
 *
 * `changed`: `form.isDirty` oder `hasChanges(...)`. Vorbelegte Werte, die erst mit dem Speichern gelten, zählen als
 * Änderung. Nach einem Fehler oder der erneuten Bestätigung (#584) bleibt `isDirty` wahr, der Knopf also aktiv.
 */
export function SaveButton({
    changed,
    loading = false,
    onClick,
    type = onClick ? 'button' : 'submit',
    children = 'Speichern',
    ...rest
}: ButtonProps & { changed: boolean }) {
    const idle = !changed && !loading;

    return (
        <Button
            type={type}
            loading={loading}
            onClick={(event) => {
                if (idle) {
                    event.preventDefault();

                    return;
                }
                onClick?.(event);
            }}
            {...rest}
            {...(idle
                ? {
                      'aria-disabled': true,
                      title: 'Keine Änderungen zum Speichern',
                  }
                : {})}
        >
            {children}
        </Button>
    );
}
