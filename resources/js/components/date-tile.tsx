import { MONTHS_DE } from '@eduksx/ui';
import { formatRange } from '@/lib/schedule-format';

/** Tag und Monat als Kachel; Bildschirmleser hören das ganze Datum. */
export function DateTile({
    date,
    until = null,
}: {
    date: string;
    until?: string | null;
}) {
    return (
        <span className="flex w-14 shrink-0 flex-col items-center rounded-lg bg-secondary px-2 py-1 text-secondary-foreground">
            <span className="sr-only">{formatRange(date, until)}</span>
            <span
                aria-hidden
                className="font-title text-xl leading-tight font-bold tabular-nums"
            >
                {date.slice(8)}
            </span>
            <span aria-hidden className="text-xs font-semibold uppercase">
                {MONTHS_DE[Number(date.slice(5, 7)) - 1].slice(0, 3)}
            </span>
        </span>
    );
}
