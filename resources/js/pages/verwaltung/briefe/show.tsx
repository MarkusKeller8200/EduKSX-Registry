import { Head, Link } from '@inertiajs/react';
import { Card, ValueBadge, buttonClasses, todayIso } from '@eduksx/ui';
import {
    ArrowLeft,
    CalendarDays,
    CircleCheck,
    Download,
    FileText,
    Pencil,
    School,
    UserRound,
    Wrench,
} from '@eduksx/ui/lucide';
import type { ComponentType, ReactNode } from 'react';
import {
    type LetterGap,
    LetterIcon,
    type LetterRound,
    type LetterStatus,
    LetterStatusBadge,
    LetterYearMenu,
    isReady,
    letterFile,
} from '@/components/letter-parts';
import { PictureHero } from '@/components/picture-hero';
import TemplateBlocks from '@/components/template-preview';
import type { Block } from '@/components/template-preview';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { lettersImage } from '@/lib/season-image';

const GAP_ICONS: Record<string, ComponentType<{ className?: string }>> = {
    administration: UserRound,
    technology: Wrench,
    schedule: CalendarDays,
    holidays: CalendarDays,
    school: School,
};

/**
 * Übertritt › Korrespondenzvorlagen › Prüfen (#639): links das Dokument mit den Angaben der Einschulung, rechts die
 * offenen Punkte mit dem Weg zur zuständigen Seite. Was fehlt, ist im Dokument gekennzeichnet.
 */
export default function LetterShow({
    rounds,
    round,
    letter,
    gaps,
    blocks,
    sender,
    can_edit_template: canEdit,
}: {
    rounds: LetterRound[];
    round: LetterRound;
    letter: {
        key: string;
        label: string;
        recipients: string;
        status: LetterStatus;
        /** Text von der Administration geändert */
        customized: boolean;
        /** Textstellen «[OFFEN: …]» der Vorlage */
        open: string[];
    };
    gaps: LetterGap[];
    blocks: Block[];
    /** Kopf des Dokuments: Logo, sonst der Name der Schule */
    sender: {
        name: string;
        logo: string | null;
        /** Absenderzeile und Fusszeile des Briefpapiers (#641), sonst leer */
        line: string;
        footer: string[];
    };
    can_edit_template: boolean;
}) {
    const ready = isReady(letter.status);

    return (
        <AdminLayout>
            <Head title={letter.label} />
            <PictureHero
                size="low"
                eyebrow={round.name}
                title="Korrespondenzvorlagen"
                image={lettersImage(todayIso())}
                tools={
                    <LetterYearMenu
                        url={`/verwaltung/briefe/${letter.key}`}
                        rounds={rounds}
                        round={round}
                    />
                }
            />
            <div className="flex flex-col gap-3">
                <TextLink
                    href={`/verwaltung/briefe?einschulung=${round.id}`}
                    className="gap-1 no-underline hover:underline"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Alle Vorlagen
                </TextLink>
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <LetterIcon letterKey={letter.key} />
                    <div className="min-w-0">
                        <h2 className="font-title text-2xl font-bold wrap-anywhere hyphens-auto sm:text-3xl">
                            {letter.label}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {letter.recipients !== ''
                                ? `Geht an: ${letter.recipients}`
                                : 'Ohne Angabe der Empfänger'}
                        </p>
                    </div>
                    <LetterStatusBadge status={letter.status} />
                    {letter.customized && letter.status !== 'customized' ? (
                        <ValueBadge color="sky">
                            Text individuell bearbeitet
                        </ValueBadge>
                    ) : null}
                </div>
            </div>
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(20rem,2fr)]">
                <section
                    aria-labelledby="vorschau"
                    className="order-2 min-w-0 rounded-xl border border-border bg-muted p-3 sm:p-6 lg:order-1"
                >
                    <h2 id="vorschau" className="sr-only">
                        Vorschau des Dokuments
                    </h2>
                    <div className="mx-auto flex max-w-[52rem] flex-col gap-6 border border-border bg-card p-5 text-card-foreground shadow-card sm:p-10">
                        <div className="flex items-center justify-between gap-4 border-b border-border pb-3">
                            {sender.logo !== null ? (
                                <img
                                    src={sender.logo}
                                    alt={`Logo ${sender.name}`}
                                    className="max-h-11 max-w-60 object-contain"
                                />
                            ) : (
                                <span className="text-sm text-muted-foreground">
                                    {sender.name}
                                </span>
                            )}
                            {ready ? null : (
                                <strong className="text-sm text-destructive-foreground">
                                    ENTWURF
                                </strong>
                            )}
                        </div>
                        {sender.line !== '' ? (
                            <p className="-mt-4 text-xs text-muted-foreground">
                                {sender.line}
                            </p>
                        ) : null}
                        <TemplateBlocks blocks={blocks} />
                        {sender.footer.length > 0 ? (
                            <p className="border-t border-border pt-3 text-xs whitespace-pre-line text-muted-foreground">
                                {sender.footer.join('\n')}
                            </p>
                        ) : null}
                    </div>
                </section>
                <Card className="order-1 flex flex-col gap-0 p-4 sm:p-6 lg:sticky lg:top-20 lg:order-2">
                    <h2 className="pb-4 font-title text-2xl font-bold">
                        Offene Punkte
                    </h2>
                    {ready ? (
                        <Point icon={CircleCheck} title="Keine offenen Punkte">
                            <p className="text-sm">
                                Alle Angaben sind vorhanden. Lesen Sie den Brief
                                vor dem Versand nochmals durch.
                            </p>
                        </Point>
                    ) : null}
                    {gaps.map((gap) => (
                        <Point
                            key={gap.source}
                            icon={GAP_ICONS[gap.source] ?? FileText}
                            title={gap.title}
                        >
                            <p className="text-sm wrap-anywhere">
                                Es fehlt: {gap.items.join(', ')}.
                            </p>
                            {gap.hint !== '' ? (
                                <p className="text-sm text-muted-foreground">
                                    {gap.hint}
                                </p>
                            ) : null}
                            {gap.url !== null ? (
                                <TextLink href={gap.url}>
                                    {gap.action}
                                    <span className="sr-only">
                                        : {gap.title}
                                    </span>
                                </TextLink>
                            ) : null}
                        </Point>
                    ))}
                    {letter.open.length > 0 || canEdit ? (
                        <Point icon={FileText} title="Vorlagentext">
                            {letter.open.length > 0 ? (
                                <ul className="list-disc pl-5 text-sm wrap-anywhere">
                                    {letter.open.map((point, index) => (
                                        <li key={index}>
                                            {point ||
                                                'Offene Textstelle ohne Beschreibung'}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm">
                                    Keine offenen Textstellen.
                                </p>
                            )}
                            {canEdit ? (
                                <Link
                                    href={`/admin/mail/dokumente/${letter.key}`}
                                    className={buttonClasses({
                                        variant:
                                            letter.open.length > 0
                                                ? 'default'
                                                : 'outline',
                                        className: 'mt-1 w-fit',
                                    })}
                                >
                                    <Pencil className="size-4" aria-hidden />
                                    Vorlage bearbeiten
                                </Link>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Den Text der Vorlage bearbeitet die
                                    Administration.
                                </p>
                            )}
                        </Point>
                    ) : null}
                    <Point
                        icon={Download}
                        title={
                            ready ? 'Herunterladen' : 'Entwurf herunterladen'
                        }
                    >
                        <p className="text-sm text-muted-foreground">
                            Registry speichert und versendet den Brief nicht.
                        </p>
                        <div className="mt-1 flex flex-wrap gap-2">
                            {(['docx', 'pdf'] as const).map((format) => (
                                <a
                                    key={format}
                                    href={letterFile(
                                        round.id,
                                        letter.key,
                                        format,
                                    )}
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    <Download className="size-4" aria-hidden />
                                    {format === 'docx' ? 'Word (DOCX)' : 'PDF'}
                                </a>
                            ))}
                        </div>
                    </Point>
                </Card>
            </div>
        </AdminLayout>
    );
}

function Point({
    icon: Icon,
    title,
    children,
}: {
    icon: ComponentType<{ className?: string }>;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="flex items-start gap-4 border-t border-border py-4 last:pb-0">
            <span
                aria-hidden
                className="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-secondary text-secondary-foreground"
            >
                <Icon className="size-5" />
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <h3 className="text-lg font-semibold">{title}</h3>
                {children}
            </div>
        </section>
    );
}
