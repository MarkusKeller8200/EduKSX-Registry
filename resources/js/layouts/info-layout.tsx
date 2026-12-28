import { Head, router, usePage } from '@inertiajs/react';
import {
    AppHeader,
    Button,
    cn,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, {
    DeveloperPreview,
    PUBLIC_PAGES,
} from '@/components/header-tools';
import PageTrail from '@/components/page-trail';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { pageWidthClass } from '@/hooks/use-view-width';
import { infoTrail } from '@/lib/page-trail';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der öffentlichen Infoseiten «Hilfe», «Rechtliches» und der Pflichtseiten (#97, #98, #397): Kopfzeile wie die Startseite, Fliesstext
 * in Lesebreite (GUIDELINE §4), Fusszeile. Ohne Anmeldung lesbar und ohne Personendaten. Über dem Titel der Pfad
 * Start › Info › Seite (#302), damit man ohne Zurück-Knopf des Browsers zurückfindet.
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
    const [align] = usePageAlign();

    return (
        <div className="flex min-h-screen flex-col">
            <Head title={title} />
            <TestModeBar />
            <AppHeader
                product="Registry"
                homeUrl="/"
                brandActions={<DeveloperPreview />}
            >
                <HeaderTools
                    pages={PUBLIC_PAGES}
                    view={view}
                    onViewChange={setView}
                />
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
            <main
                id="inhalt"
                className={cn(
                    'flex w-full flex-1 flex-col gap-6 p-6',
                    viewAlignClass(align, false),
                    pageWidthClass(view, page.component),
                )}
            >
                <PageTrail items={infoTrail(page.url.split('?')[0], title)} />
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
