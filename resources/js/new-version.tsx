// EDX-UI:neue-version
import { NewVersionNotice } from '@eduksx/ui';
import { createRoot } from 'react-dom/client';

/**
 * Hinweis «Neue Version verfügbar» (EduKSX-UI KONZEPT-BAUSTEINE §2.48, DS30): eigener kleiner React-Baum über der
 * Seite (`#neue-version` in app.blade.php), damit das Banner in jedem Layout ganz oben steht und Seitenwechsel von
 * Inertia ihn nicht neu aufbauen. Die laufende Version kommt aus dem Meta-Element des ersten Seitenaufrufs (Stand der
 * geladenen Skripte), die ausgerollte aus `/version.json` (docker/entrypoint.sh). Nie automatisch neu laden. Ohne
 * Datei (lokal, Entwicklungsserver) passiert nichts.
 */
export function mountNewVersionNotice(): void {
    const el = document.getElementById('neue-version');
    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="registry-version"]',
    );
    if (!el || !meta?.content) {
        return;
    }
    const current = {
        version: meta.content,
        stage: meta.dataset.stage || undefined,
        build: meta.dataset.build || undefined,
    };

    createRoot(el).render(
        <NewVersionNotice
            current={current}
            url="/version.json"
            enabled={!import.meta.env.DEV}
        />,
    );
}
