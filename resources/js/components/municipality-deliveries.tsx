import { router, useForm } from '@inertiajs/react';
import { AlertDialog, Button, Dialog, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import { formatDate } from '@/types/shared';

/** Stand der Klassenliste, vom Server bestimmt (`DeliveryState`) */
export type DeliveryState =
    | 'not_invited'
    | 'invited'
    | 'in_progress'
    | 'submitted'
    | 'overdue';

export type Delivery = {
    id: string;
    due_on: string;
    invited_on: string;
    invited_name: string | null;
    last_reminded_on: string | null;
    delivered_on: string | null;
    completed_on: string | null;
    expired: boolean;
    completed_automatically: boolean;
    /** Freigabe mit dem Abschluss der Einschulung beendet (#510) */
    ended: boolean;
};

export type DeliveryMunicipality = {
    id: string;
    name: string;
    classes_count: number;
    students_count: number;
    /** Kinder ohne Klasse (#159 Teil B) */
    unassigned_count: number;
    state: DeliveryState;
    delivery: Delivery | null;
};

/** Was zuletzt geschah, als Satz unter dem Stand: eingeladen, erinnert, geliefert oder abgeschlossen. */
export function deliveryDetail({
    state,
    delivery,
}: DeliveryMunicipality): string | null {
    if (delivery === null || delivery.delivered_on === null) {
        const imported =
            state === 'submitted' ? 'Von der Sekundarschule importiert' : null;
        if (delivery === null) {
            return imported;
        }
        const who =
            delivery.invited_name !== null ? ` (${delivery.invited_name})` : '';
        const reminded =
            delivery.last_reminded_on !== null
                ? `, zuletzt erinnert am ${formatDate(delivery.last_reminded_on)}`
                : '';

        const invited = `Eingeladen am ${formatDate(delivery.invited_on)}${who}${reminded}`;

        return imported === null ? invited : `${imported}. ${invited}`;
    }
    const delivered = `Geliefert am ${formatDate(delivery.delivered_on)}`;
    if (
        delivery.completed_automatically ||
        (delivery.completed_on === null && delivery.expired)
    ) {
        return `${delivered}, nach Ablauf der Frist geschlossen`;
    }

    return delivery.completed_on !== null
        ? `Abgeschlossen am ${formatDate(delivery.completed_on)}`
        : `${delivered}, noch nicht abgeschlossen`;
}

/** Erinnern und Frist ändern (#111): eine Schulgemeinde nach der anderen, geöffnet über `remind` und `changeDue`. */
export function useDeliveryDialogs() {
    const [dueFor, setDueFor] = useState<DeliveryMunicipality | null>(null);
    const [remindFor, setRemindFor] = useState<DeliveryMunicipality | null>(
        null,
    );
    const due = useForm({ due_on: '' });
    // Fehler ohne eigenes Feld, z. B. eine inzwischen beendete Freigabe
    const dueError =
        due.errors.due_on ??
        (due.errors as Record<string, string | undefined>).delivery;

    return {
        remind: setRemindFor,
        changeDue: (m: DeliveryMunicipality) => {
            due.setData('due_on', m.delivery?.due_on ?? '');
            due.clearErrors();
            setDueFor(m);
        },
        dialogs: (
            <>
                <Dialog
                    open={dueFor !== null}
                    onOpenChange={(open) => (open ? null : setDueFor(null))}
                    title={`Frist für ${dueFor?.name ?? ''} ändern`}
                    footer={
                        <>
                            <Button
                                variant="outline"
                                onClick={() => setDueFor(null)}
                            >
                                Abbrechen
                            </Button>
                            <SaveButton
                                changed={hasChanges(due.data, {
                                    due_on: dueFor?.delivery?.due_on ?? '',
                                })}
                                loading={due.processing}
                                onClick={() =>
                                    dueFor?.delivery &&
                                    due.put(
                                        `/verwaltung/lieferungen/${dueFor.delivery.id}/frist`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => setDueFor(null),
                                        },
                                    )
                                }
                            >
                                Speichern
                            </SaveButton>
                        </>
                    }
                >
                    <Field label="Frist" error={dueError} required>
                        <Input
                            type="date"
                            min={new Date().toLocaleDateString('sv-SE')}
                            value={due.data.due_on}
                            onChange={(e) =>
                                due.setData('due_on', e.target.value)
                            }
                        />
                    </Field>
                </Dialog>
                <AlertDialog
                    open={remindFor !== null}
                    onOpenChange={(open) => (open ? null : setRemindFor(null))}
                    title={`${remindFor?.name ?? ''} erinnern?`}
                    description="Die eingeladene Person erhält eine E-Mail mit der Frist. Pro Tag ist eine Erinnerung möglich."
                    confirmLabel="Erinnern"
                    onConfirm={() => {
                        if (remindFor?.delivery) {
                            router.post(
                                `/verwaltung/lieferungen/${remindFor.delivery.id}/erinnerung`,
                                {},
                                { preserveScroll: true },
                            );
                        }
                        setRemindFor(null);
                    }}
                >
                    <MailPreview
                        mails={[
                            {
                                template: 'erinnerung-liste',
                                values: {
                                    gemeinde: remindFor?.name,
                                    frist: remindFor?.delivery
                                        ? formatDate(remindFor.delivery.due_on)
                                        : undefined,
                                },
                            },
                        ]}
                    />
                </AlertDialog>
            </>
        ),
    };
}
