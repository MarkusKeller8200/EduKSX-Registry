import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Zweiten Faktor nach dem Zurücksetzen neu einrichten (#532): Link aus der E-Mail und Passwort bzw. persönlich übergebener Code. Die
 * Seite nennt das Konto nicht.
 */
export default function FactorLink({
    needs,
    secret,
    uri,
}: {
    /** null = Link ungültig oder abgelaufen */
    needs: 'password' | 'code' | null;
    secret?: string;
    uri?: string;
}) {
    const form = useForm({ secret: '', code: '' });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // die Adresse der Seite enthält den Link
        form.post(window.location.pathname, {
            onError: () => form.reset('code'),
        });
    };

    return (
        <AuthLayout title="Zweiten Faktor einrichten" homeLink={false}>
            <Head title="Zweiten Faktor einrichten" />
            {needs === null ? (
                <Alert variant="warning">
                    Der Link ist ungültig oder abgelaufen. Bitte melden Sie sich
                    bei der Schulverwaltung; sie kann einen neuen senden.
                </Alert>
            ) : (
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    {errors.token ? (
                        <Alert variant="destructive" announce>
                            {errors.token}
                        </Alert>
                    ) : null}
                    <div className="text-sm">
                        <p>
                            In der Authenticator-App (z. B. Microsoft
                            Authenticator, 1Password, Bitwarden) ein neues Konto
                            hinzufügen und diesen Schlüssel eingeben (Typ:
                            zeitbasiert):
                        </p>
                        <p
                            className="mt-2 rounded-md bg-muted px-3 py-2 font-mono text-base tracking-wider"
                            translate="no"
                        >
                            {secret}
                        </p>
                        <p className="mt-2">
                            Auf dem Handy geht auch dieser Link:{' '}
                            <a
                                href={uri}
                                className="underline underline-offset-4"
                            >
                                In Authenticator-App öffnen
                            </a>
                        </p>
                    </div>
                    <Field
                        label="Code aus der App"
                        error={form.errors.code}
                        required
                    >
                        <Input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </Field>
                    {needs === 'password' ? (
                        <Field
                            label="Ihr Passwort"
                            error={form.errors.secret}
                            required
                        >
                            <Input
                                type="password"
                                autoComplete="current-password"
                                value={form.data.secret}
                                onChange={(e) =>
                                    form.setData('secret', e.target.value)
                                }
                            />
                        </Field>
                    ) : (
                        <Field
                            label="Code der Schulverwaltung"
                            hint="Diesen Code hat Ihnen die Verwaltung persönlich gegeben."
                            error={form.errors.secret}
                            required
                        >
                            <Input
                                autoComplete="off"
                                value={form.data.secret}
                                onChange={(e) =>
                                    form.setData('secret', e.target.value)
                                }
                            />
                        </Field>
                    )}
                    <Button type="submit" loading={form.processing}>
                        Einrichten
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}
