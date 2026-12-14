import { Head, Link } from '@inertiajs/react';
import { Alert, buttonClasses } from '@eduksx/ui';
import AuthLayout from '@/layouts/auth-layout';

/** Wiederherstellungscodes einmal anzeigen (direkt nach der Einrichtung des zweiten Faktors). */
export default function RecoveryCodes({
    codes,
    next,
}: {
    codes: string[];
    next: string;
}) {
    return (
        <AuthLayout title="Wiederherstellungscodes" homeLink={false}>
            <Head title="Wiederherstellungscodes" />
            <Alert variant="warning" title="Nur jetzt sichtbar">
                Bitte ausdrucken oder im Passwort-Manager speichern. Jeder Code
                gilt einmal, falls das Handy fehlt.
            </Alert>
            <ul
                className="grid grid-cols-2 gap-1 font-mono text-sm"
                translate="no"
            >
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <Link href={next} className={buttonClasses()}>
                Weiter
            </Link>
        </AuthLayout>
    );
}
