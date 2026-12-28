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
import { dateParts, longDate, nextStep, upcoming } from '@/lib/parent-portal';
import type {
    NextStep,
    OverviewSections,
    PortalAppointment,
    PortalHeader,
    PortalTeacher,
} from '@/lib/parent-portal';
import { formatDate } from '@/types/shared';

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
    dates: {
        label: string;
        from: string;
        to: string | null;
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
    dates,
    session,
}: Props) {
    const step = nextStep(sections, appointment);
    const name = portal.given_name;
    const coming = upcoming(dates, todayIso());
    const { details, booking, response, wishes } = sections;

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                eyebrow: person.first_name
                    ? `Guten Tag, ${person.first_name}`
                    : 'Guten Tag',
                title: `Übertritt von ${name}`,
                subtitle: `In die Sekundarstufe · ${portal.school_year}`,
            }}
        >
            <Head title="Übersicht – Zugang Übertritt" />
            <StepCard
                step={step}
                name={name}
                appointment={appointment}
                note={
                    step === 'details' && otherPerson
                        ? otherPerson.recorded
                            ? 'Eine zweite erziehungsberechtigte Person ist erfasst.'
                            : 'Eine zweite erziehungsberechtigte Person ist nicht erfasst.'
                        : null
                }
            />
            {preliminaryTalk ? (
                <PortalNote icon={CalendarDays}>
                    <p>
                        <span className="font-semibold">
                            Standortgespräch zum Übertritt:
                        </span>{' '}
                        {longDate(preliminaryTalk)}. Zeit und Ort erfahren Sie
                        von der Klassenlehrperson.
                    </p>
                </PortalNote>
            ) : null}
            <ul className="grid gap-4 lg:grid-cols-2">
                {step !== 'details' ? (
                    <PortalCard
                        href="/eltern/angaben"
                        icon={User}
                        color="teal"
                        title="Angaben"
                        action="Angaben ansehen"
                    >
                        {details.open_reports > 0
                            ? 'Ihre Korrektur ist eingegangen. Die Schule prüft sie.'
                            : `Von Ihnen bestätigt am ${formatDate(details.confirmed_on)}.`}
                    </PortalCard>
                ) : null}
                <PortalCard
                    href="/eltern/termin"
                    icon={CalendarDays}
                    color="sky"
                    title="Gesprächstermin"
                    action={
                        appointment === null &&
                        !booking.waived &&
                        booking.free_slots > 0
                            ? 'Termin auswählen'
                            : 'Termin ansehen'
                    }
                >
                    {appointment ? (
                        <>
                            {longDate(appointment.date)}, {appointment.time} Uhr
                            {appointment.place ? (
                                <span className="block text-muted-foreground">
                                    {appointment.place}
                                </span>
                            ) : null}
                        </>
                    ) : booking.waived ? (
                        'Sie verzichten auf einen Termin.'
                    ) : booking.free_slots > 0 ? (
                        'Sie können einen Termin auswählen.'
                    ) : (
                        'Noch kein Termin festgelegt.'
                    )}
                </PortalCard>
                {response ? (
                    <PortalCard
                        href="/eltern/rueckmeldung"
                        icon={MessageCircleMore}
                        color="violet"
                        title="Rückmeldung"
                        action={
                            !response.editable
                                ? 'Rückmeldung ansehen'
                                : response.given
                                  ? 'Rückmeldung ansehen oder ändern'
                                  : 'Rückmeldung geben'
                        }
                    >
                        {response.given
                            ? 'Sie haben eine Rückmeldung gegeben.'
                            : response.editable
                              ? 'Sie haben noch keine Rückmeldung gegeben.'
                              : 'Es ist keine Rückmeldung mehr nötig.'}
                    </PortalCard>
                ) : null}
                {wishes ? (
                    <PortalCard
                        href="/eltern/gesuch"
                        icon={ClipboardPenLine}
                        color="amber"
                        title="Einteilungsgesuch"
                        action={
                            wishes.open
                                ? 'Gesuch stellen oder ändern'
                                : 'Gesuch ansehen'
                        }
                    >
                        {wishes.count > 0
                            ? wishes.count === 1
                                ? 'Ihr Gesuch ist eingegangen.'
                                : `Ihre ${wishes.count} Gesuche sind eingegangen.`
                            : wishes.open
                              ? 'Freiwillig: Wünsche zur Einteilung in der Sekundarschule.'
                              : 'Zurzeit ist kein Gesuch möglich.'}
                    </PortalCard>
                ) : null}
            </ul>
            {provisional ? (
                <PortalPanel title="Provisorische Zuteilung">
                    <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-lg">
                        <dt className="text-muted-foreground">Abteilung</dt>
                        <dd className="font-semibold">
                            {provisional.division || '–'}
                        </dd>
                        <dt className="text-muted-foreground">Stufen</dt>
                        <dd className="font-semibold">
                            {provisional.levels || '–'}
                        </dd>
                    </dl>
                    <PortalNote>
                        <p>
                            Das ist die Einschätzung der Klassenlehrperson vor
                            dem Gespräch. Sie kann sich noch ändern. Massgebend
                            ist der Zuteilungsentscheid nach dem Gespräch.
                        </p>
                    </PortalNote>
                </PortalPanel>
            ) : null}
            {coming.length > 0 ? (
                <PortalPanel title="Wichtige Termine">
                    <ul className="flex flex-col gap-4">
                        {coming.map((date) => (
                            <li
                                key={date.label}
                                className="flex items-start gap-4"
                            >
                                <DateSheet date={date.from} />
                                <div className="min-w-0 pt-1">
                                    <h3 className="text-lg font-semibold">
                                        {date.label}
                                        <span className="sr-only">
                                            {' '}
                                            {longDate(date.from)}
                                        </span>
                                    </h3>
                                    {date.to !== null &&
                                    date.to !== date.from ? (
                                        <p>
                                            {formatDate(date.from)} bis{' '}
                                            {formatDate(date.to)}
                                        </p>
                                    ) : null}
                                    {date.note ? (
                                        <p className="text-muted-foreground">
                                            {date.note}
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
        title: 'Angaben prüfen',
        href: '/eltern/angaben',
        action: 'Angaben prüfen',
    },
    'choose-date': {
        icon: CalendarDays,
        title: 'Termin auswählen',
        href: '/eltern/termin',
        action: 'Termin auswählen',
    },
    response: {
        icon: MessageCircleMore,
        title: 'Rückmeldung geben',
        href: '/eltern/rueckmeldung',
        action: 'Rückmeldung geben',
    },
    'view-date': {
        icon: CalendarCheck,
        title: 'Ihr Gesprächstermin',
        href: '/eltern/termin',
        action: 'Termin ansehen',
    },
};

function stepText(
    step: NextStep,
    name: string,
    appointment: PortalAppointment | null,
): string {
    const at = appointment
        ? `${longDate(appointment.date)}, ${appointment.time} Uhr`
        : null;

    switch (step) {
        case 'details':
            return `Bitte prüfen Sie die Angaben zu ${name} und zu Ihnen.`;
        case 'choose-date':
            return 'Die Klassenlehrperson hat Termine für das Gespräch freigegeben.';
        case 'response':
            return at
                ? `Sagen Sie der Klassenlehrperson vor dem Gespräch, wie Sie zur voraussichtlichen Zuteilung stehen. Möglich bis ${at}.`
                : 'Sagen Sie der Klassenlehrperson vor dem Gespräch, wie Sie zur voraussichtlichen Zuteilung stehen.';
        case 'view-date':
            return `${at}${appointment?.place ? `, ${appointment.place}` : ''}`;
        case 'done':
            return 'Schauen Sie später wieder vorbei.';
    }
}

/** Hervorgehobene Karte: immer genau ein Schritt, auch wenn mehrere offen sind. */
function StepCard({
    step,
    name,
    appointment,
    note,
}: {
    step: NextStep;
    name: string;
    appointment: PortalAppointment | null;
    note: string | null;
}) {
    const info = step === 'done' ? null : STEPS[step];
    const Icon = info?.icon ?? CircleCheck;

    return (
        <section
            aria-labelledby="naechster-schritt"
            data-step={step}
            className="flex flex-col gap-4 rounded-xl border border-success/30 bg-success-soft p-4 text-foreground sm:p-6 lg:flex-row lg:items-center lg:gap-8"
        >
            <div className="flex min-w-0 flex-1 items-start gap-4 sm:gap-6">
                <Icon
                    className="size-12 shrink-0 text-success sm:size-16"
                    strokeWidth={1.75}
                    aria-hidden
                />
                <div className="flex min-w-0 flex-col gap-1">
                    <h2 id="naechster-schritt" className="flex flex-col gap-1">
                        <span className="text-sm font-bold tracking-wide text-success uppercase">
                            Ihr nächster Schritt
                        </span>
                        <span className="font-title text-2xl leading-tight font-bold sm:text-3xl">
                            {info?.title ?? 'Aktuell ist nichts zu erledigen'}
                        </span>
                    </h2>
                    <p className="text-lg">
                        {stepText(step, name, appointment)}
                    </p>
                    {note ? <p>{note}</p> : null}
                </div>
            </div>
            {info ? (
                <Link
                    href={info.href}
                    className={buttonClasses({
                        size: 'lg',
                        className: cn(PORTAL_BUTTON, 'shrink-0 text-lg'),
                    })}
                >
                    {info.action}
                    <ArrowRight className="size-5" aria-hidden />
                </Link>
            ) : null}
        </section>
    );
}

/** Kalenderblatt, nur zum Ansehen: Das Datum steht für Vorleseprogramme beim Titel. */
function DateSheet({ date }: { date: string }) {
    const { day, month, year } = dateParts(date);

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
