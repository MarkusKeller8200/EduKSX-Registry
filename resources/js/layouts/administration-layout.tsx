import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import SidebarShell from '@/layouts/sidebar-shell';
import { sekNav } from '@/lib/registry-nav';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der Administration (#39): dieselbe Seitenleiste wie die Verwaltung (#165, EDX-UI:menue), das Menü
 * «Administration» darin nach Recht (`visibleAdminNav`). Punkte, deren Seite noch folgt, stehen als «geplant».
 * Die Verwaltung (`AdminLayout`) bleibt der Fachprozess.
 */
export default function AdministrationLayout({
    children,
}: {
    children: ReactNode;
}) {
    const { auth, features, secondaryHouses, parentWishes } =
        usePage<SharedProps>().props;

    return (
        <SidebarShell
            groups={sekNav(auth?.can, features, secondaryHouses, parentWishes)}
            // Personen und Auskunft geht auch ohne «Administration öffnen» (#1024)
            homeHref={
                auth?.can['administration.access'] === true
                    ? '/admin'
                    : '/verwaltung/einschulungen'
            }
            storageKey="registry"
        >
            {children}
        </SidebarShell>
    );
}
