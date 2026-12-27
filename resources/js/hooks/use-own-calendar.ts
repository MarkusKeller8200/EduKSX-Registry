import { useCallback, useEffect, useRef, useState } from 'react';
import { today } from '@/lib/day-time';
import { MAX_ICS_BYTES, addDays, parseIcsBusy } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';

export type CalendarFeed = {
    /** Anbieter erlaubt (REGISTRY_CALENDAR_FEED_HOSTS nicht leer) */
    enabled: boolean;
    /** Anbieter des hinterlegten Kalenders (nur Host, nie die geheime Adresse); null ohne Abo */
    provider: string | null;
};

export type OwnCalendar = {
    busy: BusyBlock[];
    /** Herkunft der belegten Zeiten; null: noch keine geladen */
    source: 'feed' | 'file' | null;
    loading: boolean;
    error: string | null;
    reload: () => void;
    readFile: (file: File) => void;
    clear: () => void;
};

const FAILED = 'Der Kalender liess sich nicht abholen.';

/**
 * Belegte Zeiten des eigenen Kalenders (#290, Entscheid F2, Auflagen 1140, 1142, 1853): aus dem Abo beim Öffnen der Seite (der Server
 * reicht nur Zeitangaben weiter) oder aus einer Datei, die nur der Browser liest. Nur im Speicher der Seite, nie im Browser
 * gespeichert und nie an den Server gesendet.
 */
export function useOwnCalendar({
    enabled,
    provider,
}: CalendarFeed): OwnCalendar {
    const [busy, setBusy] = useState<BusyBlock[]>([]);
    const [source, setSource] = useState<OwnCalendar['source']>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const show = useCallback(
        (text: string, from: NonNullable<OwnCalendar['source']>) => {
            setBusy(parseIcsBusy(text, addDays(today(), 366)));
            setSource(from);
            setError(null);
        },
        [],
    );

    // zählt die Quellen: Eine später gewählte Datei gilt, auch wenn das Abo erst danach antwortet
    const latest = useRef(0);
    const load = useCallback(async () => {
        const mine = ++latest.current;
        setLoading(true);
        try {
            const response = await fetch(
                '/uebertritt/terminfenster/kalender/belegt',
                {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json, text/plain',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            if (response.ok) {
                const text = await response.text();
                if (mine === latest.current) {
                    show(text, 'feed');
                }
            } else {
                const data = (await response.json().catch(() => null)) as {
                    errors?: Record<string, string[]>;
                } | null;
                setError(data?.errors?.calendar_feed_url?.[0] ?? FAILED);
            }
        } catch {
            setError(FAILED);
        } finally {
            setLoading(false);
        }
    }, [show]);

    useEffect(() => {
        if (enabled && provider !== null) {
            void load();
        }
    }, [enabled, provider, load]);

    const readFile = (file: File) => {
        if (file.size > MAX_ICS_BYTES) {
            setError('Die Datei ist zu gross (höchstens 5 MB).');

            return;
        }
        latest.current++;
        file.text().then(
            (text) =>
                text.includes('BEGIN:VCALENDAR')
                    ? show(text, 'file')
                    : setError('Das ist keine Kalenderdatei (.ics).'),
            () => setError('Die Datei liess sich nicht lesen.'),
        );
    };

    return {
        busy,
        source,
        loading,
        error,
        reload: () => void load(),
        readFile,
        clear: () => {
            setBusy([]);
            setSource(null);
            setError(null);
            if (enabled && provider !== null && source === 'file') {
                // die Datei hatte das Abo ersetzt
                void load();
            }
        },
    };
}
