import { Breadcrumbs } from '@eduksx/ui';
import type { BreadcrumbItem } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import InertiaLinks from '@/components/inertia-links';

/** Ein Eintrag des Pfads: mit `href` verlinkt, der letzte ist die aktuelle Seite. */
export type TrailItem = { label: string; href?: string };

/** Unter dieser Breite gilt die Ansicht als Handy (Tailwind `sm`, 40rem). */
const NARROW_QUERY = '(max-width: 39.99rem)';

/**
 * Pfad (Breadcrumbs) für die Layouts ohne Seitenleiste (#302): Info-Seiten, Lehrpersonen- und Elternzugang. Baustein
 * `Breadcrumbs` aus @eduksx/ui wie in der Seitenleiste (sidebar-shell), Links als Inertia-Besuch. Auf dem Handy nur
 * erster und letzter Eintrag (§2.17): Der Baustein blendet die mittleren mit `hidden sm:inline-flex` aus, in der
 * Tailwind-Ausgabe der Registry gewinnt aber sein `inline-flex` (EduKSX-UI-Fehler, #165), darum kürzt Registry selbst.
 * Steht als erstes Element im `<main>`, damit er Breite und Ausrichtung der Seite übernimmt. Ein Pfad mit nur einem
 * Eintrag wird nicht gezeigt.
 */
export default function PageTrail({
    items,
    className,
}: {
    items: TrailItem[];
    className?: string;
}) {
    const narrow = useNarrow();

    if (items.length < 2) {
        return null;
    }
    const shown: BreadcrumbItem[] =
        narrow && items.length > 2
            ? [items[0], items[items.length - 1]]
            : items;

    return (
        <InertiaLinks className={className}>
            <Breadcrumbs items={shown} />
        </InertiaLinks>
    );
}

function useNarrow(): boolean {
    const query = (): boolean =>
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia(NARROW_QUERY).matches;
    const [narrow, setNarrow] = useState(query);

    useEffect(() => {
        if (typeof window.matchMedia !== 'function') {
            return;
        }
        const list = window.matchMedia(NARROW_QUERY);
        const update = (): void => setNarrow(list.matches);
        update();
        list.addEventListener('change', update);

        return () => list.removeEventListener('change', update);
    }, []);

    return narrow;
}
