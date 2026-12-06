import {
    ColorSchemeToggle,
    ContrastToggle,
    useColorScheme,
    useContrast,
} from '@eduksx/ui';

/**
 * Umschalter hell / dunkel / wie System (#38) wie im Glossary, daneben der Kontrastmodus (EduKSX-UI DS19). Bausteine
 * und Zustand aus `@eduksx/ui` (`useColorScheme` mit `eduksx:farbschema`, `useContrast` mit `eduksx:kontrast`; nur
 * `localStorage`, kein Cookie – Datenschutz-Auflage 96). Je Seite genau einmal in der Kopfzeile. PDFs entstehen auf dem
 * Server und bleiben hell.
 */
export default function AppearanceTabs({
    className = '',
}: {
    className?: string;
}) {
    const [scheme, setScheme] = useColorScheme();
    const [kontrast, setKontrast] = useContrast();

    return (
        <>
            <ColorSchemeToggle
                value={scheme}
                onChange={setScheme}
                className={className}
            />
            <ContrastToggle value={kontrast} onChange={setKontrast} />
        </>
    );
}
