import { router } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { ensureStepUp } from '@/lib/step-up';

/**
 * Natives Formular mit Datei als Antwort (Auskunft): vor dem Absenden prüfen, ob die Bestätigung noch gilt (#584). Sonst
 * öffnet sich das Fenster und die Eingaben bleiben stehen; danach löst die Person den Download nochmals aus.
 */
export function submitWhenConfirmed(
    event: SubmitEvent<HTMLFormElement>,
    onSent?: () => void,
): void {
    event.preventDefault();
    const form = event.currentTarget;
    void ensureStepUp().then((result) => {
        if (result === 'fresh' || result === 'unknown') {
            form.submit();
            onSent?.();
        } else if (result === 'confirmed') {
            // EduKSX-Ident erneuert mit der Sitzung auch das CSRF-Token im verborgenen Feld
            router.reload({ only: ['csrf_token'] });
        }
    });
}
