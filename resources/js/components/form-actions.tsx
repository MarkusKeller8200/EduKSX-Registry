import { Button } from '@eduksx/ui';
import type { ReactNode } from 'react';
import { SaveButton } from '@/components/save-button';
import { StickyActions } from '@/components/sticky-actions';

/**
 * Leiste am Ende eines langen Formulars: Hinweis «Ungespeicherte Änderungen», Abbrechen, Speichern. Gleicher Aufbau wie
 * `FormActions` aus `@eduksx/ui`, aber mit `SaveButton`: ohne Änderung inaktiv (#598). Entfällt, sobald der Baustein aus
 * `@eduksx/ui` das selbst kann.
 */
export function FormActions({
    dirty,
    saving,
    onCancel,
    extra,
}: {
    dirty: boolean;
    saving: boolean;
    onCancel: () => void;
    extra?: ReactNode;
}) {
    return (
        <StickyActions
            data-slot="form-actions"
            data-edx="muster-formular"
            data-dirty={dirty || undefined}
            className="-mx-4 flex flex-wrap items-center justify-between gap-3 border-t border-border bg-background/95 px-4 pt-4 pb-4 backdrop-blur-sm"
        >
            <div className="flex flex-wrap items-center gap-2">{extra}</div>
            <div className="flex flex-wrap items-center gap-3">
                <p
                    role="status"
                    className="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    {dirty ? (
                        <>
                            <span
                                aria-hidden="true"
                                className="size-2 rounded-full bg-warning"
                            />
                            Ungespeicherte Änderungen
                        </>
                    ) : null}
                </p>
                <Button variant="outline" onClick={onCancel} disabled={saving}>
                    Abbrechen
                </Button>
                <SaveButton changed={dirty} loading={saving} />
            </div>
        </StickyActions>
    );
}
