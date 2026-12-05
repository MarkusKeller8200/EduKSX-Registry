import { router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Button,
    ColorSchemeToggle,
    useColorScheme,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types/shared';

/** Rahmen der Verwaltung Sek (UI-Plan §2): Kopfzeile, Abmelden, Statusmeldung. */
export default function AdminLayout({ children }: { children: ReactNode }) {
    const { auth, flash } = usePage<SharedProps>().props;
    const [scheme, setScheme] = useColorScheme();

    return (
        <>
            <AppHeader product="Registry" homeUrl="/verwaltung/runden">
                <ColorSchemeToggle value={scheme} onChange={setScheme} />
                {auth ? (
                    <span className="text-sm text-muted-foreground">
                        {auth.user.name}
                    </span>
                ) : null}
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.post('/abmelden')}
                >
                    Abmelden
                </Button>
            </AppHeader>
            <main
                id="inhalt"
                className="mx-auto flex max-w-page-optimized flex-col gap-6 p-6"
            >
                {flash.status ? (
                    <Alert variant="success" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
        </>
    );
}
