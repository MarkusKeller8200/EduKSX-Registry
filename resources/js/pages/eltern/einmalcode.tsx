import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import { PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import { useParentText } from '@/lib/parent-language';

/**
 * Schritt 2 der Anmeldung im Elternzugang (#322, EduKSX-Architektur RO21 b): Einmalcode aus der E-Mail. Zeigt nur die
 * gekürzte Adresse und die Gültigkeit, keine Personendaten zum Kind. Ein neuer Code entsteht über Schritt 1 (Code vom
 * Brief erneut eingeben).
 */
export default function ParentOneTimeCode({
    maskedEmail,
    minutes,
    withoutLetter,
}: {
    maskedEmail: string;
    minutes: number;
    /** Systemschalter «ohne Brief» (#745) */
    withoutLetter: boolean;
}) {
    const { t, ts } = useParentText();
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/eltern/einmalcode', {
            onSuccess: () => form.reset('code'),
        });
    };

    const error = form.errors.code;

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
            <PageSection
                number={2}
                title={t('Code aus der E-Mail eingeben')}
                columns={1}
                description={
                    <p>
                        {/* ohne Adresse: auf Anforderung (#745), gleich für jeden Link */}
                        {maskedEmail !== ''
                            ? t(
                                  'Wir haben Ihnen einen Code an {0} gesendet.',
                                  maskedEmail,
                              )
                            : t('Geben Sie den Code aus der E-Mail ein.')}{' '}
                        {t(
                            'Er gilt {0} Minuten und nur einmal. Die E-Mail kann einen Moment dauern; sehen Sie auch im Spam-Ordner nach.',
                            minutes,
                        )}
                    </p>
                }
            >
                <form
                    onSubmit={submit}
                    className="flex max-w-sm flex-col gap-4"
                    noValidate
                >
                    {error ? (
                        <Alert variant="destructive" announce>
                            {ts(error)}
                        </Alert>
                    ) : null}
                    <Field
                        label={t('Code aus der E-Mail')}
                        hint={t(
                            '8 Zeichen, zum Beispiel ABCD EFGH. Gross- oder Kleinschreibung spielt keine Rolle.',
                        )}
                        error={
                            error ? t('Bitte prüfen Sie den Code.') : undefined
                        }
                        required
                    >
                        <Input
                            autoComplete="one-time-code"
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
                    <Button type="submit" size="lg" loading={form.processing}>
                        {t('Anmelden')}
                    </Button>
                </form>
                <p className="text-sm text-muted-foreground">
                    {t('Keine E-Mail erhalten oder Code abgelaufen?')}{' '}
                    <Link href="/eltern/code" className="underline">
                        {t('Neuen Code anfordern')}
                    </Link>{' '}
                    {withoutLetter && maskedEmail === ''
                        ? t(
                              '(frühestens nach gut einer Minute). Kommt nichts an, wenden Sie sich an die Klassenlehrperson.',
                          )
                        : t(
                              '(Sie geben dazu den Code vom Brief nochmals ein; ein neuer Code ist frühestens nach einer Minute möglich).',
                          )}
                </p>
            </PageSection>
        </ParentLayout>
    );
}
