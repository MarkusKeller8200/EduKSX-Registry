import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, buttonClasses, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Anmeldung der Verwaltung Sek mit lokalem Konto (Entscheid U6). Danach folgt immer der zweite Faktor.
 * Keine Registrierung: Konten legt die Administration der Schule an. Mit eingeschalteter Anbindung auch über EduKSX-Ident (#430).
 */
export default function Login({
    ident = false,
    identFailed = false,
    identLeads = false,
    identReason = null,
}: {
    ident?: boolean;
    identFailed?: boolean;
    /** Rechte gibt es nur mit EduKSX-Ident: kein Verweis auf das Passwort */
    identLeads?: boolean;
    identReason?: string | null;
}) {
    const form = useForm({ email: '', password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/anmelden', { onFinish: () => form.reset('password') });
    };

    return (
        <AuthLayout title="Anmelden">
            <Head title="Anmelden" />
            <p className="text-sm text-muted-foreground">
                Verwaltung Übertritt der Sekundarschule. Nach dem Passwort folgt
                der Code aus der Authenticator-App.
            </p>
            {identFailed ? (
                <Alert variant="destructive" announce>
                    {identReason ??
                        (identLeads
                            ? 'Die Anmeldung mit EduKSX-Ident hat nicht geklappt. Bitte nochmals versuchen. Dauert die Störung an, melden Sie sich bei der Administration der Schule.'
                            : 'Die Anmeldung mit EduKSX-Ident hat nicht geklappt. Bitte nochmals versuchen oder mit E-Mail und Passwort anmelden.')}
                </Alert>
            ) : null}
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Field label="E-Mail" error={form.errors.email} required>
                    <Input
                        type="email"
                        autoComplete="username"
                        autoFocus
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field label="Passwort" error={form.errors.password} required>
                    <Input
                        type="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                <Button type="submit" loading={form.processing}>
                    Anmelden
                </Button>
            </form>
            {ident ? (
                <div className="flex flex-col gap-3 border-t border-border pt-4">
                    {/* volle Seitennavigation: Weiterleitung zum Anmeldedienst */}
                    <a
                        href="/anmelden/extern/ident"
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Mit EduKSX-Ident anmelden
                    </a>
                    <p className="text-sm text-muted-foreground">
                        Beim ersten Mal bestätigen Sie Ihr bestehendes Konto
                        einmal mit Passwort und Code.
                    </p>
                </div>
            ) : null}
            <p className="text-sm text-muted-foreground">
                Kein Konto oder Passwort vergessen? Bitte bei der Administration
                der Schule melden.
            </p>
        </AuthLayout>
    );
}
