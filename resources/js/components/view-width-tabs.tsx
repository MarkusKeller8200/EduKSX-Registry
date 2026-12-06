import { FullscreenButton, ViewWidthToggle } from '@eduksx/ui';
import { useViewWidth } from '@/hooks/use-view-width';

/**
 * Umschalter der Ansicht (#38, #54) wie im Glossary: Mobil, Darstellungsoptimiert, Breit, Voll, dazu der Vollbild-Knopf
 * (EduKSX-UI DS9/DS15: auf dem Desktop Pflicht). Darstellung aus `@eduksx/ui` (Symbole mit Tooltip, `aria-pressed`),
 * Zustand aus `useViewWidth`. Auf dem Handy ausgeblendet (die Seite ist dort ohnehin schmal).
 */
export default function ViewWidthTabs({
    className = '',
}: {
    className?: string;
}) {
    const { view, setView } = useViewWidth();

    return (
        <div className={`items-center gap-2 ${className}`}>
            <ViewWidthToggle value={view} onChange={setView} />
            <FullscreenButton />
        </div>
    );
}
