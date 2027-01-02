import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import { PageSection } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';

type Props = {
    stepUp: boolean;
    className: string;
    schoolName: string;
    contact: string;
    maskedEmail: string;
    minutes: number;
};

/** L1/L2: Code anfordern und eingeben; auch als erneute Bestätigung für die Rückseite (Step-up). */
export default function TransitionCode({
    stepUp,
    className,
    schoolName,
    contact,
    maskedEmail,
    minutes,
}: Props) {
    const form = useForm({ code: '' });
    // auch die Meldung nach «Code per E-Mail senden»
    const { errors } = usePage<{ errors: { code?: string } }>().props;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/uebertritt/code', { onFinish: () => form.reset('code') });
    };

    return (
        <TransitionLayout signedIn={stepUp}>
            <Head title="Code – Übertritt" />
            <PictureBand
                page="teacher_code"
                title={stepUp ? 'Code erneut bestätigen' : 'Anmelden mit Code'}
                badges={
                    <Badge variant="outline">
                        Klasse {className}, {schoolName}
                    </Badge>
                }
            >
                Übertritt in die Sekundarstufe
                {contact !== '' ? `, ${contact}` : null}.
            </PictureBand>
            {stepUp ? (
                <Alert variant="info">
                    Die Beilage «Fördermassnahmen» ist besonders geschützt.
                    Bitte bestätigen Sie mit einem neuen Code.
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Code anfordern"
                description={
                    <p>
                        Wir senden den Code an {maskedEmail}. Er gilt {minutes}{' '}
                        Minuten.
                    </p>
                }
                columns={1}
            >
                <div>
                    <Button
                        variant="outline"
                        size="lg"
                        onClick={() => router.post('/uebertritt/code/senden')}
                    >
                        Code per E-Mail senden
                    </Button>
                </div>
            </PageSection>
            <PageSection number={2} title="Code eingeben" columns={1}>
                <form
                    onSubmit={submit}
                    className="flex max-w-sm flex-col gap-4"
                >
                    <Field
                        label="Code aus der E-Mail"
                        hint="8 Zeichen, zum Beispiel ABCD EFGH."
                        error={form.errors.code ?? errors.code}
                        required
                    >
                        <Input
                            autoComplete="one-time-code"
                            autoCapitalize="characters"
                            maxLength={12}
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </Field>
                    <Button type="submit" size="lg" loading={form.processing}>
                        {stepUp ? 'Bestätigen' : 'Anmelden'}
                    </Button>
                </form>
            </PageSection>
        </TransitionLayout>
    );
}
