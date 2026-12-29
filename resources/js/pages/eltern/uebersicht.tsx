import { Head, Link } from '@inertiajs/react';
import { buttonClasses, cn, todayIso, VALUE_COLOR_CLASSES } from '@eduksx/ui';
import {
    ArrowRight,
    CalendarCheck,
    CalendarDays,
    CircleCheck,
    ClipboardCheck,
    ClipboardPenLine,
    MessageCircleMore,
    User,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import {
    PORTAL_BUTTON,
    PortalCard,
    PortalNote,
    PortalPanel,
    TeacherContact,
} from '@/components/parent-portal';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { useParentPreview } from '@/lib/parent-preview';
import { dateParts, longDate, nextStep, upcoming } from '@/lib/parent-portal';
import type {
    NextStep,
    OverviewSections,
    PortalAppointment,
    PortalHeader,
    PortalTeacher,
} from '@/lib/parent-portal';
import { formatDate } from '@/types/shared';
import { msg, useParentText } from '@/lib/parent-language';
import type { ParentTexts } from '@/lib/parent-language';

type Props = {
    portal: PortalHeader;
    /** null bei der Anmeldung ohne Brief (#745), wie die Rückmeldung */
    teachers: PortalTeacher[] | null;
    person: { first_name: string | null };
    other_person: { recorded: boolean } | null;
    appointment: PortalAppointment | null;
    /** Standortgespräch: nur das Datum, nur mit Freigabe der Klassenlehrperson (#744) */
    preliminary_talk: string | null;
    /** provisorische Zuteilung, nur mit Freigabe der Schule und der KLP (#294) */
    provisional: { division: string; levels: string } | null;
    sections: OverviewSections;
    /** nur informationsberechtigt: nur lesen (#877) */
    read_only: boolean;
    dates: {
        label: string;
        from: string;
        to: string | null;
        /** von der Schule eingetragen, wird nie übersetzt */
        place: string | null;
        note: string | null;
    }[];
    session: ParentSessionTime;
};

/**
 * Übersicht des Elternzugangs (#838, U120): Kopf mit Vornamen und Schuljahr, darunter immer genau ein nächster Schritt, dann
 * der Stand der Bereiche, wichtige Termine und der Kontakt. Nur Angaben aus der Allowlist des Servers (Auflage 737); von
 * der anderen erziehungsberechtigten Person nur «erfasst ja/nein» (Auflage 738).
 */
export default function ParentOverview({
    portal,
    teachers,
    person,
    other_person: otherPerson,
    appointment,
    preliminary_talk: preliminaryTalk,
    provisional,
    sections,
    read_only: readOnly,
    dates,
    session,
}: Props) {
    const { locale, t, ts, tx } = useParentText();
    const step = nextStep(sections, appointment, readOnly);
    const name = portal.given_name;
    const coming = upcoming(dates, todayIso());
    const { details, booking, response, wishes } = sections;

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                eyebrow: person.first_name
                    ? t('Guten Tag, {0}', person.first_name)
                    : t('Guten Tag'),
                title: t('Übertritt von {0}', name),
                subtitle: t(
                    'In die Sekundarstufe · {0}',
                    ts(portal.school_year),
                ),
            }}
        >
            <Head title={t('Übersicht – Zugang Übertritt')} />
            <StepCard
                step={step}
                name={name}
                appointment={appointment}
                readOnly={readOnly}
                note={
                    step === 'details' && otherPerson
                        ? otherPerson.recorded
                            ? t(
                                  'Eine zweite erziehungsberechtigte Person ist erfasst.',
                              )
                            : t(
                                  'Eine zweite erziehungsberechtigte Person ist nicht erfasst.',
                              )
                        : null
                }
            />
            {preliminaryTalk ? (
                <PortalNote icon={CalendarDays}>
                    <p>
                        {tx(
                            '{0} {1}. Zeit und Ort erfahren Sie von der Klassenlehrperson.',
                            <span className="font-semibold">
                                {t('Standortgespräch zum Übertritt:')}
                            </span>,
                            longDate(preliminaryTalk, locale),
                        )}
                    </p>
                </PortalNote>
            ) : null}
            <ul className="grid gap-4 lg:grid-cols-2">
                {step !== 'details' ? (
                    <PortalCard
                        href="/eltern/angaben"
                        icon={User}
                        color="teal"
                        title={t('Angaben')}
                        action={t('Angaben ansehen')}
                    >
                        {readOnly
                            ? t('Alle erfassten Angaben im Überblick.')
                            : details.open_reports > 0
                              ? t(
                                    'Ihre Korrektur ist eingegangen. Die Schule prüft sie.',
                                )
                              : t(
                                    'Von Ihnen bestätigt am {0}.',
                                    formatDate(details.confirmed_on),
                                )}
                    </PortalCard>
                ) : null}
                {booking ? (
                    <PortalCard
                        href="/eltern/termin"
                        icon={CalendarDays}
                        color="sky"
                        title={t('Gesprächstermin')}
                        action={
                            appointment === null &&
                            !booking.waived &&
                            booking.free_slots > 0
                                ? t('Termin auswählen')
                                : t('Termin ansehen')
                        }
                    >
                        {appointment ? (
                            <>
                                {t(
                                    '{0}, {1} Uhr',
                                    longDate(appointment.date, locale),
                                    appointment.time,
                                )}
                                {appointment.place ? (
                                    <span className="block text-muted-foreground">
                                        {appointment.place}
                                    </span>
                                ) : null}
                            </>
                        ) : booking.waived ? (
                            t('Sie verzichten auf einen Termin.')
                        ) : booking.free_slots > 0 ? (
                            t('Sie können einen Termin auswählen.')
                        ) : (
                            t('Noch kein Termin festgelegt.')
                        )}
                    </PortalCard>
                ) : null}
                {response ? (
                    <PortalCard
                        href="/eltern/rueckmeldung"
                        icon={MessageCircleMore}
                        color="violet"
                        title={t('Rückmeldung')}
                        action={
                            !response.editable
                                ? t('Rückmeldung ansehen')
                                : response.given
                                  ? t('Rückmeldung ansehen oder ändern')
                                  : t('Rückmeldung geben')
                        }
                    >
                        {response.given
                            ? t('Sie haben eine Rückmeldung gegeben.')
                            : response.editable
                              ? t('Sie haben noch keine Rückmeldung gegeben.')
                              : t('Es ist keine Rückmeldung mehr nötig.')}
                    </PortalCard>
                ) : null}
                {wishes ? (
                    <PortalCard
                        href="/eltern/gesuch"
                        icon={ClipboardPenLine}
                        color="amber"
                        title={t('Einteilungsgesuch')}
                        action={
                            wishes.open
                                ? t('Gesuch stellen oder ändern')
                                : t('Gesuch ansehen')
                        }
                    >
                        {wishes.count > 0
                            ? wishes.count === 1
                                ? t('Ihr Gesuch ist eingegangen.')
                                : t(
                                      'Ihre {0} Gesuche sind eingegangen.',
                                      wishes.count,
                                  )
                            : wishes.open
                              ? t(
                                    'Freiwillig: Wünsche zur Einteilung in der Sekundarschule.',
                                )
                              : t('Zurzeit ist kein Gesuch möglich.')}
                    </PortalCard>
                ) : null}
            </ul>
            {provisional ? (
                <PortalPanel title={t('Provisorische Zuteilung')}>
                    <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-lg">
                        <dt className="text-muted-foreground">
                            {t('Abteilung')}
                        </dt>
                        <dd className="font-semibold">
                            {provisional.division || '–'}
                        </dd>
                        <dt className="text-muted-foreground">{t('Stufen')}</dt>
                        <dd className="font-semibold">
                            {provisional.levels || '–'}
                        </dd>
                    </dl>
                    <PortalNote>
                        <p>
                            {t(
                                'Das ist die Einschätzung der Klassenlehrperson vor dem Gespräch. Sie kann sich noch ändern. Massgebend ist der Zuteilungsentscheid nach dem Gespräch.',
                            )}
                        </p>
                    </PortalNote>
                </PortalPanel>
            ) : null}
            {coming.length > 0 ? (
                <PortalPanel title={t('Wichtige Termine')}>
                    <ul className="flex flex-col gap-4">
                        {coming.map((date) => (
                            <li
                                key={date.label}
                                className="flex items-start gap-4"
                            >
                                <DateSheet date={date.from} />
                                <div className="min-w-0 pt-1">
                                    <h3 className="text-lg font-semibold">
                                        {ts(date.label)}
                                        <span className="sr-only">
                                            {' '}
                                            {longDate(date.from, locale)}
                                        </span>
                                    </h3>
                                    {date.to !== null &&
                                    date.to !== date.from ? (
                                        <p>
                                            {t(
                                                '{0} bis {1}',
                                                formatDate(date.from),
                                                formatDate(date.to),
                                            )}
                                        </p>
                                    ) : null}
                                    {date.place ? (
                                        <p className="text-muted-foreground">
                                            {date.place}
                                        </p>
                                    ) : null}
                                    {date.note ? (
                                        <p className="text-muted-foreground">
                                            {ts(date.note)}
                                        </p>
                                    ) : null}
                                </div>
                            </li>
                        ))}
                    </ul>
                </PortalPanel>
            ) : null}
            <TeacherContact teachers={teachers} />
        </ParentLayout>
    );
}

const STEPS: Record<
    Exclude<NextStep, 'done'>,
    { icon: LucideIcon; title: string; href: string; action: string }
> = {
    details: {
        icon: ClipboardCheck,
        title: msg('Angaben prüfen'),
        href: '/eltern/angaben',
        action: msg('Angaben prüfen'),
    },
    'choose-date': {
        icon: CalendarDays,
        title: msg('Termin auswählen'),
        href: '/eltern/termin',
        action: msg('Termin auswählen'),
    },
    response: {
        icon: MessageCircleMore,
        title: msg('Rückmeldung geben'),
        href: '/eltern/rueckmeldung',
        action: msg('Rückmeldung geben'),
    },
    'view-date': {
        icon: CalendarCheck,
        title: msg('Ihr Gesprächstermin'),
        href: '/eltern/termin',
        action: msg('Termin ansehen'),
    },
};

function stepText(
    { t, locale }: ParentTexts,
    step: NextStep,
    name: string,
    appointment: PortalAppointment | null,
): string {
    const at = appointment
        ? t(
              '{0}, {1} Uhr',
              longDate(appointment.date, locale),
              appointment.time,
          )
        : null;

    switch (step) {
        case 'details':
            return t('Bitte prüfen Sie die Angaben zu {0} und zu Ihnen.', name);
        case 'choose-date':
            return t(
                'Die Klassenlehrperson hat Termine für das Gespräch freigegeben.',
            );
        case 'response':
            return at
                ? t(
                      'Sagen Sie der Klassenlehrperson vor dem Gespräch, wie Sie zur voraussichtlichen Zuteilung stehen. Möglich bis {0}.',
                      at,
                  )
                : t(
                      'Sagen Sie der Klassenlehrperson vor dem Gespräch, wie Sie zur voraussichtlichen Zuteilung stehen.',
                  );
        case 'view-date':
            return `${at}${appointment?.place ? `, ${appointment.place}` : ''}`;
        case 'done':
            return t('Schauen Sie später wieder vorbei.');
    }
}

/** Hervorgehobene Karte: immer genau ein Schritt, auch wenn mehrere offen sind. */
function StepCard({
    step,
    name,
    appointment,
    note,
    readOnly,
}: {
    step: NextStep;
    name: string;
    appointment: PortalAppointment | null;
    note: string | null;
    readOnly: boolean;
}) {
    const texts = useParentText();
    const { path } = useParentPreview();
    const { t } = texts;
    const info = step === 'done' ? null : STEPS[step];
    const Icon = info?.icon ?? CircleCheck;

    return (
        <section
            aria-labelledby="naechster-schritt"
            data-step={step}
            className="flex flex-col gap-4 rounded-xl border border-primary/30 bg-accent p-4 text-foreground sm:p-6 lg:flex-row lg:items-center lg:gap-8"
        >
            <div className="flex min-w-0 flex-1 items-start gap-4 sm:gap-6">
                <Icon
                    className="size-12 shrink-0 text-accent-foreground sm:size-16"
                    strokeWidth={1.75}
                    aria-hidden
                />
                <div className="flex min-w-0 flex-col gap-1">
                    <h2 id="naechster-schritt" className="flex flex-col gap-1">
                        <span className="text-sm font-bold tracking-wide text-accent-foreground uppercase">
                            {t('Ihr nächster Schritt')}
                        </span>
                        <span className="font-title text-2xl leading-tight font-bold sm:text-3xl">
                            {t(
                                info?.title ??
                                    'Aktuell ist nichts zu erledigen',
                            )}
                        </span>
                    </h2>
                    <p className="text-lg">
                        {readOnly
                            ? t(
                                  'Sie sind informationsberechtigt: Hier sehen Sie den Stand des Übertritts. Melden und Termine wählen können nur Erziehungsberechtigte.',
                              )
                            : stepText(texts, step, name, appointment)}
                    </p>
                    {note ? <p>{note}</p> : null}
                </div>
            </div>
            {info ? (
                <Link
                    href={path(info.href)}
                    className={buttonClasses({
                        size: 'lg',
                        className: cn(PORTAL_BUTTON, 'shrink-0 text-lg'),
                    })}
                >
                    {t(info.action)}
                    <ArrowRight className="size-5" aria-hidden />
                </Link>
            ) : null}
        </section>
    );
}

/** Kalenderblatt, nur zum Ansehen: Das Datum steht für Vorleseprogramme beim Titel. */
function DateSheet({ date }: { date: string }) {
    const { locale } = useParentText();
    const { day, month, year } = dateParts(date, locale);

    return (
        <span
            aria-hidden
            className={cn(
                'flex w-20 shrink-0 flex-col items-center rounded-xl py-2 leading-tight font-semibold',
                VALUE_COLOR_CLASSES.amber.badge,
            )}
        >
            <span className="text-3xl font-bold">{day}</span>
            <span className="uppercase">{month}</span>
            <span>{year}</span>
        </span>
    );
}
