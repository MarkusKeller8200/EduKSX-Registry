import { Head, router } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { useState } from 'react';
import AuthLayout from '@/layouts/auth-layout';

type Check = { name: string; status: 'ok' | 'warning' | 'error'; text: string };

const VARIANTS = {
    ok: 'success',
    warning: 'warning',
    error: 'destructive',
} as const;

/** Einzige Seite der Notfallkonten (#432 R21): Zustand der Anbindung an EduKSX-Ident, ohne Fachdaten. */
export default function Emergency({
    allowed,
    local,
    checks,
    reachable,
}: {
    allowed: boolean;
    /** Anmeldung mit E-Mail und Passwort möglich; null ohne Recht */
    local: boolean | null;
    checks: Check[];
    /** Ergebnis der letzten Prüfung, sonst null */
    reachable: boolean | null;
}) {
    const [busy, setBusy] = useState(false);
    const send = (url: string) =>
        router.post(
            url,
            {},
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <AuthLayout title="Notfallkonto" homeLink={false}>
            <Head title="Notfallkonto" />
            <p>
                Mit diesem Konto sehen Sie nur, ob die Anmeldung mit
                EduKSX-Ident funktioniert. Daten der Schule sind nicht
                zugänglich. Die Anmeldung wurde gemeldet.
            </p>
            {allowed ? (
                <>
                    <Alert variant="info">
                        {local
                            ? 'Die Anmeldung mit E-Mail und Passwort ist möglich.'
                            : 'Die Anmeldung mit E-Mail und Passwort ist eingeschränkt.'}
                    </Alert>
                    {checks.map((check) => (
                        <Alert
                            key={check.name}
                            variant={VARIANTS[check.status]}
                            title={check.name}
                        >
                            {check.text}
                        </Alert>
                    ))}
                    {reachable === null ? null : (
                        <Alert
                            variant={reachable ? 'success' : 'destructive'}
                            announce
                        >
                            {reachable
                                ? 'EduKSX-Ident ist erreichbar.'
                                : 'EduKSX-Ident ist nicht erreichbar oder nicht eingerichtet.'}
                        </Alert>
                    )}
                </>
            ) : (
                <Alert variant="warning">
                    Dieses Konto hat zurzeit kein Recht. Der Betrieb setzt es
                    auf dem Server zurück.
                </Alert>
            )}
            <div className="flex flex-col gap-3">
                {allowed ? (
                    <Button
                        loading={busy}
                        onClick={() => send('/notfall/pruefen')}
                    >
                        Erreichbarkeit prüfen
                    </Button>
                ) : null}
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
