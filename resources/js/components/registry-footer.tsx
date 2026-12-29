import { usePage } from '@inertiajs/react';
import { AppFooter, useViewWidth, viewAlignClass } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';
import { usePageAlign } from '@/hooks/use-page-align';
import { pageWidthClass } from '@/hooks/use-view-width';
import { stageLabel } from '@/lib/app-stage';
import type { SharedProps } from '@/types/shared';

/**
 * Fusszeile aller Seiten (#93): `AppFooter` aus `@eduksx/ui` (GUIDELINE §4.1) mit Version und Links aus den
 * gemeinsamen Angaben; gleiche Breite und Ausrichtung wie der Seiteninhalt (EduKSX-UI KONZEPT-TOKENS 4.3a). Bleibt bei
 * langen Seiten unten sichtbar.
 */
export default function RegistryFooter({
    sideNav = false,
    centered = false,
    className,
    view: ownView,
}: {
    /** Layout mit Seitenleiste: «Automatisch» richtet links aus */
    sideNav?: boolean;
    /** Immer zentriert wie der Inhalt der Anmeldeseiten, unabhängig von der Ausrichtung */
    centered?: boolean;
    className?: string;
    /** eigene Breite des Layouts (Elternzugang) statt der gemeinsamen */
    view?: ViewWidth;
}) {
    const page = usePage<SharedProps>();
    const [sharedView] = useViewWidth();
    const view = ownView ?? sharedView;
    const [align] = usePageAlign();

    return (
        <AppFooter
            {...page.props.footer}
            className={className}
            // Core-Schema: Stempel «DEV»/«Beta»/«RC» wie in der Seitenleiste, «stabil» ohne Stempel
            stage={stageLabel(page.props.footer.stage) ?? 'stabil'}
            widthClassName={pageWidthClass(view, page.component)}
            alignClassName={
                centered ? 'mx-auto' : viewAlignClass(align, sideNav)
            }
        />
    );
}
