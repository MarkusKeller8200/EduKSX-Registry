import { Sheet, cn } from '@eduksx/ui';
import { useEffect, useRef } from 'react';
import type { ComponentProps } from 'react';
import { anchorOf, placeWindow } from '@/lib/window-place';
import type { Box } from '@/lib/window-place';

/** Ab dieser Breite steht das Fenster beim Klick oder in der Mitte, darunter fährt es wie bisher von rechts ein. */
const LARGE = '(min-width: 64rem)';

/** Ein Klick gilt so lange als Auslöser; später geöffnete Fenster (z. B. nach dem Laden) stehen in der Mitte. */
const RECENT = 1000;

let lastClick: { box: Box; at: number } | null = null;

// Beim Öffnen steht der Fokus schon im Fenster, und ein Menüeintrag ist nicht mehr da: darum den Ort beim Klick merken
if (typeof document !== 'undefined') {
    document.addEventListener(
        'click',
        (event) => {
            const target =
                event.target instanceof Element
                    ? event.target.closest(
                          'button, a, [role="button"], [role="menuitem"]',
                      )
                    : null;
            lastClick =
                target === null
                    ? null
                    : {
                          box: anchorOf(
                              target.getBoundingClientRect(),
                              // ausgelöst mit der Tastatur: keine Stelle des Klicks
                              event.detail > 0
                                  ? { x: event.clientX, y: event.clientY }
                                  : null,
                          ),
                          at: performance.now(),
                      };
        },
        true,
    );
}

const STYLES = ['left', 'right', 'top', 'bottom', 'margin', 'max-height'];

const toCenter = (dialog: HTMLElement) => {
    STYLES.forEach((name) => dialog.style.removeProperty(name));
    delete dialog.dataset.place;
};

/**
 * Fenster für Eingaben und Einzelheiten (#810). Auf grossen Bildschirmen öffnet ein kleines beim Klick und ein grosses in
 * der Mitte, die Knöpfe stehen direkt unter dem Inhalt. Darunter und auf dem Handy bleibt es das Seitenpanel. Fokus, Esc,
 * Klick daneben und Rückkehr des Fokus kommen von `Sheet`. Eigene Fassung, bis der Baustein da ist (EduKSX-UI#468).
 */
export function InputWindow({
    className,
    children,
    ...props
}: Omit<ComponentProps<typeof Sheet>, 'side' | 'variant'>) {
    const content = useRef<HTMLDivElement>(null);
    const { open } = props;

    // läuft nach dem Öffnen in `Sheet`, darum lässt sich hier messen
    useEffect(() => {
        const dialog = content.current?.closest('dialog');
        if (!open || !dialog) {
            return;
        }
        const click = lastClick;
        if (
            click !== null &&
            performance.now() - click.at < RECENT &&
            window.matchMedia(LARGE).matches
        ) {
            const place = placeWindow(
                click.box,
                { width: dialog.offsetWidth, height: dialog.offsetHeight },
                {
                    width: document.documentElement.clientWidth,
                    height: window.innerHeight,
                },
            );
            if (place !== null) {
                const px = (value: number | null) =>
                    value === null ? 'auto' : `${value}px`;
                dialog.dataset.place = 'click';
                Object.assign(dialog.style, {
                    margin: '0',
                    left: px(place.left),
                    right: 'auto',
                    top: px(place.top),
                    bottom: px(place.bottom),
                    maxHeight: px(place.maxHeight),
                });
            }
        }
        // andere Fenstergrösse: Der Ort des Klicks stimmt nicht mehr
        const reset = () => toCenter(dialog);
        window.addEventListener('resize', reset);
        // nachgeladener oder gewachsener Inhalt hat beim Klick keinen Platz mehr: in die Mitte statt in einen niedrigen Rahmen
        const observer = new ResizeObserver(() => {
            if (
                dialog.dataset.place === 'click' &&
                dialog.scrollHeight > dialog.clientHeight + 1
            ) {
                reset();
            }
        });
        if (content.current) {
            observer.observe(content.current);
        }

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', reset);
            reset();
        };
    }, [open]);

    return (
        <Sheet
            {...props}
            className={cn(
                '[scrollbar-width:thin] lg:m-auto lg:h-fit lg:max-h-[calc(100dvh-2rem)] lg:rounded-xl lg:border',
                'data-[place=click]:backdrop:bg-black/20',
                className,
            )}
        >
            <div ref={content}>{children}</div>
        </Sheet>
    );
}
