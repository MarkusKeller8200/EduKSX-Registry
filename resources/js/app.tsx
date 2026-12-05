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

// Abkürzungen aus dem EduKSX-Glossary (U37): Das Script in app.blade.php durchsucht «main» beim Laden. Nach einem
// Seitenwechsel in Inertia wird der neue Inhalt erneut durchsucht; ohne eingebundenes Script geschieht nichts.
type GlossaryEmbed = { scan: (root: Element) => Promise<number> };

router.on('navigate', () => {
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
});
