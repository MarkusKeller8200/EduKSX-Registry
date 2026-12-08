import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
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
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Account = {
    id: string;
    name: string;
    status: 'active' | 'invited' | 'disabled';
};

type Municipality = {
    id: string;
    name: string;
    invite_domain: string | null;
    accounts: Account[];
    open: boolean;
    invited_on: string | null;
    delivered_on: string | null;
};

const STATUS: Record<Account['status'], string> = {
    active: 'aktiv',
    invited: 'eingeladen, noch nicht angemeldet',
    disabled: 'gesperrt',
};

/**
 * «1 – Vorbereitung und Planung» › Schulverwaltungen (#157): je Primarschulgemeinde mindestens ein Konto der
 * Schulverwaltung (Rolle «Schulverwaltung Primarschule»). Gemeinden ohne aktives oder eingeladenes Konto sind «offen».
 * Einladen über die Einladung aus P2 (#111) für die laufende Einschulung; Betreff und Text kommen aus der Vorlage in
 * Administration › Einstellungen und lassen sich vor dem Versand ändern. Den Link setzt Registry selbst ein ({zugang}).
 */
export default function PrimaryOffices({
    round,
    municipalities,
    template,
    values,
    limits,
}: {
    round: { id: string; name: string; default_due: string } | null;
    municipalities: Municipality[];
    template: { subject: string; text: string };
    values: { schule: string; kontakt: string };
    limits: { subject: number; text: number };
}) {
    const [inviting, setInviting] = useState<Municipality | null>(null);
    const form = useForm({
        name: '',
        email: '',
        due_on: round?.default_due ?? '',
        subject: '',
        message: '',
    });
    const open = municipalities.filter((m) => m.open).length;
    // Fehler ohne eigenes Feld (z. B. gleichzeitige Einladung, abgeschlossene Einschulung)
    const deliveryError = (form.errors as Record<string, string | undefined>)
        .delivery;

    // feste Angaben gleich einsetzen; {name}, {frist} und {zugang} ersetzt Registry beim Versand
    const prefill = (text: string, m: Municipality): string =>
        text
            .replaceAll('{gemeinde}', m.name)
            .replaceAll('{einschulung}', round?.name ?? '')
            .replaceAll('{schule}', values.schule)
            .replaceAll('{kontakt}', values.kontakt);

    const startInvite = (m: Municipality) => {
        form.clearErrors();
        form.setData({
            name: '',
            email: '',
            due_on: round?.default_due ?? '',
            subject: prefill(template.subject, m),
            message: prefill(template.text, m),
        });
        setInviting(m);
    };

    return (
        <AdminLayout>
            <Head title="Vorbereitung und Planung – Schulverwaltungen" />
            <p>
                <Link
                    href="/verwaltung/einschulungen"
                    className="text-sm underline underline-offset-4"
                >
                    Zurück zu Vorbereitung und Planung
                </Link>
            </p>
            <div>
                <h1 className="text-2xl font-semibold tracking-tight">
                    Schulverwaltungen der Primarschulgemeinden
                </h1>
                <p className="text-muted-foreground">
                    Je Primarschulgemeinde braucht es mindestens ein Konto der
                    Schulverwaltung. Das Konto entsteht mit der Einladung per
                    E-Mail.
                </p>
            </div>
            {round === null ? (
                <Alert variant="info">
                    Zum Einladen zuerst ein Schuljahr eröffnen. Die Einladung
                    nennt die Einschulung und die Frist für die Liste.
                </Alert>
            ) : open > 0 ? (
                <Alert variant="warning">
                    {open === 1
                        ? '1 Gemeinde hat noch kein Konto der Schulverwaltung.'
                        : `${open} Gemeinden haben noch kein Konto der Schulverwaltung.`}
                </Alert>
            ) : null}
            <Table scrollLabel="Schulverwaltungen">
                <TableCaption>
                    {round !== null
                        ? `Konten je Gemeinde, Einladungen für ${round.name}`
                        : 'Konten je Gemeinde'}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Gemeinde</TableHead>
                        <TableHead>Konten der Schulverwaltung</TableHead>
                        <TableHead>Liste</TableHead>
                        {round !== null ? (
                            <TableHead>Aktionen</TableHead>
                        ) : null}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {municipalities.length === 0 ? (
                        <TableEmpty colSpan={round !== null ? 4 : 3}>
                            Keine aktive Primarschulgemeinde. Erfassen Sie
                            zuerst die Gemeinden.
                        </TableEmpty>
                    ) : (
                        municipalities.map((m) => (
                            <TableRow key={m.id} id={`gemeinde-${m.id}`}>
                                <TableCell>
                                    <span className="flex flex-wrap items-center gap-2">
                                        {m.name}
                                        {m.open ? (
                                            <Badge variant="warning">
                                                offen
                                            </Badge>
                                        ) : null}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {m.accounts.length === 0 ? (
                                        <span className="text-muted-foreground">
                                            Kein Konto
                                        </span>
                                    ) : (
                                        <ul>
                                            {m.accounts.map((a) => (
                                                <li key={a.id}>
                                                    {a.name} ({STATUS[a.status]}
                                                    )
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {m.delivered_on !== null
                                        ? `Geliefert am ${formatDate(m.delivered_on)}`
                                        : m.invited_on !== null
                                          ? `Eingeladen am ${formatDate(m.invited_on)}`
                                          : 'Nicht eingeladen'}
                                </TableCell>
                                {round !== null ? (
                                    <TableCell>
                                        {m.invite_domain === null ? (
                                            <span className="text-sm">
                                                Funktionsadresse der Gemeinde
                                                fehlt –{' '}
                                                <Link
                                                    href={`/admin/primarschulgemeinden/${m.id}`}
                                                    className="underline underline-offset-4"
                                                >
                                                    ergänzen
                                                </Link>
                                            </span>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                aria-label={`Schulverwaltung von ${m.name} einladen`}
                                                onClick={() => startInvite(m)}
                                            >
                                                {m.invited_on === null
                                                    ? 'Einladen …'
                                                    : 'Erneut einladen …'}
                                            </Button>
                                        )}
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            <Dialog
                open={inviting !== null}
                onOpenChange={(o) => (o ? null : setInviting(null))}
                title={`Schulverwaltung von ${inviting?.name ?? ''} einladen`}
                description="Hat die Person noch kein Konto, wird ein persönliches Konto mit der Rolle «Schulverwaltung Primarschule» angelegt. Den Link setzt Registry an der Stelle {zugang} ein."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setInviting(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={form.processing}
                            onClick={() =>
                                inviting !== null &&
                                round !== null &&
                                form.post(
                                    `/verwaltung/einschulungen/${round.id}/gemeinden/${inviting.id}/einladung`,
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
                    <Field label="Name" error={form.errors.name} required>
                        <Input
                            autoComplete="name"
                            maxLength={120}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail"
                        error={form.errors.email}
                        hint={`Persönliche Adresse der Schulverwaltung in der Domain ${inviting?.invite_domain ?? ''}, keine private Adresse.`}
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="email"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Frist für die Liste"
                        error={form.errors.due_on}
                        required
                    >
                        <Input
                            type="date"
                            min={new Date().toLocaleDateString('sv-SE')}
                            value={form.data.due_on}
                            onChange={(e) =>
                                form.setData('due_on', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Betreff" error={form.errors.subject} required>
                        <Input
                            maxLength={limits.subject}
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Text"
                        hint="Keine Angaben zu Kindern oder weiteren Personen. Platzhalter {name}, {frist} und {zugang} ersetzt Registry beim Versand. Fehlt {zugang}, folgt der Link am Schluss."
                        error={form.errors.message}
                        required
                    >
                        <Textarea
                            rows={14}
                            maxLength={limits.text}
                            value={form.data.message}
                            onChange={(e) =>
                                form.setData('message', e.target.value)
                            }
                        />
                    </Field>
                    {deliveryError !== undefined ? (
                        <Alert variant="destructive">{deliveryError}</Alert>
                    ) : null}
                </div>
            </Dialog>
        </AdminLayout>
    );
}
