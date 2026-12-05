import { createInertiaApp, router } from '@inertiajs/react';
import { initializeAppearance } from '@/hooks/use-appearance';

const appName = import.meta.env.VITE_APP_NAME || 'EduKSX-Registry';

const pages = import.meta.glob('./pages/**/*.tsx');

void createInertiaApp({
    resolve: async (name: string) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Page not found: ${name}`);
        }
        const module = (await loader()) as { default?: unknown };

        return (module.default ?? module) as never;
    },
    title: (title) => (title ? `${title} – ${appName}` : appName),
    strictMode: true,
});

// Hell/dunkel nach der Wahl im Browser (#38); das Inline-Skript in app.blade.php hat die Klasse schon gesetzt
initializeAppearance();

// Abkürzungen aus dem EduKSX-Glossary (U37): Das Script in app.blade.php lädt «async» und sucht nicht selbst.
// Durchsucht wird «main» nach dem Laden des Scripts und nach jedem Seitenwechsel in Inertia; ohne Script geschieht
// nichts. Nie die Meldefunktion des Glossary aufrufen (Auflage 101: würde den Pfad senden).
type GlossaryEmbed = { scan: (root: Element) => Promise<number> };

function scanGlossary(): void {
    const glossary = (window as Window & { EduksxGlossary?: GlossaryEmbed })
        .EduksxGlossary;
    if (glossary === undefined) {
        return;
    }
    window.requestAnimationFrame(() => {
        document.querySelectorAll('main').forEach((main) => {
            glossary.scan(main).catch(() => undefined);
        });
    });
}

document
    .getElementById('eduksx-glossary')
    ?.addEventListener('load', scanGlossary, { once: true });
router.on('navigate', scanGlossary);
