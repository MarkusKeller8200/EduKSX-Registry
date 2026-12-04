import { Head, router, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/** Anmeldung, Schritt 2: Code aus der Authenticator-App oder Wiederherstellungscode. */
export default function TwoFactorChallenge({ account }: { account: string }) {
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/anmelden/code', { onFinish: () => form.reset('code') });
    };

    return (
        <AuthLayout title="Code eingeben">
            <Head title="Code eingeben" />
            <p className="text-sm">
                Konto <span className="font-medium break-all">{account}</span>
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field
                    label="Code"
                    hint="Sechsstelliger Code aus der Authenticator-App oder ein Wiederherstellungscode."
                    error={form.errors.code}
                    required
                >
                    <Input
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Anmelden
                </Button>
            </form>
            <Button
                variant="link"
                onClick={() => router.post('/anmelden/code/abbrechen')}
            >
                Mit anderem Konto anmelden
            </Button>
        </AuthLayout>
    );
}
