import { router } from '@inertiajs/react';
import { ToastProvider } from '@eduksx/ui';
import { createRoot } from 'react-dom/client';
import StepUpDialog from '@/components/step-up-dialog';
import { isStepUpRequest, requestStepUp } from '@/lib/step-up';

/**
 * Erneute Bestätigung für alle Formulare (#584): Antwortet der Server auf ein Formular mit 423 und den Angaben zur
 * Bestätigung, öffnet sich das Fenster über der Seite. Ohne Seitenwechsel bleiben die Eingaben stehen. Eigener kleiner
 * React-Baum (`#bestaetigung` in app.blade.php), damit jedes Layout und jeder Dialog abgedeckt ist.
 */
export function mountStepUpDialog(): void {
    const el = document.getElementById('bestaetigung');
    if (!el) {
        return;
    }
    createRoot(el).render(
        <ToastProvider label="Meldungen zur Bestätigung">
            <StepUpDialog />
        </ToastProvider>,
    );

    router.on('httpException', (event) => {
        const { status, data } = event.detail.response;
        if (status === 423 && isStepUpRequest(data)) {
            event.preventDefault();
            void requestStepUp(data);
        }
    });
}
