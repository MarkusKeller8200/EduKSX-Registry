import { Head } from '@inertiajs/react';
import { PageBand } from '@/components/page-layout';
import TeacherGuide, { type SchoolContact } from '@/components/teacher-guide';
import TransitionLayout from '@/layouts/transition-layout';

/** Leitfaden für die Primar-Klassenlehrperson (#152): nur nach Anmeldung über Link und Code. */
export default function TransitionGuide({
    school,
    guide_url: guideUrl,
}: {
    school: SchoolContact;
    guide_url: string | null;
}) {
    return (
        <TransitionLayout signedIn>
            <Head title="Leitfaden Übertritt – Übertritt" />
            <PageBand
                title="Leitfaden zum Übertritt"
                back={{
                    href: '/uebertritt/klasse',
                    label: 'Zurück zur Übersicht',
                }}
            />
            <TeacherGuide school={school} guideUrl={guideUrl} />
        </TransitionLayout>
    );
}
