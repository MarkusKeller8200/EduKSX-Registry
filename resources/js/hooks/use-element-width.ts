import { useLayoutEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';

/** Breite eines Elements in Pixeln; folgt dem Fenster, der Seitenleiste und der gewählten Seitenbreite. */
export function useElementWidth<T extends HTMLElement>(): [
    RefObject<T | null>,
    number,
] {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useLayoutEffect(() => {
        const element = ref.current;
        if (!element) {
            return;
        }
        const measure = () => setWidth(element.clientWidth);
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width];
}
