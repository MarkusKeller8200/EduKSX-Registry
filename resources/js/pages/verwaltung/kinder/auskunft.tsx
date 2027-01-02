import { Head, usePage } from '@inertiajs/react';
import { Alert, Badge } from '@eduksx/ui';
import { PictureHero } from '@/components/picture-hero';
import { SubjectAccessForm } from '@/components/subject-access-form';
import type {
    SubjectAccessCopies,
    SubjectAccessOverview,
    SubjectAccessProps,
} from '@/components/subject-access-form';
import AdminLayout from '@/layouts/admin-layout';

type Props = SubjectAccessProps & {
    student: {
        id: string;
        name: string;
        class: string;
        class_id: string | null;
        not_entering: boolean;
        /** Schutzvermerk am Kind oder bei einer Person (#841) */
        contact_protected: boolean;
        /** Termin oder Verzicht ist nur für eine Person bestimmt (#1074) */
        appointment_restricted: boolean;
    };
    guardians: { position: number; label: string }[];
    /** Übersicht je betroffene Person: `student`, `guardian_1`, `guardian_2` */
    overview: Record<string, SubjectAccessOverview>;
    /** Kopien der Scans und signierten PDF (#259, Auflagen 1005–1011) */
    copies: SubjectAccessCopies;
};

/**
 * Auskunft nach § 20 IDG (#23, #1021, Entscheide U60–U63, Auflagen 930–955): über das Kind oder eine erziehungsberechtigte
 * Person, als JSON oder PDF; auf Wunsch mit Kopien der Scans und signierten PDF als ZIP (#259).
 */
export default function SubjectAccess({
    student,
    guardians,
    overview,
    copies,
    ...shared
}: Props) {
    const query = usePage().url.split('?')[1];
    const people = guardians.map((g) => ({
        value: `guardian_${g.position}`,
        label: g.label,
    }));

    return (
        <AdminLayout>
            <Head title="Auskunft nach § 20 IDG" />
            <PictureHero
                page="subject_access"
                title="Auskunft nach § 20 IDG"
                subtitle={`${student.name} · Klasse ${student.class}`}
                back={{
                    href: `/verwaltung/kinder/${student.id}`,
                    label: 'Zurück zum Dossier',
                }}
                badges={
                    student.not_entering ? (
                        <Badge variant="outline">nicht eintretend</Badge>
                    ) : undefined
                }
            />
            <SubjectAccessForm
                {...shared}
                url={`/verwaltung/kinder/${student.id}/auskunft`}
                firstTitle="Betroffene und gesuchstellende Person"
                subjects={[{ value: 'student', label: 'Das Kind' }, ...people]}
                preselected={new URLSearchParams(query).get('person')}
                requesters={[
                    { value: 'student', label: 'Das Kind selbst' },
                    ...people,
                ]}
                overviews={overview}
                copies={copies}
                texts={{
                    authority:
                        'Die Vertretungsbefugnis (Sorgerecht) bzw. die Urteilsfähigkeit des Kindes ist geprüft.',
                    freeTextHint:
                        'Ohne dieses Häkchen steht bei Bemerkungen, Wünschen und Nachrichten nur «Freitext vorhanden – vor Übergabe prüfen».',
                    content:
                        'Je Kategorie mit Zweck, Rechtsgrundlage und Löschfrist; leere Kategorien mit «keine Angaben».',
                }}
                firstNote="Die andere erziehungsberechtigte Person erscheint nur als «erfasst». Eine Auskunft über Eltern enthält keine Daten des Kindes."
                warning={
                    student.contact_protected ||
                    student.appointment_restricted ? (
                        <Alert variant="warning">
                            Für dieses Kind oder eine erziehungsberechtigte
                            Person gilt oder galt ein Schutzvermerk. Die Datei
                            enthält auch Adresse und Kontakte, Gesprächstermin
                            mit Ort und Buchungsweg, Datum des
                            Standortgesprächs, Verzicht und das Ablaufdatum des
                            Links. Bitte vor der Abgabe klären, was die
                            gesuchstellende Person erhalten darf.
                        </Alert>
                    ) : undefined
                }
            />
        </AdminLayout>
    );
}
