import { Head } from '@inertiajs/react';
import { Alert, buttonClasses } from '@eduksx/ui';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Nach dem Abmelden, wenn EduKSX-Ident nicht antwortet (#461): hier abgemeldet, dort vielleicht noch angemeldet.
 * Kein Knopf zum Anmelden: Auf einem geteilten Gerät führte er womöglich ins vorige Konto.
 */
export default function IdentSignedOut({
    continueUrl,
}: {
    /** Abmeldeseite von EduKSX-Ident; null, wenn keine bekannt ist */
    continueUrl: string | null;
}) {
    return (
        <AuthLayout title="Abgemeldet">
            <Head title="Abgemeldet" />
            <p>Sie sind in der Registry abgemeldet.</p>
            <Alert variant="warning" announce>
                Bei EduKSX-Ident können Sie noch angemeldet sein. Melden Sie
                sich auch dort ab, besonders auf einem geteilten Gerät. Geht das
                nicht, schliessen Sie alle Fenster des Browsers.
            </Alert>
            {continueUrl !== null ? (
                <a
                    href={continueUrl}
                    rel="noreferrer"
                    className={buttonClasses()}
                >
                    Bei EduKSX-Ident abmelden
                </a>
            ) : null}
        </AuthLayout>
    );
}
