import { Link, router } from '@inertiajs/react';
import { Button, buttonClasses, cn } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { requestProblem } from '@/lib/request-problem';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/** Sekunden bis zur automatischen Weiterleitung auf die Startseite */
export const REDIRECT_SECONDS = 10;

const START = '/';

const link = cn('underline underline-offset-4', FOCUS_RING);

/**
 * Seite «Seite nicht gefunden» (#308): falsche oder veraltete Adresse. Im Stil der Info-Seiten (InfoLayout mit Pfad
 * Start › Seite nicht gefunden), mit Knopf zur Startseite und automatischer Weiterleitung nach 10 Sekunden. Die
 * Weiterleitung lässt sich anhalten («Hier bleiben», WCAG 2.2.1 Zeitbegrenzung anpassbar). Zeigt die aufgerufene
 * Adresse bewusst nicht an (kann Codes oder Token enthalten). @eduksx/ui hat noch keine Fehlerseite
 * (EduKSX-UI KATALOG-LUECKEN, Katalog 20).
 */
export default function Fehler({
    status,
    retry_after,
}: {
    status: number;
    retry_after?: number | null;
}) {
    const problem = requestProblem(status, retry_after ?? null);

    return problem ? (
        <InfoLayout title={problem.title} lead={problem.text}>
            <p className="flex flex-wrap gap-3">
                <Button type="button" onClick={() => window.history.back()}>
                    Zurück
                </Button>
                <Link
                    href={START}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Zur Startseite
                </Link>
            </p>
        </InfoLayout>
    ) : (
        <NotFound />
    );
}

function NotFound() {
    const [seconds, setSeconds] = useState(REDIRECT_SECONDS);
    const [stopped, setStopped] = useState(false);

    useEffect(() => {
        if (stopped) {
            return;
        }
        if (seconds <= 0) {
            router.visit(START);

            return;
        }
        const timer = window.setTimeout(() => setSeconds((s) => s - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [seconds, stopped]);

    return (
        <InfoLayout
            title="Seite nicht gefunden"
            lead="Diese Adresse gibt es nicht oder nicht mehr. Vielleicht hat sich ein Tippfehler eingeschlichen oder der Link ist veraltet."
        >
            <div className="flex max-w-prose flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                <p
                    className="text-4xl font-semibold tracking-tight text-muted-foreground"
                    aria-hidden="true"
                >
                    404
                </p>
                {stopped ? null : (
                    <p>
                        Sie werden in{' '}
                        <span className="font-semibold tabular-nums">
                            {seconds} {seconds === 1 ? 'Sekunde' : 'Sekunden'}
                        </span>{' '}
                        automatisch zur Startseite weitergeleitet.
                    </p>
                )}
                {/* dauerhafte Live-Region, damit Screenreader das Anhalten sicher ansagen; ohne Countdown */}
                <p role="status" className={stopped ? undefined : 'sr-only'}>
                    {stopped
                        ? 'Die automatische Weiterleitung ist angehalten.'
                        : ''}
                </p>
                <p className="flex flex-wrap gap-3">
                    <Link
                        href={START}
                        className={buttonClasses({ variant: 'default' })}
                    >
                        Zur Startseite
                    </Link>
                    {/* bleibt stehen, damit der Fokus nach dem Klick nicht verloren geht */}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            if (stopped) {
                                setSeconds(REDIRECT_SECONDS);
                            }
                            setStopped(!stopped);
                        }}
                    >
                        {stopped
                            ? 'Weiterleitung wieder starten'
                            : 'Hier bleiben'}
                    </Button>
                </p>
            </div>

            <InfoSection id="weiter" title="So geht es weiter">
                <ul className="list-disc space-y-2 pl-6">
                    <li>Adresse in der Adresszeile prüfen.</li>
                    <li>
                        Über die{' '}
                        <Link href="/info" className={link}>
                            Informationen zum Übertritt
                        </Link>{' '}
                        oder die{' '}
                        <Link href="/hilfe" className={link}>
                            Hilfe
                        </Link>{' '}
                        weitersuchen.
                    </li>
                    <li>
                        Links aus einer E-Mail der Sekundarschule ganz öffnen;
                        abgeschnittene Links führen hierher.
                    </li>
                </ul>
            </InfoSection>
        </InfoLayout>
    );
}
