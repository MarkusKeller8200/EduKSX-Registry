import { Button } from '@eduksx/ui';
import type { ButtonProps } from '@eduksx/ui';
import { useId } from 'react';
import { msg, useParentText } from '@/lib/parent-language';

const REASON = msg('Keine Änderungen zum Speichern');

/**
 * «Speichern» nur aktiv, wenn es etwas zu speichern gibt (#598). Ohne Änderung ist der Knopf inaktiv, bleibt aber mit der
 * Tastatur erreichbar (`aria-disabled` statt `disabled`): Der Fokus geht nach dem Speichern nicht verloren, solange die
 * Seite das Formular nicht neu aufbaut, und Bildschirmleser nennen den Grund. Auch die Eingabetaste sendet dann nichts.
 *
 * `changed`: `form.isDirty` oder `hasChanges(...)`. Vorbelegte Werte, die erst mit dem Speichern gelten, zählen als
 * Änderung. Nach einem Fehler oder der erneuten Bestätigung (#584) bleibt `isDirty` wahr, der Knopf also aktiv.
 */
export function SaveButton({
    changed,
    loading = false,
    disabled = false,
    onClick,
    type = onClick ? 'button' : 'submit',
    children = 'Speichern',
    'aria-describedby': describedBy,
    ...rest
}: ButtonProps & { changed: boolean }) {
    const reasonId = useId();
    // nur im Elternzugang mit gewählter Sprache übersetzt
    const { t } = useParentText();
    // Ist der Knopf aus einem anderen Grund gesperrt, sagt die Seite diesen Grund
    const idle = !changed && !loading && !disabled;

    return (
        <>
            <Button
                {...rest}
                type={type}
                loading={loading}
                disabled={disabled}
                aria-describedby={
                    [describedBy, idle ? reasonId : null]
                        .filter(Boolean)
                        .join(' ') || undefined
                }
                onClick={(event) => {
                    if (idle) {
                        event.preventDefault();

                        return;
                    }
                    onClick?.(event);
                }}
                {...(idle ? { 'aria-disabled': true, title: t(REASON) } : {})}
            >
                {children}
            </Button>
            {idle ? (
                <span id={reasonId} hidden>
                    {t(REASON)}
                </span>
            ) : null}
        </>
    );
}
