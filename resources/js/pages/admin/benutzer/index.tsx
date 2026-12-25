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

/**
 * Administration › Benutzer (#43, Story A10): Konten der Verwaltung, offene Anträge auf Administration und sensible
 * Rollen, Konto anlegen mit Einladung. Befristete Ausnahme bis Ident (W6).
 */
export default function UsersIndex({
    users,
    openRequests,
    reopeningRequests,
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
    const shown = onlySubjectAccess
        ? users.filter((user) => user.subject_access)
        : users;
    const form = useForm({ name: '', email: '', role: 'reader' });

    const submit = () => {
        form.post('/admin/benutzer', { onSuccess: () => setOpen(false) });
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
                <Checkbox
                    label={`Nur Konten mit der Zusatzrolle «Auskunft» (${users.filter((user) => user.subject_access).length})`}
                    checked={onlySubjectAccess}
                    onChange={(e) => setOnlySubjectAccess(e.target.checked)}
                />
                <TablePanel>
                    <Table scrollLabel="Konten">
                        <TableCaption>
                            {onlySubjectAccess
                                ? `Konten der Verwaltung, gefiltert: nur mit der Zusatzrolle «Auskunft» (${shown.length === 1 ? '1 Konto' : `${shown.length} Konten`})`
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
                                <TableEmpty colSpan={6}>
                                    {onlySubjectAccess
                                        ? 'Keine Konten mit der Zusatzrolle «Auskunft».'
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
                onOpenChange={setOpen}
                title="Konto anlegen"
                description={
                    assignmentsOnly
                        ? `Die Person erhält eine Einladung mit einem Link zum Setzen des Passworts. Rechte hat sie erst mit einer Funktion. ${functionsHint}`
                        : 'Die Person erhält eine Einladung mit einem Link zum Setzen des Passworts. Die Rollen Schulleitung Sek, Sonderpädagogik und Sekretariat / Fachabteilung Lernende werden danach über einen Antrag vergeben.'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button onClick={submit} loading={form.processing}>
                            Anlegen und einladen
                        </Button>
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
                </div>
            </Dialog>
        </AdministrationLayout>
    );
}
