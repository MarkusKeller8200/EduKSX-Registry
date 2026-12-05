import { ViewWidthToggle } from '@eduksx/ui';
import type { ViewWidth as UiViewWidth } from '@eduksx/ui';
import type { ViewWidth } from '@/hooks/use-view-width';
import { useViewWidth } from '@/hooks/use-view-width';

/** Stufen der Registry auf die Stufen des Bausteins `ViewWidthToggle` (gleiche Symbole und Bezeichnungen). */
const TO_UI: Record<ViewWidth, UiViewWidth> = {
    mobile: 'mobile',
    narrow: 'optimized',
    full: 'full',
};
const FROM_UI: Partial<Record<UiViewWidth, ViewWidth>> = {
    mobile: 'mobile',
    optimized: 'narrow',
    full: 'full',
};

/**
 * Umschalter der Breite (#38) wie im Glossary: mobil, Desktop-optimiert, maximal. Darstellung aus `@eduksx/ui`
 * (Symbole mit Tooltip, `aria-pressed`), Zustand aus `useViewWidth`.
 */
export default function ViewWidthTabs({
    className = '',
}: {
    className?: string;
}) {
    const { view, setView } = useViewWidth();

    return (
        <ViewWidthToggle
            value={TO_UI[view]}
            options={['mobile', 'optimized', 'full']}
            onChange={(next) => setView(FROM_UI[next] ?? 'narrow')}
            className={className}
        />
    );
}
