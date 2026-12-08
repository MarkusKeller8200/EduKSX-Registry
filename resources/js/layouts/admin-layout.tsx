import { Link, router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button, cn, useViewWidth } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der Verwaltung Sek (UI-Plan §2): Kopfzeile mit Bereichen (Vorbereitung und Planung #155, Schullaufbahn #32), Breite und hell/dunkel (#38), Links zu
 * Escola (#17) und zur Administration (#39), je nur mit Recht, Abmelden, Statusmeldung. Die Breite des Hauptinhalts folgt der gewählten Ansicht; Formulare und
 * Detailseiten bleiben optimiert (AD19).
 */
export default function AdminLayout({ children }: { children: ReactNode }) {
    const page = usePage<SharedProps>();
    const { auth, flash } = page.props;
    const [view, setView] = useViewWidth();

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader product="Registry" homeUrl="/verwaltung/einschulungen">
                {auth?.can['career_events.read'] === true ? (
                    <nav aria-label="Bereiche" className="flex gap-4">
                        <Link
                            href="/verwaltung/einschulungen"
                            className={cn(
                                'text-sm underline-offset-4 hover:underline',
                                FOCUS_RING,
                            )}
                        >
                            Vorbereitung und Planung
                        </Link>
                        <Link
                            href="/verwaltung/schullaufbahn"
                            className={cn(
                                'text-sm underline-offset-4 hover:underline',
                                FOCUS_RING,
                            )}
                        >
                            Schullaufbahn
                        </Link>
                    </nav>
                ) : null}
                {auth?.can['escola_transfers.write'] === true ? (
                    <Link
                        href="/verwaltung/escola"
                        className={cn(
                            'text-sm underline-offset-4 hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        Escola
                    </Link>
                ) : null}
                {auth?.can['administration.access'] === true ? (
                    <Link
                        href="/admin"
                        className={cn(
                            'text-sm underline-offset-4 hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        Administration
                    </Link>
                ) : null}
                <ViewWidthTabs
                    value={view}
                    onChange={setView}
                    className="hidden sm:inline-flex"
                />
                <AppearanceTabs />
                {auth ? (
                    <span className="text-sm text-muted-foreground">
                        {auth.user.name}
                    </span>
                ) : null}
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
                    'mx-auto flex w-full flex-1 flex-col gap-6 p-6',
                    pageWidthClass(view, page.component),
                )}
            >
                {flash.status ? (
                    <Alert variant="success" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <RegistryFooter />
        </div>
    );
}
