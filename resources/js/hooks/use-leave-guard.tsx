import { router } from '@inertiajs/react';
import { AlertDialog } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';

/**
 * Fragt nach, bevor ungespeicherte Änderungen verloren gehen, auch beim Wechsel auf dieselbe Seite mit anderen Angaben in der
 * Adresse. Gibt den Dialog zurück, der auf der Seite stehen muss.
 */
export function useLeaveGuard(
    dirty: boolean,
    description: string,
    /** auf true, während die Seite selbst nach dem Speichern weitergeht */
    pass?: RefObject<boolean>,
): ReactNode {
    const guard = useRef(dirty);
    const [next, setNext] = useState<URL | null>(null);

    useEffect(() => {
        guard.current = dirty;
    }, [dirty]);

    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (guard.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);
        const off = router.on('before', (event) => {
            const { visit } = event.detail;
            if (
                guard.current &&
                !pass?.current &&
                visit.method === 'get' &&
                !visit.prefetch &&
                // gleiche Adresse mit erhaltenem Zustand verwirft nichts
                !(
                    visit.preserveState === true &&
                    visit.url.pathname + visit.url.search ===
                        window.location.pathname + window.location.search
                )
            ) {
                event.preventDefault();
                setNext(visit.url);
            }
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            off();
        };
    }, [pass]);

    return (
        <AlertDialog
            open={next !== null}
            onOpenChange={(open) => (open ? undefined : setNext(null))}
            title="Änderungen verwerfen?"
            description={description}
            confirmLabel="Verwerfen"
            cancelLabel="Weiter bearbeiten"
            tone="destructive"
            onConfirm={() => {
                guard.current = false;
                setNext(null);
                if (next) {
                    router.visit(next);
                }
            }}
        />
    );
}
