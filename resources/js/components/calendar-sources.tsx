import { router, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useCallback, useEffect, useRef, useState } from 'react';
import { addDays, MAX_ICS_BYTES, parseIcsBusy } from '@/lib/ics-busy';
import type { BusyBlock } from '@/lib/ics-busy';

export type CalendarFeedProps = {
    /** Anbieter erlaubt (REGISTRY_CALENDAR_FEED_HOSTS nicht leer) */
    enabled: boolean;
    /** Anbieter des hinterlegten Kalenders (nur Host, nie die geheime Adresse); null ohne Abo */
    provider: string | null;
};

type Notice = { kind: 'info' | 'destructive'; text: string } | null;

function horizon(): string {
    return addDays(
        new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Zurich' }).format(
            new Date(),
        ),
        366,
    );
}

/**
 * Eigenen Kalender einblenden (#290, Paket L4, Entscheid F2, Auflagen 1140, 1142):
 *
 * - Abo: Die KLP hinterlegt die Adresse ihres veröffentlichten Kalenders (Outlook «Kalender veröffentlichen», ICS-Link).
 *   Der Server holt ihn bei jedem Öffnen der Seite ab und liefert nur die Zeitangaben (ohne Titel usw.); im Browser
 *   werden daraus belegte Zeiten. Die Adresse wird nie zurück angezeigt, nur der Anbieter.
 * - Datei: alternativ eine .ics-Datei nur im Browser lesen (nichts geht an den Server).
 * - Belegte Zeiten nur im Speicher der Seite, nie im Browser gespeichert.
 */
export default function CalendarSources({
    feed,
    onLoad,
}: {
    feed: CalendarFeedProps;
    onLoad: (busy: BusyBlock[]) => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const input = useRef<HTMLInputElement>(null);
    const [notice, setNotice] = useState<Notice>(null);
    const [url, setUrl] = useState('');
    const [loading, setLoading] = useState(false);
    const [shown, setShown] = useState(false);

    const show = useCallback(
        (busy: BusyBlock[], source: string) => {
            onLoad(busy);
            setShown(true);
            setNotice({
                kind: 'info',
                text: `${source}: ${busy.length === 1 ? '1 belegte Zeit' : `${busy.length} belegte Zeiten`} eingeblendet.`,
            });
        },
        [onLoad],
    );

    const loadFeed = useCallback(async () => {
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
            if (!response.ok) {
                const data = (await response.json().catch(() => null)) as {
                    errors?: Record<string, string[]>;
                } | null;
                setNotice({
                    kind: 'destructive',
                    text:
                        data?.errors?.calendar_feed_url?.[0] ??
                        'Der Kalender liess sich nicht abholen.',
                });

                return;
            }
            show(
                parseIcsBusy(await response.text(), horizon()),
                'Kalender-Abo',
            );
        } catch {
            setNotice({
                kind: 'destructive',
                text: 'Der Kalender liess sich nicht abholen.',
            });
        } finally {
            setLoading(false);
        }
    }, [show]);

    // hinterlegtes Abo beim Öffnen der Seite einblenden
    useEffect(() => {
        if (feed.enabled && feed.provider) {
            void loadFeed();
        }
    }, [feed.enabled, feed.provider, loadFeed]);

    const readFile = (file: File) => {
        if (file.size > MAX_ICS_BYTES) {
            setNotice({
                kind: 'destructive',
                text: 'Die Datei ist zu gross (höchstens 5 MB).',
            });

            return;
        }
        const reader = new FileReader();
        reader.onload = () => {
            const text = typeof reader.result === 'string' ? reader.result : '';
            if (!text.includes('BEGIN:VCALENDAR')) {
                setNotice({
                    kind: 'destructive',
                    text: 'Das ist keine Kalenderdatei (.ics).',
                });

                return;
            }
            show(parseIcsBusy(text, horizon()), 'Datei');
        };
        reader.onerror = () =>
            setNotice({
                kind: 'destructive',
                text: 'Die Datei liess sich nicht lesen.',
            });
        reader.readAsText(file);
    };

    return (
        <div className="flex flex-col gap-3">
            {feed.enabled ? (
                feed.provider ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="text-sm">
                            Kalender-Abo hinterlegt ({feed.provider}).
                        </p>
                        <Button
                            variant="outline"
                            disabled={loading}
                            onClick={() => void loadFeed()}
                        >
                            {loading ? 'Wird geladen …' : 'Aktualisieren'}
                        </Button>
                        <Button
                            variant="ghost"
                            onClick={() =>
                                router.delete(
                                    '/uebertritt/terminfenster/kalender',
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            onLoad([]);
                                            setShown(false);
                                            setNotice(null);
                                        },
                                    },
                                )
                            }
                        >
                            Abo entfernen
                        </Button>
                    </div>
                ) : (
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.put(
                                '/uebertritt/terminfenster/kalender',
                                { calendar_feed_url: url },
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setUrl(''),
                                },
                            );
                        }}
                    >
                        <Field
                            label="Adresse des veröffentlichten Kalenders (ICS)"
                            hint="Outlook: Einstellungen › Kalender › Freigegebene Kalender › Kalender veröffentlichen, Berechtigung «Kann sehen, wann ich beschäftigt bin», ICS-Link kopieren. Nur die Verfügbarkeit veröffentlichen: Wer den Link kennt, sieht den Kalender."
                            error={errors.calendar_feed_url}
                            className="min-w-72 flex-1"
                        >
                            <Input
                                type="url"
                                inputMode="url"
                                autoComplete="off"
                                value={url}
                                placeholder="https://outlook.office365.com/owa/calendar/…/calendar.ics"
                                onChange={(e) => setUrl(e.target.value)}
                            />
                        </Field>
                        <Button type="submit" variant="outline">
                            Abo hinterlegen
                        </Button>
                    </form>
                )
            ) : null}
            <input
                ref={input}
                type="file"
                accept=".ics,text/calendar"
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    if (file) {
                        readFile(file);
                    }
                    e.target.value = '';
                }}
            />
            <div className="flex flex-wrap gap-2">
                <Button variant="ghost" onClick={() => input.current?.click()}>
                    {feed.enabled
                        ? 'Oder .ics-Datei einblenden'
                        : 'Eigenen Kalender einblenden (.ics-Datei)'}
                </Button>
                {shown ? (
                    <Button
                        variant="ghost"
                        onClick={() => {
                            onLoad([]);
                            setShown(false);
                            setNotice(null);
                        }}
                    >
                        Ausblenden
                    </Button>
                ) : null}
            </div>
            {notice ? (
                <Alert variant={notice.kind} announce>
                    {notice.text}
                </Alert>
            ) : null}
        </div>
    );
}
