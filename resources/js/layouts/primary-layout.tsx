import { Link, router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button, cn, useViewWidth } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

/**
 * Schlankes Layout für die Schulverwaltung einer Primarschulgemeinde (#111): ohne Bereichsnavigation der Verwaltung
 * Sek, Startseite /primar, Link «Gemeinde» (#159: Angaben der Gemeinde und Personen), Ansicht, Farbschema und
 * «Abmelden» (wie TransitionLayout).
 */
export default function PrimaryLayout({ children }: { children: ReactNode }) {
    const page = usePage<SharedProps>();
    const { flash } = page.props;
    const [view, setView] = useViewWidth();

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader product="Registry" homeUrl="/primar">
                <Link
                    href="/primar/gemeinde"
                    aria-current={
                        page.url.startsWith('/primar/gemeinde')
                            ? 'page'
                            : undefined
                    }
                    className="text-sm underline-offset-4 hover:underline aria-[current=page]:font-semibold aria-[current=page]:underline"
                >
                    Gemeinde
                </Link>
                <ViewWidthTabs
                    value={view}
                    onChange={setView}
                    className="hidden sm:inline-flex"
                />
                <AppearanceTabs />
                <Button
                    variant="outline"
                    size="default"
                    onClick={() => router.post('/abmelden')}
                >
                    Abmelden
                </Button>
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
