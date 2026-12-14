import { cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';

const link = cn('underline underline-offset-2', FOCUS_RING);

/**
 * Kontakt und Anschrift der Sekundarschule (#314): ein Baustein für Hilfe, Rechtliches (Impressum), Info-Seiten und
 * Leitfaden. Die Angaben kommen aus Administration › Einstellungen › «Kontakt und Anschrift Sekundarschule»
 * (`RegistrySettings::schoolContact()`), nie aus dem Code. Nur Funktionsangaben der Schule, keine Personen.
 */
export type SchoolContact = {
    name: string;
    office: string;
    street: string;
    locality: string;
    phone: string;
    email: string;
    website: string;
};

export function websiteHref(website: string): string {
    return /^https?:\/\//i.test(website) ? website : `https://${website}`;
}

export default function SchoolAddress({ school }: { school: SchoolContact }) {
    if (school.name === '') {
        return null;
    }
    const lines = [school.office, school.street, school.locality].filter(
        (line) => line !== '',
    );

    return (
        <address className="not-italic">
            <strong>{school.name}</strong>
            {lines.map((line, index) => (
                <span key={index}>
                    <br />
                    {line}
                </span>
            ))}
            {school.phone !== '' ? (
                <>
                    <br />
                    Telefon:{' '}
                    <a
                        href={`tel:${school.phone.replace(/[^\d+]/g, '')}`}
                        className={link}
                    >
                        {school.phone}
                    </a>
                </>
            ) : null}
            {school.email !== '' ? (
                <>
                    <br />
                    E-Mail:{' '}
                    <a href={`mailto:${school.email}`} className={link}>
                        {school.email}
                    </a>
                </>
            ) : null}
            {school.website !== '' ? (
                <>
                    <br />
                    Website:{' '}
                    <a
                        href={websiteHref(school.website)}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={link}
                    >
                        {school.website}
                        <span className="sr-only"> (öffnet in neuem Tab)</span>
                    </a>
                </>
            ) : null}
        </address>
    );
}
