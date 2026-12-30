import { createInertiaApp } from '@inertiajs/react';
import {
    COLOR_SCHEMES,
    COLOR_SCHEME_STORAGE_KEY,
    resolveDark,
} from '@eduksx/ui';
import type { ColorScheme } from '@eduksx/ui';
import { migrateLegacyViewWidth } from '@/hooks/use-view-width';
import { installBackGuard } from '@/lib/back-guard';
import { takeLinkToken } from '@/lib/link-token';
import { parentLanguageReady } from '@/lib/parent-language';
import { mountNewVersionNotice } from '@/new-version';
import { mountRequestNotice } from '@/request-notice';
import { mountStepUpDialog } from '@/step-up';

const appName = import.meta.env.VITE_APP_NAME || 'EduKSX-Registry';
// Testmodus (KONZEPT-ADMIN AD23, nur dev): «[Test]» vor jedem Seitentitel
const testPrefix = document.querySelector('meta[name="registry-test-mode"]')
    ? '[Test] '
    : '';

// Alten Schlüssel der Ansicht übernehmen, bevor ein Layout useViewWidth liest (#38, #54)
migrateLegacyViewWidth();

// Token aus dem persönlichen Link entfernen, bevor Inertia die Adresse liest
takeLinkToken();

// Rückfrage bei der Zurück-Taste (#929): muss vor dem Start von Inertia angemeldet sein
installBackGuard();

const pages = import.meta.glob('./pages/**/*.tsx');

// Gemerkte Sprache des Elternzugangs zuerst laden (#842)
void parentLanguageReady().then(() =>
    createInertiaApp({
        resolve: async (name: string) => {
            const loader = pages[`./pages/${name}.tsx`];
            if (!loader) {
                throw new Error(`Page not found: ${name}`);
            }
            const module = (await loader()) as { default?: unknown };

            return (module.default ?? module) as never;
        },
        title: (title) =>
            testPrefix + (title ? `${title} – ${appName}` : appName),
        strictMode: true,
    }),
);

/**
 * «Wie System» auch auf Seiten ohne Umschalter (Anmeldung, Start) dem Betriebssystem folgen lassen (#38). Das
 * Inline-Skript aus `colorSchemeInitScript` (app.blade.php) hat die Klasse beim Laden schon gesetzt; Seiten mit
 * Umschalter tun dasselbe über `useColorScheme` aus `@eduksx/ui`.
 */
const followSystemColorScheme = (): void => {
    try {
        const query = window.matchMedia('(prefers-color-scheme: dark)');
        query.addEventListener('change', () => {
            let scheme: ColorScheme = 'system';
            try {
                const stored = window.localStorage.getItem(
                    COLOR_SCHEME_STORAGE_KEY,
                );
                if (COLOR_SCHEMES.includes(stored as ColorScheme)) {
                    scheme = stored as ColorScheme;
                }
            } catch {
                // gesperrter Speicher: «Wie System»
            }
            const dark = resolveDark(scheme);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark
                ? 'dark'
                : 'light';
        });
    } catch {
        // ältere Browser ohne matchMedia bzw. addEventListener: Stand vom Laden gilt
    }
};
followSystemColorScheme();

// Hinweis «Neue Version verfügbar» (DS30)
mountNewVersionNotice();

// Erneute Bestätigung im Fenster über der Seite, Eingaben bleiben stehen (#584)
mountStepUpDialog();

// «Zu viele Anfragen» und «Keine Berechtigung» als Fenster, Eingaben bleiben stehen
mountRequestNotice();
