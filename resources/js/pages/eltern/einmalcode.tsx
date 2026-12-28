import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';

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
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/eltern/einmalcode', {
            onSuccess: () => form.reset('code'),
        });
    };

    const error = form.errors.code;

    return (
        <ParentLayout>
            <Head title="Zugang Übertritt" />
            <PageBand title="Zugang Übertritt">
                Angaben zum Übertritt in die Sekundarstufe für
                Erziehungsberechtigte.
            </PageBand>
            <PageSection
                number={2}
                title="Code aus der E-Mail eingeben"
                columns={1}
                description={
                    <p>
                        {/* ohne Adresse: auf Anforderung (#745), gleich für jeden Link */}
                        {maskedEmail !== ''
                            ? `Wir haben Ihnen einen Code an ${maskedEmail} gesendet.`
                            : 'Geben Sie den Code aus der E-Mail ein.'}{' '}
                        Er gilt {minutes} Minuten und nur einmal. Die E-Mail
                        kann einen Moment dauern; sehen Sie auch im Spam-Ordner
                        nach.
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
                            {error}
                        </Alert>
                    ) : null}
                    <Field
                        label="Code aus der E-Mail"
                        hint="8 Zeichen, zum Beispiel ABCD EFGH. Gross- oder Kleinschreibung spielt keine Rolle."
                        error={error ? 'Bitte prüfen Sie den Code.' : undefined}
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
                        Anmelden
                    </Button>
                </form>
                <p className="text-sm text-muted-foreground">
                    Keine E-Mail erhalten oder Code abgelaufen?{' '}
                    <Link href="/eltern/code" className="underline">
                        Neuen Code anfordern
                    </Link>{' '}
                    {withoutLetter && maskedEmail === ''
                        ? '(frühestens nach gut einer Minute). Kommt nichts an, wenden Sie sich an die Klassenlehrperson.'
                        : '(Sie geben dazu den Code vom Brief nochmals ein; ein neuer Code ist frühestens nach einer Minute möglich).'}
                </p>
            </PageSection>
        </ParentLayout>
    );
}
