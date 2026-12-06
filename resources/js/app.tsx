import { createInertiaApp } from '@inertiajs/react';
import { initializeAppearance } from '@/hooks/use-appearance';

const appName = import.meta.env.VITE_APP_NAME || 'EduKSX-Registry';
// Testmodus (KONZEPT-ADMIN AD23, nur dev): «[Test]» vor jedem Seitentitel
const testPrefix = document.querySelector('meta[name="registry-test-mode"]')
    ? '[Test] '
    : '';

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
    title: (title) => testPrefix + (title ? `${title} – ${appName}` : appName),
    strictMode: true,
});

// Hell/dunkel nach der Wahl im Browser (#38); das Inline-Skript in app.blade.php hat die Klasse schon gesetzt
initializeAppearance();
