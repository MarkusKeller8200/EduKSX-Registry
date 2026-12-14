import { Link, usePage } from '@inertiajs/react';
import { Alert, BrandWordmark, cn } from '@eduksx/ui';
import type { ReactNode } from 'react';
import RegistryFooter from '@/components/registry-footer';
import { DemoBar } from '@/components/test-mode-bar';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Schlanker Rahmen für Anmeldung und zweiten Faktor. Statt eines Pfads nur der Link «Zur Startseite» (#302, F2):
 * Ein Pfad mitten in einer Anmeldung ergibt keinen Sinn.
 */
export default function AuthLayout({
    title,
    homeLink = true,
    children,
}: {
    title: string;
    /** Link «Zur Startseite»; aus, wo ein Verlassen Daten verliert (Wiederherstellungscodes, 2FA-Einrichtung) */
    homeLink?: boolean;
    children: ReactNode;
}) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <div className="flex min-h-screen flex-col">
            <DemoBar />
            <main className="mx-auto flex w-full max-w-md flex-1 flex-col gap-6 p-6">
                {homeLink ? (
                    <p>
                        <Link
                            href="/"
                            className={cn(
                                'rounded-sm text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline',
                                FOCUS_RING,
                            )}
                        >
                            <span aria-hidden="true">‹</span> Zur Startseite
                        </Link>
                    </p>
                ) : null}
                <p>
                    <BrandWordmark brand="education" suffix="Registry" />
                </p>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <RegistryFooter centered />
        </div>
    );
}
