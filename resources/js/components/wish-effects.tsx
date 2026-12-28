import { cn } from '@eduksx/ui';
import { HouseLabel } from '@/components/house-label';
import { WISH_STATES, WishKindIcon } from '@/components/wish-parts';
import type { CheckedWish, WishState } from '@/lib/wish-check';

/** Wunsch in der Klasseneinteilung mit dem Namen des Kindes, das ihn hat */
export type AssignmentWish = CheckedWish & {
    id: string;
    student: string;
    kind_label: string;
    detail: string | null;
    outcome_label: string;
};

const wishText = (wish: Pick<AssignmentWish, 'kind_label' | 'detail'>) =>
    `${wish.kind_label}${wish.detail ? `: ${wish.detail}` : ''}`;

const CHIPS: Record<WishState, string> = {
    met: 'border-value-emerald-border bg-value-emerald-soft text-value-emerald-foreground',
    missed: 'border-value-rose-border bg-value-rose-soft text-value-rose-foreground',
    open: 'border-border bg-muted text-foreground',
    unknown: 'border-border bg-muted text-foreground',
};

/** Wunsch mit seinem Stand bei der gewählten Einteilung: Farbe, Symbol und Text */
export function WishChip({
    wish,
    state,
}: {
    wish: AssignmentWish;
    state: WishState;
}) {
    const { label, icon: Icon } = WISH_STATES[state];

    return (
        <span
            className={cn(
                'flex items-start gap-2 rounded-md border px-2 py-1 text-sm',
                CHIPS[state],
            )}
        >
            <WishKindIcon kind={wish.kind} className="mt-0.5 size-4 shrink-0" />
            <span className="min-w-0 wrap-anywhere">
                {wish.kind === 'school_house' && wish.detail ? (
                    <>
                        {`${wish.kind_label}: `}
                        <HouseLabel name={wish.detail} />
                    </>
                ) : (
                    wishText(wish)
                )}
                <span className="flex items-center gap-1 font-semibold">
                    <Icon className="size-3.5 shrink-0" aria-hidden />
                    {wish.outcome === 'open'
                        ? label
                        : `${label} (${wish.outcome_label})`}
                </span>
            </span>
        </span>
    );
}
