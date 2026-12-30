import { router, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { CalendarCheck, Upload } from '@eduksx/ui/lucide';
import { useRef, useState } from 'react';
import { InputWindow } from '@/components/input-window';
import type { CalendarFeed, OwnCalendar } from '@/hooks/use-own-calendar';

const FEED_URL = '/uebertritt/terminfenster/kalender';

/** «Kalender verbinden» (#679): Abo einmalig hinterlegen oder eine .ics-Datei einblenden. */
export function OwnCalendarSheet({
    open,
    onClose,
    feed,
    calendar,
}: {
    open: boolean;
    onClose: () => void;
    feed: CalendarFeed;
    calendar: OwnCalendar;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const input = useRef<HTMLInputElement>(null);
    const [url, setUrl] = useState('');
    const [saving, setSaving] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };
    const { busy, source, loading, error } = calendar;

    return (
        <InputWindow
            open={open}
            onOpenChange={(next) => (next ? undefined : onClose())}
            title="Kalender verbinden"
            description="Registry zeigt nur, wann Sie belegt sind. Titel, Orte und Teilnehmende werden nie angezeigt."
            size="lg"
            footer={
                <Button variant="outline" onClick={onClose}>
                    Schliessen
                </Button>
            }
        >
            <div className="flex flex-col gap-6">
                {error ? (
                    <Alert variant="destructive" announce>
                        {error}
                    </Alert>
                ) : source ? (
                    <Alert variant="info" announce>
                        {source === 'feed' ? 'Kalenderabo' : 'Datei'}:{' '}
                        {busy.length === 1
                            ? '1 belegte Zeit'
                            : `${busy.length} belegte Zeiten`}{' '}
                        in den nächsten zwölf Monaten.
                    </Alert>
                ) : null}
                {feed.enabled ? (
                    <section className="flex flex-col gap-3">
                        <h3 className="font-semibold">
                            Outlook-Kalender abonnieren
                        </h3>
                        {feed.provider ? (
                            <>
                                <p className="flex items-center gap-2 text-sm">
                                    <CalendarCheck
                                        className="size-5 text-primary-mark"
                                        aria-hidden
                                    />
                                    Verbunden mit {feed.provider}
                                </p>
                                <ButtonRow className="sm:w-fit">
                                    <Button
                                        variant="outline"
                                        loading={loading}
                                        onClick={calendar.reload}
                                    >
                                        Aktualisieren
                                    </Button>
                                    <Button
                                        variant="outline"
                                        loading={saving}
                                        onClick={() =>
                                            router.delete(FEED_URL, {
                                                ...options,
                                                onSuccess: calendar.clear,
                                            })
                                        }
                                    >
                                        Abo entfernen
                                    </Button>
                                </ButtonRow>
                            </>
                        ) : (
                            <form
                                className="flex flex-col gap-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    router.put(
                                        FEED_URL,
                                        { calendar_feed_url: url },
                                        {
                                            ...options,
                                            onSuccess: () => setUrl(''),
                                        },
                                    );
                                }}
                            >
                                <ol className="list-decimal pl-5 text-sm">
                                    <li>
                                        In Outlook: Einstellungen › Kalender ›
                                        Freigegebene Kalender › Kalender
                                        veröffentlichen
                                    </li>
                                    <li>
                                        Berechtigung «Kann sehen, wann ich
                                        beschäftigt bin» wählen
                                    </li>
                                    <li>ICS-Link kopieren und hier einfügen</li>
                                </ol>
                                <Field
                                    label="Adresse des Kalenders (ICS)"
                                    hint="Wer den Link kennt, sieht den Kalender. Registry speichert ihn verschlüsselt, bis Sie das Abo entfernen."
                                    error={errors.calendar_feed_url}
                                    required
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
                                <Button
                                    type="submit"
                                    className="w-fit"
                                    loading={saving}
                                >
                                    Kalender verbinden
                                </Button>
                            </form>
                        )}
                    </section>
                ) : null}
                <section className="flex flex-col gap-3">
                    <h3 className="font-semibold">Kalenderdatei einblenden</h3>
                    <p className="text-sm">
                        Exportierter Kalender als .ics-Datei. Sie bleibt in
                        Ihrem Browser und gilt, bis Sie die Seite verlassen.
                    </p>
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
                                calendar.readFile(file);
                            }
                            e.target.value = '';
                        }}
                    />
                    <ButtonRow className="sm:w-fit">
                        <Button
                            variant="outline"
                            icon={<Upload className="size-4" aria-hidden />}
                            onClick={() => input.current?.click()}
                        >
                            Datei wählen
                        </Button>
                        {source === 'file' ? (
                            <Button variant="outline" onClick={calendar.clear}>
                                Datei entfernen
                            </Button>
                        ) : null}
                    </ButtonRow>
                </section>
            </div>
        </InputWindow>
    );
}
