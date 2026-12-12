import { Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Field,
    Input,
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import type { FormEvent } from 'react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    /** Bestätigungsseite nach dem Senden */
    sent: boolean;
    /** Höchstlänge der Nachricht */
    messageMax: number;
    /** Verantwortliche:r Empfänger:in (REGISTRY_DEMO_CONTACT, Auflage 812) */
    contact: string | null;
};

/**
 * Formular «Ich habe Interesse» der Demo (#240, Auflagen 812–815): Angaben gehen genau einmal per Mail an die
 * Entwicklung von EduKSX-Registry; die Demo speichert davon nichts. Hinweis zu Empfänger, Zweck und Aufbewahrung vor
 * dem Absenden. Das Feld «homepage» ist ein Lockfeld gegen automatische Einträge (für Menschen unsichtbar).
 */
export default function DemoInteresse({ sent, messageMax, contact }: Props) {
    const form = useForm({
        school: '',
        name: '',
        role: '',
        email: '',
        phone: '',
        message: '',
        homepage: '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/demo/interesse', { preserveScroll: true });
    };

    if (sent) {
        return (
            <InfoLayout
                title="Vielen Dank für Ihr Interesse"
                lead="Ihre Nachricht ist unterwegs. Wir melden uns bei Ihnen."
            >
                <InfoSection id="gesendet" title="Wie es weitergeht">
                    <p>
                        Ihre Angaben sind einmal per E-Mail an {contact}{' '}
                        gegangen. In der Demo ist davon nichts gespeichert.
                    </p>
                    <p>
                        <Link
                            href="/"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Zur Startseite
                        </Link>
                    </p>
                </InfoSection>
            </InfoLayout>
        );
    }

    return (
        <InfoLayout
            title="Ich habe Interesse"
            lead="Sie möchten Registry an Ihrer Schule einsetzen oder mehr erfahren? Schreiben Sie uns."
        >
            <section
                aria-labelledby="hinweis"
                className="flex max-w-prose flex-col gap-2 rounded-md border p-3 text-sm"
            >
                <h2 id="hinweis" className="font-semibold">
                    Was mit Ihren Angaben geschieht
                </h2>
                <ul className="list-disc space-y-1 pl-5">
                    <li>
                        Verantwortlich und Empfänger: {contact}. Die Angaben
                        gehen einmal per E-Mail dorthin (auch unter{' '}
                        <Link
                            href="/hilfe#kontakt"
                            className="underline underline-offset-2"
                        >
                            Hilfe
                        </Link>
                        ).
                    </li>
                    <li>
                        Zweck: Kontaktaufnahme zu Registry. Keine Werbung, kein
                        Newsletter, keine Weitergabe.
                    </li>
                    <li>
                        Die E-Mail wird beim Empfänger höchstens 12 Monate
                        aufbewahrt und auf Wunsch sofort gelöscht.
                    </li>
                    <li>
                        Die Demo speichert die Angaben nicht. Wie bei jeder
                        Website protokolliert der Hoster Zugriffe mit
                        IP-Adresse.
                    </li>
                </ul>
            </section>
            {errors.interest ? (
                <Alert variant="destructive" announce>
                    {errors.interest}
                </Alert>
            ) : null}
            <form
                onSubmit={submit}
                className="flex max-w-md flex-col gap-4"
                noValidate
            >
                <Field label="Schule" error={form.errors.school} required>
                    <Input
                        autoComplete="organization"
                        maxLength={120}
                        value={form.data.school}
                        onChange={(e) => form.setData('school', e.target.value)}
                    />
                </Field>
                <Field label="Name" error={form.errors.name} required>
                    <Input
                        autoComplete="name"
                        maxLength={120}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Funktion"
                    hint="Zum Beispiel Schulleitung, Schulverwaltung oder Schulpflege."
                    error={form.errors.role}
                    required
                >
                    <Input
                        autoComplete="organization-title"
                        maxLength={120}
                        value={form.data.role}
                        onChange={(e) => form.setData('role', e.target.value)}
                    />
                </Field>
                <Field label="E-Mail" error={form.errors.email} required>
                    <Input
                        type="email"
                        autoComplete="email"
                        maxLength={190}
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field label="Telefon (freiwillig)" error={form.errors.phone}>
                    <Input
                        type="tel"
                        autoComplete="tel"
                        maxLength={40}
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                    />
                </Field>
                <Field
                    label="Nachricht (freiwillig)"
                    hint={`Höchstens ${messageMax} Zeichen. Bitte keine Angaben über Kinder.`}
                    error={form.errors.message}
                >
                    <Textarea
                        rows={5}
                        maxLength={messageMax}
                        value={form.data.message}
                        onChange={(e) =>
                            form.setData('message', e.target.value)
                        }
                    />
                </Field>
                <div className="hidden" aria-hidden="true">
                    <label>
                        Homepage (bitte leer lassen)
                        <input
                            type="text"
                            name="homepage"
                            tabIndex={-1}
                            autoComplete="off"
                            value={form.data.homepage}
                            onChange={(e) =>
                                form.setData('homepage', e.target.value)
                            }
                        />
                    </label>
                </div>
                <Button
                    type="submit"
                    loading={form.processing}
                    className="self-start"
                >
                    Absenden
                </Button>
            </form>
        </InfoLayout>
    );
}
