// EDX-UI:erscheinungsbild
import { usePage } from '@inertiajs/react';
import {
    APPEARANCE_DEFAULTS,
    APPEARANCE_OPEN_EVENT,
    APPEARANCE_STYLES,
    APPEARANCE_THEMES,
    AppearanceDialog,
    DENSITIES,
    DENSITY_LABELS,
    IconButton,
    MODULE_SYMBOLS,
    STILE,
    useAppearance,
} from '@eduksx/ui';
import type { Appearance, ThemeOption } from '@eduksx/ui';
import { Palette } from '@eduksx/ui/lucide';
import { useEffect, useMemo, useState } from 'react';
import { usePageAlign, usePageAlignInHeader } from '@/hooks/use-page-align';
import type { SharedProps } from '@/types/shared';

/**
 * Knopf und Fenster «Erscheinungsbild» mit den Vorgaben der Schule (#785): wie `AppearanceButton` aus `@eduksx/ui`, das
 * für die Ausrichtung keine Vorgabe kennt. «Auf Vorgabe zurücksetzen» löscht die eigene Wahl; danach gilt die Schule.
 */
export default function SchoolAppearanceButton() {
    const [open, setOpen] = useState(false);
    const { defaults, themes } = useSchoolAppearance();
    const [value, change, reset] = useAppearance(
        defaults,
        themes,
        APPEARANCE_STYLES,
    );
    const [align, setAlign] = usePageAlign();
    const [alignInHeader, setAlignInHeader] = usePageAlignInHeader();

    // Befehl «Erscheinungsbild …» der Suche
    useEffect(() => {
        const show = () => setOpen(true);
        window.addEventListener(APPEARANCE_OPEN_EVENT, show);

        return () => window.removeEventListener(APPEARANCE_OPEN_EVENT, show);
    }, []);

    const theme = themes.find((t) => t.key === defaults.theme);
    const stil = APPEARANCE_STYLES.find((s) => s.key === defaults.stil);

    return (
        <>
            <IconButton
                data-edx="erscheinungsbild"
                label="Erscheinungsbild"
                icon={<Palette />}
                size="icon"
                variant="outline"
                aria-haspopup="dialog"
                tooltipSide="bottom"
                onClick={() => setOpen(true)}
            />
            <AppearanceDialog
                open={open}
                onOpenChange={setOpen}
                value={value}
                onChange={change}
                onReset={() => {
                    reset();
                    setAlign(null);
                    setAlignInHeader(null);
                }}
                themes={themes}
                styles={APPEARANCE_STYLES}
                defaultsLabel={`Vorgabe der Schule: ${theme?.name}, ${stil?.name}, ${DENSITY_LABELS[defaults.density]}.`}
                align={align}
                onAlignChange={setAlign}
                alignInHeader={alignInHeader}
                onAlignInHeaderChange={setAlignInHeader}
            />
        </>
    );
}

/** `value`, wenn er zu den bekannten Schlüsseln von `@eduksx/ui` gehört, sonst `fallback` */
function known<T extends string>(
    keys: readonly T[],
    value: string | undefined,
    fallback: T,
): T {
    return keys.find((key) => key === value) ?? fallback;
}

/**
 * Vorgaben und wählbare Themes der Schule (#251, #785, Administration › Einstellungen › Erscheinungsbild). Unbekannte
 * Schlüssel fallen auf den Grundwert von `@eduksx/ui` zurück.
 */
function useSchoolAppearance(): {
    defaults: Appearance;
    themes: ThemeOption[];
} {
    const school = usePage<SharedProps>().props.appearance;

    return useMemo(() => {
        const allowed = school?.themes ?? [];
        const offered = APPEARANCE_THEMES.filter((theme) =>
            allowed.includes(theme.key),
        );
        const themes = offered.length > 0 ? offered : APPEARANCE_THEMES;

        return {
            defaults: {
                theme: known(
                    themes.map((theme) => theme.key),
                    school?.theme,
                    APPEARANCE_DEFAULTS.theme,
                ),
                density: known(
                    DENSITIES,
                    school?.density,
                    APPEARANCE_DEFAULTS.density,
                ),
                reduceMotion: school?.reduceMotion === true,
                reduceTransparency: school?.reduceTransparency === true,
                stil: known(STILE, school?.stil, 'klassisch'),
                moduleSymbols: known(
                    MODULE_SYMBOLS,
                    school?.moduleSymbols,
                    'stil',
                ),
            },
            themes,
        };
    }, [school]);
}
