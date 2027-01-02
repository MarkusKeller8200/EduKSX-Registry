import { Head, useForm } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import { PageSection } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';

type Props = {
    student: { id: string; name: string; class: string };
    /** Kontakt der Sekundarschule aus den Einstellungen */
    contact: string;
};

/** Code der Schulverwaltung für die Beilage «Fördermassnahmen» (#1044, KONZEPT-IDENT UT9 d). Seitentitel ohne Namen. */
export default function SupplementCode({ student, contact }: Props) {
    const form = useForm({ code: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/uebertritt/kinder/${student.id}/rueckseite/code`, {
            onFinish: () => form.reset('code'),
        });
    };

    return (
        <TransitionLayout>
            <Head title="Code für die Beilage – Übertritt" />
            <PictureBand
                page="teacher_code"
                eyebrow={student.name}
                title="Beilage «Fördermassnahmen»"
                back={{
                    href: `/uebertritt/kinder/${student.id}`,
                    label: 'Zurück zum Formular',
                }}
                badges={<Badge variant="outline">{student.class}</Badge>}
            />
            <Alert variant="info">
                Die Beilage ist besonders geschützt. Den Code nennt Ihnen die
                Sekundarschule am Telefon oder persönlich, nie per E-Mail.
            </Alert>
            <PageSection number={1} title="Code verlangen" columns={1}>
                <p>
                    Melden Sie sich bei der Sekundarschule
                    {contact !== '' ? ` (${contact})` : ''}. Sie ruft Sie über
                    die Nummer Ihrer Schule zurück.
                </p>
            </PageSection>
            <PageSection number={2} title="Code eingeben" columns={1}>
                <form
                    onSubmit={submit}
                    className="flex max-w-sm flex-col gap-4"
                >
                    <Field
                        label="Code der Sekundarschule"
                        hint="Danach sind die Angaben 15 Minuten offen."
                        error={form.errors.code}
                        required
                    >
                        <Input
                            autoComplete="one-time-code"
                            autoCapitalize="characters"
                            maxLength={20}
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </Field>
                    <Button type="submit" size="lg" loading={form.processing}>
                        Beilage öffnen
                    </Button>
                </form>
            </PageSection>
        </TransitionLayout>
    );
}
