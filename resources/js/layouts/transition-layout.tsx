import { router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button, cn, useViewWidth } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

/**
 * Schlankes Layout für die Primar-Klassenlehrperson (UI-Plan §2): ohne Modulwechsel und Personenmenü, nur «Abmelden»
 * nach der Anmeldung; tabletgerecht. Ansicht und Farbschema wie überall umschaltbar, auch vor der Code-Eingabe
 * (EduKSX-UI DS15 Regel 6: Externe haben dieselben Umschalter, #54); die Wahl liegt nur im Browser und enthält keine
 * Personendaten. Alle Seiten des Zugangs sind Formulare, bleiben also bei «Breit» und «Voll» darstellungsoptimiert.
 */
export default function TransitionLayout({
    children,
    signedIn = false,
}: {
    children: ReactNode;
    signedIn?: boolean;
}) {
    const page = usePage<SharedProps>();
    const { flash } = page.props;
    const [view, setView] = useViewWidth();

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader product="Übertritt" homeUrl="/uebertritt">
                <ViewWidthTabs
                    value={view}
                    onChange={setView}
                    className="hidden sm:inline-flex"
                />
                <AppearanceTabs />
                {signedIn ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/uebertritt/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <TestModeBar />
            <main
                id="inhalt"
                className={cn(
                    'mx-auto flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                    pageWidthClass(view, page.component),
                )}
            >
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <RegistryFooter />
        </div>
    );
}
