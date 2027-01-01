import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
    RadioGroup,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    normalizeSearch,
} from '@eduksx/ui';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { InitialPasswordField } from '@/components/initial-password-field';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import {
    PageBand,
    PageSection,
    TablePanel,
    SectionNote,
} from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import type { Account, Option, RoleRequestRow } from '@/types/accounts';
import { formatDate, type SharedProps } from '@/types/shared';

const EMPTY = {
    name: '',
    email: '',
    role: 'reader',
    // Einladung per E-Mail oder direkt mit Startpasswort (#593)
    direct: false,
    initial_password: '',
};

type AccountState = 'active' | 'unconfirmed' | 'paused' | 'locked';

const STATES: Record<AccountState, string> = {
    active: 'Aktiv',
    unconfirmed: 'E-Mail nicht bestätigt',
    paused: 'Zugang ruht',
    locked: 'Gesperrt',
};

const accountState = (user: Account): AccountState =>
    user.disabled
        ? 'locked'
        : user.unconfirmed
          ? 'unconfirmed'
          : user.ident_paused
            ? 'paused'
            : 'active';

/** Rolle ohne Gemeinde und Zusatzrolle, zum Filtern */
const roleName = (user: Account) =>
    user.role_label.split(' + ')[0].split(' – ')[0];

/**
 * Administration › Benutzer (#43, Story A10): Konten der Verwaltung, offene Anträge auf Administration und sensible
 * Rollen, Konto anlegen mit Einladung. Befristete Ausnahme bis Ident (W6).
 */
export default function UsersIndex({
    users,
    openRequests,
    reopeningRequests,
    factorResets,
    roles,
    assignmentsOnly,
    functionsHint,
    accountsFromIdent,
    schoolHeadAddressMissing,
    allowedDomains,
    allowedDomainsMissing,
}: {
    users: Account[];
    openRequests: RoleRequestRow[];
    /** Öffnen nach Prüfung (#484), entschieden auf der Kontoseite */
    reopeningRequests: { id: string; name: string; expires_at: string }[];
    /** Zweiter Faktor geschützter Konten (#532), entschieden auf der Kontoseite */
    factorResets: { id: string; name: string; expires_at: string }[];
    roles: Option[];
    /** Rechte geben nur noch die Zuweisungen (#322) */
    assignmentsOnly: boolean;
    /** wo Funktionen vergeben werden */
    functionsHint: string;
    /** EduKSX-Ident führt die Schule: hier keine neuen Konten (#432) */
    accountsFromIdent: boolean;
    schoolHeadAddressMissing: boolean;
    allowedDomains: string[];
    allowedDomainsMissing: boolean;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [open, setOpen] = useState(false);
    // Filter «Auskunft» (#261, Nachweis 949): wer die Zusatzrolle hat
    const [onlySubjectAccess, setOnlySubjectAccess] = useState(false);
    // Suche und Filter (#1051) bleiben im Browser, nie in der Adresse
    const [search, setSearch] = useState('');
    const [role, setRole] = useState('');
    const [state, setState] = useState<AccountState | ''>('');
    const words = normalizeSearch(search).split(' ').filter(Boolean);
    const roleNames = [...new Set(users.map(roleName))].sort((a, b) =>
        a.localeCompare(b, 'de-CH'),
    );
    const shown = users.filter((user) => {
        const full = `${user.name} ${user.email}`;
        // «mueller» und «muller» finden beide «Müller», wie in den anderen Registern
        const text = `${normalizeSearch(full)} ${normalizeSearch(
            full.replace(/ä/gi, 'ae').replace(/ö/gi, 'oe').replace(/ü/gi, 'ue'),
        )}`;

        return (
            (!onlySubjectAccess || user.subject_access) &&
            (role === '' || roleName(user) === role) &&
            (state === '' || accountState(user) === state) &&
            words.every((word) => text.includes(word))
        );
    });
    const filtered =
        onlySubjectAccess || role !== '' || state !== '' || words.length > 0;
    const reset = () => {
        setSearch('');
        setRole('');
        setState('');
        setOnlySubjectAccess(false);
    };
    const form = useForm(EMPTY);
    const close = () => {
        setOpen(false);
        // nicht reset(): Nach dem Anlegen wären die Angaben samt Startpasswort der vorigen Person die Vorgabe
        form.setData(EMPTY);
        form.clearErrors();
    };

    // Fehler ohne eigenes Feld (z. B. Testmodus)
    const accountError = (form.errors as Record<string, string | undefined>)
        .account;

    const submit = () => {
        form.post('/admin/benutzer', { onSuccess: close });
    };

    return (
        <AdministrationLayout>
            <Head title="Administration – Benutzer" />
            <PageBand
                title="Benutzer"
                badges={
                    <Badge variant="outline">
                        {users.length === 1
                            ? '1 Konto'
                            : `${users.length} Konten`}
                    </Badge>
                }
                actions={
                    accountsFromIdent ? null : (
                        <Button onClick={() => setOpen(true)}>
                            Konto anlegen
                        </Button>
                    )
                }
            />
            <UserAdminTabs />

            {accountsFromIdent ? (
                <Alert variant="info">
                    Ihre Schule führt Personen und Funktionen in EduKSX-Ident.
                    Hier lassen sich Konten ansehen, sperren und löschen, aber
                    keine neuen anlegen.
                </Alert>
            ) : null}

            {errors.request ? (
                <Alert variant="destructive">{errors.request}</Alert>
            ) : null}

            <PageSection
                id="antraege"
                number={1}
                title="Offene Anträge auf Administration, sensible Rollen und die Zusatzrolle «Auskunft»"
                description={
                    schoolHeadAddressMissing ? (
                        <SectionNote>
                            Die Funktionsadresse der Schulleitung ist nicht
                            eingerichtet. Mitteilungen zu sensiblen Rollen gehen
                            nur an die betroffene Person.
                        </SectionNote>
                    ) : undefined
                }
                panel={false}
            >
                <TablePanel>
                    <RoleRequestTable
                        caption="Offene Anträge (Bestätigung durch eine zweite Person)"
                        requests={openRequests}
                    />
                </TablePanel>
            </PageSection>

            {factorResets.length > 0 ? (
                <PageSection
                    title="Zweiten Faktor zurücksetzen"
                    columns={1}
                    description="Bei einem geschützten Konto bestätigt eine zweite Person der Benutzerverwaltung auf der Seite des Kontos."
                >
                    <ul className="flex flex-col gap-2">
                        {factorResets.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={`/admin/benutzer/${row.id}`}
                                    className="font-medium underline underline-offset-4"
                                >
                                    {row.name}
                                </Link>
                                {`, Antrag gilt bis ${row.expires_at} Uhr`}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}

            {reopeningRequests.length > 0 ? (
                <PageSection
                    title="Öffnen nach Prüfung"
                    columns={1}
                    description="Eine zweite Person der Administration prüft den Grund und entscheidet auf der Seite des Kontos."
                >
                    <ul className="flex flex-col gap-2">
                        {reopeningRequests.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={`/admin/benutzer/${row.id}`}
                                    className="font-medium underline underline-offset-4"
                                >
                                    {row.name}
                                </Link>
                                {`, Antrag gilt bis ${row.expires_at} Uhr`}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}

            <PageSection
                id="konten"
                number={2}
                title="Konten"
                description={
                    allowedDomainsMissing ? (
                        <SectionNote>
                            Es sind keine erlaubten E-Mail-Domains eingerichtet
                            (Administration › Einstellungen › Adressen und
                            Domains). Konten lassen sich mit jeder Adresse
                            anlegen.
                        </SectionNote>
                    ) : undefined
                }
                panel={false}
            >
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(12rem,1fr)_18rem_14rem]">
                    <Field label="Name oder E-Mail">
                        <SearchField
                            value={search}
                            onValueChange={setSearch}
                            placeholder="Suchen"
                        />
                    </Field>
                    <Field label="Rolle">
                        <NativeSelect
                            value={role}
                            onChange={(e) => setRole(e.target.value)}
                        >
                            <option value="">Alle</option>
                            {roleNames.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Zustand">
                        <NativeSelect
                            value={state}
                            onChange={(e) =>
                                setState(e.target.value as AccountState | '')
                            }
                        >
                            <option value="">Alle</option>
                            {Object.entries(STATES).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
                <Checkbox
                    label={`Nur Konten mit der Zusatzrolle «Auskunft» (${users.filter((user) => user.subject_access).length})`}
                    checked={onlySubjectAccess}
                    onChange={(e) => setOnlySubjectAccess(e.target.checked)}
                />
                <TablePanel>
                    <Table scrollLabel="Konten">
                        <TableCaption>
                            {filtered
                                ? `Konten der Verwaltung, gefiltert: ${shown.length} von ${users.length}`
                                : 'Konten der Verwaltung'}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>E-Mail</TableHead>
                                <TableHead>Rolle</TableHead>
                                <TableHead>Zweiter Faktor</TableHead>
                                <TableHead>Gesperrt</TableHead>
                                <TableHead>Letzte Anmeldung</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {shown.length === 0 ? (
                                <TableEmpty
                                    colSpan={6}
                                    onReset={filtered ? reset : undefined}
                                >
                                    {filtered
                                        ? 'Kein Konto gefunden.'
                                        : 'Keine Konten.'}
                                </TableEmpty>
                            ) : (
                                shown.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableHead scope="row">
                                            <Link
                                                href={`/admin/benutzer/${user.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {user.name}
                                            </Link>
                                        </TableHead>
                                        <TableCell>{user.email}</TableCell>
                                        <TableCell>{user.role_label}</TableCell>
                                        <TableCell>
                                            {user.ident_only
                                                ? 'bei EduKSX-Ident'
                                                : user.two_factor
                                                  ? 'eingerichtet'
                                                  : 'nicht eingerichtet'}
                                        </TableCell>
                                        <TableCell>
                                            {user.disabled
                                                ? 'gesperrt'
                                                : 'nein'}
                                            {user.unconfirmed ? (
                                                <span className="block text-sm text-muted-foreground">
                                                    E-Mail nicht bestätigt
                                                </span>
                                            ) : null}
                                            {user.ident_held ? (
                                                <span className="block text-sm text-muted-foreground">
                                                    {user.ident_held ===
                                                    'delete'
                                                        ? 'in Ident gelöscht'
                                                        : 'in Ident gesperrt'}
                                                </span>
                                            ) : null}
                                            {user.ident_paused ? (
                                                <span className="block text-sm text-muted-foreground">
                                                    Zugang ruht
                                                </span>
                                            ) : null}
                                            {user.deletion_due ? (
                                                <span className="block text-sm text-muted-foreground">
                                                    Löschung prüfen
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(user.last_login_on)}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>

            <Dialog
                open={open}
                onOpenChange={(value) => (value ? setOpen(true) : close())}
                title="Konto anlegen"
                description={
                    assignmentsOnly
                        ? `Aktiv ist das Konto erst, wenn die Person den Link in der E-Mail benutzt hat. Rechte hat sie erst mit einer Funktion. ${functionsHint}`
                        : 'Aktiv ist das Konto erst, wenn die Person den Link in der E-Mail benutzt hat. Die Rollen Schulleitung Sek, Sonderpädagogik und Sekretariat / Fachabteilung Lernende werden danach über einen Antrag vergeben.'
                }
                footer={
                    <>
                        <Button variant="outline" onClick={close}>
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(form.data, EMPTY)}
                            onClick={submit}
                            loading={form.processing}
                        >
                            {form.data.direct
                                ? 'Konto anlegen'
                                : 'Anlegen und einladen'}
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field label="Name" error={form.errors.name} required>
                        <Input
                            value={form.data.name}
                            autoComplete="off"
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Dienstliche E-Mail"
                        error={form.errors.email}
                        hint={
                            allowedDomains.length > 0
                                ? `Erlaubt: ${allowedDomains.join(', ')}`
                                : undefined
                        }
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="off"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    {assignmentsOnly ? null : (
                        <Field
                            label="Rolle"
                            error={form.errors.role}
                            hint="Administration und sensible Rollen nach dem Anlegen über einen Antrag (Vier-Augen)."
                            required
                        >
                            <NativeSelect
                                value={form.data.role}
                                onChange={(e) =>
                                    form.setData('role', e.target.value)
                                }
                            >
                                {roles.map((role) => (
                                    <option key={role.value} value={role.value}>
                                        {role.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    <RadioGroup
                        legend="Zugang"
                        value={form.data.direct ? 'direct' : 'invitation'}
                        onChange={(value) =>
                            form.setData('direct', value === 'direct')
                        }
                        options={[
                            {
                                value: 'invitation',
                                label: 'Einladung per E-Mail',
                                hint: 'Die Person setzt ihr Passwort über den Link in der E-Mail.',
                            },
                            {
                                value: 'direct',
                                label: 'Direkt anlegen mit Startpasswort',
                                hint: 'Die Person bestätigt ihre Adresse über den Link in der E-Mail. Dabei gibt sie das Startpasswort ein und setzt ein eigenes.',
                            },
                        ]}
                    />
                    {form.data.direct ? (
                        <InitialPasswordField
                            value={form.data.initial_password}
                            error={form.errors.initial_password}
                            onChange={(value) =>
                                form.setData('initial_password', value)
                            }
                        />
                    ) : null}
                    <MailPreview
                        mails={[
                            {
                                template: form.data.direct
                                    ? 'konto-bestaetigung'
                                    : 'konto-einladung',
                                values: { name: form.data.name || undefined },
                            },
                        ]}
                    />
                    {accountError !== undefined ? (
                        <Alert variant="destructive">{accountError}</Alert>
                    ) : null}
                </div>
            </Dialog>
        </AdministrationLayout>
    );
}
