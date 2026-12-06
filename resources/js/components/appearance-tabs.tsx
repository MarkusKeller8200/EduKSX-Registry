import { ColorSchemeToggle, ContrastToggle, useContrast } from '@eduksx/ui';
import { useAppearance } from '@/hooks/use-appearance';

/**
 * Umschalter hell / dunkel / wie System (#38) wie im Glossary, daneben der Kontrastmodus (EduKSX-UI DS19,
 * `eduksx:kontrast`). Darstellung aus `@eduksx/ui` (Symbole mit Tooltip, `aria-pressed`), Zustand aus
 * `useAppearance` bzw. `useContrast` (gemeinsam für alle Umschalter einer Seite).
 */
export default function AppearanceTabs({
    className = '',
}: {
    className?: string;
}) {
    const { appearance, updateAppearance } = useAppearance();
    const [kontrast, setKontrast] = useContrast();

    return (
        <>
            <ColorSchemeToggle
                value={appearance}
                onChange={updateAppearance}
                className={className}
            />
            <ContrastToggle value={kontrast} onChange={setKontrast} />
        </>
    );
}
