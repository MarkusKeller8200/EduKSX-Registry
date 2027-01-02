import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import { forgetLinkToken, linkToken } from '@/lib/link-token';
import { useParentText } from '@/lib/parent-language';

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
    const { t, ts } = useParentText();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [hasToken] = useState(() => linkToken() !== null);
    const form = useForm({ code: '' });
    const request = useForm({});

    useEffect(() => {
        const token = linkToken();
        forgetLinkToken();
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
        <ParentLayout
            hero={{
                title: t('Zugang Übertritt'),
                subtitle: t(
                    'Angaben zum Übertritt in die Sekundarstufe für Erziehungsberechtigte.',
                ),
            }}
        >
            <Head title={t('Zugang Übertritt')} />
            {/* unter dem Bild: Name und Anschrift der Schule sind dafür zu lang */}
            {contact !== '' ? (
                <p className="text-sm text-muted-foreground">
                    {t(' Absender: {0}.', contact).trim()}
                </p>
            ) : null}
            {hasToken && !pending && !error ? (
                <p aria-busy="true">{t('Wird geladen …')}</p>
            ) : pending ? (
                <PageSection
                    number={1}
                    title={t('Code eingeben')}
                    columns={1}
                    description={
                        <p>
                            {t(
                                'Den Code finden Sie auf dem Brief der Schule. Er gilt nur zusammen mit dem Link aus Ihrer E-Mail. Danach senden wir Ihnen einen kurzen Code per E-Mail.',
                            )}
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
                                {ts(wait)}
                            </Alert>
                        ) : null}
                        {error ? (
                            <Alert variant="destructive" announce>
                                {ts(error)}
                            </Alert>
                        ) : null}
                        <Field
                            label={t('Code vom Brief')}
                            hint={t(
                                '13 Zeichen, zum Beispiel ABCDE-FGHJK-MNP. Gross- oder Kleinschreibung spielt keine Rolle.',
                            )}
                            error={
                                error
                                    ? t('Bitte prüfen Sie den Code.')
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
                            loading={form.processing}
                        >
                            {t('Weiter')}
                        </Button>
                    </form>
                    {withoutLetter ? (
                        <div className="flex max-w-sm flex-col gap-3 border-t border-border pt-4">
                            <h3 className="font-semibold">
                                {t('Anmeldung ohne Brief')}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'Nur, wenn Sie das mit der Klassenlehrperson vereinbart haben: Wir senden Ihnen einen kurzen Code per E-Mail.',
                                )}
                            </p>
                            <Button
                                variant="outline"
                                size="lg"
                                loading={request.processing}
                                onClick={() =>
                                    request.post('/eltern/code/anfordern')
                                }
                            >
                                {t('Code per E-Mail anfordern')}
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : (
                <PageSection
                    number={1}
                    title={t('So melden Sie sich an')}
                    columns={1}
                >
                    {error ? (
                        <Alert variant="destructive" announce>
                            {ts(error)}
                        </Alert>
                    ) : null}
                    <ol className="flex list-decimal flex-col gap-2 pl-5">
                        <li>
                            {t(
                                'Öffnen Sie den persönlichen Link aus der E-Mail der Schule.',
                            )}
                        </li>
                        <li>
                            {t('Geben Sie den Code vom Brief der Schule ein.')}
                            {withoutLetter
                                ? t(
                                      ' Ist die Anmeldung ohne Brief vereinbart, fordern Sie stattdessen einen Code per E-Mail an.',
                                  )
                                : null}
                        </li>
                        <li>
                            {t(
                                'Geben Sie den kurzen Code ein, den wir Ihnen dann per E-Mail senden.',
                            )}
                        </li>
                    </ol>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Fehlt die E-Mail oder der Brief, wenden Sie sich bitte an die Klassenlehrperson.',
                        )}
                    </p>
                </PageSection>
            )}
        </ParentLayout>
    );
}
