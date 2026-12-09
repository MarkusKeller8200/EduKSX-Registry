import { Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Field,
    Input,
    buttonClasses,
} from '@eduksx/ui';
import type { FormEvent } from 'react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import type { SharedProps } from '@/types/shared';

type Props = {
    entered: boolean;
    samples: string[];
};

/**
 * Einstieg in die Demo (#162, Entscheid 1): gemeinsamer Demo-Code und Angaben zur besuchenden Person. Schule, Name und
 * E-Mail gehen nur als Meldung an den Entwickler; in der Demo selbst bleibt davon nichts.
 */
export default function DemoStart({ entered, samples }: Props) {
    const { flash } = usePage<SharedProps>().props;
    const form = useForm({
        code: '',
        school: '',
        name: '',
        email: '',
        accepted: false,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/demo', { onFinish: () => form.reset('code') });
    };

    return (
        <InfoLayout
            title="Demo von EduKSX-Registry"
            lead="Probieren Sie den ganzen Übertritt mit erfundenen Daten aus – in allen Rollen, ohne dass eine Mail versendet wird."
        >
            {flash.status ? (
                <Alert variant="info" announce>
                    {flash.status}
                </Alert>
            ) : null}
            {entered ? (
                <InfoSection id="weiter" title="Sie sind in der Demo">
                    <p>
                        Über das Banner wechseln Sie die Rolle oder öffnen die
                        Sicht einer Klassenlehrperson. Alle Mails finden Sie im
                        Demo-Postfach.
                    </p>
                    <p className="flex flex-wrap gap-3">
                        <Link
                            href="/verwaltung/einschulungen"
                            className={buttonClasses({ variant: 'default' })}
                        >
                            Zur Verwaltung
                        </Link>
                        <Link
                            href="/demo/postfach"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Demo-Postfach
                        </Link>
                    </p>
                </InfoSection>
            ) : (
                <section
                    aria-labelledby="einstieg"
                    className="flex max-w-md flex-col gap-4"
                >
                    <h2 id="einstieg" className="text-lg font-semibold">
                        Demo starten
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Den Demo-Code erhalten Sie vom Entwickler von
                        EduKSX-Registry.
                    </p>
                    <div className="flex flex-col gap-2 rounded-md border p-3 text-sm">
                        <p className="font-semibold">
                            Was mit Ihren Angaben geschieht
                        </p>
                        <ul className="list-disc space-y-1 pl-5">
                            <li>
                                Schule, Name und E-Mail gehen einmal per Mail an
                                den Entwickler von EduKSX-Registry (Kontakt
                                unter{' '}
                                <Link
                                    href="/hilfe"
                                    className="underline underline-offset-2"
                                >
                                    Hilfe
                                </Link>
                                ).
                            </li>
                            <li>
                                Zweck: Rückfragen zur Demo und zum Einsatz an
                                Ihrer Schule. Keine Werbung, kein Newsletter,
                                keine Weitergabe.
                            </li>
                            <li>
                                Die Mail liegt im Postfach des Entwicklers und
                                bei dessen Mailanbieter; sie wird gelöscht,
                                sobald sie nicht mehr nötig ist, spätestens nach
                                12 Monaten – auf Wunsch per Mail sofort.
                            </li>
                            <li>
                                In der Demo selbst werden die Angaben nicht
                                gespeichert. Wie bei jeder Website protokolliert
                                der Hoster Zugriffe mit IP-Adresse.
                            </li>
                        </ul>
                    </div>
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <Field
                            label="Demo-Code"
                            error={form.errors.code}
                            required
                        >
                            <Input
                                autoComplete="off"
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Schule"
                            error={form.errors.school}
                            required
                        >
                            <Input
                                autoComplete="organization"
                                value={form.data.school}
                                onChange={(e) =>
                                    form.setData('school', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Name" error={form.errors.name} required>
                            <Input
                                autoComplete="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="E-Mail"
                            error={form.errors.email}
                            required
                        >
                            <Input
                                type="email"
                                autoComplete="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                            />
                        </Field>
                        <Checkbox
                            label="Ich gebe in der Demo nur erfundene Daten ein. Mir ist bewusst, dass andere Besuchende meine Eingaben sehen und dass alles jede Nacht gelöscht wird."
                            checked={form.data.accepted}
                            onChange={(e) =>
                                form.setData('accepted', e.target.checked)
                            }
                        />
                        {form.errors.accepted ? (
                            <p
                                className="text-sm text-destructive"
                                role="alert"
                            >
                                {form.errors.accepted}
                            </p>
                        ) : null}
                        <Button type="submit" loading={form.processing}>
                            Demo starten
                        </Button>
                    </form>
                </section>
            )}
            <InfoSection id="so-gehts" title="So funktioniert die Demo">
                <ul className="list-disc space-y-1 pl-5">
                    <li>
                        Sie starten als «Test Alle Rollen» und wechseln über das
                        Banner in jede Rolle, auch in die Sicht einer
                        Klassenlehrperson oder der Primarschulverwaltung.
                    </li>
                    <li>
                        Für den Import der Schülerlisten stehen erfundene
                        Beispieldateien bereit.
                    </li>
                    <li>
                        Mails landen im Demo-Postfach; Links darin lassen sich
                        direkt öffnen.
                    </li>
                    <li>
                        Wo sonst die Authenticator-App einen Code liefert, steht
                        der Bestätigungscode im Banner.
                    </li>
                    <li>
                        Digitale Unterschrift und Übertragung ins
                        Schulverwaltungsprogramm sind nur simuliert.
                    </li>
                </ul>
            </InfoSection>
            {samples.length > 0 ? (
                <InfoSection id="beispieldateien" title="Beispieldateien">
                    <ul className="list-disc space-y-1 pl-5">
                        {samples.map((file) => (
                            <li key={file}>
                                <a
                                    href={`/demo/beispieldateien/${file}`}
                                    className="underline underline-offset-2"
                                    download
                                >
                                    {file}
                                </a>
                            </li>
                        ))}
                    </ul>
                </InfoSection>
            ) : null}
        </InfoLayout>
    );
}
