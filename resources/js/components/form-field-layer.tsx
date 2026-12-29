import { cn } from '@eduksx/ui';
import type { KeyboardEvent, PointerEvent } from 'react';
import { PAPER, fit } from '@/lib/form-placement';
import type { Rect, Spot } from '@/lib/form-placement';

/** Feld auf dem Blatt: Eintrag, Unterschrift oder Dokumentcode */
export type Mark = {
    id: string;
    label: string;
    kind: 'field' | 'box' | 'signature' | 'code';
    spot: Spot;
    min: readonly number[];
    /** Kästchen bleiben quadratisch, der Code hat eine feste Grösse */
    resize: boolean;
};

const percent = (value: number, all: number) => `${(value / all) * 100}%`;

const COLORS: Record<Mark['kind'], string> = {
    field: 'border-sky-600 bg-sky-100/80 text-sky-950',
    box: 'border-sky-600 bg-sky-100/80 text-sky-950',
    signature: 'items-end border-violet-600 bg-violet-100/80 text-violet-950',
    code: 'border-dashed border-slate-600 bg-slate-100/80 text-slate-800',
};

const CORNERS = [
    { id: 'nw', place: '-top-1.5 -left-1.5 cursor-nwse-resize', x: -1, y: -1 },
    { id: 'ne', place: '-top-1.5 -right-1.5 cursor-nesw-resize', x: 1, y: -1 },
    {
        id: 'sw',
        place: '-bottom-1.5 -left-1.5 cursor-nesw-resize',
        x: -1,
        y: 1,
    },
    {
        id: 'se',
        place: '-right-1.5 -bottom-1.5 cursor-nwse-resize',
        x: 1,
        y: 1,
    },
] as const;

/**
 * Felder über einer Seite: wählen, mit der Maus oder dem Finger ziehen, an den Ecken in der Grösse ändern, mit den Pfeiltasten
 * verschieben (mit der Umschalttaste in grösseren Schritten).
 */
export function FieldLayer({
    marks,
    selected,
    onSelect,
    onChange,
}: {
    marks: Mark[];
    selected: string | null;
    onSelect: (id: string) => void;
    onChange: (id: string, spot: Spot) => void;
}) {
    const drag = (
        event: PointerEvent<HTMLElement>,
        mark: Mark,
        change: (start: Rect, dx: number, dy: number) => Rect,
    ) => {
        if (event.button !== 0) {
            return;
        }
        const paper = event.currentTarget.closest<HTMLElement>(
            '[data-slot="field-layer"]',
        );
        if (paper === null) {
            return;
        }
        event.stopPropagation();
        onSelect(mark.id);
        const scale = PAPER.w / paper.getBoundingClientRect().width;
        const [x, y] = [event.clientX, event.clientY];
        const move = (next: globalThis.PointerEvent) =>
            onChange(
                mark.id,
                fit(
                    {
                        page: mark.spot.page,
                        ...change(
                            mark.spot,
                            (next.clientX - x) * scale,
                            (next.clientY - y) * scale,
                        ),
                    },
                    mark.min,
                ),
            );
        const stop = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', stop);
            window.removeEventListener('pointercancel', stop);
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', stop);
        window.addEventListener('pointercancel', stop);
    };
    const keys = (event: KeyboardEvent, mark: Mark) => {
        const step = event.shiftKey ? 5 : 0.5;
        const by = {
            ArrowLeft: [-step, 0],
            ArrowRight: [step, 0],
            ArrowUp: [0, -step],
            ArrowDown: [0, step],
        }[event.key];
        if (by === undefined) {
            return;
        }
        event.preventDefault();
        onChange(
            mark.id,
            fit(
                {
                    ...mark.spot,
                    x: mark.spot.x + by[0],
                    y: mark.spot.y + by[1],
                },
                mark.min,
            ),
        );
    };

    return (
        <div data-slot="field-layer" className="absolute inset-0">
            {marks.map((mark) => {
                const { spot } = mark;
                const active = mark.id === selected;

                return (
                    <div
                        key={mark.id}
                        style={{
                            left: percent(spot.x, PAPER.w),
                            top: percent(spot.y, PAPER.h),
                            width: percent(spot.w, PAPER.w),
                            height: percent(spot.h, PAPER.h),
                        }}
                        className={cn('absolute', active && 'z-10')}
                    >
                        <button
                            type="button"
                            title={mark.label}
                            aria-label={mark.label}
                            aria-pressed={active}
                            onFocus={() => onSelect(mark.id)}
                            onPointerDown={(event) =>
                                drag(event, mark, (start, dx, dy) => ({
                                    ...start,
                                    x: start.x + dx,
                                    y: start.y + dy,
                                }))
                            }
                            onKeyDown={(event) => keys(event, mark)}
                            className={cn(
                                'flex size-full cursor-move touch-none items-center overflow-hidden rounded-xs border px-0.5 text-left text-[clamp(0.45rem,0.7vw,0.8rem)] leading-none font-semibold whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700',
                                active
                                    ? 'border-2 border-orange-700 bg-orange-100/80 text-orange-950'
                                    : COLORS[mark.kind],
                                // hohe Felder unten beschriften: Logo und Name der Schule liegen übereinander
                                mark.kind === 'field' &&
                                    spot.h > 10 &&
                                    'items-end pb-0.5',
                            )}
                        >
                            {mark.kind === 'box'
                                ? null
                                : mark.kind === 'code'
                                  ? 'Code'
                                  : mark.label}
                        </button>
                        {active && mark.resize
                            ? CORNERS.map((corner) => (
                                  // nur für die Maus: Mit der Tastatur gehen Breite und Höhe über die Zahlenfelder
                                  <span
                                      key={corner.id}
                                      aria-hidden
                                      onPointerDown={(event) =>
                                          drag(event, mark, (s, dx, dy) =>
                                              resized(s, mark, corner, dx, dy),
                                          )
                                      }
                                      className={cn(
                                          'absolute size-3 touch-none border border-white bg-orange-700',
                                          corner.place,
                                      )}
                                  />
                              ))
                            : null}
                    </div>
                );
            })}
        </div>
    );
}

function resized(
    start: Rect,
    mark: Mark,
    corner: { x: number; y: number },
    dx: number,
    dy: number,
): Rect {
    let w = Math.max(mark.min[0], start.w + corner.x * dx);
    let h = Math.max(mark.min[1], start.h + corner.y * dy);
    if (mark.kind === 'box') {
        w = h = Math.min(10, Math.max(w, h));
    }

    // die gegenüberliegende Ecke bleibt stehen
    return {
        x: corner.x < 0 ? start.x + start.w - w : start.x,
        y: corner.y < 0 ? start.y + start.h - h : start.y,
        w,
        h,
    };
}
