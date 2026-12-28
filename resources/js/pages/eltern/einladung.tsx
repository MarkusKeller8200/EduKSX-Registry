import { Head, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { PORTAL_BUTTON, PortalPanel } from '@/components/parent-portal';
import ParentLayout from '@/layouts/parent-layout';
import { forgetLinkToken, linkToken } from '@/lib/link-token';
import type { SharedProps } from '@/types/shared';

/**
 * Einstieg der eingeladenen zweiten Person (#846, U122, Auflage 2219): Das Token aus dem URL-Fragment bleibt nur im Speicher der Seite und
 * verschwindet sofort aus der Adresse. Sie sieht für gültige und ungültige Links gleich aus und nennt weder Kind noch einladende Person.
 */
export default function PersonInvitationStart({
    contact,
}: {
    contact: string;
}) {
    const { flash } = usePage<SharedProps>().props;
    const [token] = useState(() => linkToken() ?? '');
    const form = useForm({ token, code: '' });
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const error = errors.code ?? errors.token;

    useEffect(forgetLinkToken, []);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/eltern/einladung');
    };

    return (
        <ParentLayout hero={{ title: 'Ihre Angaben für die Schule' }}>
            <Head title="Einladung – Zugang Übertritt" />
            {flash.status ? null : (
                <PortalPanel title="Code eingeben">
                    {error ? (
                        <Alert variant="destructive" announce>
                            {error}
                        </Alert>
                    ) : null}
                    {token === '' ? (
                        error ? null : (
                            <p>
                                Bitte öffnen Sie den Link aus der E-Mail. Nur
                                damit können Sie den Code eingeben.
                            </p>
                        )
                    ) : (
                        <form
                            onSubmit={submit}
                            className="flex max-w-md flex-col gap-4"
                            noValidate
                        >
                            <p>
                                Den Code erhalten Sie direkt von der Person, die
                                Sie eingeladen hat. Er steht nicht in der
                                E-Mail.
                                {contact !== '' ? ` Schule: ${contact}.` : null}
                            </p>
                            <Field
                                label="Code"
                                hint="8 Zeichen, zum Beispiel ABCD EFGH. Gross- oder Kleinschreibung spielt keine Rolle."
                                error={
                                    error
                                        ? 'Bitte prüfen Sie den Code.'
                                        : undefined
                                }
                                required
                            >
                                <Input
                                    autoComplete="off"
                                    autoCapitalize="characters"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    maxLength={20}
                                    className="font-mono text-lg tracking-wider"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData('code', e.target.value)
                                    }
                                />
                            </Field>
                            <Button
                                type="submit"
                                size="lg"
                                className={PORTAL_BUTTON}
                                loading={form.processing}
                            >
                                Weiter
                            </Button>
                        </form>
                    )}
                </PortalPanel>
            )}
        </ParentLayout>
    );
}
