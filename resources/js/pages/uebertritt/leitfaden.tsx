import { Head, Link } from '@inertiajs/react';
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
            <p>
                <Link href="/uebertritt/klasse" className="underline">
                    Zurück zur Klasse
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Leitfaden zum Übertritt
            </h1>
            <TeacherGuide school={school} guideUrl={guideUrl} />
        </TransitionLayout>
    );
}
