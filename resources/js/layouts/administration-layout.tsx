import { Link, router, usePage } from '@inertiajs/react';
import { Alert, AppHeader, Button, cn, useViewWidth } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import { visibleAdminNav } from '@/lib/admin-nav';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der Administration (#39) nach dem Vorbild des Glossary (`admin-layout.tsx`): gleiche Kopfzeile wie die
 * Verwaltung mit Breite und hell/dunkel, darunter das Menü der Administration als eigene Landmarke. Punkte, deren
 * Seite noch folgt, sind sichtbar, aber nicht anklickbar. Die Verwaltung (`AdminLayout`) bleibt der Fachprozess.
 */
export default function AdministrationLayout({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { auth, flash } = page.props;
    const path = page.url.split('?')[0];
    const [view, setView] = useViewWidth();
    const nav = visibleAdminNav(auth?.can);

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader product="Registry" homeUrl="/admin">
                <Link
                    href="/verwaltung/einschulungen"
                    className={cn(
                        'text-sm underline-offset-4 hover:underline',
                        FOCUS_RING,
                    )}
                >
                    Übertritt
                </Link>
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
            <nav
                aria-label="Administration"
                className={cn(
                    'mx-auto w-full border-b border-border px-6',
                    pageWidthClass(view, page.component),
                )}
            >
                <ul className="flex flex-wrap items-center gap-1 py-2 text-sm">
                    {nav.map((item) => (
                        <li key={item.href}>
                            {item.ready ? (
                                <Link
                                    href={item.href}
                                    aria-current={
                                        path === item.href ? 'page' : undefined
                                    }
                                    className={cn(
                                        'inline-block px-3 py-1.5 hover:bg-accent hover:text-accent-foreground',
                                        FOCUS_RING,
                                        path === item.href &&
                                            'bg-secondary font-medium text-secondary-foreground',
                                    )}
                                >
                                    {item.label}
                                </Link>
                            ) : (
                                <span className="inline-block cursor-not-allowed rounded-md px-3 py-1.5 text-muted-foreground">
                                    {item.label}{' '}
                                    <span className="text-xs">(folgt)</span>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </nav>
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
