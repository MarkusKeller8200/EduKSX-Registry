import { router } from '@inertiajs/react';
import { Button, Dialog } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { requestProblem } from '@/lib/request-problem';
import type { RequestProblem } from '@/lib/request-problem';

let show: (problem: RequestProblem) => void = () => undefined;

function RequestNotice() {
    const [problem, setProblem] = useState<RequestProblem | null>(null);
    const [open, setOpen] = useState(false);
    useEffect(() => {
        show = (next) => {
            setProblem(next);
            setOpen(true);
        };
    }, []);

    return (
        <Dialog
            open={open}
            onOpenChange={setOpen}
            title={problem?.title ?? ''}
            description={problem?.text ?? ''}
            footer={<Button onClick={() => setOpen(false)}>Schliessen</Button>}
        />
    );
}

/**
 * Lehnt der Server ein Formular ab (zu viele Anfragen oder keine Berechtigung), erscheint ein kurzes Fenster auf Deutsch
 * statt der englischen Seite des Frameworks. Ohne Seitenwechsel bleiben die Eingaben stehen. Eigener kleiner React-Baum
 * (`#meldung-anfrage` in app.blade.php), damit jedes Layout abgedeckt ist. Ganze Seiten: `DeniedPage`.
 */
export function mountRequestNotice(): void {
    const el = document.getElementById('meldung-anfrage');
    if (!el) {
        return;
    }
    createRoot(el).render(<RequestNotice />);

    router.on('httpException', (event) => {
        const { status, headers } = event.detail.response;
        // eine Inertia-Seite (Fehlerseite) zeigt das Programm selbst
        const problem = requestProblem(
            status,
            Number(headers['retry-after']) || null,
        );
        if (problem && !headers['x-inertia']) {
            event.preventDefault();
            show(problem);
        }
    });
}
