import { StatCount } from '@eduksx/ui';
import type { ProgressItem } from '@/types/dashboard';

/**
 * Bearbeitungsstand einer Einschulung (#662, Auflage 1569): «180 von 240» als Text, Balken und Anteil nur, wo der Server ihn
 * liefert. Hier wird nichts gerechnet.
 */
export function RoundProgress({ items }: { items: ProgressItem[] }) {
    return (
        <ul className="flex flex-col divide-y divide-border">
            {items.map((item) => (
                <li
                    key={item.key}
                    className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0 sm:grid-cols-[14rem_8rem_1fr_3.5rem]"
                >
                    <span className="font-semibold">{item.label}</span>
                    <span className="text-right tabular-nums sm:text-left">
                        <StatCount value={item.value} /> von{' '}
                        <StatCount value={item.total} />
                    </span>
                    {item.percent !== null ? (
                        <>
                            <span
                                aria-hidden
                                className="h-4 overflow-hidden rounded-full bg-muted"
                            >
                                <span
                                    className="block h-full rounded-full bg-(--chart-4)"
                                    style={{ width: `${item.percent}%` }}
                                />
                            </span>
                            <span className="text-right font-semibold tabular-nums">
                                {item.percent}&nbsp;%
                            </span>
                        </>
                    ) : null}
                </li>
            ))}
        </ul>
    );
}
