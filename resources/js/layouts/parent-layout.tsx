import { router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button, Dialog } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import type { SharedProps } from '@/types/shared';

/** Restzeit der Sitzung aus der Seite (App\Transition\Parents\Access\ParentSession::remaining). */
export type ParentSessionTime = {
    idle_seconds: number;
    absolute_seconds: number;
};

/** Warnung so viele Sekunden vor dem Ablauf (WCAG 2.2.1) */
const WARN_SECONDS = 120;

/**
 * Layout des Elternzugangs (#224, Muster transition-layout): schlank und mobil zuerst, ohne Menü und ohne Namen von
 * Schule oder Ort; «Abmelden» auf jeder Seite nach der Anmeldung. Farbschema umschaltbar (Wahl nur im Browser). Mit
 * `session` warnt das Layout 2 Minuten vor dem Ablauf der Sitzung und bietet «Angemeldet bleiben» an (WCAG 2.2.1);
 * die absolute Höchstdauer von 1 Stunde lässt sich nicht verlängern.
 */
export default function ParentLayout({
    children,
    signedIn = false,
    session,
}: {
    children: ReactNode;
    signedIn?: boolean;
    session?: ParentSessionTime;
}) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader
                product="Übertritt"
                homeUrl={signedIn ? '/eltern/uebersicht' : '/eltern'}
            >
                <AppearanceTabs />
                {signedIn ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/eltern/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <main
                id="inhalt"
                className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 sm:p-6"
            >
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            {signedIn && session ? <SessionWarning session={session} /> : null}
            <RegistryFooter />
        </div>
    );
}

/**
 * Hinweis vor dem Ablauf der Sitzung (WCAG 2.2.1 «Zeiteinteilung anpassbar»): 2 Minuten vorher ein Dialog mit
 * «Angemeldet bleiben» (lädt die Restzeit neu und setzt den Leerlauf zurück) und «Abmelden». Endet die Sitzung wegen
 * der Höchstdauer, gibt es nur den Hinweis. Nach dem Ablauf geht die Seite auf «Abgemeldet».
 */
function SessionWarning({ session }: { session: ParentSessionTime }) {
    const [warn, setWarn] = useState(false);
    const absoluteLimit = session.absolute_seconds <= session.idle_seconds;
    const seconds = Math.min(session.idle_seconds, session.absolute_seconds);

    useEffect(() => {
        setWarn(false);
        const warnTimer = window.setTimeout(
            () => setWarn(true),
            Math.max(0, seconds - WARN_SECONDS) * 1000,
        );
        const endTimer = window.setTimeout(
            () => router.post('/eltern/abmelden'),
            seconds * 1000,
        );

        return () => {
            window.clearTimeout(warnTimer);
            window.clearTimeout(endTimer);
        };
    }, [seconds, session]);

    return (
        <Dialog
            open={warn}
            onOpenChange={(open) => setWarn(open)}
            title="Ihre Sitzung endet bald"
            description={
                absoluteLimit
                    ? 'Aus Sicherheitsgründen endet die Sitzung nach einer Stunde, in etwa 2 Minuten. Danach melden Sie sich mit dem Link aus der E-Mail und dem Code neu an.'
                    : 'Ohne Aktivität endet die Sitzung in etwa 2 Minuten. Möchten Sie angemeldet bleiben?'
            }
            footer={
                <>
                    <Button
                        variant="outline"
                        onClick={() => router.post('/eltern/abmelden')}
                    >
                        Abmelden
                    </Button>
                    {absoluteLimit ? null : (
                        <Button
                            onClick={() => {
                                setWarn(false);
                                router.reload({ only: ['session'] });
                            }}
                        >
                            Angemeldet bleiben
                        </Button>
                    )}
                </>
            }
        />
    );
}
