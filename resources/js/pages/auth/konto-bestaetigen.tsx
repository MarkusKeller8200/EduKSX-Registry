import { Head, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Direkt angelegtes Konto aktivieren (#593): Adresse bestätigen, Startpasswort eingeben und ein eigenes Passwort setzen.
 * Der Aufruf der Seite allein bestätigt nichts.
 */
export default function AccountConfirmation({
    account,
    action,
}: {
    account: string;
    action: string;
}) {
    const form = useForm({
        initial_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(action, {
            onFinish: () => form.reset(),
        });
    };

    return (
        <AuthLayout title="E-Mail-Adresse bestätigen">
            <Head title="E-Mail-Adresse bestätigen" />
            <p className="text-sm text-muted-foreground">
                Konto {account}. Geben Sie das Startpasswort ein, das Sie von
                der Schule erhalten haben, und wählen Sie ein eigenes mit
                mindestens 12 Zeichen. Danach melden Sie sich an und richten den
                zweiten Faktor ein.
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <input
                    type="email"
                    autoComplete="username"
                    value={account}
                    readOnly
                    hidden
                />
                <Field
                    label="Startpasswort"
                    error={form.errors.initial_password}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="off"
                        autoFocus
                        value={form.data.initial_password}
                        onChange={(e) =>
                            form.setData('initial_password', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Eigenes Passwort"
                    error={form.errors.password}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                <Field label="Passwort wiederholen" required>
                    <Input
                        type="password"
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(e) =>
                            form.setData(
                                'password_confirmation',
                                e.target.value,
                            )
                        }
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Adresse bestätigen
                </Button>
            </form>
        </AuthLayout>
    );
}
