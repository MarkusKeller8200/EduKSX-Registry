import { cn } from '@eduksx/ui';
import { Check, Gavel, Undo2, X } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { HouseLabel } from '@/components/house-label';
import { WISH_STATES, WishKindIcon } from '@/components/wish-parts';
import type { CheckedWish, WishEffect, WishState } from '@/lib/wish-check';

/** Wunsch in der Klasseneinteilung mit dem Namen des Kindes, das ihn hat */
export type AssignmentWish = CheckedWish & {
    id: string;
    student: string;
    kind_label: string;
    detail: string | null;
    outcome_label: string;
};

export const wishText = (wish: Pick<AssignmentWish, 'kind_label' | 'detail'>) =>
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

/** Reihenfolge und Text der Folgen; was verletzt wird, zuerst */
const GROUPS: {
    title: string;
    icon: LucideIcon;
    className: string;
    has: (effect: WishEffect<AssignmentWish>) => boolean;
}[] = [
    {
        title: 'Nicht erfüllt',
        icon: X,
        className: 'text-destructive-foreground',
        has: ({ to }) => to === 'missed',
    },
    {
        title: 'Nicht mehr erfüllt',
        icon: Undo2,
        className: 'text-warning',
        has: ({ from, to }) => from === 'met' && to === 'open',
    },
    {
        title: 'Neu erfüllt',
        icon: Check,
        className: 'text-success',
        has: ({ to }) => to === 'met',
    },
];

/**
 * Folgen einer noch nicht gespeicherten Einteilung (#705): Wünsche, die erfüllt oder verletzt würden, und getrennt davon offene
 * Verfahren. Nur ein Hinweis, gespeichert werden kann immer.
 */
export function AssignmentEffects({
    effects,
    proceedings,
    ownerId,
    className,
}: {
    effects: WishEffect<AssignmentWish>[];
    /** offene Verfahren der verschobenen Kinder */
    proceedings: { id: string; text: string }[];
    /** Kind der Zeile: Sein Name wird bei eigenen Wünschen nicht wiederholt */
    ownerId?: string;
    className?: string;
}) {
    const groups = GROUPS.map((group) => ({
        ...group,
        items: effects.filter(group.has),
    })).filter(({ items }) => items.length > 0);

    return (
        // steht immer im DOM, damit Bildschirmleser die Folgen beim Erscheinen ansagen
        <div role="status" className={cn('text-sm', className)}>
            {groups.length > 0 || proceedings.length > 0 ? (
                <div className="flex flex-col gap-2 rounded-md border border-border bg-muted/60 px-3 py-2">
                    <p className="font-semibold">Mit dieser Einteilung</p>
                    <ul className="flex flex-col gap-1">
                        {groups.flatMap(
                            ({ title, icon: Icon, className, items }) =>
                                items.map(({ wish }) => (
                                    <li
                                        key={wish.id}
                                        className="flex items-start gap-2"
                                    >
                                        <Icon
                                            className={cn(
                                                'mt-0.5 size-4 shrink-0',
                                                className,
                                            )}
                                            aria-hidden
                                        />
                                        <span className="min-w-0 wrap-anywhere">
                                            <span className="font-semibold">
                                                {title}:
                                            </span>{' '}
                                            {wish.student_id === ownerId
                                                ? wishText(wish)
                                                : `${wish.student}, ${wishText(wish)}`}
                                        </span>
                                    </li>
                                )),
                        )}
                        {proceedings.map(({ id, text }) => (
                            <li key={id} className="flex items-start gap-2">
                                <Gavel
                                    className="mt-0.5 size-4 shrink-0 text-warning"
                                    aria-hidden
                                />
                                <span className="min-w-0 wrap-anywhere">
                                    <span className="font-semibold">
                                        Verfahren offen:
                                    </span>{' '}
                                    {text}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}
        </div>
    );
}
