import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';

/**
 * Einstieg und Code-Eingabe des Elternzugangs (#224 E1b, Auflagen 734, 735), Schritt 1 von 2 (#322: danach
 * Einmalcode per Mail auf `eltern/einmalcode`): Das Token steht im URL-Fragment (#t=…),
 * wird per POST übergeben und sofort aus der Adresse entfernt. Die Seite zeigt nur einen neutralen Titel, das
 * Eingabefeld und Hilfe – keinen Namen, keine Klasse, keine Schule, keinen Ort – und sieht für gültige und ungültige
 * Links gleich aus.
 */
export default function ParentCode({
    pending,
    signedIn,
    withoutLetter,
    contact,
}: {
    pending: boolean;
    signedIn: boolean;
    /** Systemschalter «ohne Brief» (#745), gleich für jeden Link */
    withoutLetter: boolean;
    contact: string;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [hasToken] = useState(() =>
        typeof window !== 'undefined'
            ? new URLSearchParams(window.location.hash.slice(1)).has('t')
            : false,
    );
    const form = useForm({ code: '' });
    const request = useForm({});

    useEffect(() => {
        const token = new URLSearchParams(window.location.hash.slice(1)).get(
            't',
        );
        if (window.location.hash) {
            // Token nie in Adresszeile oder Verlauf stehen lassen
            window.history.replaceState(null, '', window.location.pathname);
        }
        if (token) {
            router.post('/eltern', { token });
        } else if (signedIn) {
            router.visit('/eltern/uebersicht');
        }
    }, [signedIn]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // nur nach Erfolg leeren: bei einem Tippfehler bleibt der Code zum Korrigieren stehen
        form.post('/eltern/code', { onSuccess: () => form.reset('code') });
    };

    const wait = (form.errors as Record<string, string | undefined>).wait;
    const error = form.errors.code ?? errors.token;

    return (
        <ParentLayout>
            <Head title="Zugang Übertritt" />
            <PageBand title="Zugang Übertritt">
                Angaben zum Übertritt in die Sekundarstufe für
                Erziehungsberechtigte.
                {contact !== '' ? ` Absender: ${contact}.` : null}
            </PageBand>
            {hasToken && !pending && !error ? (
                <p aria-busy="true">Wird geladen …</p>
            ) : pending ? (
                <PageSection
                    number={1}
                    title="Code eingeben"
                    columns={1}
                    description={
                        <p>
                            Den Code finden Sie auf dem Brief der Schule. Er
                            gilt nur zusammen mit dem Link aus Ihrer E-Mail.
                            Danach senden wir Ihnen einen kurzen Code per
                            E-Mail.
                        </p>
                    }
                >
                    <form
                        onSubmit={submit}
                        className="flex max-w-sm flex-col gap-4"
                        noValidate
                    >
                        {wait ? (
                            <Alert variant="warning" announce>
                                {wait}
                            </Alert>
                        ) : null}
                        {error ? (
                            <Alert variant="destructive" announce>
                                {error}
                            </Alert>
                        ) : null}
                        <Field
                            label="Code vom Brief"
                            hint="11 Zeichen, zum Beispiel ABCDE-FGHJK-M. Gross- oder Kleinschreibung spielt keine Rolle."
                            error={
                                error ? 'Bitte prüfen Sie den Code.' : undefined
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
                            loading={form.processing}
                        >
                            Weiter
                        </Button>
                    </form>
                    {withoutLetter ? (
                        <div className="flex max-w-sm flex-col gap-3 border-t border-border pt-4">
                            <h3 className="font-semibold">
                                Anmeldung ohne Brief
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Nur, wenn Sie das mit der Klassenlehrperson
                                vereinbart haben: Wir senden Ihnen einen kurzen
                                Code per E-Mail.
                            </p>
                            <Button
                                variant="outline"
                                size="lg"
                                loading={request.processing}
                                onClick={() =>
                                    request.post('/eltern/code/anfordern')
                                }
                            >
                                Code per E-Mail anfordern
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : (
                <PageSection
                    number={1}
                    title="So melden Sie sich an"
                    columns={1}
                >
                    {error ? (
                        <Alert variant="destructive" announce>
                            {error}
                        </Alert>
                    ) : null}
                    <ol className="flex list-decimal flex-col gap-2 pl-5">
                        <li>
                            Öffnen Sie den persönlichen Link aus der E-Mail der
                            Schule.
                        </li>
                        <li>
                            Geben Sie den Code vom Brief der Schule ein.
                            {withoutLetter
                                ? ' Ist die Anmeldung ohne Brief vereinbart, fordern Sie stattdessen einen Code per E-Mail an.'
                                : null}
                        </li>
                        <li>
                            Geben Sie den kurzen Code ein, den wir Ihnen dann
                            per E-Mail senden.
                        </li>
                    </ol>
                    <p className="text-sm text-muted-foreground">
                        Fehlt die E-Mail oder der Brief, wenden Sie sich bitte
                        an die Klassenlehrperson.
                    </p>
                </PageSection>
            )}
        </ParentLayout>
    );
}
