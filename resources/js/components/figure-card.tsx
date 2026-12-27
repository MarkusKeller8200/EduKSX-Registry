import { Link } from '@inertiajs/react';
import { Card, cn } from '@eduksx/ui';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ICON_TONES } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { FOCUS_RING } from '@/lib/focus';

/** Kennzahl mit Symbol als Listeneintrag (`<ul>` aussen); mit `href` führt die ganze Karte zur Funktion. */
export function FigureCard({
    icon: Icon,
    tone,
    label,
    hint,
    href,
    children,
}: {
    icon: LucideIcon;
    tone: IconTone;
    label: string;
    /** Zusatz unter der Bezeichnung, nur mit `href` */
    hint?: string;
    /** Adresse oder Sprungmarke (`#…`) auf derselben Seite */
    href?: string;
    /** die Zahl */
    children: ReactNode;
}) {
    const card = (
        <Card
            className={cn(
                'flex h-full flex-row items-center justify-start gap-4 p-4 sm:p-5',
                href && 'group-hover:border-primary-mark',
            )}
        >
            <span
                aria-hidden
                className={cn(
                    'flex size-14 shrink-0 items-center justify-center rounded-xl',
                    ICON_TONES[tone],
                )}
            >
                <Icon className="size-7" />
            </span>
            {href ? (
                <span className="flex min-w-0 flex-col">
                    <span className="font-title text-3xl leading-tight font-bold tabular-nums">
                        {children}
                    </span>{' '}
                    <span className="wrap-anywhere hyphens-auto">{label}</span>
                    {hint ? (
                        <span className="text-sm text-muted-foreground">
                            {hint}
                        </span>
                    ) : null}
                </span>
            ) : (
                <span className="font-title text-2xl font-bold wrap-anywhere">
                    {children} {label}
                </span>
            )}
        </Card>
    );

    const className = cn('group block h-full rounded-xl', FOCUS_RING);

    return (
        <li>
            {href?.startsWith('#') ? (
                <a href={href} className={className}>
                    {card}
                </a>
            ) : href ? (
                <Link href={href} className={className}>
                    {card}
                </Link>
            ) : (
                card
            )}
        </li>
    );
}
