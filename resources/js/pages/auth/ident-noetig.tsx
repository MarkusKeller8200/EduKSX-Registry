import { Head, router } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { useState } from 'react';
import AuthLayout from '@/layouts/auth-layout';

const REASONS = {
    renew: 'Ihre Anmeldung bei EduKSX-Ident ist abgelaufen. Melden Sie sich neu an, um weiterzuarbeiten.',
    linked: 'Ihr Konto ist mit EduKSX-Ident verknüpft. Ihre Rechte in der Registry gelten nur, wenn Sie sich dort anmelden, nicht mit E-Mail und Passwort.',
    setup: 'Ihr Konto ist mit EduKSX-Ident verknüpft. Die Anbindung ist unvollständig eingerichtet; bis das behoben ist, haben Sie in der Registry keine Rechte.',
};

/**
 * Ohne Anmeldung über EduKSX-Ident hat diese Person hier keine Rechte (#432 R2, R3): Grund und Weg weiter. Der Wechsel
 * beendet zuerst die laufende Sitzung.
 */
export default function IdentRequired({
    reason,
    available,
}: {
    /** renew = Anmeldung über Ident abgelaufen, linked = mit Passwort angemeldet, setup = Einrichtung unvollständig */
    reason: 'linked' | 'renew' | 'setup';
    /** false: Ident ist nicht eingerichtet, ungültig oder die Schule nicht zugeordnet */
    available: boolean;
}) {
    const [busy, setBusy] = useState(false);
    const send = (url: string) =>
        router.post(
            url,
            {},
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <AuthLayout title="Mit EduKSX-Ident anmelden" homeLink={false}>
            <Head title="Mit EduKSX-Ident anmelden" />
            <Alert variant="info">{REASONS[reason]}</Alert>
            {available ? null : (
                <Alert variant="warning">
                    Die Anmeldung mit EduKSX-Ident ist zurzeit nicht möglich.
                    Bitte melden Sie sich bei der Fachstelle ICT.
                </Alert>
            )}
            <div className="flex flex-col gap-3">
                {available ? (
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
                    onClick={() => router.visit('/konto/ident')}
                >
                    Eigene Verknüpfung ansehen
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
