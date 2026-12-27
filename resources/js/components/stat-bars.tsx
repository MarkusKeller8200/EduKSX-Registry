import { StatCount, cn } from '@eduksx/ui';
import type { StatValue } from '@eduksx/ui';

export type StatBar = {
    label: string;
    value: StatValue;
    /** Farbe des Balkens aus den Tokens, z. B. `var(--chart-2)` */
    color?: string;
};

/**
 * Balken des Dashboards (#564, Auflage 1569): jeder Wert steht als Text in der Liste, der Balken ist nur Schmuck
 * (`aria-hidden`). Unterdrückte Werte («< 5», «–») erscheinen als Text ohne Balken; das Mass kommt nur aus den sichtbaren
 * Werten. Reihenfolge wie geliefert, keine Prozentwerte.
 */
export default function StatBars({
    title,
    hideTitle = false,
    bars,
    max,
}: {
    title: string;
    /** Titel nur für Bildschirmleser, z. B. wenn die Karte ihn schon nennt */
    hideTitle?: boolean;
    bars: StatBar[];
    /** grösster sichtbarer Wert des Diagramms */
    max: number;
}) {
    return (
        <figure className="flex flex-col gap-2">
            <figcaption className={cn('font-medium', hideTitle && 'sr-only')}>
                {title}
            </figcaption>
            <ul className="flex flex-col gap-1 text-sm">
                {bars.map((bar) => (
                    <li
                        key={bar.label}
                        className="grid grid-cols-[minmax(6rem,14rem)_1fr_3rem] items-center gap-3"
                    >
                        <span>{bar.label}</span>
                        <span aria-hidden="true">
                            {typeof bar.value === 'number' && max > 0 ? (
                                <svg width="100%" height="12">
                                    <rect
                                        width={`${(bar.value / max) * 100}%`}
                                        height="12"
                                        rx="2"
                                        fill={bar.color ?? 'var(--chart-1)'}
                                    />
                                </svg>
                            ) : null}
                        </span>
                        <span className="text-right tabular-nums">
                            <StatCount value={bar.value} />
                        </span>
                    </li>
                ))}
            </ul>
        </figure>
    );
}

/** Mass aus den sichtbaren Werten. */
export function visibleMax(values: StatValue[]): number {
    return Math.max(
        0,
        ...values.filter((v): v is number => typeof v === 'number'),
    );
}
