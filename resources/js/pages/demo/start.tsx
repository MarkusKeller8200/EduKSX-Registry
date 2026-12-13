import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Field, Input, buttonClasses } from '@eduksx/ui';
import type { FormEvent } from 'react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import type { SharedProps } from '@/types/shared';

type Props = {
    entered: boolean;
    /** Demo-Code verlangt (nur wenn auf dem Server gesetzt) */
    codeRequired: boolean;
    /** Vorlage mit den Zufallsdaten bereit */
    ready: boolean;
    samples: string[];
};

/**
 * Einstieg in die Demo (#162, #240): ein Knopf, ohne Angaben; nur wenn auf dem Server ein Demo-Code gesetzt ist, ein
 * Feld dafür. Jeder Besuch erhält eine eigene Spielwiese mit erfundenen Daten, die spätestens um Mitternacht gelöscht
 * wird (Auflage 825).
 */
export default function DemoStart({
    entered,
    codeRequired,
    ready,
    samples,
}: Props) {
    const { flash, demo } = usePage<SharedProps>().props;
    const form = useForm({ code: '', rundgang: false });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Knopf «Geführter Rundgang» oder «Frei ausprobieren» (#271)
        const submitter = (event.nativeEvent as SubmitEvent).submitter;
        const tour = submitter?.getAttribute('value') === 'rundgang';
        form.transform((data) => ({ ...data, rundgang: tour }));
        form.post('/demo', { onFinish: () => form.reset('code') });
    };

    return (
        <InfoLayout
            title="Demo von EduKSX-Registry"
            lead="Probieren Sie den ganzen Übertritt mit erfundenen Daten aus – in allen Rollen, ohne Konto und ohne dass eine Mail versendet wird."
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
                        {demo?.tour ? null : (
                            <Button
                                onClick={() => router.post('/demo/rundgang')}
                            >
                                Geführter Rundgang
                            </Button>
                        )}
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
                    <p className="text-sm text-muted-foreground">
                        «Demo neu starten» löscht Ihre Eingaben und beginnt mit
                        frischen Beispieldaten.
                    </p>
                    <form onSubmit={submit}>
                        <Button
                            type="submit"
                            variant="ghost"
                            loading={form.processing}
                        >
                            Demo neu starten
                        </Button>
                    </form>
                </InfoSection>
            ) : (
                <section
                    aria-labelledby="einstieg"
                    className="flex max-w-md flex-col gap-4"
                >
                    <h2 id="einstieg" className="text-lg font-semibold">
                        Demo starten
                    </h2>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        <li>
                            Sie erhalten eine eigene Demo mit erfundenen
                            Beispieldaten. Ihre Eingaben sieht niemand sonst.
                        </li>
                        <li>
                            <strong>Bitte keine echten Namen eingeben.</strong>{' '}
                            Eingaben werden spätestens um Mitternacht gelöscht,
                            nach 4 Stunden ohne Nutzung schon früher.
                        </li>
                        <li>
                            Sie brauchen kein Konto und geben keine Angaben zu
                            Ihrer Person an. Wie bei jeder Website protokolliert
                            der Hoster Zugriffe mit IP-Adresse.
                        </li>
                    </ul>
                    {errors.demo ? (
                        <Alert variant="warning" announce>
                            {errors.demo}
                        </Alert>
                    ) : null}
                    {!ready ? (
                        <Alert variant="info">
                            Die Demo wird gerade vorbereitet. Bitte versuchen
                            Sie es in einigen Minuten nochmals.
                        </Alert>
                    ) : null}
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {codeRequired ? (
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
                        ) : null}
                        <div className="flex flex-wrap gap-3">
                            <Button
                                type="submit"
                                value="rundgang"
                                loading={form.processing}
                                disabled={!ready || form.processing}
                            >
                                Geführter Rundgang
                            </Button>
                            <Button
                                type="submit"
                                value="frei"
                                variant="outline"
                                disabled={!ready || form.processing}
                            >
                                Frei ausprobieren
                            </Button>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Der Rundgang führt Sie Schritt für Schritt durch den
                            ganzen Übertritt, mit vorbereiteten Beispielen; Sie
                            müssen nichts selbst eingeben.
                        </p>
                    </form>
                </section>
            )}
            {demo?.interest ? (
                <InfoSection id="interesse" title="Registry an Ihrer Schule?">
                    <p>
                        Möchten Sie mehr erfahren oder Registry vorgestellt
                        bekommen? Schreiben Sie uns.
                    </p>
                    <p>
                        <Link
                            href="/demo/interesse"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Ich habe Interesse
                        </Link>
                    </p>
                </InfoSection>
            ) : null}
            <InfoSection id="so-gehts" title="So funktioniert die Demo">
                <ul className="list-disc space-y-1 pl-5">
                    <li>
                        Sie starten als «Test Alle Rollen» und wechseln über das
                        Banner in jede Rolle, auch in die Sicht einer
                        Klassenlehrperson oder der Primarschulverwaltung.
                    </li>
                    <li>
                        Eine laufende Einschulung mit erfundenen Kindern in
                        allen Ständen ist schon da: offene Listen, Formulare in
                        Arbeit und abgeschlossen, Zuteilungsentscheide,
                        Zweitgespräche, Entscheide der Schulpflege und
                        Klasseneinteilung.
                    </li>
                    <li>
                        Mails landen in Ihrem Demo-Postfach; Links darin lassen
                        sich direkt öffnen.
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
                    <p>
                        Erfundene Listen, um den Import selbst auszuprobieren.
                    </p>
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
