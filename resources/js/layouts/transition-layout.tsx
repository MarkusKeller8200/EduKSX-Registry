import { router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import TestModeBar from '@/components/test-mode-bar';
import type { SharedProps } from '@/types/shared';

/**
 * Schlankes Layout für die Primar-Klassenlehrperson (UI-Plan §2): ohne Modulwechsel und Personenmenü, nur «Abmelden»
 * nach der Anmeldung; tabletgerecht. Nur hell/dunkel umschaltbar, auch vor der Code-Eingabe (#38); die Wahl liegt
 * nur im Browser und enthält keine Personendaten.
 */
export default function TransitionLayout({
    children,
    signedIn = false,
}: {
    children: ReactNode;
    signedIn?: boolean;
}) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <>
            <TestModeBar />
            <AppHeader product="Übertritt" homeUrl="/uebertritt">
                <AppearanceTabs />
                {signedIn ? (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.post('/uebertritt/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <main
                id="inhalt"
                className="mx-auto flex max-w-3xl flex-col gap-6 p-4 sm:p-6"
            >
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
        </>
    );
}
