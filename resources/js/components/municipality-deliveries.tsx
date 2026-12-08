import { router, useForm } from '@inertiajs/react';
import {
    AlertDialog,
    Button,
    Dialog,
    Field,
    Input,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { formatDate } from '@/types/shared';

export type DeliveryMunicipality = {
    id: string;
    name: string;
    classes_count: number;
    students_count: number;
    archived: boolean;
    invite_domain: string | null;
    delivery: {
        id: string;
        due_on: string;
        invited_on: string;
        invited_name: string | null;
        last_reminded_on: string | null;
        delivered_on: string | null;
        overdue: boolean;
    } | null;
};

function status(m: DeliveryMunicipality): string {
    if (m.delivery === null) {
        return 'Nicht eingeladen';
    }
    if (m.delivery.delivered_on !== null) {
        return `Geliefert am ${formatDate(m.delivery.delivered_on)}`;
    }
    const who =
        m.delivery.invited_name !== null ? ` (${m.delivery.invited_name})` : '';
    const reminded =
        m.delivery.last_reminded_on !== null
            ? `, zuletzt erinnert am ${formatDate(m.delivery.last_reminded_on)}`
            : '';
    const invited = `eingeladen am ${formatDate(m.delivery.invited_on)}${who}${reminded}`;

    return m.delivery.overdue
        ? `Frist überschritten, ${invited}`
        : invited.charAt(0).toUpperCase() + invited.slice(1);
}

/**
 * Listen der Primarschulgemeinden (#111, Schritte 2 und 3 des Assistenten #110): Stand je Gemeinde als Text, Klassen
 * und Kinder; mit Recht «einladen», «erinnern» und «Frist ändern». Einladen legt bei Bedarf ein persönliches Konto an.
 */
export default function MunicipalityDeliveries({
    roundId,
    municipalities,
    defaultDue,
    canInvite,
}: {
    roundId: string;
    municipalities: DeliveryMunicipality[];
    defaultDue: string;
    canInvite: boolean;
}) {
    const [inviting, setInviting] = useState<DeliveryMunicipality | null>(null);
    const [dueFor, setDueFor] = useState<DeliveryMunicipality | null>(null);
    const [remindFor, setRemindFor] = useState<DeliveryMunicipality | null>(
        null,
    );
    const invite = useForm({ name: '', email: '', due_on: defaultDue });
    const due = useForm({ due_on: '' });
    const today = new Date().toLocaleDateString('sv-SE');
    const visible = municipalities.filter(
        (m) => !m.archived || m.delivery !== null || m.students_count > 0,
    );

    return (
        <section
            aria-labelledby="listen-gemeinden"
            className="flex flex-col gap-3"
        >
            <h2 id="listen-gemeinden" className="text-lg font-semibold">
                Listen der Primarschulgemeinden
            </h2>
            <Table scrollLabel="Listen der Primarschulgemeinden">
                <TableCaption>Stand je Gemeinde</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Gemeinde</TableHead>
                        <TableHead>Stand</TableHead>
                        <TableHead>Frist</TableHead>
                        <TableHead numeric>Klassen</TableHead>
                        <TableHead numeric>Kinder</TableHead>
                        {canInvite ? <TableHead>Aktionen</TableHead> : null}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {visible.length === 0 ? (
                        <TableEmpty colSpan={canInvite ? 6 : 5}>
                            Keine aktive Primarschulgemeinde. Erfassen Sie
                            Gemeinden unter «Vorbereitung und Planung».
                        </TableEmpty>
                    ) : (
                        visible.map((m) => (
                            <TableRow key={m.id}>
                                <TableCell>{m.name}</TableCell>
                                <TableCell>{status(m)}</TableCell>
                                <TableCell>
                                    {m.delivery !== null
                                        ? formatDate(m.delivery.due_on)
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>{m.classes_count}</TableCell>
                                <TableCell numeric>
                                    {m.students_count}
                                </TableCell>
                                {canInvite ? (
                                    <TableCell>
                                        <div className="flex flex-wrap gap-2">
                                            {m.archived ? null : m.invite_domain ===
                                              null ? (
                                                <span className="text-sm">
                                                    Funktionsadresse der
                                                    Gemeinde fehlt – in der
                                                    Administration unter
                                                    Primarschulgemeinden
                                                    ergänzen
                                                </span>
                                            ) : (
                                                <Button
                                                    variant="outline"
                                                    aria-label={`Schulverwaltung von ${m.name} einladen`}
                                                    onClick={() => {
                                                        invite.reset();
                                                        invite.clearErrors();
                                                        setInviting(m);
                                                    }}
                                                >
                                                    {m.delivery === null
                                                        ? 'Einladen …'
                                                        : 'Erneut einladen …'}
                                                </Button>
                                            )}
                                            {m.delivery !== null &&
                                            m.delivery.delivered_on === null ? (
                                                <Button
                                                    variant="outline"
                                                    aria-label={`Schulverwaltung von ${m.name} erinnern`}
                                                    onClick={() =>
                                                        setRemindFor(m)
                                                    }
                                                >
                                                    Erinnern
                                                </Button>
                                            ) : null}
                                            {m.delivery !== null ? (
                                                <Button
                                                    variant="outline"
                                                    aria-label={`Frist für ${m.name} ändern`}
                                                    onClick={() => {
                                                        due.setData(
                                                            'due_on',
                                                            m.delivery
                                                                ?.due_on ?? '',
                                                        );
                                                        due.clearErrors();
                                                        setDueFor(m);
                                                    }}
                                                >
                                                    Frist ändern …
                                                </Button>
                                            ) : null}
                                        </div>
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <Dialog
                open={inviting !== null}
                onOpenChange={(open) => (open ? null : setInviting(null))}
                title="Schulverwaltung einladen"
                description={`Die Person erhält eine E-Mail mit dem Auftrag, die Liste der 6. Klassen von ${inviting?.name ?? ''} hochzuladen. Hat sie noch kein Konto, wird ein persönliches Konto angelegt.`}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setInviting(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={invite.processing}
                            onClick={() =>
                                inviting !== null &&
                                invite.post(
                                    `/verwaltung/einschulungen/${roundId}/gemeinden/${inviting.id}/einladung`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setInviting(null),
                                    },
                                )
                            }
                        >
                            Einladung senden
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field label="Name" error={invite.errors.name} required>
                        <Input
                            autoComplete="name"
                            maxLength={120}
                            value={invite.data.name}
                            onChange={(e) =>
                                invite.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail"
                        error={invite.errors.email}
                        hint={`Persönliche Adresse der Schulverwaltung in der Domain ${inviting?.invite_domain ?? ''}, kein Sammelpostfach und keine private Adresse.`}
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="email"
                            maxLength={254}
                            value={invite.data.email}
                            onChange={(e) =>
                                invite.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Frist" error={invite.errors.due_on} required>
                        <Input
                            type="date"
                            min={today}
                            value={invite.data.due_on}
                            onChange={(e) =>
                                invite.setData('due_on', e.target.value)
                            }
                        />
                    </Field>
                </div>
            </Dialog>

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
                        <Button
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
                        </Button>
                    </>
                }
            >
                <Field label="Frist" error={due.errors.due_on} required>
                    <Input
                        type="date"
                        min={today}
                        value={due.data.due_on}
                        onChange={(e) => due.setData('due_on', e.target.value)}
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
            />
        </section>
    );
}
