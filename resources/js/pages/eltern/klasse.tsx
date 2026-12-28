import { Head } from '@inertiajs/react';
import { PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { formatDate } from '@/types/shared';

type Props = {
    child: { given_name: string };
    /** null: Die Schule informiert direkt; der Grund steht hier nie */
    assignment: { class: string; house: string; teacher: string | null } | null;
    school_year: string;
    until: string | null;
    contact: string;
    session: ParentSessionTime;
};

/**
 * Klassenzuteilung im Elternzugang (#739): Klasse, Schulhaus und Klassenlehrperson des eigenen Kindes. In diesen Tagen die einzige Seite,
 * darum ohne Menü.
 */
export default function ParentClass({
    child,
    assignment,
    school_year: schoolYear,
    until,
    contact,
    session,
}: Props) {
    const rows = assignment
        ? [
              ['Klasse', assignment.class],
              ['Schulhaus', assignment.house],
              ...(assignment.teacher
                  ? [['Klassenlehrperson', assignment.teacher]]
                  : []),
          ]
        : [];

    return (
        <ParentLayout
            signedIn
            session={session}
            only="/eltern/klasse"
            hero={{
                title: 'Klassenzuteilung',
                subtitle: `${schoolYear}.${until ? ` Hier sichtbar bis ${formatDate(until)}.` : ''}`,
            }}
        >
            <Head title="Klassenzuteilung – Zugang Übertritt" />
            <PageSection number={1} title={child.given_name} columns={1}>
                {assignment ? (
                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-[max-content_1fr]">
                        {rows.map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="text-muted-foreground max-sm:-mb-3">
                                    {label}
                                </dt>
                                <dd className="font-semibold wrap-anywhere">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : (
                    <p>Die Schule informiert Sie direkt.</p>
                )}
                <p className="text-sm text-muted-foreground">
                    {contact
                        ? `Bei Fragen wenden Sie sich bitte an die Sekundarschule: ${contact}.`
                        : 'Bei Fragen wenden Sie sich bitte an die Sekundarschule.'}
                </p>
            </PageSection>
        </ParentLayout>
    );
}
