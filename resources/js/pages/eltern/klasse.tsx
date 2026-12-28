import { Head } from '@inertiajs/react';
import { PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { formatDate } from '@/types/shared';
import { useParentText } from '@/lib/parent-language';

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
    const { t, ts } = useParentText();
    const rows = assignment
        ? [
              [t('Klasse'), assignment.class],
              [t('Schulhaus'), assignment.house],
              ...(assignment.teacher
                  ? [[t('Klassenlehrperson'), assignment.teacher]]
                  : []),
          ]
        : [];

    return (
        <ParentLayout
            signedIn
            session={session}
            only="/eltern/klasse"
            hero={{
                title: t('Klassenzuteilung'),
                subtitle: `${ts(schoolYear)}.${until ? t(' Hier sichtbar bis {0}.', formatDate(until)) : ''}`,
            }}
        >
            <Head title={t('Klassenzuteilung – Zugang Übertritt')} />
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
                    <p>{t('Die Schule informiert Sie direkt.')}</p>
                )}
                <p className="text-sm text-muted-foreground">
                    {contact
                        ? t(
                              'Bei Fragen wenden Sie sich bitte an die Sekundarschule: {0}.',
                              contact,
                          )
                        : t(
                              'Bei Fragen wenden Sie sich bitte an die Sekundarschule.',
                          )}
                </p>
            </PageSection>
        </ParentLayout>
    );
}
