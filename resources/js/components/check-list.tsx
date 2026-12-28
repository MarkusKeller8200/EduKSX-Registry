import { cn } from '@eduksx/ui';
import { CircleCheck, OctagonAlert, TriangleAlert } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { Check, CheckTone } from '@/lib/placement-check';

/** Urteil als Farbe, Symbol und Text */
export const CHECK_TONES: Record<
    CheckTone,
    { label: string; icon: LucideIcon; text: string; box: string }
> = {
    ok: {
        label: 'Passend',
        icon: CircleCheck,
        text: 'text-value-emerald-foreground',
        box: 'border-value-emerald-border bg-value-emerald-soft text-value-emerald-foreground',
    },
    hint: {
        label: 'Hinweis',
        icon: TriangleAlert,
        text: 'text-value-orange-foreground',
        box: 'border-value-orange-border bg-value-orange-soft text-value-orange-foreground',
    },
    conflict: {
        label: 'Konflikt',
        icon: OctagonAlert,
        text: 'text-value-rose-foreground',
        box: 'border-value-rose-border bg-value-rose-soft text-value-rose-foreground',
    },
};

/** Ergebnis der Prüfung einer Einteilung (#756), Schwerstes zuerst */
export function CheckList({
    checks,
    className,
}: {
    checks: Check[];
    className?: string;
}) {
    const sorted = (['conflict', 'hint', 'ok'] as const).flatMap((tone) =>
        checks.filter((c) => c.tone === tone),
    );

    return (
        <ul className={cn('flex flex-col gap-1 text-sm', className)}>
            {sorted.map(({ key, tone, label, text }) => {
                const { icon: Icon, text: color } = CHECK_TONES[tone];

                return (
                    <li key={key} className="flex items-start gap-2">
                        <Icon
                            className={cn('mt-0.5 size-4 shrink-0', color)}
                            aria-hidden
                        />
                        <span className="min-w-0 wrap-anywhere">
                            <span className="font-semibold">{label}:</span>{' '}
                            {text}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
