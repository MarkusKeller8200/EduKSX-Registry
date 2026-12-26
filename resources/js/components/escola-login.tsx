import { router, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input, NativeSelect } from '@eduksx/ui';
import { useState, type FormEvent } from 'react';

export type EscolaState = {
    active: boolean;
    authenticated: boolean;
    expires_at: string | null;
    methods: { id: string; label: string }[];
};

export type EscolaSetup = {
    driver: string;
    folders: boolean;
    allowlist: number[] | null;
    session_minutes: number;
};

function time(value: string | null): string {
    if (!value) {
        return '–';
    }

    return new Date(value).toLocaleTimeString('de-CH', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** Passwort bzw. Code nach jeder Antwort leeren, ausser der zweite Faktor ist nochmals nötig (423, #584). */
const clearAfter = (clear: () => void) => ({
    onSuccess: clear,
    onError: clear,
    onHttpException: ({ status }: { status: number }) => {
        if (status !== 423) {
            clear();
        }
    },
});

/**
 * Escola-Anmeldung der Verwaltung (#17, Auflage 156): Benutzername und Passwort gehen nur an Escola (nichts wird
 * gespeichert), danach der Code des zweiten Faktors. Die Anmeldung gilt höchstens 15 Minuten und endet nach der
 * Übertragung; das Token bleibt auf dem Server.
 */
export default function EscolaLogin({
    escola,
    setup,
}: {
    escola: EscolaState;
    setup: EscolaSetup;
}) {
    const pageErrors = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors;
    const login = useForm({ username: '', password: '' });
    const code = useForm({ code: '' });
    const [method, setMethod] = useState(escola.methods[0]?.id ?? '');

    const submitLogin = (event: FormEvent) => {
        event.preventDefault();
        login.post('/verwaltung/escola/anmelden', {
            preserveScroll: true,
            ...clearAfter(() => login.reset('password')),
        });
    };

    const submitCode = (event: FormEvent) => {
        event.preventDefault();
        code.post('/verwaltung/escola/code', {
            preserveScroll: true,
            ...clearAfter(() => code.reset('code')),
        });
    };

    return (
        <section
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            aria-labelledby="escola-login-heading"
        >
            <h2 id="escola-login-heading" className="text-lg font-semibold">
                Anmeldung bei Escola
            </h2>
            {setup.driver === 'fake' ? (
                <Alert variant="info">
                    Testbetrieb ohne Escola (Treiber «fake»): Es wird nichts an
                    Escola übertragen.
                </Alert>
            ) : null}
            {setup.allowlist !== null ? (
                <p className="text-sm text-muted-foreground">
                    Freigegebene Escola-IDs:{' '}
                    {setup.allowlist.length > 0
                        ? setup.allowlist.join(', ')
                        : 'keine – es ist keine Übertragung möglich'}
                    .
                </p>
            ) : null}
            {escola.authenticated ? (
                <div className="flex flex-wrap items-center gap-3">
                    <p>
                        Angemeldet bis {time(escola.expires_at)} Uhr (höchstens{' '}
                        {setup.session_minutes} Minuten).
                    </p>
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(
                                '/verwaltung/escola/abmelden',
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Bei Escola abmelden
                    </Button>
                </div>
            ) : escola.active ? (
                <div className="flex flex-col gap-3">
                    {escola.methods.length > 1 ? (
                        <div className="flex flex-wrap items-end gap-2">
                            <Field label="Methode des zweiten Faktors">
                                <NativeSelect
                                    value={method}
                                    onChange={(e) => setMethod(e.target.value)}
                                >
                                    {escola.methods.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        '/verwaltung/escola/methode',
                                        { method },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Methode wählen
                            </Button>
                        </div>
                    ) : null}
                    <form
                        onSubmit={submitCode}
                        className="flex max-w-sm flex-col gap-3"
                        noValidate
                    >
                        <Field
                            label="Code aus Escola (zweiter Faktor)"
                            error={code.errors.code ?? pageErrors.code}
                            required
                        >
                            <Input
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                autoFocus
                                value={code.data.code}
                                onChange={(e) =>
                                    code.setData('code', e.target.value)
                                }
                            />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" loading={code.processing}>
                                Code bestätigen
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        '/verwaltung/escola/code/erneut',
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Code erneut senden
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        '/verwaltung/escola/abmelden',
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Abbrechen
                            </Button>
                        </div>
                    </form>
                </div>
            ) : (
                <form
                    onSubmit={submitLogin}
                    className="flex max-w-sm flex-col gap-3"
                    noValidate
                >
                    <p className="text-sm">
                        Mit Ihrem eigenen Escola-Konto. Benutzername und
                        Passwort gehen nur an Escola und werden nicht
                        gespeichert.
                    </p>
                    <Field
                        label="Benutzername Escola"
                        error={login.errors.username ?? pageErrors.username}
                        required
                    >
                        <Input
                            autoComplete="username"
                            value={login.data.username}
                            onChange={(e) =>
                                login.setData('username', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Passwort Escola"
                        error={login.errors.password}
                        required
                    >
                        <Input
                            type="password"
                            autoComplete="current-password"
                            value={login.data.password}
                            onChange={(e) =>
                                login.setData('password', e.target.value)
                            }
                        />
                    </Field>
                    <div>
                        <Button type="submit" loading={login.processing}>
                            Bei Escola anmelden
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
