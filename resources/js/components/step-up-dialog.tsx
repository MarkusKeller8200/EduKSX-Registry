import {
    Alert,
    Button,
    buttonClasses,
    Dialog,
    Field,
    Input,
    useToast,
} from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { postJson } from '@/lib/post-json';
import { onStepUp, stepUpStatus } from '@/lib/step-up';
import type { StepUpRequest } from '@/lib/step-up';

type Problem = { message?: string; errors?: Record<string, string[]> };

const FAILED =
    'Die Bestätigung ist fehlgeschlagen. Bitte versuchen Sie es nochmals.';

/** Code für die Klassenlehrperson statt zweiter Faktor eines Kontos */
const forTeacher = (kind: StepUpRequest['step_up']) =>
    kind === 'mail' || kind === 'office';

/** Zugang der Klassenlehrperson beendet: Seite mit den geschützten Angaben sofort verlassen (Auflage 1601). */
function leaveIfEnded(kind: StepUpRequest['step_up'], status: number): boolean {
    // 410: nach zu vielen falschen Codes gesperrt
    if (!forTeacher(kind) || (status !== 401 && status !== 410)) {
        return false;
    }
    window.location.replace('/uebertritt');

    return true;
}

function problemText(status: number, data: Problem | null): string {
    if (status === 429) {
        return 'Zu viele Versuche. Bitte in einer Minute nochmals.';
    }
    if (status === 401 || status === 419) {
        return 'Die Sitzung ist abgelaufen. Bitte melden Sie sich in einem neuen Tab wieder an.';
    }

    return Object.values(data?.errors ?? {})[0]?.[0] ?? FAILED;
}

/** Erneute Bestätigung als Fenster über der Seite (#584); eigener React-Baum, siehe `resources/js/step-up.tsx`. */
export default function StepUpDialog() {
    const { toast } = useToast();
    const [request, setRequest] = useState<StepUpRequest | null>(null);
    const done = useRef<((confirmed: boolean) => void) | null>(null);

    useEffect(
        () =>
            onStepUp((next, finish) => {
                done.current = finish;
                setRequest(next);
            }),
        [],
    );

    const close = (confirmed: boolean) => {
        const reading = request?.reading !== undefined;
        setRequest(null);
        done.current?.(confirmed);
        done.current = null;
        if (confirmed && !reading) {
            toast({
                title: 'Bestätigt',
                description:
                    'Ihre Eingaben sind noch da. Führen Sie die Aktion jetzt nochmals aus.',
                variant: 'success',
            });
        }
    };

    return (
        <Dialog
            open={request !== null}
            onOpenChange={(next) => {
                if (!next && request !== null) {
                    close(false);
                }
            }}
            title={
                request && forTeacher(request.step_up)
                    ? 'Neuen Code eingeben'
                    : 'Mit zweitem Faktor bestätigen'
            }
            description={
                request?.reading ??
                'Noch nicht gespeichert. Ihre Eingaben bleiben stehen; führen Sie die Aktion nach der Bestätigung nochmals aus.'
            }
            size="sm"
            closeLabel="Abbrechen"
        >
            {request === null ? null : request.step_up === 'ident' ? (
                <IdentStep url={request.url} onDone={() => close(true)} />
            ) : (
                <CodeStep request={request} onDone={() => close(true)} />
            )}
        </Dialog>
    );
}

function CodeStep({
    request,
    onDone,
}: {
    request: StepUpRequest;
    onDone: () => void;
}) {
    const [code, setCode] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [sent, setSent] = useState<string | null>(null);
    const [busy, setBusy] = useState<'code' | 'send' | null>(null);
    const teacher = forTeacher(request.step_up);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setBusy('code');
        setError(null);
        try {
            const result = await postJson<Problem>(request.url, { code });
            if (result.status === 204) {
                onDone();

                return;
            }
            if (leaveIfEnded(request.step_up, result.status)) {
                return;
            }
            setError(problemText(result.status, result.data));
        } catch {
            setError(FAILED);
        }
        setCode('');
        setBusy(null);
    };

    const send = async (url: string) => {
        setBusy('send');
        setError(null);
        setSent(null);
        try {
            const result = await postJson<Problem>(url);
            if (leaveIfEnded(request.step_up, result.status)) {
                return;
            }
            if (result.status === 200 && result.data?.message) {
                setSent(result.data.message);
            } else {
                setError(problemText(result.status, result.data));
            }
        } catch {
            setError(FAILED);
        }
        setBusy(null);
    };

    return (
        <form
            onSubmit={(event) => void submit(event)}
            className="flex flex-col gap-4"
            noValidate
        >
            {request.send_url ? (
                <div>
                    <Button
                        variant="outline"
                        loading={busy === 'send'}
                        disabled={busy !== null}
                        onClick={() => void send(request.send_url ?? '')}
                    >
                        Code per E-Mail senden
                    </Button>
                </div>
            ) : null}
            <div role="status">
                {sent ? <Alert variant="success">{sent}</Alert> : null}
            </div>
            <Field
                label={
                    {
                        mail: 'Code aus der E-Mail',
                        office: 'Code der Sekundarschule',
                    }[request.step_up as string] ??
                    'Code aus der Authenticator-App'
                }
                hint={
                    teacher
                        ? request.step_up === 'office'
                            ? 'Die Sekundarschule nennt ihn am Telefon oder persönlich, nie per E-Mail.'
                            : undefined
                        : 'Jeder Code gilt nur einmal. Eben benutzt? Bitte auf den nächsten warten.'
                }
                error={error ?? undefined}
                required
            >
                <Input
                    inputMode={teacher ? undefined : 'numeric'}
                    autoCapitalize={teacher ? 'characters' : undefined}
                    autoComplete="one-time-code"
                    autoFocus={request.step_up !== 'mail'}
                    value={code}
                    maxLength={20}
                    onChange={(e) => setCode(e.target.value)}
                />
            </Field>
            <div>
                <Button
                    type="submit"
                    loading={busy === 'code'}
                    disabled={busy !== null}
                >
                    Bestätigen
                </Button>
            </div>
        </form>
    );
}

/** EduKSX-Ident bestätigt auf der eigenen Seite: neuer Tab, damit diese Seite mit den Eingaben offen bleibt. */
function IdentStep({ url, onDone }: { url: string; onDone: () => void }) {
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const check = async () => {
        setBusy(true);
        setError(null);
        const status = await stepUpStatus();
        if (status === 'fresh') {
            onDone();

            return;
        }
        setError(
            status === null
                ? FAILED
                : 'Noch nicht bestätigt. Bitte schliessen Sie die Bestätigung im anderen Tab zuerst ab.',
        );
        setBusy(false);
    };

    return (
        <div className="flex flex-col gap-4">
            <p>
                Bestätigen Sie in einem neuen Tab bei EduKSX-Ident und kehren
                Sie danach hierher zurück.
            </p>
            <div role="alert">
                {error ? <Alert variant="destructive">{error}</Alert> : null}
            </div>
            <div className="flex flex-wrap gap-2">
                <a
                    href={url}
                    target="_blank"
                    rel="noopener"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Bei EduKSX-Ident bestätigen (neuer Tab)
                </a>
                <Button loading={busy} onClick={() => void check()}>
                    Ich habe bestätigt
                </Button>
            </div>
        </div>
    );
}
