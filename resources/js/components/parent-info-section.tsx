import { router, usePage } from '@inertiajs/react';
import { Alert, Badge, Checkbox, Field, Input, Textarea } from '@eduksx/ui';
import { useState } from 'react';
import { PageSection, SectionNote } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

/** Elterninfo der Klasse (#291 L5, #294 L8): Text der Einladung und Freigabe der provisorischen Zuteilung. */
export type ParentInfo = {
    subject: string;
    intro: string;
    lock_version: number;
    /** Elternzugang und Systemschalter in den Haupteinstellungen an */
    provisional_allowed: boolean;
    provisional_released: boolean;
    max_subject: number;
    max_intro: number;
};

const DEFAULT_SUBJECT = 'Einladung zum Gespräch Übertritt';
const DEFAULT_INTRO =
    'Wir laden Sie zum Gespräch über den Übertritt in die Sekundarstufe ein.';

/**
 * Abschnitt «Text der Einladung» (Entscheid F4, Auflagen 1120–1122): Betreff und Einleitung frei formuliert, der feste
 * Rahmen (Anrede, Termin, Link, Gültigkeit, Code-Hinweis, «nicht weiterleiten») kommt immer von der Registry. Die
 * Vorschau zeigt die Mail für eine Person, wie sie versendet wird. Dazu die Freigabe der provisorischen Zuteilung für
 * die Eltern der Klasse (F1, Auflage 1110): nur wählbar, wenn die Schule sie in den Haupteinstellungen erlaubt.
 */
export default function ParentInfoSection({
    info,
    number,
}: {
    info: ParentInfo;
    number: number;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [subject, setSubject] = useState(info.subject);
    const [intro, setIntro] = useState(info.intro);
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const shownSubject = subject.trim() || DEFAULT_SUBJECT;
    const shownIntro = intro.trim() || DEFAULT_INTRO;
    const dirty = hasChanges(
        { subject, intro },
        { subject: info.subject, intro: info.intro },
    );

    return (
        <PageSection
            number={number}
            title="Text der Einladung"
            description={
                <>
                    <p>
                        Betreff und Einleitung formulieren Sie selbst. Den
                        Termin, den Link zum Elternzugang, die Gültigkeit und
                        den Hinweis auf den Code fügt die Registry immer an.
                        Leer lassen = Text der Schule.
                    </p>
                    <SectionNote>
                        Bitte keine Namen von Kindern, keine Noten und keine
                        Angaben zur Gesundheit: Die E-Mail geht an alle Eltern
                        der Klasse, je Person einzeln.
                    </SectionNote>
                    {info.provisional_allowed ? (
                        <SectionNote>
                            Die provisorische Zuteilung steht nie in der E-Mail.
                            Mit der Freigabe sehen die Eltern sie nur im
                            Elternzugang, mit dem Vermerk «provisorisch».
                        </SectionNote>
                    ) : null}
                </>
            }
        >
            <div className="flex flex-col gap-6">
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.put(
                            '/uebertritt/eltern/text',
                            { lock_version: info.lock_version, subject, intro },
                            options,
                        );
                    }}
                >
                    {errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {errors.lock_version}
                        </Alert>
                    ) : null}
                    <Field
                        label="Betreff"
                        hint={`Höchstens ${info.max_subject} Zeichen. Leer = «${DEFAULT_SUBJECT}».`}
                        error={errors.subject}
                    >
                        <Input
                            value={subject}
                            maxLength={info.max_subject}
                            placeholder={DEFAULT_SUBJECT}
                            onChange={(e) => setSubject(e.target.value)}
                        />
                    </Field>
                    <Field
                        label="Einleitung"
                        hint={`Höchstens ${info.max_intro} Zeichen (${intro.length} verwendet).`}
                        error={errors.intro}
                    >
                        <Textarea
                            rows={5}
                            value={intro}
                            maxLength={info.max_intro}
                            placeholder={DEFAULT_INTRO}
                            onChange={(e) => setIntro(e.target.value)}
                        />
                    </Field>
                    <div className="flex flex-wrap items-center gap-2">
                        <SaveButton
                            changed={dirty}
                            type="submit"
                            loading={busy}
                        >
                            Text speichern
                        </SaveButton>
                        {dirty ? (
                            <Badge variant="warning">nicht gespeichert</Badge>
                        ) : null}
                    </div>
                    <figure className="rounded-md border bg-muted/40 p-4 text-sm">
                        <figcaption className="mb-2 font-medium">
                            Vorschau (Beispiel für eine Person)
                        </figcaption>
                        <p>
                            <span className="text-muted-foreground">
                                Betreff:
                            </span>{' '}
                            {shownSubject}
                        </p>
                        <div className="mt-3 flex flex-col gap-3 whitespace-pre-line">
                            <p>Guten Tag Vorname</p>
                            <p>{shownIntro}</p>
                            <p className="text-muted-foreground">
                                Termin bzw. «Bitte wählen Sie online einen
                                Termin.»
                            </p>
                            <p className="text-muted-foreground">
                                Link zum Elternzugang, Hinweis auf den Code vom
                                Brief, Gültigkeit, «Bitte leiten Sie diese
                                E-Mail nicht weiter.»
                            </p>
                            {info.provisional_released ? (
                                <p className="text-muted-foreground">
                                    Im Elternzugang sehen Sie zudem die
                                    provisorische Zuteilung der
                                    Klassenlehrperson. Massgebend ist der
                                    Zuteilungsentscheid nach dem Gespräch.
                                </p>
                            ) : null}
                            <p>
                                Freundliche Grüsse
                                <br />
                                Ihre Schule
                            </p>
                        </div>
                    </figure>
                </form>
                <div className="flex flex-col gap-2 border-t pt-4">
                    <h3 className="font-medium">Provisorische Zuteilung</h3>
                    {info.provisional_allowed ? (
                        <>
                            <Checkbox
                                label="Eltern sehen die provisorische Zuteilung im Elternzugang"
                                checked={info.provisional_released}
                                disabled={busy}
                                onChange={(e) =>
                                    router.put(
                                        '/uebertritt/eltern/freigabe',
                                        {
                                            lock_version: info.lock_version,
                                            released: e.target.checked,
                                        },
                                        // ungespeicherten Text der Einladung behalten
                                        { ...options, preserveState: true },
                                    )
                                }
                            />
                            <p className="text-sm text-muted-foreground">
                                Gezeigt werden nur Abteilung und Stufen aus
                                «Zuteilung», bis Sie den Zuteilungsentscheid 1
                                erfassen. Sie können die Freigabe jederzeit
                                zurücknehmen.
                            </p>
                            {errors.released ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.released}
                                </p>
                            ) : null}
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Die Schule hat diese Funktion in den
                            Haupteinstellungen nicht eingeschaltet. Die Eltern
                            sehen die provisorische Zuteilung nicht.
                        </p>
                    )}
                </div>
            </div>
        </PageSection>
    );
}
