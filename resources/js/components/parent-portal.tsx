import { Link } from '@inertiajs/react';
import { cn, VALUE_COLOR_CLASSES } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import { ArrowRight, Info, Mail } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { SeasonControl } from '@/components/season-control';
import { SeasonPicture } from '@/components/season-picture';
import { useSeason } from '@/hooks/use-season';
import { FOCUS_RING } from '@/lib/focus';
import type { PortalTeacher } from '@/lib/parent-portal';
import { useParentPreview } from '@/lib/parent-preview';
import { TITLE_PICTURES } from '@/lib/title-pictures';
import type { TitlePictureKey } from '@/lib/title-pictures';
import { useParentText } from '@/lib/parent-language';

/**
 * Bausteine des Elternzugangs (#838–#840, U120): mobil zuerst, grosse Flächen, in jedem Stil gleich aufgebaut. Farben nur
 * aus Tokens; die Hauptfarbe kommt vom gewählten Theme (#876).
 */

/** Kopf mit dem Bild der Jahreszeit, auf grossen Bildschirmen so breit wie der Inhalt, sonst über die ganze Breite; das Bild ist Schmuck und läuft zum Text hin aus. */
export function ParentHero({
    eyebrow,
    title,
    subtitle,
    picture = 'school',
    widthClassName,
}: {
    eyebrow?: string;
    title: string;
    subtitle?: string;
    picture?: TitlePictureKey;
    /** Breite und Ausrichtung wie der Inhalt der Seite */
    widthClassName: string;
}) {
    const { season, paused } = useSeason();

    return (
        <div
            className={cn(
                'w-full max-xl:max-w-none xl:px-6 xl:pt-3',
                widthClassName,
            )}
        >
            <header
                data-slot="parent-hero"
                className="relative overflow-hidden border-b border-border bg-accent xl:rounded-xl xl:border"
            >
                <SeasonPicture
                    picture={TITLE_PICTURES[picture]}
                    season={season}
                    still={paused}
                    className="absolute! inset-x-0 bottom-0 h-32 mask-t-from-60% mask-t-to-100% sm:inset-y-0 sm:left-auto sm:h-full sm:w-3/4 sm:mask-t-from-100% sm:mask-l-from-55% sm:mask-l-to-100% dark:brightness-75"
                />
                <div
                    className={cn(
                        'relative flex w-full flex-col gap-1 px-4 pt-5 pb-32 sm:min-h-52 sm:justify-center sm:px-6 sm:py-8',
                        widthClassName,
                    )}
                >
                    {eyebrow ? (
                        <p className="text-lg text-accent-foreground sm:max-w-1/2">
                            {eyebrow}
                        </p>
                    ) : null}
                    <h1 className="font-title text-3xl leading-tight font-bold tracking-tight wrap-anywhere hyphens-auto sm:max-w-3/7 sm:text-4xl lg:max-w-2/5">
                        {title}
                    </h1>
                    {subtitle ? (
                        <p className="text-accent-foreground sm:max-w-1/2">
                            {subtitle}
                        </p>
                    ) : null}
                </div>
                {/* nach dem Text, sonst liegt dieser über dem Knopf */}
                <SeasonControl className="absolute right-3 bottom-3" />
            </header>
        </div>
    );
}

/** Symbol auf farbiger Fläche, nur Schmuck: Der Text daneben sagt dasselbe. */
export function PortalIcon({
    icon: Icon,
    color,
    small = false,
}: {
    icon: LucideIcon;
    color: ValueColor;
    /** für dichte Listen */
    small?: boolean;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex shrink-0 items-center justify-center rounded-xl',
                small ? 'size-11 sm:size-12' : 'size-14 sm:size-16',
                VALUE_COLOR_CLASSES[color].badge,
            )}
        >
            <Icon className={small ? 'size-6' : 'size-7 sm:size-8'} />
        </span>
    );
}

/** Zustand als Farbe, Symbol und Text */
export function PortalStatus({
    as: Tag = 'p',
    icon: Icon,
    color,
    children,
}: {
    /** `span` innerhalb eines Knopfs */
    as?: 'p' | 'span';
    icon: LucideIcon;
    color: ValueColor;
    children: ReactNode;
}) {
    return (
        <Tag
            className={cn(
                'inline-flex w-fit items-center gap-2 rounded-full px-3 py-1.5 font-semibold',
                VALUE_COLOR_CLASSES[color].badge,
            )}
        >
            <Icon className="size-5 shrink-0" aria-hidden />
            {children}
        </Tag>
    );
}

export function PortalPanel({
    title,
    children,
    className,
}: {
    title: string;
    children: ReactNode;
    className?: string;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className={cn(
                'flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6',
                className,
            )}
        >
            <h2 id={id} className="font-title text-xl font-bold">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** Karte der Übersicht: Die ganze Fläche führt zur Seite, der Link ist der Titel (ein Ziel für Vorleseprogramme). */
export function PortalCard({
    href,
    icon,
    color,
    title,
    action,
    children,
}: {
    href: string;
    icon: LucideIcon;
    color: ValueColor;
    title: string;
    action: string;
    children: ReactNode;
}) {
    const { path } = useParentPreview();

    return (
        <li className="relative flex min-w-0 items-center gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card hover:bg-muted/50">
            <PortalIcon icon={icon} color={color} />
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <h2 className="font-title text-xl font-bold">{title}</h2>
                <div className="wrap-anywhere">{children}</div>
                <Link
                    href={path(href)}
                    className={cn(
                        'mt-1 inline-flex w-fit items-center gap-2 font-semibold text-primary-mark after:absolute after:inset-0 after:rounded-xl hover:underline',
                        FOCUS_RING,
                    )}
                >
                    {action}
                    <ArrowRight className="size-5 shrink-0" aria-hidden />
                </Link>
            </div>
        </li>
    );
}

/** Hinweis mit Symbol, ohne Alarm */
export function PortalNote({
    icon: Icon = Info,
    caution = false,
    children,
}: {
    icon?: LucideIcon;
    /** hervorgehoben, z. B. «keine AHV-Nummern per E-Mail» */
    caution?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex items-start gap-3 rounded-xl p-4 text-foreground',
                caution
                    ? 'border border-warning bg-warning-soft'
                    : 'bg-info-soft',
            )}
        >
            <Icon
                className={cn(
                    'mt-0.5 size-5 shrink-0',
                    caution ? 'text-warning' : 'text-info',
                )}
                aria-hidden
            />
            <div className="min-w-0">{children}</div>
        </div>
    );
}

/** Klassenlehrperson mit E-Mail-Adresse; ohne Angaben (Anmeldung ohne Brief) nichts. */
export function TeacherContact({
    teachers,
}: {
    teachers: PortalTeacher[] | null;
}) {
    const { t } = useParentText();
    if (!teachers || teachers.length === 0) {
        return null;
    }

    return (
        <PortalPanel title={t('Fragen? Schreiben Sie der Klassenlehrperson')}>
            <ul className="flex flex-col gap-3">
                {teachers.map((teacher) => (
                    <li
                        key={teacher.email}
                        className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2"
                    >
                        <span className="font-semibold">{teacher.name}</span>
                        <a
                            href={`mailto:${teacher.email}`}
                            className={cn(
                                'inline-flex min-h-11 min-w-0 items-center gap-2 font-medium text-primary-mark underline underline-offset-4',
                                FOCUS_RING,
                            )}
                        >
                            <Mail className="size-5 shrink-0" aria-hidden />
                            <span className="wrap-anywhere">
                                {teacher.email}
                            </span>
                        </a>
                    </li>
                ))}
            </ul>
        </PortalPanel>
    );
}

/** Grosse Hauptknöpfe des Portals (mindestens 48 Pixel hoch), auf dem Handy über die ganze Breite */
export const PORTAL_BUTTON = 'min-h-12 w-full px-6 text-base sm:w-auto';
