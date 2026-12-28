import { Link } from '@inertiajs/react';
import { Alert, cn } from '@eduksx/ui';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    /** Betreiberin: Kontakt und Anschrift aus den Einstellungen (#314), keine Person */
    school: SchoolContact;
    /** Funktionsadresse für den Datenschutz; leer = Kontakt der Schule */
    privacyContact: string;
};

const link = cn('underline underline-offset-4', FOCUS_RING);

/** Impressum als eigene Seite (#397, W8): Betreiberin nur aus den Einstellungen, nie aus dem Code. */
export default function Impressum({ school, privacyContact }: Props) {
    const complete =
        school.name !== '' &&
        school.street !== '' &&
        school.locality !== '' &&
        (school.email !== '' || school.phone !== '');
    const contact = privacyContact || school.email;

    return (
        <InfoLayout
            title="Impressum"
            lead="Wer diese Registry betreibt und für die Inhalte verantwortlich ist."
        >
            {!complete ? (
                <Alert variant="warning" title="Angaben unvollständig">
                    Die Schule hat ihre Anschrift oder ihren Kontakt noch nicht
                    vollständig erfasst.
                </Alert>
            ) : null}
            <InfoSection id="betrieb" title="Betrieb und Inhalte">
                {school.name !== '' ? (
                    <SchoolAddress school={school} />
                ) : (
                    <p>Noch nicht erfasst.</p>
                )}
            </InfoSection>
            <InfoSection id="datenschutz" title="Fragen zum Datenschutz">
                <p>
                    {contact !== '' ? (
                        <>
                            Schreiben Sie an{' '}
                            <a href={`mailto:${contact}`} className={link}>
                                {contact}
                            </a>
                            .{' '}
                        </>
                    ) : (
                        'Wenden Sie sich an die Schule. '
                    )}
                    Mehr dazu steht unter{' '}
                    <Link href="/datenschutz" className={link}>
                        Datenschutz
                    </Link>
                    .
                </p>
            </InfoSection>
            <InfoSection id="software" title="Software">
                <p>
                    Wer die Software entwickelt hat und unter welcher Lizenz sie
                    steht, lesen Sie unter{' '}
                    <Link href="/rechtliches#lizenz" className={link}>
                        Rechtliches
                    </Link>
                    .
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
