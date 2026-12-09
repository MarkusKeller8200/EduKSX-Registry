import type { ReactNode } from 'react';
import SidebarShell from '@/layouts/sidebar-shell';
import { primaryNav } from '@/lib/registry-nav';

/**
 * Rahmen der Schulverwaltung einer Primarschulgemeinde (#111): Seitenleiste mit Übersicht und «Gemeinde» (#159),
 * ohne die Bereiche der Verwaltung Sek; Pfad, Ansicht, Farbschema und Person mit «Abmelden» (#165, EDX-UI:menue).
 */
export default function PrimaryLayout({ children }: { children: ReactNode }) {
    return (
        <SidebarShell
            groups={primaryNav()}
            homeHref="/primar"
            storageKey="registry-primar"
            flashVariant="info"
        >
            {children}
        </SidebarShell>
    );
}
