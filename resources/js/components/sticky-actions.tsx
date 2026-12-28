import { cn } from '@eduksx/ui';
import { useEffect, useRef } from 'react';
import type { ComponentProps } from 'react';

/**
 * Leiste mit Knöpfen, die am unteren Rand stehen bleibt (#717): immer über der Fusszeile, deren Höhe `AppFooter` in
 * `--app-footer-height` angibt. Ihre eigene Höhe steht in `--action-bar-height`, damit der Knopf «Begriffe auf dieser
 * Seite» darüber Platz findet (#725, `resources/css/app.css`).
 */
export function StickyActions({ className, ...rest }: ComponentProps<'div'>) {
    const bar = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const element = bar.current;
        if (element === null) {
            return;
        }
        const root = document.documentElement.style;
        const observer = new ResizeObserver(() =>
            root.setProperty(
                '--action-bar-height',
                `${element.offsetHeight}px`,
            ),
        );
        observer.observe(element);

        return () => {
            observer.disconnect();
            root.removeProperty('--action-bar-height');
        };
    }, []);

    return (
        <div
            ref={bar}
            data-action-bar=""
            className={cn(
                'sticky bottom-(--app-footer-height,0px) z-(--layer-raised)',
                className,
            )}
            {...rest}
        />
    );
}
