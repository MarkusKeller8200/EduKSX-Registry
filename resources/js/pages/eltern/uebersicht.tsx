import { Head, Link } from '@inertiajs/react';
import { Badge } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { formatDate } from '@/types/shared';

type Props = {
    child: { given_name: string };
    person: { first_name: string | null };
    other_person: { recorded: boolean };
    appointment: { date: string; time: string; place: string | null } | null;
    sections: {
        details: { confirmed_on: string | null; open_reports: number };
        booking: { online: boolean; free_slots: number };
        response: boolean;
    };
    session: ParentSessionTime;
};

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
    sections,
    session,
}: Props) {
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
                <p className="text-sm text-muted-foreground">
                    Zweite erziehungsberechtigte Person:{' '}
                    {otherPerson.recorded ? 'erfasst' : 'nicht erfasst'}
                </p>
            </PageSection>
            <PageSection
                number={2}
                title="Gesprächstermin"
                columns={1}
                description={
                    <p>Termin des Gesprächs mit der Klassenlehrperson.</p>
                }
            >
                {appointment ? (
                    <p>
                        {formatDate(appointment.date)}, {appointment.time} Uhr
                        {appointment.place ? `, ${appointment.place}` : ''}
                    </p>
                ) : (
                    <p>
                        {sections.booking.free_slots > 0
                            ? 'Noch kein Termin. Bitte wählen Sie einen Termin.'
                            : 'Noch kein Termin festgelegt.'}
                    </p>
                )}
                <p>
                    <Link
                        href="/eltern/termin"
                        className="font-medium underline underline-offset-4"
                    >
                        {appointment ? 'Termin ansehen' : 'Termin wählen'}
                    </Link>
                </p>
            </PageSection>
            <PageSection
                number={3}
                title="Rückmeldung"
                columns={1}
                description={
                    <p>
                        Vor dem Gespräch eine Rückmeldung an die Schule geben.
                    </p>
                }
            >
                <p>Diese Funktion folgt.</p>
            </PageSection>
        </ParentLayout>
    );
}
