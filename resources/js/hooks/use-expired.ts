import { useEffect, useState } from 'react';

/**
 * `true`, sobald der Zeitpunkt vorbei ist; zeichnet die Seite nur dann neu, nicht jede Sekunde. Liegt er schon beim Laden
 * zurück, geht die Uhr des Geräts vor: Dann entscheidet allein der Server.
 */
export function useExpired(until: string | null): boolean {
    const [passed, setPassed] = useState<string | null>(null);

    useEffect(() => {
        if (until === null) {
            return undefined;
        }
        const wait = Date.parse(until) - Date.now();
        if (wait <= 0) {
            return undefined;
        }
        const timer = window.setTimeout(() => setPassed(until), wait);

        return () => window.clearTimeout(timer);
    }, [until]);

    return until !== null && passed === until;
}
