import { ColorSchemeToggle } from '@eduksx/ui';
import { useAppearance } from '@/hooks/use-appearance';

/**
 * Umschalter hell / dunkel / wie System (#38) wie im Glossary. Darstellung aus `@eduksx/ui` (Symbole mit Tooltip,
 * `aria-pressed`), Zustand aus `useAppearance` (gemeinsam für alle Umschalter einer Seite).
 */
export default function AppearanceTabs({
    className = '',
}: {
    className?: string;
}) {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <ColorSchemeToggle
            value={appearance}
            onChange={updateAppearance}
            className={className}
        />
    );
}
