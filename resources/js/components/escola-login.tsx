import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Field,
    IconButton,
    Input,
    InputGroup,
    NativeSelect,
} from '@eduksx/ui';
import { ButtonRow, TextButton } from '@eduksx/ui/experimental';
import { Clock, Eye, EyeOff, Lock } from '@eduksx/ui/lucide';
import { useEffect, useState, type FormEvent } from 'react';
import { EscolaSection } from '@/components/escola-parts';
import { useExpired } from '@/hooks/use-expired';
import { clock, secondsLeft, spoken } from '@/lib/remaining';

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
    /** was für die Übertragung noch fehlt; `detail` nennt die Umgebungsvariable */
    problems: { text: string; detail: string }[];
};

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

const post = (action: string, data = {}) =>
    router.post(`/verwaltung/escola/${action}`, data, { preserveScroll: true });

/** Verbleibende Zeit der Anmeldung; angesagt wird nur bei 5, 2 und 1 Minute. */
export function EscolaCountdown({
    until,
    label = 'Angemeldet, noch',
}: {
    until: string;
    label?: string;
}) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    const seconds = secondsLeft(until, now);

    return (
        <div className="flex items-center gap-3 rounded-lg bg-muted p-3">
            <Clock className="size-5 shrink-0" aria-hidden />
            <p>
                {label}{' '}
                <strong role="timer" className="tabular-nums">
                    {clock(seconds)}
                </strong>{' '}
                Minuten
            </p>
            <span role="status" className="sr-only">
                {spoken(seconds)}
            </span>
        </div>
    );
}

/**
 * Escola-Anmeldung der Verwaltung (#17, Auflage 156): Benutzername und Passwort gehen nur an Escola (nichts wird
 * gespeichert), danach der Code des zweiten Faktors. Die Anmeldung gilt höchstens 15 Minuten und endet nach der
 * Übertragung; das Token bleibt auf dem Server. Der Countdown (#1007) zeigt nur an, das Ende setzt der Server durch.
 */
export default function EscolaLogin({
    escola,
    setup,
    number,
}: {
    escola: EscolaState;
    setup: EscolaSetup;
    /** Nummer im Stil «Klassisch» */
    number?: number;
}) {
    const expired = useExpired(escola.expires_at);

    return (
        <EscolaSection icon={Lock} title="Anmeldung bei Escola" number={number}>
            {expired ? (
                <Alert variant="warning" announce>
                    Die Escola-Anmeldung ist abgelaufen. Bitte neu anmelden.
                </Alert>
            ) : null}
            {escola.authenticated && !expired ? (
                <>
                    {escola.expires_at !== null ? (
                        <EscolaCountdown until={escola.expires_at} />
                    ) : null}
                    <ButtonRow className="sm:w-fit">
                        <Button
                            variant="outline"
                            onClick={() => post('abmelden')}
                        >
                            Bei Escola abmelden
                        </Button>
                    </ButtonRow>
                </>
            ) : escola.active && !expired ? (
                <CodeForm escola={escola} />
            ) : (
                <PasswordForm />
            )}
            <p className="text-sm text-muted-foreground">
                Die Anmeldung gilt höchstens {setup.session_minutes} Minuten und
                endet nach der Übertragung.
            </p>
        </EscolaSection>
    );
}

function PasswordForm() {
    const { errors } = usePage<{
        errors: Record<string, string | undefined>;
    }>().props;
    const login = useForm({ username: '', password: '' });
    const [shown, setShown] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setShown(false);
        login.post('/verwaltung/escola/anmelden', {
            preserveScroll: true,
            ...clearAfter(() => login.reset('password')),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="flex max-w-lg flex-col gap-3"
            noValidate
        >
            <Field
                label="Benutzername"
                error={login.errors.username ?? errors.username}
                required
            >
                <Input
                    autoComplete="username"
                    value={login.data.username}
                    onChange={(e) => login.setData('username', e.target.value)}
                />
            </Field>
            <Field
                label="Passwort"
                hint="Nur an Escola gesendet. Die Registry speichert Ihre Zugangsdaten nicht."
                error={login.errors.password}
                required
            >
                <InputGroup
                    type={shown ? 'text' : 'password'}
                    autoComplete="current-password"
                    value={login.data.password}
                    onChange={(e) => login.setData('password', e.target.value)}
                    action={
                        <IconButton
                            size="icon-xs"
                            variant="ghost"
                            label={
                                shown
                                    ? 'Passwort verbergen'
                                    : 'Passwort anzeigen'
                            }
                            onClick={() => setShown(!shown)}
                            icon={shown ? <EyeOff /> : <Eye />}
                        />
                    }
                />
            </Field>
            <ButtonRow className="sm:w-fit">
                <Button type="submit" loading={login.processing}>
                    Bei Escola anmelden
                </Button>
            </ButtonRow>
        </form>
    );
}

function CodeForm({ escola }: { escola: EscolaState }) {
    const { errors } = usePage<{
        errors: Record<string, string | undefined>;
    }>().props;
    const code = useForm({ code: '' });
    const [method, setMethod] = useState(escola.methods[0]?.id ?? '');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        code.post('/verwaltung/escola/code', {
            preserveScroll: true,
            ...clearAfter(() => code.reset('code')),
        });
    };

    return (
        <div className="flex max-w-lg flex-col gap-3">
            {escola.methods.length > 1 ? (
                <div className="flex flex-wrap items-end gap-3">
                    <Field label="Zweiter Faktor">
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
                        onClick={() => post('methode', { method })}
                    >
                        Methode wählen
                    </Button>
                </div>
            ) : null}
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <Field
                    label="Code aus Escola"
                    error={code.errors.code ?? errors.code}
                    required
                >
                    <Input
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={code.data.code}
                        onChange={(e) => code.setData('code', e.target.value)}
                    />
                </Field>
                <ButtonRow className="sm:w-fit">
                    <Button type="submit" loading={code.processing}>
                        Code bestätigen
                    </Button>
                    <Button variant="outline" onClick={() => post('abmelden')}>
                        Abbrechen
                    </Button>
                </ButtonRow>
            </form>
            <TextButton className="w-fit" onClick={() => post('code/erneut')}>
                Code erneut senden
            </TextButton>
        </div>
    );
}
