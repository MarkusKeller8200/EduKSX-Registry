import { FullscreenButton, ViewWidthToggle } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';

/**
 * Umschalter der Ansicht (#38, #54) wie im Glossary: Mobil, Darstellungsoptimiert, Breit, Voll, dazu der Vollbild-Knopf
 * (EduKSX-UI DS9/DS15: auf dem Desktop Pflicht). Bausteine aus `@eduksx/ui`; den Zustand (`useViewWidth` aus
 * `@eduksx/ui`) hält das Layout, damit Umschalter und Seitenbreite denselben Wert sehen. Auf dem Handy ausgeblendet.
 */
export default function ViewWidthTabs({
    value,
    onChange,
    className = '',
}: {
    value: ViewWidth;
    onChange: (view: ViewWidth) => void;
    className?: string;
}) {
    return (
        <div className={`items-center gap-2 ${className}`}>
            <ViewWidthToggle value={value} onChange={onChange} />
            <FullscreenButton />
        </div>
    );
}
