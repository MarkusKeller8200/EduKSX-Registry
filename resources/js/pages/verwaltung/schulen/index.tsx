import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { DirectPrimaryAccount } from '@/components/direct-primary-account';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import MunicipalityDeliveries, {
    type DeliveryMunicipality,
} from '@/components/municipality-deliveries';
import { RoundSelect } from '@/components/overview-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type Account = {
    id: string;
    name: string;
    status:
        | 'active'
        | 'invited'
        | 'unconfirmed'
        | 'disabled'
        | 'paused'
        | 'pending';
    admin: boolean;
    /** Rolle gilt seit dem Rückweg vom neuen Rollenmodell nicht (#322) */
    dormant: boolean;
    /** Funktion steht in EduKSX-Ident und ist hier nicht bekannt (#433) */
    ident: boolean;
    // nur bei «wartet auf Bestätigung» (Identität prüfen, Auflage 430)
    email?: string;
    function_title?: string | null;
};

type AccountAction = {
    kind: 'confirm' | 'reject' | 'resend' | 'grant' | 'revoke' | 'renew';
    account: Account;
    municipality: string;
} | null;

type Municipality = {
    id: string;
    name: string;
    domain: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    archived: boolean;
    invite_domain: string | null;
    accounts: Account[];
    open: boolean;
    will_be_admin: boolean;
    invited_on: string | null;
    delivered_on: string | null;
};

const STATUS: Record<Account['status'], string> = {
    active: 'aktiv',
    invited: 'eingeladen, noch nicht angemeldet',
    unconfirmed: 'E-Mail noch nicht bestätigt',
    disabled: 'gesperrt',
    paused: 'ausgesetzt, öffnet mit der nächsten Einladung',
    pending: 'wartet auf Bestätigung',
};

const ACTION_TEXT: Record<
    NonNullable<AccountAction>['kind'],
    { title: string; description: string; label: string }
> = {
    confirm: {
        title: 'Person bestätigen?',
        description:
            'Das Konto wird entsperrt und die Person erhält eine Einladung mit Link zum Setzen des Passworts.',
        label: 'Bestätigen',
    },
    reject: {
        title: 'Person ablehnen?',
        description:
            'Konto und Angaben werden gelöscht. Die Person hat sich nie angemeldet.',
        label: 'Ablehnen',
    },
    resend: {
        title: 'Bestätigung erneut senden?',
        description:
            'Die Person erhält eine neue E-Mail mit einem Link zum Bestätigen ihrer Adresse. Ein Startpasswort bleibt gleich.',
        label: 'Senden',
    },
    grant: {
        title: 'Admin setzen?',
        description:
            'Die Person kann danach in ihrer Schulgemeinde Personen erfassen, bearbeiten und Passwörter zurücksetzen. Neue Personen bestätigt weiterhin die Sekundarschule.',
        label: 'Admin setzen',
    },
    revoke: {
        title: 'Admin entziehen?',
        description:
            'Die Person kann die Personen ihrer Schulgemeinde danach nur noch ansehen.',
        label: 'Admin entziehen',
    },
    renew: {
        title: 'Rolle bestätigen?',
        description:
            'Die Person kann danach wieder die Liste ihrer Schulgemeinde liefern.',
        label: 'Rolle bestätigen',
    },
};

/**
 * «Vorbereitung und Planung» › Schulgemeinde (#157, #158): Primarschulgemeinden mit Domain, Funktionsadresse und
 * Telefon (Bearbeiten und Importprofil auf der Unterseite) und je Gemeinde mindestens ein Konto der Schulverwaltung
 * (Rolle «Schulverwaltung Primarschule»). Aktive Gemeinden ohne aktives oder eingeladenes Konto sind «offen».
 * Einladen über die Einladung aus P2 (#111) für die laufende Einschulung; Betreff und Text kommen aus der Vorlage in
 * Administration › Einstellungen und lassen sich vor dem Versand ändern. Den Link setzt Registry selbst ein ({zugang}).
 * Personen der Primar-Verwaltung (#159): wartende bestätigen oder ablehnen (mit E-Mail und Funktion), «Admin» setzen
 * und entziehen; der Einladungsdialog zeigt «wird Admin», solange die Gemeinde keinen aktiven Admin hat.
 */
export default function PrimaryOffices({
    assignmentsOnly,
    accountsFromIdent,
    round,
    municipalities,
    template,
    values,
    limits,
    lists,
}: {
    /** Rechte geben nur noch die Zuweisungen (#322) */
    assignmentsOnly: boolean;
    /** EduKSX-Ident führt die Schule: hier keine neuen Konten (#432) */
    accountsFromIdent: boolean;
    round: { id: string; name: string; default_due: string } | null;
    municipalities: Municipality[];
    template: { subject: string; text: string };
    /** {schule} und die Platzhalter aus «Kontakt und Anschrift Sekundarschule» (#314): kontakt, kontaktstelle, adresse … */
    values: Record<string, string>;
    limits: { subject: number; text: number };
    /** Stand der Listen je Gemeinde (#572); null ohne «Einschulungen lesen» */
    lists: {
        rounds: { id: string; name: string }[];
        round: { id: string; name: string } | null;
        accessible: boolean;
        municipalities: DeliveryMunicipality[];
    } | null;
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const canInvite = auth?.can['primary_offices.invite'] === true;
    const [inviting, setInviting] = useState<Municipality | null>(null);
    const [creating, setCreating] = useState(false);
    const [action, setAction] = useState<AccountAction>(null);
    const runAction = () => {
        if (action === null) {
            return;
        }
        const base = `/verwaltung/schulen/konten/${action.account.id}`;
        const options = {
            preserveScroll: true,
            onFinish: () => setAction(null),
        };
        if (action.kind === 'confirm') {
            router.post(`${base}/bestaetigen`, {}, options);
        } else if (action.kind === 'resend') {
            router.post(`${base}/bestaetigung`, {}, options);
        } else if (action.kind === 'reject') {
            router.post(`${base}/ablehnen`, {}, options);
        } else {
            router.put(
                `${base}/admin`,
                { admin: action.kind === 'grant' },
                options,
            );
        }
    };
    const create = useForm({ name: '' });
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
        Object.entries(values).reduce(
            (out, [key, value]) => out.replaceAll(`{${key}}`, value),
            text
                .replaceAll('{gemeinde}', m.name)
                .replaceAll('{einschulung}', round?.name ?? ''),
        );

    /** Grund, warum «Einladen …» inaktiv ist; null = verfügbar */
    const inviteBlocked = (m: Municipality): string | null => {
        if (!canInvite) {
            return 'Ihnen fehlt das Recht dazu.';
        }
        if (m.archived) {
            return 'Die Schulgemeinde ist archiviert.';
        }
        if (round === null) {
            return 'Zuerst die Einschulung eröffnen.';
        }
        if (m.invite_domain === null) {
            return 'Zuerst unter «Bearbeiten» die Domain erfassen.';
        }
        return null;
    };

    /** Grund, warum «Konto anlegen …» (#593) inaktiv ist; geht auch ohne eröffnete Einschulung */
    const directBlocked = (m: Municipality): string | null => {
        if (!canInvite) {
            return 'Ihnen fehlt das Recht dazu.';
        }
        if (m.archived) {
            return 'Die Schulgemeinde ist archiviert.';
        }
        if (accountsFromIdent) {
            return 'Neue Konten entstehen in EduKSX-Ident.';
        }
        if (m.invite_domain === null) {
            return 'Zuerst unter «Bearbeiten» die Domain erfassen.';
        }
        return null;
    };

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
            <Head title="Vorbereitung und Planung – Schulgemeinde" />
            <PageBand
                title="Schulgemeinde"
                back={{
                    href: '/verwaltung/einschulungen',
                    label: 'Zurück zu Vorbereitung und Planung',
                }}
                badges={
                    <>
                        {round !== null ? (
                            <Badge variant="outline">{round.name}</Badge>
                        ) : null}
                        <Badge variant="outline">
                            {municipalities.length === 1
                                ? '1 Schulgemeinde'
                                : `${municipalities.length} Schulgemeinden`}
                        </Badge>
                    </>
                }
                actions={
                    <Button
                        onClick={() => {
                            // nicht reset(): Nach dem Anlegen ist der letzte Name die Vorgabe
                            create.setData({ name: '' });
                            create.clearErrors();
                            setCreating(true);
                        }}
                    >
                        Neue Schulgemeinde
                    </Button>
                }
            >
                Primarschulgemeinden mit Domain und Funktionsadresse. Je
                Schulgemeinde braucht es mindestens ein Konto der
                Schulverwaltung: per Einladung oder direkt mit einem
                Startpasswort.
            </PageBand>
            {open > 0 && !(round === null && canInvite) ? (
                <Alert variant="warning">
                    {open === 1
                        ? '1 Schulgemeinde hat noch kein Konto der Schulverwaltung.'
                        : `${open} Schulgemeinden haben noch kein Konto der Schulverwaltung.`}
                </Alert>
            ) : null}
            {errors.account !== undefined && action === null ? (
                <Alert variant="destructive">{errors.account}</Alert>
            ) : null}
            <PageSection
                id="schulgemeinden"
                title="Schulgemeinden und Konten"
                description={
                    <>
                        <p>
                            Je Schulgemeinde Domain, Funktionsadresse, Konten
                            der Schulverwaltung und Stand der Liste.
                        </p>
                        {round === null && canInvite ? (
                            <SectionNote>
                                Zum Einladen zuerst die Einschulung eröffnen,
                                vorher haben die Schulgemeinden keinen Zugang.
                                Die Einladung nennt die Einschulung und die
                                Frist für die Liste.
                            </SectionNote>
                        ) : null}
                    </>
                }
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Schulverwaltungen">
                        <TableCaption>
                            {round !== null
                                ? `Schulgemeinden und Konten, Einladungen für ${round.name}`
                                : 'Schulgemeinden und Konten'}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Schulgemeinde</TableHead>
                                <TableHead>Domain</TableHead>
                                <TableHead>
                                    Funktions-E-Mail und Telefon
                                </TableHead>
                                <TableHead>
                                    Konten der Schulverwaltung
                                </TableHead>
                                <TableHead>Liste</TableHead>
                                <TableHead>Aktionen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {municipalities.length === 0 ? (
                                <TableEmpty colSpan={6}>
                                    Noch keine Primarschulgemeinde. Legen Sie
                                    die Schulgemeinden mit «Neue Schulgemeinde»
                                    an.
                                </TableEmpty>
                            ) : (
                                municipalities.map((m) => (
                                    <TableRow
                                        key={m.id}
                                        id={`gemeinde-${m.id}`}
                                    >
                                        <TableCell>
                                            <span className="flex flex-wrap items-center gap-2">
                                                {m.name}
                                                {m.open ? (
                                                    <Badge variant="warning">
                                                        offen
                                                    </Badge>
                                                ) : null}
                                                {m.archived ? (
                                                    <Badge variant="secondary">
                                                        archiviert
                                                    </Badge>
                                                ) : null}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {m.domain ?? (
                                                <span className="text-muted-foreground">
                                                    {m.invite_domain !== null
                                                        ? `${m.invite_domain} (aus der Funktions-E-Mail)`
                                                        : 'fehlt'}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <span className="flex flex-col">
                                                <span>
                                                    {m.contact_email ?? '–'}
                                                </span>
                                                {m.contact_phone !== null ? (
                                                    <span className="text-sm text-muted-foreground">
                                                        {m.contact_phone}
                                                    </span>
                                                ) : null}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {m.accounts.length === 0 ? (
                                                <span className="text-muted-foreground">
                                                    Kein Konto
                                                </span>
                                            ) : (
                                                <ul className="flex flex-col gap-2">
                                                    {m.accounts.map((a) => (
                                                        <li key={a.id}>
                                                            <span className="flex flex-wrap items-center gap-2">
                                                                {a.name} (
                                                                {
                                                                    STATUS[
                                                                        a.status
                                                                    ]
                                                                }
                                                                )
                                                                {a.admin ? (
                                                                    <Badge variant="secondary">
                                                                        Admin
                                                                    </Badge>
                                                                ) : null}
                                                                {a.ident ? (
                                                                    <Badge variant="secondary">
                                                                        Funktion
                                                                        in
                                                                        EduKSX-Ident
                                                                    </Badge>
                                                                ) : null}
                                                            </span>
                                                            {a.status ===
                                                            'pending' ? (
                                                                <span className="flex flex-col text-sm text-muted-foreground">
                                                                    <span>
                                                                        {
                                                                            a.email
                                                                        }
                                                                    </span>
                                                                    {a.function_title ? (
                                                                        <span>
                                                                            {
                                                                                a.function_title
                                                                            }
                                                                        </span>
                                                                    ) : null}
                                                                </span>
                                                            ) : null}
                                                            {canInvite ? (
                                                                <span className="mt-1 flex flex-wrap gap-2">
                                                                    {a.status ===
                                                                    'unconfirmed' ? (
                                                                        <Button
                                                                            variant="outline"
                                                                            aria-label={`${a.name}: Bestätigung senden`}
                                                                            onClick={() =>
                                                                                setAction(
                                                                                    {
                                                                                        kind: 'resend',
                                                                                        account:
                                                                                            a,
                                                                                        municipality:
                                                                                            m.name,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            Bestätigung
                                                                            senden
                                                                            …
                                                                        </Button>
                                                                    ) : null}
                                                                    {a.status ===
                                                                    'pending' ? (
                                                                        <>
                                                                            <Button
                                                                                variant="outline"
                                                                                aria-label={`${a.name} bestätigen`}
                                                                                onClick={() =>
                                                                                    setAction(
                                                                                        {
                                                                                            kind: 'confirm',
                                                                                            account:
                                                                                                a,
                                                                                            municipality:
                                                                                                m.name,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                Bestätigen
                                                                                …
                                                                            </Button>
                                                                            <Button
                                                                                variant="outline"
                                                                                aria-label={`${a.name} ablehnen`}
                                                                                onClick={() =>
                                                                                    setAction(
                                                                                        {
                                                                                            kind: 'reject',
                                                                                            account:
                                                                                                a,
                                                                                            municipality:
                                                                                                m.name,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                Ablehnen
                                                                                …
                                                                            </Button>
                                                                        </>
                                                                    ) : a.status !==
                                                                          'disabled' &&
                                                                      a.status !==
                                                                          'paused' &&
                                                                      !assignmentsOnly ? (
                                                                        <>
                                                                            {a.dormant ? (
                                                                                <Button
                                                                                    variant="outline"
                                                                                    aria-label={`${a.name}: Rolle bestätigen`}
                                                                                    onClick={() =>
                                                                                        setAction(
                                                                                            {
                                                                                                kind: 'renew',
                                                                                                account:
                                                                                                    a,
                                                                                                municipality:
                                                                                                    m.name,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    Rolle
                                                                                    bestätigen
                                                                                    …
                                                                                </Button>
                                                                            ) : null}
                                                                            <Button
                                                                                variant="outline"
                                                                                aria-label={
                                                                                    a.admin
                                                                                        ? `${a.name}: Admin entziehen`
                                                                                        : `${a.name}: Admin setzen`
                                                                                }
                                                                                disabled={
                                                                                    a.status ===
                                                                                        'unconfirmed' &&
                                                                                    !a.admin
                                                                                }
                                                                                onClick={() =>
                                                                                    setAction(
                                                                                        {
                                                                                            kind: a.admin
                                                                                                ? 'revoke'
                                                                                                : 'grant',
                                                                                            account:
                                                                                                a,
                                                                                            municipality:
                                                                                                m.name,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                {a.admin
                                                                                    ? 'Admin entziehen …'
                                                                                    : 'Admin setzen …'}
                                                                            </Button>
                                                                        </>
                                                                    ) : null}
                                                                </span>
                                                            ) : null}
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
                                        <TableCell>
                                            <RowActions
                                                municipality={m}
                                                blocked={inviteBlocked(m)}
                                                directBlocked={directBlocked(m)}
                                                assignmentsOnly={
                                                    assignmentsOnly
                                                }
                                                onInvite={() => startInvite(m)}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>

            {lists !== null ? (
                lists.round === null ? (
                    <Alert variant="info">
                        Noch keine Einschulung: Listen der Primarschulgemeinden
                        gibt es erst mit einem Schuljahr.
                    </Alert>
                ) : (
                    <>
                        <RoundSelect
                            url="/verwaltung/schulen"
                            rounds={lists.rounds}
                            round={lists.round}
                        />
                        <MunicipalityDeliveries
                            municipalities={lists.municipalities}
                            canInvite={canInvite && lists.accessible}
                        />
                    </>
                )
            ) : null}

            <Dialog
                open={creating}
                onOpenChange={setCreating}
                title="Neue Schulgemeinde"
                description="Danach Domain, Funktions-E-Mail und Telefon auf der Seite der Schulgemeinde ergänzen."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setCreating(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(create.data, {})}
                            loading={create.processing}
                            onClick={() => create.post('/verwaltung/schulen')}
                        >
                            Anlegen
                        </SaveButton>
                    </>
                }
            >
                <Field label="Name" error={create.errors.name} required>
                    <Input
                        maxLength={120}
                        value={create.data.name}
                        onChange={(e) => create.setData('name', e.target.value)}
                    />
                </Field>
            </Dialog>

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
                    {assignmentsOnly ? (
                        <Alert variant="info">
                            Eine neue Person kann erst liefern, wenn der
                            Organisations-Admin ihr unter «Sicherheitsprotokoll»
                            › «Zuweisungen» eine Funktion gibt. Bitte vor der
                            Einladung absprechen.
                        </Alert>
                    ) : null}
                    {inviting?.will_be_admin ? (
                        <Alert variant="info">
                            Die Schulgemeinde hat noch keine Person mit Admin.
                            Wird ein neues Konto angelegt, wird diese Person
                            Admin: Sie kann in ihrer Schulgemeinde weitere
                            Personen erfassen; diese bestätigen Sie hier.
                        </Alert>
                    ) : null}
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

            <AlertDialog
                open={action !== null}
                onOpenChange={(value) => (value ? null : setAction(null))}
                title={action !== null ? ACTION_TEXT[action.kind].title : ''}
                description={
                    action !== null
                        ? `${action.account.name} (${action.municipality}): ${ACTION_TEXT[action.kind].description}`
                        : ''
                }
                confirmLabel={
                    action !== null ? ACTION_TEXT[action.kind].label : ''
                }
                tone={action?.kind === 'reject' ? 'destructive' : 'default'}
                onConfirm={runAction}
            />
        </AdminLayout>
    );
}

/** Aktionen einer Zeile, alle gleich gestaltet; nicht verfügbare bleiben sichtbar und nennen den Grund (#591). */
function RowActions({
    municipality: m,
    blocked,
    directBlocked,
    assignmentsOnly,
    onInvite,
}: {
    municipality: Municipality;
    blocked: string | null;
    directBlocked: string | null;
    assignmentsOnly: boolean;
    onInvite: () => void;
}) {
    const reasonId = `einladen-grund-${m.id}`;
    const directReasonId = `konto-grund-${m.id}`;
    const same = blocked !== null && blocked === directBlocked;

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <Link
                    href={`/verwaltung/schulen/${m.id}`}
                    aria-label={`${m.name} bearbeiten`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Bearbeiten
                </Link>
                <Button
                    variant="outline"
                    aria-label={`Schulverwaltung von ${m.name} ${m.invited_on === null ? 'einladen' : 'erneut einladen'}`}
                    aria-describedby={blocked !== null ? reasonId : undefined}
                    disabled={blocked !== null}
                    onClick={onInvite}
                >
                    {m.invited_on === null ? 'Einladen …' : 'Erneut einladen …'}
                </Button>
                <DirectPrimaryAccount
                    municipality={m}
                    assignmentsOnly={assignmentsOnly}
                    disabled={directBlocked !== null}
                    describedBy={
                        directBlocked === null
                            ? undefined
                            : same
                              ? reasonId
                              : directReasonId
                    }
                />
            </div>
            {blocked !== null ? (
                <p id={reasonId} className="mt-1 text-sm text-muted-foreground">
                    {same ? 'Einladen, Konto anlegen' : 'Einladen'}: {blocked}
                </p>
            ) : null}
            {directBlocked !== null && !same ? (
                <p
                    id={directReasonId}
                    className="mt-1 text-sm text-muted-foreground"
                >
                    Konto anlegen: {directBlocked}
                </p>
            ) : null}
        </>
    );
}
