import { Head, Link, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { PictureHero } from '@/components/picture-hero';
import { SubjectAccessForm } from '@/components/subject-access-form';
import type {
    SubjectAccessOverview,
    SubjectAccessProps,
} from '@/components/subject-access-form';
import AdminLayout from '@/layouts/admin-layout';

type Props = SubjectAccessProps & {
    learner: { id: string; name: string };
    /** verknüpftes Kind im Übertritt: nur Hinweis und Link (Auflage 1018) */
    transition_student_id: string | null;
    transition_notice: { title: string; text: string };
    /** lernende Person selbst oder gesetzliche Vertretung (Auflage 1013) */
    requesters: { value: string; label: string }[];
    overview: SubjectAccessOverview;
    /** Teil der Auskunft der Schule (Auflage 1014) */
    part_notice: string;
};

/**
 * Auskunft nach § 20 IDG über eine Person nur aus der Schullaufbahn (#267, #1021, Entscheid U64, Auflagen 1012–1019): Angaben zur
 * Person, Schullaufbahn und Massnahmen, als JSON oder PDF, mit denselben Bausteinen wie die Auskunft über ein Kind.
 */
export default function LearnerSubjectAccess({
    learner,
    transition_student_id,
    transition_notice,
    requesters,
    overview,
    part_notice,
    ...shared
}: Props) {
    const features = usePage<{
        features?: Record<string, boolean> | null;
    }>().props.features;

    return (
        <AdminLayout>
            <Head title="Auskunft nach § 20 IDG – Schullaufbahn" />
            <PictureHero
                page="subject_access"
                title="Auskunft nach § 20 IDG"
                subtitle={`${learner.name} · Schullaufbahn`}
                back={
                    features?.career === true
                        ? {
                              href: `/verwaltung/schullaufbahn/${learner.id}`,
                              label: 'Zurück zur Schullaufbahn',
                          }
                        : {
                              href: '/verwaltung',
                              label: 'Zurück zur Verwaltung',
                          }
                }
            />
            <Alert variant="info" title="Teil der Auskunft der Schule">
                {part_notice}
            </Alert>
            {transition_student_id !== null ? (
                <Alert variant="info" title={transition_notice.title}>
                    <p>{transition_notice.text}</p>
                    <p>
                        <Link
                            href={`/verwaltung/kinder/${transition_student_id}/auskunft`}
                            className="underline underline-offset-2"
                        >
                            Separate Auskunft über das Kind erstellen
                        </Link>
                    </p>
                </Alert>
            ) : null}
            <SubjectAccessForm
                {...shared}
                url={`/verwaltung/schullaufbahn/${learner.id}/auskunft`}
                firstTitle="Gesuchstellende Person"
                requesters={requesters}
                overviews={{ learner: overview }}
                texts={{
                    authority:
                        'Die Vertretungsbefugnis bzw. die Urteilsfähigkeit der lernenden Person ist ausserhalb der Registry geprüft (connect, Schulverwaltung oder Nachweis).',
                    freeTextHint:
                        'Ohne dieses Häkchen steht bei Bemerkungen und Beschreibungen nur «Freitext vorhanden – vor Übergabe prüfen».',
                    content:
                        'Angaben zur Person, Schullaufbahn und sonderpädagogische Massnahmen, je mit Zweck, Rechtsgrundlage und Löschfrist; leere Kategorien mit «keine Angaben».',
                }}
                firstNote="Die gesetzliche Vertretung ist in der Registry nicht erfasst. Ihr Name wird nicht gespeichert, nur die Geschäftsnummer."
            />
        </AdminLayout>
    );
}
