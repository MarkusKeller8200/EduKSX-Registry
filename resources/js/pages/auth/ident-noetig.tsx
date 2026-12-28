import { Head, router } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { useState } from 'react';
import AuthLayout from '@/layouts/auth-layout';

const REASONS = {
    renew: 'Ihre Anmeldung bei EduKSX-Ident ist abgelaufen. Melden Sie sich neu an, um weiterzuarbeiten.',
    linked: 'Ihr Konto ist mit EduKSX-Ident verknüpft. Ihre Rechte in der Registry gelten nur, wenn Sie sich dort anmelden, nicht mit E-Mail und Passwort.',
    setup: 'Ihr Konto ist mit EduKSX-Ident verknüpft. Die Anbindung ist unvollständig eingerichtet; bis das behoben ist, haben Sie in der Registry keine Rechte.',
    municipality:
        'In EduKSX-Ident ist für Sie keine gültige Funktion für Ihre Primarschulgemeinde eingetragen, oder der Übertritt ist abgeschlossen. Bitte melden Sie sich bei der Schulverwaltung der Sekundarschule. Danach melden Sie sich neu an.',
    transition:
        'Für Sie gibt es zurzeit keinen gültigen Zugang zu einer Klasse, oder der Übertritt ist abgeschlossen. Bitte melden Sie sich bei der Schulverwaltung der Sekundarschule. Danach melden Sie sich neu an.',
    unreleased:
        'Die Freigabe Ihrer Rechte in EduKSX-Ident liegt der Registry nicht vor. Bis dahin haben Sie in der Registry keine Rechte. Bitte melden Sie sich bei der Schulverwaltung der Sekundarschule.',
};

/**
 * Ohne Anmeldung über EduKSX-Ident hat diese Person hier keine Rechte (#432 R2, R3): Grund und Weg weiter. Der Wechsel
 * beendet zuerst die laufende Sitzung.
 */
export default function IdentRequired({
    reason,
    available,
    teacher,
}: {
    /** renew = Anmeldung über Ident abgelaufen, linked = mit Passwort angemeldet, setup = Einrichtung unvollständig, municipality = keine Funktion für die eigene Gemeinde, transition = abgebende Lehrperson ohne Zugang zu einer Klasse, unreleased = Rechte in Ident nicht freigegeben */
    reason:
        | 'linked'
        | 'renew'
        | 'setup'
        | 'municipality'
        | 'transition'
        | 'unreleased';
    /** false: Ident ist nicht eingerichtet, ungültig oder die Schule nicht zugeordnet */
    available: boolean;
    /** Konto einer abgebenden Lehrperson (#510): eigene Angaben statt Verknüpfung */
    teacher: boolean;
}) {
    const renewable = available && reason !== 'unreleased';
    const [busy, setBusy] = useState(false);
    const title =
        reason === 'unreleased'
            ? 'Freigabe Ihrer Rechte fehlt'
            : 'Mit EduKSX-Ident anmelden';
    const send = (url: string) =>
        router.post(
            url,
            {},
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <AuthLayout title={title} homeLink={false}>
            <Head title={title} />
            <Alert variant="info">{REASONS[reason]}</Alert>
            {available || reason === 'unreleased' ? null : (
                <Alert variant="warning">
                    Die Anmeldung mit EduKSX-Ident ist zurzeit nicht möglich.
                    Bitte melden Sie sich bei der Administration der Schule.
                </Alert>
            )}
            <div className="flex flex-col gap-3">
                {renewable ? (
                    <Button
                        loading={busy}
                        onClick={() => send('/anmelden/ident/wechseln')}
                    >
                        Mit EduKSX-Ident anmelden
                    </Button>
                ) : null}
                <Button
                    variant="outline"
                    disabled={busy}
                    onClick={() =>
                        router.visit(
                            teacher
                                ? '/uebertritt/meine-angaben'
                                : '/konto/ident',
                        )
                    }
                >
                    {teacher ? 'Meine Angaben' : 'Eigene Verknüpfung ansehen'}
                </Button>
                <Button
                    variant="outline"
                    disabled={busy}
                    onClick={() => send('/abmelden')}
                >
                    Abmelden
                </Button>
            </div>
        </AuthLayout>
    );
}
