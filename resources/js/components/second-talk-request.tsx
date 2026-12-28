import { useForm } from '@inertiajs/react';
import { Alert, Badge, Field, Textarea } from '@eduksx/ui';
import { MailPreview } from '@/components/mail-preview';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';

export type SecondTalkRequestProps = {
    /** 0 = noch keine Anfrage */
    lock_version: number;
    message: string;
    requested_at: string | null;
    status: 'none' | 'open' | 'planned' | 'done' | 'cancelled';
    /** vor Ablauf der Frist und in offener Einschulung */
    editable: boolean;
    /** zuständig: Schulleitung des Sek-Schulhauses (Name) oder Verwaltung Sek */
    responsible: string;
};

/** Werte des Formulars aus dem gespeicherten Stand */
const storedValues = (request: SecondTalkRequestProps) => ({
    lock_version: request.lock_version,
    message: request.message,
});

const MAX = 1000;

const STATUS: Record<SecondTalkRequestProps['status'], string> = {
    none: 'Noch nicht angefragt',
    open: 'Angefragt, noch nicht geplant',
    planned: 'Geplant',
    done: 'Erledigt',
    cancelled: 'Entfällt',
};

/**
 * Anfrage für ein Zweitgespräch (#229, Kontrollpunkte 22 und 23) auf der Seite des Kindes. Sie entsteht beim Speichern
 * von «nicht einverstanden» im ZE1 (#703); die Klassenlehrperson ergänzt freiwillig eine kurze Nachricht. Die zuständige Schulleitung der Sekundarschule erhält eine Mitteilung ohne
 * Personendaten. Die Nachricht lässt sich ändern, solange die Anfrage offen ist.
 */
export function SecondTalkRequest({
    studentId,
    request,
}: {
    studentId: string;
    request: SecondTalkRequestProps;
}) {
    const stored = storedValues(request);
    const form = useForm(stored);
    useStoredValues(form, stored);
    const errors = form.errors as Record<string, string | undefined>;
    const changeable =
        request.editable &&
        (request.status === 'none' || request.status === 'open');

    return (
        <section
            className="flex flex-col gap-3 rounded-md border p-4"
            aria-labelledby="second-talk-request-heading"
        >
            <div className="flex flex-wrap items-center gap-2">
                <h4 id="second-talk-request-heading" className="font-semibold">
                    Anfrage für das Zweitgespräch
                </h4>
                <Badge variant={request.status === 'none' ? 'outline' : 'info'}>
                    {STATUS[request.status]}
                </Badge>
            </div>
            <p className="text-sm">
                {request.requested_at
                    ? `Angefragt am ${formatDate(request.requested_at)}. Zuständig: ${request.responsible}.`
                    : `Die Anfrage geht an: ${request.responsible}. Diese Stelle teilt eine Lehrperson der Sekundarschule zu.`}
            </p>
            {errors.second_talk_request || errors.lock_version ? (
                <Alert variant="destructive" announce>
                    {errors.second_talk_request ?? errors.lock_version}
                </Alert>
            ) : null}
            {changeable ? (
                <>
                    <Field
                        label="Nachricht an die Sekundarschule (freiwillig)"
                        hint={`Nur was für die Planung nötig ist, z. B. mögliche Zeiten oder Sprache. Keine Gründe, keine Angaben zur Gesundheit oder Familie. Höchstens ${MAX} Zeichen.`}
                        error={errors.message}
                    >
                        <Textarea
                            rows={3}
                            maxLength={MAX}
                            value={form.data.message}
                            onChange={(e) =>
                                form.setData('message', e.target.value)
                            }
                        />
                    </Field>
                    {request.lock_version === 0 ? (
                        <MailPreview
                            mails={[{ template: 'anfrage-zweitgespraech' }]}
                        />
                    ) : null}
                    <div>
                        <SaveButton
                            changed={form.isDirty || request.lock_version === 0}
                            loading={form.processing}
                            onClick={() =>
                                form.post(
                                    `/uebertritt/kinder/${studentId}/gespraech/anfrage`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: keepTyping(form, (props) =>
                                            storedValues(
                                                props.second_talk_request as SecondTalkRequestProps,
                                            ),
                                        ),
                                    },
                                )
                            }
                        >
                            {request.lock_version === 0
                                ? 'Anfrage senden'
                                : 'Nachricht speichern'}
                        </SaveButton>
                    </div>
                </>
            ) : request.message ? (
                <p className="text-sm whitespace-pre-line">
                    <span className="font-medium">Ihre Nachricht: </span>
                    {request.message}
                </p>
            ) : null}
        </section>
    );
}
