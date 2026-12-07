import { Head, router, usePage } from '@inertiajs/react';
import { AppHeader, Button, cn, useViewWidth } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der öffentlichen Infoseiten «Hilfe» und «Rechtliches» (#97, #98): Kopfzeile wie die Startseite, Fliesstext
 * in Lesebreite (GUIDELINE §4), Fusszeile. Ohne Anmeldung lesbar und ohne Personendaten.
 */
export default function InfoLayout({
    title,
    lead,
    children,
}: {
    title: string;
    /** Ein Satz unter dem Titel (Seitenkopf, GUIDELINE §4) */
    lead: string;
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const [view, setView] = useViewWidth();

    return (
        <div className="flex min-h-screen flex-col">
            <Head title={title} />
            <AppHeader product="Registry" homeUrl="/">
                <ViewWidthTabs
                    value={view}
                    onChange={setView}
                    className="hidden sm:inline-flex"
                />
                <AppearanceTabs />
                {auth ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <TestModeBar />
            <main
                id="inhalt"
                className={cn(
                    'mx-auto flex w-full flex-1 flex-col gap-6 p-6',
                    pageWidthClass(view, page.component),
                )}
            >
                <header className="flex max-w-prose flex-col gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {title}
                    </h1>
                    <p className="text-muted-foreground">{lead}</p>
                </header>
                {children}
            </main>
            <RegistryFooter />
        </div>
    );
}

/** Abschnitt einer Infoseite mit h2 und Fliesstext in Lesebreite. */
export function InfoSection({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="flex max-w-prose scroll-mt-20 flex-col gap-3"
        >
            <h2 id={id} className="text-lg font-semibold">
                {title}
            </h2>
            {children}
        </section>
    );
}
