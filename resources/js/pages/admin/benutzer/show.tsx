import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import type { Account, Option, RoleRequestRow } from '@/types/accounts';
import { formatDate, type SharedProps } from '@/types/shared';

type Detail = Account & {
    is_self: boolean;
    is_protected: boolean;
    never_signed_in: boolean;
    protected_until: string | null;
};

type Confirm = 'disable' | 'reset' | 'invitation' | null;

/**
 * Administration › Benutzer › Konto (#43, Stories A10, A11). Die Oberfläche blendet nur aus, was nicht erlaubt ist;
 * die Regeln (eigenes Konto, geschützte Konten, Vier-Augen, frische Bestätigung) prüft der Server.
 */
export default function UserShow({
    account,
    roleRequests,
    roles,
    escalatingRoles,
    schoolHeadAddressMissing,
    allowedDomains,
    requestDays,
}: {
    account: Detail;
    roleRequests: RoleRequestRow[];
    roles: Option[];
    escalatingRoles: Option[];
    schoolHeadAddressMissing: boolean;
    allowedDomains: string[];
    requestDays: number;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirm, setConfirm] = useState<Confirm>(null);
    const details = useForm({ name: account.name, email: account.email });
    const role = useForm({ role: account.role });
    const request = useForm({
        role:
            escalatingRoles.find((r) => r.value !== account.role)?.value ?? '',
        mandate_reference: '',
    });
    const base = `/admin/benutzer/${account.id}`;
    const emailLocked = account.is_self || account.is_protected;
    const escalating = escalatingRoles.some((r) => r.value === account.role);

    const post = (path: string) =>
        router.post(`${base}/${path}`, {}, { preserveScroll: true });

    return (
        <AdministrationLayout>
            <Head title={`Administration – ${account.name}`} />
            <p>
                <Link
                    href="/admin/benutzer"
                    className="text-sm underline underline-offset-4"
                >
                    Zurück zu den Benutzern
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                {account.name}
            </h1>
            <UserAdminTabs />

            {errors.account || errors.invitation || errors.request ? (
                <Alert variant="destructive">
                    {errors.account ?? errors.invitation ?? errors.request}
                </Alert>
            ) : null}
            {account.role === 'test_all' ? (
                <Alert variant="info">
                    Testperson «Alle Rollen» (nur Testmodus): Rolle, E-Mail,
                    Passwort und zweiter Faktor sind fest; zurücksetzen über das
                    Banner «Testmodus».
                </Alert>
            ) : account.is_protected && !account.is_self ? (
                <Alert variant="info">
                    {account.protected_until && !escalating
                        ? `Geschütztes Konto bis ${account.protected_until} Uhr (Rolle mit erweiterten Rechten kürzlich entzogen): `
                        : 'Geschütztes Konto (Administration oder sensible Rolle): '}
                    E-Mail, Passwort und zweiter Faktor werden hier nicht
                    geändert, nur per Befehl mit Auftragsreferenz.
                </Alert>
            ) : null}

            <section aria-labelledby="stand" className="flex flex-col gap-2">
                <h2 id="stand" className="text-lg font-semibold">
                    Stand
                </h2>
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    <dt className="text-muted-foreground">Rolle</dt>
                    <dd>{account.role_label}</dd>
                    <dt className="text-muted-foreground">Zweiter Faktor</dt>
                    <dd>
                        {account.two_factor
                            ? 'eingerichtet'
                            : 'nicht eingerichtet'}
                    </dd>
                    <dt className="text-muted-foreground">Gesperrt</dt>
                    <dd>{account.disabled ? 'ja' : 'nein'}</dd>
                    <dt className="text-muted-foreground">Letzte Anmeldung</dt>
                    <dd>{formatDate(account.last_login_on)}</dd>
                </dl>
            </section>

            <section aria-labelledby="angaben" className="flex flex-col gap-3">
                <h2 id="angaben" className="text-lg font-semibold">
                    Angaben
                </h2>
                <form
                    className="flex max-w-xl flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        details.put(base, { preserveScroll: true });
                    }}
                >
                    <Field label="Name" error={details.errors.name} required>
                        <Input
                            value={details.data.name}
                            onChange={(e) =>
                                details.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Dienstliche E-Mail"
                        error={details.errors.email}
                        hint={
                            emailLocked
                                ? 'Bei diesem Konto wird die E-Mail-Adresse hier nicht geändert.'
                                : `Nach einer Änderung erhält die bisherige Adresse eine Mitteilung; alle Sitzungen der Person enden.${allowedDomains.length > 0 ? ` Erlaubt: ${allowedDomains.join(', ')}` : ''}`
                        }
                        required
                    >
                        <Input
                            type="email"
                            value={details.data.email}
                            readOnly={emailLocked}
                            onChange={(e) =>
                                details.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <div>
                        <Button type="submit" loading={details.processing}>
                            Speichern
                        </Button>
                    </div>
                </form>
            </section>

            {!account.is_self && !account.role_fixed ? (
                <section
                    aria-labelledby="rolle"
                    className="flex flex-col gap-3"
                >
                    <h2 id="rolle" className="text-lg font-semibold">
                        Rolle
                    </h2>
                    <form
                        className="flex max-w-xl flex-col gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            role.put(`${base}/rolle`, { preserveScroll: true });
                        }}
                    >
                        <Field
                            label="Rolle"
                            error={role.errors.role}
                            hint="Verlangt eine frische Bestätigung mit dem zweiten Faktor. Administration und sensible Rollen nur über einen Antrag."
                        >
                            <NativeSelect
                                value={role.data.role}
                                onChange={(e) =>
                                    role.setData('role', e.target.value)
                                }
                            >
                                {escalating ? (
                                    <option value={account.role}>
                                        {account.role_label} (aktuell)
                                    </option>
                                ) : null}
                                {roles.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <div>
                            <Button type="submit" loading={role.processing}>
                                Rolle ändern
                            </Button>
                        </div>
                    </form>

                    <h3 className="font-semibold">
                        Administration oder sensible Rolle beantragen
                        (Vier-Augen)
                    </h3>
                    {schoolHeadAddressMissing ? (
                        <Alert variant="warning">
                            Die Funktionsadresse der Schulleitung ist nicht
                            eingerichtet; die Mitteilung geht nur an die Person.
                        </Alert>
                    ) : null}
                    <p className="text-sm text-muted-foreground">
                        Eine zweite berechtigte Person muss den Antrag innert{' '}
                        {requestDays} Tagen bestätigen.
                    </p>
                    <form
                        className="flex max-w-xl flex-col gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            request.post(`${base}/rollenantrag`, {
                                preserveScroll: true,
                                onSuccess: () =>
                                    request.reset('mandate_reference'),
                            });
                        }}
                    >
                        <Field label="Rolle" error={request.errors.role}>
                            <NativeSelect
                                value={request.data.role}
                                onChange={(e) =>
                                    request.setData('role', e.target.value)
                                }
                            >
                                {escalatingRoles
                                    .filter((r) => r.value !== account.role)
                                    .map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            label="Referenz des schriftlichen Auftrags"
                            error={request.errors.mandate_reference}
                            hint="Geschäfts- oder Beschlussnummer, keine Namen (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich)."
                            required
                        >
                            <Input
                                value={request.data.mandate_reference}
                                maxLength={50}
                                onChange={(e) =>
                                    request.setData(
                                        'mandate_reference',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <div>
                            <Button type="submit" loading={request.processing}>
                                Antrag stellen
                            </Button>
                        </div>
                    </form>
                    <RoleRequestTable
                        caption="Anträge für dieses Konto"
                        requests={roleRequests}
                        showTarget={false}
                    />
                </section>
            ) : null}

            {!account.is_self ? (
                <section
                    aria-labelledby="zugang"
                    className="flex flex-col gap-3"
                >
                    <h2 id="zugang" className="text-lg font-semibold">
                        Zugang
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        {account.disabled ? (
                            <Button
                                variant="outline"
                                onClick={() => post('entsperren')}
                            >
                                Entsperren
                            </Button>
                        ) : (
                            <Button
                                variant="destructive"
                                onClick={() => setConfirm('disable')}
                            >
                                Sperren
                            </Button>
                        )}
                        {!account.is_protected && account.two_factor ? (
                            <Button
                                variant="outline"
                                onClick={() => setConfirm('reset')}
                            >
                                Zweiten Faktor zurücksetzen
                            </Button>
                        ) : null}
                        {!account.is_protected && account.never_signed_in ? (
                            <Button
                                variant="outline"
                                onClick={() => setConfirm('invitation')}
                            >
                                Einladung erneut senden
                            </Button>
                        ) : null}
                    </div>
                </section>
            ) : null}

            <AlertDialog
                open={confirm !== null}
                onOpenChange={(value) => (value ? null : setConfirm(null))}
                title={
                    confirm === 'disable'
                        ? 'Konto sperren?'
                        : confirm === 'reset'
                          ? 'Zweiten Faktor zurücksetzen?'
                          : 'Einladung erneut senden?'
                }
                description={
                    confirm === 'disable'
                        ? 'Die Person kann sich nicht mehr anmelden; laufende Sitzungen enden.'
                        : confirm === 'reset'
                          ? 'Die Person richtet den zweiten Faktor beim nächsten Anmelden neu ein. Sie erhält eine Mitteilung; laufende Sitzungen enden.'
                          : 'Der bisherige Link wird ungültig; die Person erhält einen neuen.'
                }
                confirmLabel={
                    confirm === 'disable'
                        ? 'Sperren'
                        : confirm === 'reset'
                          ? 'Zurücksetzen'
                          : 'Senden'
                }
                tone={confirm === 'disable' ? 'destructive' : 'default'}
                onConfirm={() => {
                    const path =
                        confirm === 'disable'
                            ? 'sperren'
                            : confirm === 'reset'
                              ? 'zwei-faktor-zuruecksetzen'
                              : 'einladung';
                    setConfirm(null);
                    post(path);
                }}
            />
        </AdministrationLayout>
    );
}
