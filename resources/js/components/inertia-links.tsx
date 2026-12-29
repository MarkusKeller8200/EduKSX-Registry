import { router } from '@inertiajs/react';
import type { MouseEvent, ReactNode } from 'react';

/**
 * Links der Bausteine (`<a href>`) als Inertia-Besuch öffnen, damit der Wechsel ohne vollen Seitenaufruf geht (Zustand der Leiste liegt im Browser). Neue
 * Tabs, Tastenkürzel, fremde Adressen und Downloads bleiben beim Browser.
 */
export default function InertiaLinks({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    const onClick = (event: MouseEvent<HTMLDivElement>): void => {
        if (
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }
        const anchor = (event.target as Element).closest('a[href]');
        if (
            !(anchor instanceof HTMLAnchorElement) ||
            anchor.target ||
            anchor.hasAttribute('download') ||
            anchor.origin !== window.location.origin
        ) {
            return;
        }
        event.preventDefault();
        // gleiche Seite, anderer Schritt (#919): kein Aufruf, die Seite hört auf `hashchange`. Ein eigener Eintrag im Verlauf
        // brächte beim Zurückgehen die Angaben vom ersten Laden, darum wird die Adresse nur ersetzt.
        if (
            anchor.hash !== '' &&
            anchor.pathname + anchor.search ===
                window.location.pathname + window.location.search
        ) {
            window.history.replaceState(window.history.state, '', anchor.hash);
            window.dispatchEvent(new Event('hashchange'));

            return;
        }
        router.visit(anchor.pathname + anchor.search + anchor.hash);
    };

    return (
        // Klicks bubbeln von den Links der Bausteine hierher; bedienbar bleiben die Links selbst (Tastatur: Enter).
        <div className={className} onClick={onClick}>
            {children}
        </div>
    );
}
