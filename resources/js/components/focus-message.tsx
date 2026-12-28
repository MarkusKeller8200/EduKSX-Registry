import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';

/**
 * Meldung, die beim Erscheinen in den sichtbaren Bereich rollt und den Fokus erhält (tabIndex -1), damit sie nach einer
 * Aktion mit `preserveScroll` auch weiter unten auf der Seite bemerkt wird (ui-designer U3). `trigger` ist der Text der
 * Meldung: erscheint er neu oder ändert er sich, rollt und fokussiert die Meldung erneut. `source` (z. B. ein Zähler der
 * Aktionen) löst auch bei gleichem Text erneut aus, wenn dieselbe Aktion zweimal nacheinander gelingt.
 */
export default function FocusMessage({
    trigger,
    source,
    children,
}: {
    trigger: string | null | undefined;
    source?: number;
    children: ReactNode;
}) {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!trigger || !ref.current) {
            return;
        }
        ref.current.scrollIntoView({ block: 'center', behavior: 'smooth' });
        ref.current.focus({ preventScroll: true });
    }, [trigger, source]);

    if (!trigger) {
        return null;
    }

    return (
        <div ref={ref} tabIndex={-1} className="outline-none">
            {children}
        </div>
    );
}
