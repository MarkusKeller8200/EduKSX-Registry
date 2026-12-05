import { Head, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Passwort über den Link aus der Einladung setzen (#43). Der Link gilt nur einmal; danach Anmeldung mit Einrichtung
 * des zweiten Faktors.
 */
export default function PasswordSetup({
    account,
    action,
}: {
    account: string;
    action: string;
}) {
    const form = useForm({ password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(action, {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout title="Passwort setzen">
            <Head title="Passwort setzen" />
            <p className="text-sm text-muted-foreground">
                Konto {account}. Mindestens 12 Zeichen; danach melden Sie sich
                an und richten den zweiten Faktor ein.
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
                    label="Neues Passwort"
                    error={form.errors.password}
                    required
                >
                    <Input
                        type="password"
                        autoComplete="new-password"
                        autoFocus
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
                    Passwort setzen
                </Button>
            </form>
        </AuthLayout>
    );
}
