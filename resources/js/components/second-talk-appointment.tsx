import { useForm } from '@inertiajs/react';
import { Alert, Field, Input } from '@eduksx/ui';
import { formatDate } from '@/types/shared';
import { MailPreview } from '@/components/mail-preview';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';
import { talkLabel } from '@/lib/second-talk';

export type SecondTalkProps = {
    /** Stand der Planung für «Termin speichern» (#215) */
    lock_version: number;
    /** Termin von der Klassenlehrperson eingetragen */
    scheduled_by_teacher: boolean;
    /** vor Ablauf der Frist und in offener Einschulung */
    editable: boolean;
    scheduled_at: string | null;
    /** Datum (Y-m-d) und Zeit (H:i) in Europe/Zurich */
    date: string | null;
    time: string | null;
    place: string | null;
    secondary_teacher_name: string;
    /** aus der Liste der Schulleitung (#222), sonst leer */
    secondary_teacher_phone?: string | null;
    secondary_teacher_availability?: string | null;
};

/** Werte des Formulars aus dem gespeicherten Stand */
const storedValues = (talk: SecondTalkProps) => ({
    lock_version: talk.lock_version,
    date: talk.date ?? '',
    time: talk.time ?? '',
    place: talk.place ?? '',
});

/**
 * Zweites Gespräch auf der Seite des Kindes (#215, U51): Die Sekundarschule teilt die Lehrperson zu, die
 * Klassenlehrperson legt nach dem Vorgespräch Termin und Ort fest. Speichern informiert die Lehrperson der
 * Sekundarschule per Mail (ohne Link). Nur Datum, Zeit und Ort sind änderbar.
 */
export function SecondTalkAppointment({
    studentId,
    talk,
}: {
    studentId: string;
    talk: SecondTalkProps;
}) {
    const stored = storedValues(talk);
    const form = useForm(stored);
    useStoredValues(form, stored);
    const errors = form.errors as Record<string, string | undefined>;
    const when = talk.date
        ? `${formatDate(talk.date)}${talk.time ? `, ${talk.time} Uhr` : ''}`
        : 'noch offen';

    return (
        <section
            className="flex flex-col gap-3 rounded-md border p-4"
            aria-labelledby="second-talk-heading"
        >
            <h4 id="second-talk-heading" className="font-semibold">
                Zweites Gespräch
            </h4>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">Lehrperson Sekundarschule</dt>
                <dd>{talk.secondary_teacher_name}</dd>
                {talk.secondary_teacher_phone ? (
                    <>
                        <dt className="font-medium">Telefon</dt>
                        <dd>
                            <a
                                href={`tel:${talk.secondary_teacher_phone.replace(/[^+0-9]/g, '')}`}
                                className="underline underline-offset-4"
                            >
                                {talk.secondary_teacher_phone}
                            </a>
                        </dd>
                    </>
                ) : null}
                {talk.secondary_teacher_availability ? (
                    <>
                        <dt className="font-medium">Erreichbar</dt>
                        <dd>{talk.secondary_teacher_availability}</dd>
                    </>
                ) : null}
                <dt className="font-medium">Termin</dt>
                <dd>
                    {when}
                    {talk.date
                        ? talk.scheduled_by_teacher
                            ? ' (von Ihnen eingetragen)'
                            : ' (von der Sekundarschule eingetragen)'
                        : ''}
                </dd>
                <dt className="font-medium">Ort</dt>
                <dd>{talk.place ?? 'noch offen'}</dd>
            </dl>
            <p className="text-sm">
                Vereinbaren Sie mit der Lehrperson der Sekundarschule ein
                Vorgespräch und klären Sie mögliche Termine mit Ihrer
                Schulleitung. Laden Sie danach die Eltern ein und tragen Sie
                hier den vereinbarten Termin ein. Die Lehrperson der
                Sekundarschule und, sofern erfasst, die Schulleitung Ihres
                Schulhauses erhalten eine Mitteilung ohne Link. Die Eltern laden
                Sie selbst ein, zum Beispiel mit dem Einladungsbrief.
            </p>
            {talk.date ? (
                <p className="text-sm">
                    <a
                        href={`/uebertritt/kinder/${studentId}/gespraech/termin/einladung.pdf`}
                        target="_blank"
                        rel="noreferrer"
                        className="underline underline-offset-4"
                    >
                        Einladungsbrief an die Eltern öffnen (PDF, neues
                        Fenster)
                    </a>
                    . Eltern mit anderer Adresse als das Kind stehen nicht
                    darauf; laden Sie diese einzeln ein.
                </p>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Den Einladungsbrief als PDF gibt es, sobald der Termin
                    gespeichert ist.
                </p>
            )}
            {errors.second_talk || errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.second_talk ?? errors.lock_version}
                </Alert>
            ) : null}
            {talk.editable ? (
                <form
                    className="flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(
                            `/uebertritt/kinder/${studentId}/gespraech/termin`,
                            {
                                preserveScroll: true,
                                onSuccess: keepTyping(form, (props) =>
                                    storedValues(
                                        props.second_talk as SecondTalkProps,
                                    ),
                                ),
                            },
                        );
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Datum" error={errors.date} required>
                            <Input
                                type="date"
                                min={new Date().toLocaleDateString('sv-SE')}
                                value={form.data.date}
                                onChange={(e) =>
                                    form.setData('date', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Zeit" error={errors.time} required>
                            <Input
                                type="time"
                                value={form.data.time}
                                onChange={(e) =>
                                    form.setData('time', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Ort"
                            hint="Zum Beispiel Schulhaus und Zimmer, keine Namen."
                            error={errors.place}
                        >
                            <Input
                                maxLength={200}
                                value={form.data.place}
                                onChange={(e) =>
                                    form.setData('place', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    {form.data.date ? (
                        <MailPreview
                            mails={[
                                {
                                    variant: 'secondary',
                                    label: 'An die Lehrperson der Sekundarschule',
                                },
                                {
                                    variant: 'primary_head',
                                    label: 'An die Schulleitung, sofern erfasst',
                                },
                            ].map((mail) => ({
                                ...mail,
                                template: 'zweites-gespraech',
                                values: {
                                    lehrperson_sek: talk.secondary_teacher_name,
                                    termin: talkLabel(
                                        form.data.date,
                                        form.data.time,
                                    ),
                                    ort: form.data.place,
                                    von_klassenlehrperson: 'ja',
                                },
                            }))}
                        />
                    ) : null}
                    <div>
                        <SaveButton
                            changed={
                                // Termin der Sekundarschule bestätigen und mitteilen: auch ohne Änderung
                                form.isDirty ||
                                (talk.date !== null &&
                                    !talk.scheduled_by_teacher)
                            }
                            type="submit"
                            loading={form.processing}
                        >
                            Termin speichern und mitteilen
                        </SaveButton>
                    </div>
                </form>
            ) : null}
        </section>
    );
}
