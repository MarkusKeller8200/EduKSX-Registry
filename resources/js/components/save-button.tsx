import type { ButtonProps } from '@eduksx/ui';
import { SaveButton as UiSaveButton } from '@eduksx/ui/experimental';
import { useId } from 'react';
import { msg, useParentText } from '@/lib/parent-language';

const REASON = msg('Keine Änderungen zum Speichern');

/**
 * «Speichern» aus `@eduksx/ui`, nur aktiv, wenn es etwas zu speichern gibt (#598). Der Baustein zeigt den Grund sonst als
 * Text neben dem Knopf; das schiebt gleich breite Knopfreihen auseinander. Hier steht er darum im Kurzhinweis und für
 * Bildschirmleser, im Elternzugang in der gewählten Sprache (#821).
 * `disabled` kennt der Baustein nicht als Eigenschaft, er reicht es an den Knopf weiter.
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
    const reasonId = useId();
    const { t } = useParentText();
    // Ist der Knopf aus einem anderen Grund gesperrt, sagt die Seite diesen Grund
    const idle = !changed && !loading && !rest.disabled;

    return (
        <>
            <UiSaveButton
                {...rest}
                type={type}
                dirty={!idle}
                saving={loading}
                reasonId={reasonId}
                onClick={onClick}
                title={idle ? t(REASON) : rest.title}
            >
                {children}
            </UiSaveButton>
            {idle ? (
                <span id={reasonId} hidden>
                    {t(REASON)}
                </span>
            ) : null}
        </>
    );
}
