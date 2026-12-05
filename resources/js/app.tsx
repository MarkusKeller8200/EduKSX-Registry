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

// Script und Seite sind unabhängig bereit (async, oft aus dem Cache vor der App): bis 5 s erneut versuchen.
function scanGlossary(attempt = 0): void {
    const glossary = (window as Window & { EduksxGlossary?: GlossaryEmbed })
        .EduksxGlossary;
    const mains = document.querySelectorAll('main');
    if (glossary === undefined || mains.length === 0) {
        if (attempt < 25) {
            window.setTimeout(() => scanGlossary(attempt + 1), 200);
        }
        return;
    }
    mains.forEach((main) => {
        glossary.scan(main).catch(() => undefined);
    });
}

if (document.getElementById('eduksx-glossary') !== null) {
    scanGlossary();
    router.on('navigate', () => {
        window.requestAnimationFrame(() => scanGlossary());
    });
}
