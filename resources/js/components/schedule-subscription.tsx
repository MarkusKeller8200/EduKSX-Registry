import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Field, Input, cn } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { CalendarSync } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { InputWindow } from '@/components/input-window';
import { FOCUS_RING } from '@/lib/focus';
import { formatDate } from '@/types/shared';

/** Kalenderabo der angemeldeten Person, vom Server (ScheduleController). */
export type Subscription = {
    /** false in der Demo und in der Sicht aus dem Testmodus */
    offered: boolean;
    created_at: string | null;
    /** nur direkt nach dem Erstellen */
    url: string | null;
    /** Pause ohne Anmeldung; nur bei Konten der Verwaltung */
    pause_days?: number;
};

/** Terminplan in Outlook oder Apple Kalender abonnieren (#667): Knopf mit eigenem Fenster. */
export function ScheduleSubscription({
    subscription,
    url: action = '/verwaltung/terminplan/abo',
    children,
    owner = 'Sie gehört zu Ihrem Konto: Wer sie kennt, sieht den Terminplan.',
}: {
    subscription: Subscription;
    /** Adresse zum Erstellen (POST) und Beenden (DELETE) */
    url?: string;
    /** was der Kalender zeigt und was nicht */
    children: ReactNode;
    /** Hinweis zur persönlichen Adresse */
    owner?: string;
}) {
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState<'create' | 'end' | null>(null);
    const [copied, setCopied] = useState(false);
    const [failed, setFailed] = useState(false);
    const [asking, setAsking] = useState<'create' | 'end' | null>(null);
    const { offered, created_at: createdAt, url } = subscription;
    const options = (kind: 'create' | 'end') => ({
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            setLoading(kind);
            setCopied(false);
            setFailed(false);
        },
        onFinish: () => setLoading(null),
    });
    const copy = () => {
        if (url === null || !navigator.clipboard) {
            setFailed(true);

            return;
        }
        navigator.clipboard.writeText(url).then(
            () => setCopied(true),
            () => setFailed(true),
        );
    };

    return (
        <>
            <Button
                variant="outline"
                icon={<CalendarSync aria-hidden className="size-4" />}
                onClick={() => setOpen(true)}
            >
                Abonnieren
            </Button>
            <InputWindow
                open={open}
                onOpenChange={setOpen}
                title="Terminplan abonnieren"
                size="lg"
                footer={
                    <Button variant="outline" onClick={() => setOpen(false)}>
                        Schliessen
                    </Button>
                }
            >
                <div className="flex flex-col gap-5">
                    <p>
                        Outlook und Apple Kalender zeigen den Terminplan und die
                        Ferien neben Ihren eigenen Terminen. Änderungen
                        erscheinen dort von selbst, je nach Programm nach
                        einigen Stunden. {children}
                    </p>
                    {!offered ? (
                        <Alert variant="info">
                            Hier gibt es kein Kalenderabo, weil die Seite in der
                            Demo oder im Testmodus offen ist.
                        </Alert>
                    ) : null}
                    {url !== null ? (
                        <section
                            aria-label="Ihre Adresse"
                            className="flex flex-col gap-3"
                        >
                            <Alert variant="warning">
                                Bitte jetzt kopieren. Die Adresse erscheint nur
                                dieses eine Mal. {owner} Bitte nicht
                                weitergeben.
                            </Alert>
                            <Field label="Persönliche Adresse">
                                <Input
                                    readOnly
                                    value={url}
                                    className="font-mono"
                                    onFocus={(e) => e.target.select()}
                                />
                            </Field>
                            <ButtonRow className="sm:w-fit">
                                <Button onClick={copy}>Adresse kopieren</Button>
                            </ButtonRow>
                            <p
                                role="status"
                                className="text-sm text-muted-foreground empty:hidden"
                            >
                                {copied
                                    ? 'Kopiert'
                                    : failed
                                      ? 'Kopieren ist hier nicht möglich. Bitte die Adresse markieren und von Hand kopieren.'
                                      : ''}
                            </p>
                            <div className="flex flex-col gap-2 text-sm">
                                <h3 className="font-semibold">
                                    So fügen Sie sie ein
                                </h3>
                                <p>
                                    <strong>Outlook:</strong> «Kalender
                                    hinzufügen», dann «Aus dem Internet
                                    abonnieren».
                                </p>
                                <p>
                                    <strong>Apple Kalender:</strong>{' '}
                                    <a
                                        href={url.replace(
                                            /^https?:/,
                                            'webcal:',
                                        )}
                                        className={cn(
                                            'rounded-sm font-semibold text-link underline underline-offset-4',
                                            FOCUS_RING,
                                        )}
                                    >
                                        Auf diesem Gerät abonnieren
                                    </a>{' '}
                                    oder am Mac «Ablage», dann «Neues
                                    Kalenderabonnement».
                                </p>
                            </div>
                        </section>
                    ) : null}
                    {createdAt !== null ? (
                        <section className="flex flex-col gap-3 rounded-lg border border-border p-4">
                            <h3 className="font-semibold">
                                Aktiv seit {formatDate(createdAt.slice(0, 10))}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Mit einer neuen Adresse gilt die bisherige
                                sofort nicht mehr. Nach dem Beenden bitte den
                                Kalender auch in Outlook oder Apple Kalender
                                entfernen.{' '}
                                {subscription.pause_days === undefined
                                    ? 'Mit dem Zugang zur Klasse endet auch das Abo. Erhalten Sie einen neuen Zugang, erstellen Sie hier eine neue Adresse.'
                                    : `Melden Sie sich ${subscription.pause_days} Tage lang nicht an, pausiert das Abo bis zur nächsten Anmeldung.`}
                            </p>
                            <ButtonRow className="sm:w-fit">
                                <Button
                                    variant="outline"
                                    loading={loading === 'create'}
                                    disabled={!offered || loading !== null}
                                    onClick={() => setAsking('create')}
                                >
                                    Neue Adresse erstellen
                                </Button>
                                <Button
                                    variant="outline"
                                    loading={loading === 'end'}
                                    disabled={!offered || loading !== null}
                                    onClick={() => setAsking('end')}
                                >
                                    Abo beenden
                                </Button>
                            </ButtonRow>
                        </section>
                    ) : (
                        <ButtonRow className="sm:w-fit">
                            <Button
                                loading={loading === 'create'}
                                disabled={!offered}
                                onClick={() =>
                                    router.post(action, {}, options('create'))
                                }
                            >
                                Adresse erstellen
                            </Button>
                        </ButtonRow>
                    )}
                </div>
            </InputWindow>
            <AlertDialog
                open={asking !== null}
                onOpenChange={(next) => (next ? undefined : setAsking(null))}
                title={
                    asking === 'end'
                        ? 'Kalenderabo beenden?'
                        : 'Neue Adresse erstellen?'
                }
                description={
                    asking === 'end'
                        ? 'Ihr Kalender erhält ab sofort keine Termine mehr. Den Eintrag im Kalenderprogramm entfernen Sie dort selbst.'
                        : 'Die bisherige Adresse gilt ab sofort nicht mehr. In Outlook oder Apple Kalender tragen Sie danach die neue ein.'
                }
                confirmLabel={asking === 'end' ? 'Beenden' : 'Erstellen'}
                tone={asking === 'end' ? 'destructive' : undefined}
                onConfirm={() => {
                    setAsking(null);
                    if (asking === 'end') {
                        router.delete(action, {
                            ...options('end'),
                            // die Meldung steht auf der Seite
                            onSuccess: () => setOpen(false),
                        });
                    } else {
                        router.post(action, {}, options('create'));
                    }
                }}
            />
        </>
    );
}
