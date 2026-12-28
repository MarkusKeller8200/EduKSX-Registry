import { Head, Link } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { formatDate } from '@/types/shared';

type Props = {
    child: { given_name: string };
    person: { first_name: string | null };
    /** null bei der Anmeldung ohne Brief (#745), wie die Rückmeldung */
    other_person: { recorded: boolean } | null;
    appointment: { date: string; time: string; place: string | null } | null;
    /** Standortgespräch: nur das Datum, nur mit Freigabe der Klassenlehrperson (#744) */
    preliminary_talk: string | null;
    /** provisorische Zuteilung, nur mit Freigabe der Schule und der KLP (#294) */
    provisional: { division: string; levels: string } | null;
    sections: {
        details: { confirmed_on: string | null; open_reports: number };
        booking: { online: boolean; free_slots: number; waived: boolean };
        response: { given: boolean; editable: boolean } | null;
        /** null ohne Systemschalter (#746) */
        wishes: { count: number; open: boolean } | null;
    };
    dates: {
        label: string;
        from: string;
        to: string | null;
        note: string | null;
    }[];
    session: ParentSessionTime;
};

type Step = { text: string; href: string; label: string } | null;

/** Nächster Schritt: Angaben prüfen, Termin wählen, Rückmeldung geben – sonst nichts zu tun. */
function nextStep(
    sections: Props['sections'],
    appointment: Props['appointment'],
): Step {
    if (
        sections.details.confirmed_on === null &&
        sections.details.open_reports === 0
    ) {
        return {
            text: 'Bitte prüfen Sie die Angaben zu Ihrem Kind und zu Ihnen.',
            href: '/eltern/angaben',
            label: 'Angaben prüfen',
        };
    }
    if (
        appointment === null &&
        !sections.booking.waived &&
        sections.booking.free_slots > 0
    ) {
        return {
            text: 'Bitte wählen Sie einen Termin für das Gespräch.',
            href: '/eltern/termin',
            label: 'Termin wählen',
        };
    }
    if (sections.response?.editable && !sections.response.given) {
        return {
            text: 'Geben Sie der Klassenlehrperson vor dem Gespräch eine Rückmeldung.',
            href: '/eltern/rueckmeldung',
            label: 'Rückmeldung geben',
        };
    }

    return null;
}

/**
 * Übersicht des Elternzugangs (#224 E1b): Grundgerüst mit dem Vornamen des Kindes und Abschnitten für Angaben (E2),
 * Termin (E4) und Rückmeldung (E5). Nur Angaben aus der Allowlist des Servers (Auflage 737); von der anderen
 * erziehungsberechtigten Person nur «erfasst ja/nein» (Auflage 738).
 */
export default function ParentOverview({
    child,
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

    return (
        <ParentLayout signedIn session={session}>
            <Head title="Übersicht – Zugang Übertritt" />
            <PageBand
                title={`Übertritt von ${child.given_name}`}
                badges={<Badge variant="outline">Angemeldet</Badge>}
            >
                {person.first_name
                    ? `Guten Tag ${person.first_name}. `
                    : 'Guten Tag. '}
                Hier sehen Sie Angaben zum Übertritt in die Sekundarstufe.
            </PageBand>
            <Alert
                variant={step ? 'info' : 'success'}
                title="Nächster Schritt"
                action={
                    step ? (
                        <Link
                            href={step.href}
                            className="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
                        >
                            {step.label}
                        </Link>
                    ) : undefined
                }
            >
                {step ? step.text : 'Im Moment ist für Sie nichts zu tun.'}
            </Alert>
            <PageSection
                number={1}
                title="Angaben"
                columns={1}
                description={<p>Angaben zu Ihrem Kind und zu Ihnen prüfen.</p>}
            >
                <p>
                    {sections.details.confirmed_on
                        ? `Sie haben die Angaben am ${formatDate(sections.details.confirmed_on)} bestätigt.`
                        : 'Bitte prüfen Sie die Angaben.'}
                    {sections.details.open_reports > 0
                        ? ' Ihre Korrektur ist eingegangen; die Schule prüft sie.'
                        : ''}
                </p>
                <p>
                    <Link
                        href="/eltern/angaben"
                        className="font-medium underline underline-offset-4"
                    >
                        Angaben prüfen
                    </Link>
                </p>
                {otherPerson ? (
                    <p className="text-sm text-muted-foreground">
                        Zweite erziehungsberechtigte Person:{' '}
                        {otherPerson.recorded ? 'erfasst' : 'nicht erfasst'}
                    </p>
                ) : null}
            </PageSection>
            <PageSection
                number={2}
                title={preliminaryTalk ? 'Gespräche' : 'Gesprächstermin'}
                columns={1}
                description={
                    <p>
                        {preliminaryTalk
                            ? 'Termine der Gespräche mit der Klassenlehrperson.'
                            : 'Termin des Gesprächs mit der Klassenlehrperson.'}
                    </p>
                }
            >
                {preliminaryTalk ? (
                    <p>
                        <span className="font-medium">
                            Standortgespräch zum Übertritt:
                        </span>{' '}
                        {formatDate(preliminaryTalk)}. Zeit und Ort erfahren Sie
                        von der Klassenlehrperson.
                    </p>
                ) : null}
                {preliminaryTalk ? (
                    <h3 className="font-medium">Übertrittsgespräch</h3>
                ) : null}
                {appointment ? (
                    <p>
                        {formatDate(appointment.date)}, {appointment.time} Uhr
                        {appointment.place ? `, ${appointment.place}` : ''}
                    </p>
                ) : (
                    <p>
                        {sections.booking.waived
                            ? 'Sie verzichten auf einen Gesprächstermin.'
                            : sections.booking.free_slots > 0
                              ? 'Noch kein Termin. Bitte wählen Sie einen Termin.'
                              : 'Noch kein Termin festgelegt.'}
                    </p>
                )}
                <p>
                    <Link
                        href="/eltern/termin"
                        className="font-medium underline underline-offset-4"
                    >
                        {appointment ||
                        sections.booking.waived ||
                        sections.booking.free_slots === 0
                            ? 'Termin ansehen'
                            : 'Termin wählen'}
                    </Link>
                </p>
            </PageSection>
            {provisional ? (
                <PageSection
                    number={3}
                    title="Provisorische Zuteilung"
                    columns={1}
                    description={
                        <p>
                            Einschätzung der Klassenlehrperson vor dem Gespräch.
                        </p>
                    }
                >
                    <Alert variant="info" title="Provisorisch">
                        Massgebend ist der Zuteilungsentscheid nach dem
                        Gespräch. Die Einschätzung kann sich bis dahin ändern.
                    </Alert>
                    <dl className="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1">
                        <dt className="text-muted-foreground">Abteilung</dt>
                        <dd>{provisional.division || '–'}</dd>
                        <dt className="text-muted-foreground">Stufen</dt>
                        <dd>{provisional.levels || '–'}</dd>
                    </dl>
                </PageSection>
            ) : null}
            {sections.response ? (
                <PageSection
                    number={provisional ? 4 : 3}
                    title="Rückmeldung"
                    columns={1}
                    description={
                        <p>
                            Vor dem Gespräch eine Rückmeldung an die Schule
                            geben.
                        </p>
                    }
                >
                    <p>
                        {sections.response.given
                            ? 'Sie haben eine Rückmeldung gegeben.'
                            : sections.response.editable
                              ? 'Noch keine Rückmeldung.'
                              : 'Keine Rückmeldung mehr nötig.'}
                    </p>
                    <p>
                        <Link
                            href="/eltern/rueckmeldung"
                            className="font-medium underline underline-offset-4"
                        >
                            {!sections.response.editable
                                ? 'Rückmeldung ansehen'
                                : sections.response.given
                                  ? 'Rückmeldung ändern'
                                  : 'Rückmeldung geben'}
                        </Link>
                    </p>
                </PageSection>
            ) : null}
            {sections.wishes ? (
                <PageSection
                    number={provisional ? 5 : 4}
                    title="Einteilungsgesuch"
                    columns={1}
                    description={
                        <p>
                            Freiwillig: Wünsche zur Einteilung in der
                            Sekundarschule.
                        </p>
                    }
                >
                    <p>
                        {sections.wishes.count > 0
                            ? sections.wishes.count === 1
                                ? 'Ihr Gesuch ist eingegangen.'
                                : `Ihre ${sections.wishes.count} Gesuche sind eingegangen.`
                            : sections.wishes.open
                              ? 'Kein Gesuch gestellt.'
                              : 'Zurzeit ist kein Gesuch möglich.'}
                    </p>
                    <p>
                        <Link
                            href="/eltern/gesuch"
                            className="font-medium underline underline-offset-4"
                        >
                            {sections.wishes.open
                                ? 'Gesuch stellen oder ändern'
                                : 'Gesuch ansehen'}
                        </Link>
                    </p>
                </PageSection>
            ) : null}
            {dates.length > 0 ? (
                <PageSection
                    number={
                        3 +
                        (provisional ? 1 : 0) +
                        (sections.response ? 1 : 0) +
                        (sections.wishes ? 1 : 0)
                    }
                    title="Wichtige Daten"
                    columns={1}
                    description={<p>Termine des Übertritts für alle Eltern.</p>}
                >
                    <ul className="flex flex-col gap-3">
                        {dates.map((date) => (
                            <li key={date.label}>
                                <p>
                                    <span className="font-medium">
                                        {date.label}:
                                    </span>{' '}
                                    {date.to !== null && date.to !== date.from
                                        ? `${formatDate(date.from)} bis ${formatDate(date.to)}`
                                        : formatDate(date.from)}
                                </p>
                                {date.note ? (
                                    <p className="text-sm text-muted-foreground">
                                        {date.note}
                                    </p>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
        </ParentLayout>
    );
}
