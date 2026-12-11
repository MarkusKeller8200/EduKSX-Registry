import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';

/**
 * Meldung, die beim Erscheinen in den sichtbaren Bereich rollt und den Fokus erhält (tabIndex -1), damit sie nach einer
 * Aktion mit `preserveScroll` auch weiter unten auf der Seite bemerkt wird (ui-designer U3). `trigger` ist der Text der
 * Meldung: erscheint er neu oder ändert er sich, rollt und fokussiert die Meldung erneut.
 */
export default function FocusMessage({
    trigger,
    children,
}: {
    trigger: string | null | undefined;
    children: ReactNode;
}) {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!trigger || !ref.current) {
            return;
        }
        ref.current.scrollIntoView({ block: 'center', behavior: 'smooth' });
        ref.current.focus({ preventScroll: true });
    }, [trigger]);

    if (!trigger) {
        return null;
    }

    return (
        <div ref={ref} tabIndex={-1} className="outline-none">
            {children}
        </div>
    );
}
