import { cn } from '@eduksx/ui';
import { useId, useRef, useState, useSyncExternalStore } from 'react';
import type { KeyboardEvent, PointerEvent, ReactNode } from 'react';
import { useElementWidth } from '@/hooks/use-element-width';
import { clampSize, readSize, sizeLimits } from '@/lib/split-size';

const read = (key: string): number | null => {
    try {
        return readSize(window.localStorage.getItem(key));
    } catch {
        return null;
    }
};

const store = (key: string, size: number | null) => {
    try {
        if (size === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, String(size));
        }
    } catch {
        // gesperrter Speicher: Die Breite gilt bis zum Neuladen
    }
};

// darunter stehen die Bereiche wie überall untereinander, auch wenn die Seite selbst breit genug wäre
const LARGE = '(min-width: 64rem)';
const onLarge = (changed: () => void) => {
    const query = window.matchMedia(LARGE);
    query.addEventListener('change', changed);

    return () => query.removeEventListener('change', changed);
};
const isLarge = () => window.matchMedia(LARGE).matches;

/**
 * Liste links, Eingabe rechts, mit verschiebbarer Trennlinie (#810): für Listen, die man Eintrag für Eintrag abarbeitet.
 * Ohne `end` hat die Liste die ganze Breite; danach fährt die Eingabe von rechts ein. Die Breite bleibt je Seite im
 * Browser gemerkt (nur eine Zahl, ohne Personenbezug, Auflage 96). Die Trennlinie hat eine eigene Spalte und liegt nie
 * auf einem Scrollbalken. Zu schmal: untereinander, ohne Trennlinie. Eigene Fassung, bis der Baustein da ist
 * (EduKSX-UI#469).
 */
export function SplitPane({
    name,
    start,
    end,
    defaultSize,
    minStart = 320,
    minWidth = 656,
}: {
    /** Teil des Schlüssels im Browser, je Seite ein eigener */
    name: string;
    start: ReactNode;
    end: ReactNode | null;
    /** Anteil der Eingabe in Prozent */
    defaultSize: number;
    /** Pixel, die der Liste mindestens bleiben */
    minStart?: number;
    /** ab dieser Breite in Pixeln nebeneinander */
    minWidth?: number;
}) {
    const key = `registry:teilung-${name}`;
    const [ref, width] = useElementWidth<HTMLDivElement>();
    const [chosen, setChosen] = useState<number | null>(() => read(key));
    const [dragging, setDragging] = useState(false);
    const moved = useRef(false);
    const endId = useId();
    const large = useSyncExternalStore(onLarge, isLarge);
    // beim Laden der Seite steht die Eingabe schon da, nur späteres Öffnen fährt ein
    const [wasClosed, setWasClosed] = useState(end === null);
    if (end === null && !wasClosed) {
        setWasClosed(true);
    }

    const limits = sizeLimits(width, minStart);
    const size = clampSize(chosen ?? defaultSize, limits);
    const beside = large && width >= minWidth;

    const choose = (next: number | null) => {
        const value = next === null ? null : clampSize(next, limits);
        setChosen(value);
        store(key, value);
    };
    const onPointerMove = (e: PointerEvent) => {
        const box = ref.current?.getBoundingClientRect();
        if (dragging && box) {
            moved.current = true;
            setChosen(
                clampSize(((box.right - e.clientX) / box.width) * 100, limits),
            );
        }
    };
    const stop = () => {
        if (dragging) {
            setDragging(false);
            // ein Klick ohne Ziehen ändert die gemerkte Breite nicht
            if (moved.current) {
                store(key, size);
            }
        }
    };
    const onKeyDown = (e: KeyboardEvent) => {
        const step = e.shiftKey ? 10 : 2;
        const targets: Record<string, number | null> = {
            ArrowLeft: size + step,
            ArrowRight: size - step,
            Home: limits.max,
            End: limits.min,
            Enter: null,
        };
        if (e.key in targets) {
            e.preventDefault();
            choose(targets[e.key]);
        }
    };

    return (
        <div
            ref={ref}
            className={cn(
                'flex items-start print:block',
                !beside && 'flex-col gap-5',
                dragging && 'cursor-col-resize select-none',
            )}
        >
            <div className={cn('min-w-0', beside ? 'flex-1' : 'w-full')}>
                {start}
            </div>
            {end !== null && beside ? (
                <div
                    role="separator"
                    aria-orientation="vertical"
                    aria-controls={endId}
                    aria-label="Breite der Eingabe"
                    aria-valuenow={size}
                    aria-valuemin={limits.min}
                    aria-valuemax={limits.max}
                    aria-valuetext={`${Math.round(size)} Prozent`}
                    title="Ziehen ändert die Breite, Doppelklick stellt sie zurück"
                    tabIndex={0}
                    onKeyDown={onKeyDown}
                    onDoubleClick={() => choose(null)}
                    onPointerDown={(e) => {
                        if (e.button === 0) {
                            e.currentTarget.setPointerCapture(e.pointerId);
                            moved.current = false;
                            setDragging(true);
                        }
                    }}
                    onPointerMove={onPointerMove}
                    onPointerUp={stop}
                    onPointerCancel={stop}
                    className="group flex w-6 shrink-0 cursor-col-resize touch-none justify-center self-stretch outline-none print:hidden"
                >
                    <span
                        aria-hidden
                        className={cn(
                            'sticky top-[45vh] h-14 w-1.5 rounded-full bg-muted-foreground/60 group-hover:bg-primary-mark group-focus-visible:bg-primary-mark group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-ring',
                            dragging && 'bg-primary-mark',
                        )}
                    />
                </div>
            ) : null}
            {end !== null ? (
                <div
                    id={endId}
                    className={cn(
                        'min-w-0 self-stretch print:w-full!',
                        beside ? 'shrink-0' : 'w-full',
                        beside && wasClosed && 'split-pane-open',
                    )}
                    style={beside ? { width: `${size}%` } : undefined}
                >
                    {end}
                </div>
            ) : null}
        </div>
    );
}
