import { Link, router, useForm } from '@inertiajs/react';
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
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

export type DeliveryMunicipality = {
    id: string;
    name: string;
    classes_count: number;
    students_count: number;
    /** Kinder ohne Klasse (#159 Teil B) */
    unassigned_count: number;
    archived: boolean;
    invite_domain: string | null;
    delivery: {
        id: string;
        due_on: string;
        invited_on: string;
        invited_name: string | null;
        last_reminded_on: string | null;
        delivered_on: string | null;
        completed_on: string | null;
        overdue: boolean;
        expired: boolean;
        completed_automatically: boolean;
        /** Freigabe mit dem Abschluss der Einschulung beendet (#510) */
        ended: boolean;
    } | null;
};

function status(m: DeliveryMunicipality): string {
    if (m.delivery === null) {
        return 'Nicht eingeladen';
    }
    if (
        m.delivery.delivered_on !== null &&
        (m.delivery.completed_automatically ||
            (m.delivery.completed_on === null && m.delivery.expired))
    ) {
        return `Geliefert am ${formatDate(m.delivery.delivered_on)}, nach Ablauf der Frist geschlossen`;
    }
    if (m.delivery.completed_on !== null) {
        return `Abgeschlossen am ${formatDate(m.delivery.completed_on)}`;
    }
    if (m.delivery.delivered_on !== null) {
        return `Geliefert am ${formatDate(m.delivery.delivered_on)}, noch nicht abgeschlossen`;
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
 * und Kinder; mit Recht «erinnern» und «Frist ändern». «Einladen» führt seit #157 zu «Vorbereitung und Planung» ›
 * Schulverwaltungen (Text aus der Vorlage, vor dem Versand bearbeitbar).
 */
export default function MunicipalityDeliveries({
    municipalities,
    canInvite,
}: {
    municipalities: DeliveryMunicipality[];
    canInvite: boolean;
}) {
    const [dueFor, setDueFor] = useState<DeliveryMunicipality | null>(null);
    const [remindFor, setRemindFor] = useState<DeliveryMunicipality | null>(
        null,
    );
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
                <TableCaption>Stand je Schulgemeinde</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Schulgemeinde</TableHead>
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
                            Schulgemeinden unter «Vorbereitung und Planung».
                        </TableEmpty>
                    ) : (
                        visible.map((m) => (
                            <TableRow key={m.id}>
                                <TableCell>{m.name}</TableCell>
                                <TableCell>
                                    {status(m)}
                                    {m.delivery?.ended ? (
                                        <span className="block text-xs text-muted-foreground">
                                            Zugang mit dem Abschluss beendet
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>
                                    {m.delivery !== null
                                        ? formatDate(m.delivery.due_on)
                                        : '–'}
                                </TableCell>
                                <TableCell numeric>{m.classes_count}</TableCell>
                                <TableCell numeric>
                                    {m.students_count}
                                    {m.unassigned_count > 0 ? (
                                        <span className="block text-xs text-muted-foreground">
                                            davon {m.unassigned_count} ohne
                                            Klasse
                                        </span>
                                    ) : null}
                                </TableCell>
                                {canInvite ? (
                                    <TableCell>
                                        <div className="flex flex-wrap gap-2">
                                            {/* Einladen seit #157 unter «Vorbereitung und Planung» › Schulverwaltungen */}
                                            {m.archived ? null : (
                                                <Link
                                                    href={`/verwaltung/schulen#gemeinde-${m.id}`}
                                                    aria-label={`Schulverwaltung von ${m.name} einladen`}
                                                    className="inline-flex items-center text-sm underline underline-offset-4"
                                                >
                                                    {m.delivery === null
                                                        ? 'Einladen …'
                                                        : 'Erneut einladen …'}
                                                </Link>
                                            )}
                                            {m.delivery !== null &&
                                            !m.delivery.ended &&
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
                                            {m.delivery !== null &&
                                            !m.delivery.ended ? (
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
