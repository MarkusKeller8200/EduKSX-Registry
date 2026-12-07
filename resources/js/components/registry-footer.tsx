import { usePage } from '@inertiajs/react';
import { AppFooter, useViewWidth } from '@eduksx/ui';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

/**
 * Fusszeile aller Seiten (#93): `AppFooter` aus `@eduksx/ui` (GUIDELINE §4.1) mit Version und Links aus den
 * gemeinsamen Angaben; gleiche Breite wie der Seiteninhalt. Bleibt bei langen Seiten unten sichtbar.
 */
export default function RegistryFooter() {
    const page = usePage<SharedProps>();
    const [view] = useViewWidth();

    return (
        <AppFooter
            {...page.props.footer}
            widthClassName={pageWidthClass(view, page.component)}
        />
    );
}
