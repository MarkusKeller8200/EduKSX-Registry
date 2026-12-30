import { CountBadge, cn } from '@eduksx/ui';
import {
    ArrowUp,
    CircleCheck,
    DoorOpen,
    GraduationCap,
    House,
    LogOut,
    MapPin,
    RefreshCw,
    RotateCcw,
    Shuffle,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { ICON_TONES, type IconTone } from '@/components/icon-card';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type { CareerKind } from '@/lib/career-timeline';

/** Symbol und Farbe je Art; die Bezeichnung steht immer daneben. */
export const CAREER_KINDS: Record<
    CareerKind,
    { icon: LucideIcon; tone: IconTone; badge: StateTone }
> = {
    entry: { icon: DoorOpen, tone: 'emerald', badge: 'green' },
    transfer: { icon: GraduationCap, tone: 'teal', badge: 'green' },
    promotion: { icon: ArrowUp, tone: 'sky', badge: 'blue' },
    repetition: { icon: RotateCcw, tone: 'amber', badge: 'yellow' },
    change: { icon: RefreshCw, tone: 'violet', badge: 'violet' },
    restream: { icon: Shuffle, tone: 'violet', badge: 'violet' },
    exit: { icon: LogOut, tone: 'rose', badge: 'red' },
    house: { icon: House, tone: 'teal', badge: 'blue' },
    class: { icon: Users, tone: 'sky', badge: 'blue' },
    placement: { icon: MapPin, tone: 'teal', badge: 'gray' },
};

/** Stand einer Person als Farbe, Symbol und Text */
export function CareerStateBadge({ active }: { active: boolean }) {
    return active ? (
        <StateBadge tone="green" icon={<CircleCheck />}>
            Aktiv
        </StateBadge>
    ) : (
        <StateBadge tone="gray" icon={<LogOut />}>
            Ausgetreten
        </StateBadge>
    );
}

/** Karte mit Titel, Anzahl und Knöpfen; der Inhalt folgt unter einer Linie. */
export function CareerPanel({
    title,
    count,
    countLabel,
    icon: Icon,
    actions,
    children,
}: {
    title: string;
    count?: number;
    /** Wort zur Anzahl für Bildschirmleser, z. B. «Personen» */
    countLabel?: string;
    icon?: LucideIcon;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="min-w-0 overflow-clip rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <div className="flex min-h-16 flex-wrap items-center gap-x-3 gap-y-3 border-b border-border px-4 py-3 sm:px-5">
                {Icon ? (
                    <Icon className="size-6 text-primary-mark" aria-hidden />
                ) : null}
                <h2 id={id} className="font-title text-xl font-bold">
                    {title}
                </h2>
                {count !== undefined ? (
                    <CountBadge count={count} label={countLabel ?? title} />
                ) : null}
                {actions ? <div className="ml-auto">{actions}</div> : null}
            </div>
            {children}
        </section>
    );
}

/** Leerer Stand mit grossem Symbol, Aussage und nächstem Schritt */
export function CareerEmpty({
    icon: Icon,
    tone,
    title,
    text,
    action,
}: {
    icon: LucideIcon;
    tone: IconTone;
    title: string;
    text: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 px-4 py-8 text-center">
            <span
                aria-hidden
                className={cn(
                    'mb-2 flex size-20 items-center justify-center rounded-full',
                    ICON_TONES[tone],
                )}
            >
                <Icon className="size-10" strokeWidth={1.75} />
            </span>
            <h3 className="text-lg font-semibold">{title}</h3>
            <p className="max-w-prose text-muted-foreground">{text}</p>
            {action ? <div className="mt-3">{action}</div> : null}
        </div>
    );
}

export type CareerRule = {
    icon: LucideIcon;
    tone: IconTone;
    title: string;
    text: ReactNode;
};

/** Regeln einer Seite als Liste: Symbol, Begriff, Erklärung */
export function CareerRules({ rules }: { rules: CareerRule[] }) {
    return (
        <dl className="divide-y divide-border px-4 sm:px-5">
            {rules.map(({ icon: Icon, tone, title, text }) => (
                <div
                    key={title}
                    className="grid grid-cols-[2.5rem_1fr] items-center gap-x-4 gap-y-1 py-3 md:grid-cols-[2.5rem_14rem_1fr]"
                >
                    <dt className="col-span-2 grid grid-cols-subgrid items-center font-semibold">
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-10 items-center justify-center rounded-lg',
                                ICON_TONES[tone],
                            )}
                        >
                            <Icon className="size-5" />
                        </span>
                        {title}
                    </dt>
                    <dd className="col-start-2 text-muted-foreground md:col-start-3">
                        {text}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Kennzahlen nebeneinander, alle gleich gross */
export function CareerFigures({
    figures,
}: {
    figures: { label: string; value: number; tone?: IconTone }[];
}) {
    return (
        <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            {figures.map(({ label, value, tone }) => (
                <div
                    key={label}
                    className={cn(
                        'flex flex-col-reverse justify-end rounded-lg p-3',
                        tone ? ICON_TONES[tone] : 'bg-muted',
                    )}
                >
                    <dt className="text-sm">{label}</dt>
                    <dd className="text-2xl font-bold tabular-nums">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
