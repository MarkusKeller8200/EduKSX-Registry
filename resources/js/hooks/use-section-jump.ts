import { useEffect } from 'react';

/** Im Stil «Klassisch» gibt es keine Reiter: Links mit `?reiter=…` springen zum passenden Abschnitt. */
export function useSectionJump(sections: Record<string, string>) {
    useEffect(() => {
        const wanted = new URLSearchParams(window.location.search).get(
            'reiter',
        );
        const target = wanted === null ? undefined : sections[wanted];
        if (target !== undefined) {
            // erst nach dem Zurücksetzen der Bildlaufposition durch Inertia
            const frame = requestAnimationFrame(() =>
                document.getElementById(target)?.scrollIntoView(),
            );

            return () => cancelAnimationFrame(frame);
        }
        // nur beim Öffnen der Seite
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
}
