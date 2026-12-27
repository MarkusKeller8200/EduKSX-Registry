import { useEffect, useState } from 'react';

/** Höhe der angehefteten Fusszeile in Pixeln: Eine angeheftete Leiste setzt darüber auf statt dahinter zu verschwinden. */
export function useFooterHeight(): number {
    const [height, setHeight] = useState(0);
    useEffect(() => {
        const footer = document.querySelector<HTMLElement>(
            '[data-slot=app-footer]',
        );
        if (footer === null) {
            return;
        }
        const observer = new ResizeObserver(() =>
            setHeight(footer.offsetHeight),
        );
        observer.observe(footer);

        return () => observer.disconnect();
    }, []);

    return height;
}
