import { useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Dialog,
    Field,
    NativeSelect,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { Mail } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { formatDate } from '@/types/shared';

export type TalkMail = {
    /** gespeichertes Datum, das jetzt mitgeteilt werden darf */
    date: string | null;
    parents: {
        name: string;
        /** warum diese Person keine Mail erhält; null = sie erhält eine */
        reason: string | null;
        sent_on: string | null;
        sent_for: string | null;
    }[];
    /** von der Schulleitung Sek freigegeben: nur Name und Schulhaus */
    teachers: { id: string; name: string; house: string | null }[];
    teacher_sent_on: string | null;
    teacher_sent_for: string | null;
};

type Sent = { who: string; on: string; for: string };

/** Bereits ausgelöste Mails; auch jene mit einem Datum, das nicht mehr gilt. */
function sentMails(mail: TalkMail): Sent[] {
    return [
        ...mail.parents.map((p) => ({
            who: p.name,
            on: p.sent_on,
            for: p.sent_for,
        })),
        {
            who: 'Lehrperson der Sekundarschule',
            on: mail.teacher_sent_on,
            for: mail.teacher_sent_for,
        },
    ].filter((s): s is Sent => s.on !== null && s.for !== null);
}

/** Geplantes Datum des Standortgesprächs per E-Mail mitteilen (#744): Stand, Knopf und Fenster mit den Empfängern. */
export function TalkDateMail({
    studentId,
    mail,
    planned,
    stored,
    readOnly,
}: {
    studentId: string;
    mail: TalkMail;
    /** Datum im Formular, vielleicht noch nicht gespeichert */
    planned: string;
    /** gespeichertes Datum, auch wenn es vergangen ist */
    stored: string;
    readOnly: boolean;
}) {
    const [open, setOpen] = useState(false);
    const sent = sentMails(mail);
    const outdated = sent.filter((s) => s.for !== stored);
    const failed = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors.talk_mail;
    const dialogOpen = open && mail.date !== null;
    const saved = mail.date !== null && mail.date === planned;

    return (
        <div className="flex flex-col gap-3">
            {sent.length > 0 ? (
                <ul className="text-sm">
                    {sent.map((s) => (
                        <li key={s.who}>
                            {`${s.who}: ${formatDate(s.for)} mitgeteilt, E-Mail ausgelöst am ${formatDate(s.on)}`}
                        </li>
                    ))}
                </ul>
            ) : null}
            {outdated.length > 0 ? (
                <Alert
                    variant="warning"
                    title="Mitgeteiltes Datum gilt nicht mehr"
                >
                    {`Bitte informieren Sie: ${outdated.map((s) => s.who).join(', ')}. Von selbst geht keine E-Mail hinaus.`}
                </Alert>
            ) : null}
            {failed && !dialogOpen ? (
                <Alert variant="destructive" announce>
                    {failed}
                </Alert>
            ) : null}
            {!readOnly && planned !== '' ? (
                <>
                    <ButtonRow className="sm:w-fit">
                        <Button
                            variant="outline"
                            disabled={!saved}
                            onClick={() => setOpen(true)}
                        >
                            <Mail className="size-4" aria-hidden />
                            Datum per E-Mail mitteilen
                        </Button>
                    </ButtonRow>
                    {saved ? null : (
                        <p className="text-sm text-muted-foreground">
                            Zuerst speichern. Mitteilen lässt sich nur ein
                            gespeichertes Datum ab heute.
                        </p>
                    )}
                </>
            ) : null}
            {dialogOpen && mail.date !== null ? (
                <MailDialog
                    studentId={studentId}
                    mail={mail}
                    date={mail.date}
                    onClose={() => setOpen(false)}
                />
            ) : null}
        </div>
    );
}

function MailDialog({
    studentId,
    mail,
    date,
    onClose,
}: {
    studentId: string;
    mail: TalkMail;
    date: string;
    onClose: () => void;
}) {
    const reachable = mail.parents.filter((p) => p.reason === null);
    const unreachable = mail.parents.filter((p) => p.reason !== null);
    const form = useForm({
        date,
        parents: reachable.some((p) => p.sent_for !== date),
        teacher: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const failed = errors.talk_mail ?? errors.form ?? errors.date;

    return (
        <Dialog
            open
            onOpenChange={(isOpen) => (isOpen ? null : onClose())}
            title={`${formatDate(date)} per E-Mail mitteilen`}
            description="Die E-Mail nennt nur das Datum, weder das Kind noch die Klasse. Zeit und Ort teilen Sie selbst mit."
            footer={
                <ButtonRow className="sm:w-fit">
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={form.processing}
                        disabled={
                            !form.data.parents && form.data.teacher === ''
                        }
                        onClick={() =>
                            form.post(
                                `/uebertritt/kinder/${studentId}/standortgespraech/mail`,
                                { preserveScroll: true, onSuccess: onClose },
                            )
                        }
                    >
                        E-Mail senden
                    </Button>
                </ButtonRow>
            }
        >
            <div className="flex flex-col gap-4">
                {failed ? (
                    <Alert variant="destructive" announce>
                        {failed}
                    </Alert>
                ) : null}
                <Checkbox
                    label="An die Eltern"
                    disabled={reachable.length === 0}
                    checked={form.data.parents}
                    onChange={(e) => form.setData('parents', e.target.checked)}
                    hint={
                        reachable.length > 0
                            ? `E-Mail an ${reachable.map((p) => p.name).join(' und ')}.`
                            : 'Niemand mit bestätigter E-Mail-Adresse. Bitte informieren Sie die Eltern selbst.'
                    }
                />
                {unreachable.length > 0 && reachable.length > 0 ? (
                    <p className="text-sm">
                        {`Keine E-Mail an ${unreachable.map((p) => `${p.name} (${p.reason})`).join(', ')}. Bitte informieren Sie diese Person selbst.`}
                    </p>
                ) : null}
                {mail.teachers.length > 0 ? (
                    <Field
                        label="Lehrperson der Sekundarschule (freiwillig)"
                        hint="Zur Wahl stehen die Lehrpersonen, die die Schulleitung dafür freigegeben hat. Ihre Wahl steht danach nicht beim Kind. Die Lehrperson sieht das Datum, Ihr Schulhaus und Ihren Namen."
                        error={errors.teacher}
                    >
                        <NativeSelect
                            value={form.data.teacher}
                            onChange={(e) =>
                                form.setData('teacher', e.target.value)
                            }
                        >
                            <option value="">Keine E-Mail</option>
                            {mail.teachers.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {[t.name, t.house]
                                        .filter(Boolean)
                                        .join(', ')}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                ) : (
                    <p className="text-sm">
                        Die Sekundarschule hat noch keine Lehrperson für
                        Standortgespräche freigegeben. Bitte sprechen Sie das
                        Datum direkt mit ihr ab.
                    </p>
                )}
                <MailPreview
                    mails={[
                        {
                            template: 'eltern-standortgespraech',
                            label: 'An die Eltern',
                            values: { datum: formatDate(date) },
                        },
                        ...(mail.teachers.length > 0
                            ? [
                                  {
                                      template: 'standortgespraech',
                                      label: 'An die Lehrperson der Sekundarschule',
                                      values: { datum: formatDate(date) },
                                  },
                              ]
                            : []),
                    ]}
                />
                <p className="text-sm text-muted-foreground">
                    Was die Eltern im Elternzugang sehen, ändert sich dadurch
                    nicht.
                </p>
            </div>
        </Dialog>
    );
}
