import { Head, Link } from '@inertiajs/react';
import { Card, ValueBadge, buttonClasses } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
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
import { ButtonRow } from '@/components/button-row';
import {
    GapRow,
    LetterDownloads,
    LetterGapsTable,
} from '@/components/letters-classic';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import TemplateBlocks from '@/components/template-preview';
import type { Block } from '@/components/template-preview';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';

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
        logo_placement: 'right' | 'full';
        /** Absenderzeile und Fusszeile des Briefpapiers (#641), sonst leer */
        line: string;
        footer: string[];
    };
    can_edit_template: boolean;
}) {
    const ready = isReady(letter.status);

    const classic = useStil() === 'klassisch';
    const customized =
        letter.customized && letter.status !== 'customized' ? (
            <ValueBadge color="sky">Text individuell bearbeitet</ValueBadge>
        ) : null;
    const recipients =
        letter.recipients !== ''
            ? `Geht an: ${letter.recipients}`
            : 'Ohne Angabe der Empfänger';
    const paper = (
        <div className="mx-auto flex max-w-[52rem] flex-col gap-6 border border-border bg-card p-5 text-card-foreground shadow-card sm:p-10">
            {sender.logo !== null && sender.logo_placement === 'full' ? (
                // Band über die ganze Seitenbreite: bis an den Rand des Blatts (#812)
                <img
                    src={sender.logo}
                    alt={`Logo ${sender.name}`}
                    className="-mx-5 -mt-5 max-h-40 w-[calc(100%+2.5rem)] max-w-none bg-white object-contain sm:-mx-10 sm:-mt-10 sm:w-[calc(100%+5rem)]"
                />
            ) : null}
            <div className="flex min-h-6 items-end justify-between gap-4 border-b border-border pb-3 empty:hidden">
                {sender.logo === null ? (
                    <span className="text-sm text-muted-foreground">
                        {sender.name}
                    </span>
                ) : null}
                {ready ? null : (
                    <strong className="text-sm text-destructive-foreground">
                        ENTWURF
                    </strong>
                )}
                {sender.logo !== null && sender.logo_placement === 'right' ? (
                    <img
                        src={sender.logo}
                        alt={`Logo ${sender.name}`}
                        className="ml-auto max-h-14 max-w-60 rounded-sm bg-white object-contain"
                    />
                ) : null}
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
    );

    return (
        <AdminLayout>
            <Head title={letter.label} />
            <PictureHero
                eyebrow={round.name}
                title={classic ? letter.label : 'Korrespondenzvorlagen'}
                {...(classic
                    ? {
                          back: {
                              href: `/verwaltung/briefe?einschulung=${round.id}`,
                              label: 'Korrespondenzvorlagen',
                          },
                          badges: (
                              <>
                                  <LetterStatusBadge status={letter.status} />
                                  {customized}
                              </>
                          ),
                      }
                    : {})}
                picture="letters"
                tools={
                    <LetterYearMenu
                        url={`/verwaltung/briefe/${letter.key}`}
                        rounds={rounds}
                        round={round}
                    />
                }
            />
            {classic ? (
                <>
                    <PageSection
                        number={1}
                        title="Offene Punkte"
                        panel={false}
                        description={<p>{recipients}</p>}
                    >
                        <LetterGapsTable
                            title={
                                ready &&
                                letter.open.length === 0 &&
                                gaps.length === 0
                                    ? 'Keine offenen Punkte'
                                    : 'Vor dem Versand erledigen'
                            }
                            gaps={gaps}
                            detailLabel="Hinweis"
                            detail={(gap) => gap.hint}
                            empty="Alle Angaben sind vorhanden. Lesen Sie den Brief vor dem Versand nochmals durch."
                        >
                            {letter.open.length > 0 || canEdit
                                ? [
                                      <GapRow
                                          key="vorlagentext"
                                          title="Vorlagentext"
                                          open={
                                              letter.open.length > 0 ? (
                                                  <ul className="list-disc pl-5">
                                                      {letter.open.map(
                                                          (point, index) => (
                                                              <li key={index}>
                                                                  {point ||
                                                                      'Offene Textstelle ohne Beschreibung'}
                                                              </li>
                                                          ),
                                                      )}
                                                  </ul>
                                              ) : (
                                                  'Keine offenen Textstellen'
                                              )
                                          }
                                          detail={
                                              canEdit
                                                  ? ''
                                                  : 'Den Text der Vorlage bearbeitet die Administration.'
                                          }
                                          action={
                                              canEdit
                                                  ? {
                                                        href: `/admin/mail/dokumente/${letter.key}`,
                                                        label: 'Vorlage bearbeiten',
                                                    }
                                                  : null
                                          }
                                      />,
                                  ]
                                : []}
                        </LetterGapsTable>
                    </PageSection>
                    <PageSection
                        number={2}
                        title="Vorschau des Dokuments"
                        columns={1}
                        description={
                            <p>
                                Registry speichert und versendet den Brief
                                nicht.
                            </p>
                        }
                    >
                        <ButtonRow className="ml-auto">
                            <LetterDownloads
                                roundId={round.id}
                                letter={letter}
                            />
                        </ButtonRow>
                        {paper}
                    </PageSection>
                </>
            ) : (
                <>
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
                                    {recipients}
                                </p>
                            </div>
                            <LetterStatusBadge status={letter.status} />
                            {customized}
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
                            {paper}
                        </section>
                        <Card className="order-1 flex flex-col gap-0 p-4 sm:p-6 lg:sticky lg:top-20 lg:order-2">
                            <h2 className="pb-4 font-title text-2xl font-bold">
                                Offene Punkte
                            </h2>
                            {ready ? (
                                <Point
                                    icon={CircleCheck}
                                    title="Keine offenen Punkte"
                                >
                                    <p className="text-sm">
                                        Alle Angaben sind vorhanden. Lesen Sie
                                        den Brief vor dem Versand nochmals
                                        durch.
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
                                            <Pencil
                                                className="size-4"
                                                aria-hidden
                                            />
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
                                    ready
                                        ? 'Herunterladen'
                                        : 'Entwurf herunterladen'
                                }
                            >
                                <p className="text-sm text-muted-foreground">
                                    Registry speichert und versendet den Brief
                                    nicht.
                                </p>
                                <div className="mt-1 flex flex-wrap gap-2">
                                    {(['docx', 'pdf'] as const).map(
                                        (format) => (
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
                                                <Download
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                                {format === 'docx'
                                                    ? 'Word (DOCX)'
                                                    : 'PDF'}
                                            </a>
                                        ),
                                    )}
                                </div>
                            </Point>
                        </Card>
                    </div>
                </>
            )}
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
