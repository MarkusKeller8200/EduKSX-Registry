import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import SidebarShell from '@/layouts/sidebar-shell';
import { sekNav } from '@/lib/registry-nav';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der Verwaltung Sek (UI-Plan §2): Seitenleiste mit den Bereichen nach Recht (Vorbereitung und Planung #155,
 * Schullaufbahn #32, Escola #17, Administration #39), Pfad, Breite und hell/dunkel (#38), Person mit «Abmelden»
 * (#165, EDX-UI:menue). Die Breite des Hauptinhalts folgt der gewählten Ansicht; Formulare und Detailseiten bleiben
 * optimiert (AD19).
 */
export default function AdminLayout({ children }: { children: ReactNode }) {
    const { auth, features, secondaryHouses, parentWishes } =
        usePage<SharedProps>().props;

    return (
        <SidebarShell
            groups={sekNav(auth?.can, features, secondaryHouses, parentWishes)}
            homeHref="/verwaltung/einschulungen"
            storageKey="registry"
        >
            {children}
        </SidebarShell>
    );
}
