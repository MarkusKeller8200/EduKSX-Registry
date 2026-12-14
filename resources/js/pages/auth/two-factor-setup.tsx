import { Head, router, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Erstes Anmelden: zweiten Faktor (TOTP) einrichten – Pflicht für die Verwaltung (Entscheid U6). */
export default function TwoFactorSetup({
    account,
    secret,
    uri,
}: {
    account: string;
    secret: string;
    uri: string;
}) {
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/anmelden/zwei-faktor', {
            onFinish: () => form.reset('code'),
        });
    };

    return (
        <AuthLayout title="Zweiten Faktor einrichten" homeLink={false}>
            <Head title="Zweiten Faktor einrichten" />
            <Alert variant="info">
                Die Verwaltung verlangt einen zweiten Faktor. Richten Sie ihn
                jetzt für das Konto{' '}
                <span className="font-medium break-all">{account}</span> ein.
            </Alert>
            <ol className="flex list-decimal flex-col gap-4 pl-6 text-sm">
                <li>
                    In der Authenticator-App (z. B. Microsoft Authenticator,
                    1Password, Bitwarden) ein neues Konto hinzufügen und diesen
                    Schlüssel eingeben (Typ: zeitbasiert):
                    <p
                        className="mt-2 rounded-md bg-muted px-3 py-2 font-mono text-base tracking-wider"
                        translate="no"
                    >
                        {secret}
                    </p>
                    <p className="mt-2">
                        Auf dem Handy geht auch dieser Link:{' '}
                        <a href={uri} className="underline underline-offset-4">
                            In Authenticator-App öffnen
                        </a>
                    </p>
                </li>
                <li>
                    Den sechsstelligen Code aus der App eingeben:
                    <form
                        onSubmit={submit}
                        className="mt-2 flex flex-col gap-4"
                    >
                        <Field label="Code" error={form.errors.code} required>
                            <Input
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                            />
                        </Field>
                        <Button type="submit" loading={form.processing}>
                            Bestätigen
                        </Button>
                    </form>
                </li>
            </ol>
            <Button
                variant="link"
                onClick={() => router.post('/anmelden/code/abbrechen')}
            >
                Abbrechen
            </Button>
        </AuthLayout>
    );
}
