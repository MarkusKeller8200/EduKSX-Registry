import { cn } from '@eduksx/ui';
import {
    ArrowLeftRight,
    Ban,
    Check,
    CircleDashed,
    CircleHelp,
    Clock,
    Copy,
    GraduationCap,
    School,
    TriangleAlert,
    Users,
    UserX,
    X,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { StateBadge } from '@/components/state-badge';
import type { StateTone } from '@/components/state-badge';
import { fulfilment } from '@/lib/wish-check';
import type { CheckedWish, PlaceOf, WishState } from '@/lib/wish-check';
import type { WishRelation } from '@/types/wishes';

const KIND_ICONS: Record<string, LucideIcon> = {
    school_house: School,
    with_student: Users,
    not_with_student: UserX,
    with_teacher: GraduationCap,
};

/** Symbol der Art, rein schmückend; bisherige Freitext-Arten wie «Schulhaus» */
export function WishKindIcon({
    kind,
    className,
}: {
    kind: string;
    className?: string;
}) {
    const Icon = KIND_ICONS[kind] ?? School;

    return <Icon className={className} aria-hidden />;
}

export const WISH_STATES: Record<
    WishState,
    { label: string; tone: StateTone; icon: LucideIcon }
> = {
    met: { label: 'Erfüllt', tone: 'green', icon: Check },
    missed: { label: 'Nicht erfüllt', tone: 'red', icon: X },
    open: { label: 'Noch offen', tone: 'gray', icon: CircleDashed },
    unknown: { label: 'Nicht prüfbar', tone: 'gray', icon: CircleHelp },
};

export function WishStateBadge({ state }: { state: WishState }) {
    const { label, tone, icon: Icon } = WISH_STATES[state];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}

const OUTCOMES: Record<string, { tone: StateTone; icon: LucideIcon }> = {
    open: { tone: 'yellow', icon: Clock },
    considered: { tone: 'green', icon: Check },
    not_considered: { tone: 'gray', icon: Ban },
};

/** Ergebnis der Schule zum Wunsch */
export function OutcomeBadge({
    outcome,
    label,
}: {
    outcome: string;
    label: string;
}) {
    const { tone, icon: Icon } = OUTCOMES[outcome] ?? OUTCOMES.open;

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}

const RELATIONS: Record<
    WishRelation['type'],
    { label: string; icon: LucideIcon; className: string }
> = {
    mutual: {
        label: 'Gegenseitig',
        icon: ArrowLeftRight,
        className: 'text-success',
    },
    conflict: {
        label: 'Widerspruch',
        icon: TriangleAlert,
        className: 'text-warning',
    },
    duplicate: { label: 'Doppelt', icon: Copy, className: 'text-warning' },
};

/** Gegenseitige, widersprüchliche und doppelte Wünsche */
export function WishRelations({ relations }: { relations: WishRelation[] }) {
    if (relations.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col gap-1 text-sm">
            {relations.map(({ type, text }) => {
                const { label, icon: Icon, className } = RELATIONS[type];

                return (
                    <li
                        key={`${type}-${text}`}
                        className="flex items-start gap-2"
                    >
                        <Icon
                            className={cn('mt-0.5 size-4 shrink-0', className)}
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

const PARTS = [
    { state: 'met', text: 'erfüllt', color: 'bg-value-emerald' },
    { state: 'missed', text: 'nicht erfüllt', color: 'bg-value-rose' },
    { state: 'open', text: 'noch offen', color: 'bg-value-slate' },
    { state: 'unknown', text: 'nicht prüfbar', color: 'bg-border' },
] as const;

/** Erfüllungsgrad der Wünsche nach der Einteilung */
export function WishFulfilment({
    wishes,
    placeOf,
    className,
}: {
    wishes: CheckedWish[];
    placeOf: PlaceOf;
    className?: string;
}) {
    const result = fulfilment(wishes, placeOf);
    if (result.total === 0) {
        return null;
    }
    const parts = PARTS.filter(({ state }) => result[state] > 0);

    return (
        <div className={cn('flex flex-col gap-2', className)}>
            <p className="font-semibold">
                {`${result.met} von ${result.total} ${result.total === 1 ? 'Wunsch' : 'Wünschen'} nach der Einteilung erfüllt`}
            </p>
            <div
                aria-hidden
                className="flex h-2 gap-0.5 overflow-hidden rounded-full"
            >
                {parts.map(({ state, color }) => (
                    <span
                        key={state}
                        className={color}
                        style={{ flexGrow: result[state] }}
                    />
                ))}
            </div>
            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                {parts.map(({ state, text, color }) => (
                    <li key={state} className="flex items-center gap-2">
                        <span
                            aria-hidden
                            className={cn('size-2.5 rounded-full', color)}
                        />
                        {`${result[state]} ${text}`}
                    </li>
                ))}
            </ul>
        </div>
    );
}
