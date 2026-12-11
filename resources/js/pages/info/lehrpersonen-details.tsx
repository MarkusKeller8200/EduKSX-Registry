import TeacherGuide, { type SchoolContact } from '@/components/teacher-guide';
import InfoLayout from '@/layouts/info-layout';

/** Leitfaden für Lehrpersonen der Primarschule (#152) für angemeldete Mitarbeitende der Sekundarschule. */
export default function InfoLehrpersonenDetails({
    school,
    guide_url: guideUrl,
}: {
    school: SchoolContact;
    guide_url: string | null;
}) {
    return (
        <InfoLayout
            title="Leitfaden für Lehrpersonen der Primarschule"
            lead="Ausführliche Hinweise zur Gesamtbeurteilung, zu den Gesprächen und zum Entscheid."
        >
            <TeacherGuide school={school} guideUrl={guideUrl} />
        </InfoLayout>
    );
}
