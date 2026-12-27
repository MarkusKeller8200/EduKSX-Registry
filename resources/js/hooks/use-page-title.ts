import { useEffect, useState } from 'react';

/** Titel der Seite aus `<Head title>` (ohne «– EduKSX-Registry» und «[Test]»). */
export function usePageTitle(): string {
    const read = (): string =>
        typeof document === 'undefined'
            ? ''
            : document.title
                  .replace(/^\[Test\] /, '')
                  .replace(/ – [^–]+$/, '')
                  // Zusatz im Tab, im Pfad steht «Übertritt» schon davor
                  .replace(/ – Übertritt$/, '')
                  .trim();
    const [title, setTitle] = useState(read);

    useEffect(() => {
        const update = (): void => setTitle(read());
        update();
        const observer = new MutationObserver(update);
        observer.observe(document.head, {
            childList: true,
            subtree: true,
            characterData: true,
        });

        return () => observer.disconnect();
    }, []);

    return title === (import.meta.env.VITE_APP_NAME || 'EduKSX-Registry')
        ? ''
        : title;
}
