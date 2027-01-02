import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Field,
    Input,
    NativeSelect,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import AccountAccessSection from '@/components/account-access-section';
import AccountDeletionSection from '@/components/account-deletion-section';
import AccountDisclosureSection from '@/components/account-disclosure-section';
import AccountReopeningSection from '@/components/account-reopening-section';
import IdentLinkSection from '@/components/ident-link-section';
import { CHECK_MISSING, RequestCheck } from '@/components/request-check';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import type {
    Account,
    AccountAccess,
    DeletionState,
    ReopeningReview,
    IdentLinkState,
    IdentRequest,
    Option,
    RoleRequestRow,
    SubjectAccessState,
} from '@/types/accounts';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { afterSave } from '@/lib/after-save';

type Detail = Account & {
    is_self: boolean;
    /** Auskunft zum Konto möglich (#486) */
    disclosable: boolean;
    /** Seither nur mit einer Funktion für den Halt angemeldet: nur dessen Seiten offen (#508) */
    ident_hold_only_on: string | null;
    is_protected: boolean;
    never_signed_in: boolean;
    /** Öffnen von Hand nach langer Nichtbenutzung: noch dieses eine Mal oder nicht mehr (#481) */
    reopening: 'last' | 'final' | 'review' | 'never' | null;
    /** nach einer Löschmeldung aus Ident behalten (#484) */
    kept: {
        on: string;
        reason: string | null;
        due: boolean;
        deadline: boolean;
    } | null;
    /** Die Person hat ein neues Konto; dieses öffnet niemand mehr (#477) */
    replaced: boolean;
    replaced_primary: { on: string; correctable: boolean } | null;
    protected_until: string | null;
};

type Confirm = 'enable' | 'invitation' | 'confirmation' | 'revoke' | null;

/**
 * Administration › Benutzer › Konto (#43, Stories A10, A11). Die Oberfläche blendet nur aus, was nicht erlaubt ist;
 * die Regeln (eigenes Konto, geschützte Konten, Vier-Augen, frische Bestätigung) prüft der Server.
 */
export default function UserShow({
    account,
    access,
    deliveryReviews,
    roleRequests,
    deletion,
    reopeningReview,
    subjectAccess,
    ident,
    identRequest,
    roles,
    assignmentsOnly,
    functionsHint,
    escalatingRoles,
    schoolHeadAddressMissing,
    allowedDomains,
    requestDays,
}: {
    account: Detail;
    access: AccountAccess;
    /** Seite «Freigaben für die Listen» der Schulgemeinde dieses Kontos (#1031) */
    deliveryReviews: string | null;
    roleRequests: RoleRequestRow[];
    deletion: DeletionState | null;
    reopeningReview: ReopeningReview | null;
    subjectAccess: SubjectAccessState;
    /** null, solange die Anbindung aus ist */
    ident: IdentLinkState | null;
    identRequest: IdentRequest | null;
    roles: Option[];
    /** Rechte geben nur noch die Zuweisungen (#322) */
    assignmentsOnly: boolean;
    /** wo Funktionen vergeben werden */
    functionsHint: string;
    escalatingRoles: Option[];
    schoolHeadAddressMissing: boolean;
    allowedDomains: string[];
    requestDays: number;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirm, setConfirm] = useState<Confirm>(null);
    const [check, setCheck] = useState('');
    const [checkMissing, setCheckMissing] = useState(false);
    const details = useForm({
        name: account.name,
        email: account.email,
        check: '',
    });
    const role = useForm({ role: account.role });
    const requestable = escalatingRoles.filter(
        (r) => account.role_dormant || r.value !== account.role,
    );
    const request = useForm({
        role: requestable[0]?.value ?? '',
        mandate_reference: '',
    });
    const accessRequest = useForm({
        role: 'subject_access',
        mandate_reference: '',
    });
    const accessRevoke = useForm({ mandate_reference: '' });
    const base = `/admin/benutzer/${account.id}`;
    const emailLocked =
        account.is_self || account.is_protected || account.ident_only;
    // neue Adresse eines geschützten Kontos: wie die Anfrage geprüft wurde (ZF11)
    const emailCheck =
        access.check_required &&
        details.data.email.trim().toLowerCase() !== account.email;
    const escalating = escalatingRoles.some((r) => r.value === account.role);

    const identNote = ident?.linked_at
        ? ' Die Verknüpfung mit EduKSX-Ident wird gelöst; eine neue gibt danach eine andere Person der Administration hier frei.'
        : '';

    const lockNote = !account.returns_by_login
        ? 'Die Person kann sich nicht mehr anmelden; laufende Sitzungen enden. Sie erhält eine Mitteilung.'
        : account.reopening === 'never'
          ? 'Danach öffnet weder EduKSX-Ident noch die Administration das Konto; es lässt sich nur noch löschen. Die Person erhält eine Mitteilung.'
          : account.reopening === 'review'
            ? 'Danach öffnet auch EduKSX-Ident das Konto nicht mehr. Von Hand geht es nur noch nach einer Prüfung durch zwei Personen auf, und nur, wenn die Schule es vor dem Ende der letzten Frist gesperrt hatte. Sonst lässt es sich nur noch löschen. Die Person erhält eine Mitteilung.'
            : 'Danach öffnet auch EduKSX-Ident das Konto nicht mehr, nur noch die Administration. Die Person erhält eine Mitteilung.';

    const invitationCheck = confirm === 'invitation' && access.check_required;
    const post = (path: string, data: Record<string, boolean | string> = {}) =>
        router.post(`${base}/${path}`, data, { preserveScroll: true });
    const lastReopening =
        account.reopening === 'last' || account.reopening === 'final';
    // das letzte Öffnen von Hand erst nach Bestätigung (#481), ein geschütztes Konto erst mit der Angabe zur Prüfung (ZF11)
    const enable = () => {
        if (
            !lastReopening &&
            account.replaced_primary === null &&
            !access?.check_required
        ) {
            post('entsperren');
            return;
        }
        setCheck('');
        setCheckMissing(false);
        setConfirm('enable');
    };

    return (
        <AdministrationLayout>
            <Head title={`Administration – ${account.name}`} />
            <PageBand
                title={account.name}
                back={{
                    href: '/admin/benutzer',
                    label: 'Zurück zu den Benutzern',
                }}
                badges={
                    <>
                        <Badge variant="outline">{account.role_label}</Badge>
                        {account.disabled ? (
                            <Badge variant="destructive">gesperrt</Badge>
                        ) : null}
                        {account.unconfirmed ? (
                            <Badge variant="warning">
                                E-Mail nicht bestätigt
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    deliveryReviews !== null ? (
                        <Link
                            href={deliveryReviews}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Freigaben für die Listen
                        </Link>
                    ) : null
                }
            />
            <UserAdminTabs />

            {errors.account ||
            errors.code ||
            errors.invitation ||
            errors.request ||
            errors.deletion ||
            (errors.check && confirm === null && !emailCheck) ? (
                <Alert variant="destructive">
                    {errors.account ??
                        errors.code ??
                        errors.invitation ??
                        errors.request ??
                        errors.deletion ??
                        errors.check}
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
                        : 'Geschütztes Konto (Administration, sensible Rolle oder Zuweisung für den Halt im Sicherheitsprotokoll): '}
                    E-Mail und Passwort werden hier nicht geändert, nur per
                    Befehl mit Auftragsreferenz. Den zweiten Faktor regelt der
                    Abschnitt «Zugang».
                </Alert>
            ) : null}

            {account.ident_paused ? (
                <Alert variant="warning">
                    {account.ident_paused === 'unknown'
                        ? 'EduKSX-Ident kennt dieses Konto nicht mehr. Der Zugang ruht. Bestätigt es ein weiterer Abgleich frühestens nach 24 Stunden, wird das Konto gesperrt, und die Schule entscheidet über die Löschung.'
                        : 'In EduKSX-Ident hat diese Person keine Funktion mehr für die Registry. Der Zugang ruht. Bestätigt es ein weiterer Abgleich frühestens nach 24 Stunden, wird das Konto gesperrt. Ist es ein Irrtum, die Funktion in EduKSX-Ident wieder zuweisen; ein gesperrtes Konto öffnet sich dann mit dem nächsten Abgleich oder der nächsten Anmeldung der Person.'}
                </Alert>
            ) : null}
            {account.ident_held ? (
                <Alert variant="warning">
                    {account.ident_held === 'delete'
                        ? account.disabled
                            ? 'EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Es ist hier gesperrt und nicht gelöscht. Unter «Löschen» entscheidet die Schule, ob es gelöscht oder behalten wird.'
                            : 'EduKSX-Ident hat dieses Konto als gelöscht gemeldet, hier ist es noch aktiv. Bitte sperren; ist es das letzte Konto mit Administration, zuerst ein weiteres anlegen.'
                        : 'EduKSX-Ident hat dieses Konto als gesperrt gemeldet. Als letztes Konto mit Administration blieb es aktiv: Bitte ein weiteres anlegen und dieses sperren.'}
                </Alert>
            ) : null}

            {account.ident_only ? (
                <Alert variant="info">
                    Dieses Konto entstand bei der ersten Anmeldung über
                    EduKSX-Ident und hat kein eigenes Passwort. Verliert die
                    Person dort den Zugang oder ändert sich ihre E-Mail-Adresse,
                    stellt der Betrieb das Konto um, mit schriftlichem Auftrag
                    der Schule (registry:ident-konto-umstellen).
                </Alert>
            ) : null}
            {account.replaced_primary !== null ? (
                <Alert variant="warning">
                    {`Die Person arbeitet mit einem neuen Konto über EduKSX-Ident. Die Registry löscht dieses am ${formatDate(account.replaced_primary.on)}.${account.replaced_primary.correctable ? ' Wurde es bei der Bestätigung verwechselt, können Sie es bis dahin entsperren.' : ''}`}
                </Alert>
            ) : account.replaced ? (
                <Alert variant="warning">
                    Die Person hat ein neues Konto erhalten. Dieses öffnet
                    niemand mehr; bitte unter «Löschen» entscheiden.
                </Alert>
            ) : null}
            {account.kept ? (
                <Alert variant="warning">
                    {`EduKSX-Ident hatte dieses Konto als gelöscht gemeldet, die Schule hat es am ${formatDate(account.kept.on)} behalten${account.kept.reason ? ` (${account.kept.reason})` : ''}. ${account.kept.due ? 'Das ist länger als 12 Monate her: Bitte unter «Löschen» neu entscheiden.' : 'Nach 12 Monaten wird es wieder zur Prüfung vorgelegt.'} Bitte nur entsperren, wenn die Person wieder eine Aufgabe an der Schule hat.${account.kept.deadline ? ' Danach muss sie sich innert einer Frist mit EduKSX-Ident anmelden.' : ''}`}
                </Alert>
            ) : null}
            {account.reopening === 'never' || account.reopening === 'review' ? (
                <Alert variant="warning">
                    {`Dieses Konto wurde nach langer Nichtbenutzung schon ein letztes Mal geöffnet, und die Person hat sich nicht rechtzeitig angemeldet. ${account.reopening === 'review' ? 'Konnte sie das nicht, weil die Verknüpfung fehlte oder die Schule das Konto gesperrt hatte, lässt es sich unter «Öffnen nach Prüfung» noch einmal öffnen.' : 'Auch das Öffnen nach Prüfung ist gebraucht; von Hand öffnet es niemand mehr.'}${account.returns_by_login ? ' Eine Anmeldung der Person über EduKSX-Ident mit einer Funktion der Schulverwaltung öffnet es weiterhin.' : ''} Sonst bitte unter «Löschen» entscheiden. Die fehlende Anmeldung allein ist kein Grund für die Löschung.`}
                </Alert>
            ) : account.reopening === 'final' ? (
                <Alert variant="warning">
                    Das Öffnen nach Prüfung ist gebraucht; die Frist läuft noch.
                    Sie können das Konto bis dahin wieder entsperren. Meldet
                    sich die Person nicht rechtzeitig mit einer Funktion der
                    Schulverwaltung an, öffnet es danach von Hand niemand mehr.
                </Alert>
            ) : account.reopening === 'last' ? (
                <Alert variant="warning">
                    Die Person hat sich lange nicht angemeldet: 12 Monate sind
                    vorbei oder enden vor einer neuen Frist. Sie können das
                    Konto noch ein letztes Mal entsperren. Meldet sich die
                    Person danach nicht rechtzeitig mit einer Funktion der
                    Schulverwaltung an, wird es wieder gesperrt und lässt sich
                    von Hand nur noch nach einer Prüfung durch zwei Personen
                    öffnen.
                </Alert>
            ) : account.reopenable ? (
                <Alert variant="info">
                    Gesperrt, weil sich die Person nach dem Wiederöffnen nicht
                    innert 90 Tagen mit einer Funktion der Schulverwaltung
                    angemeldet hat. Eine solche Anmeldung öffnet das Konto
                    wieder. Braucht die Person das Konto noch, können Sie es
                    auch entsperren; dann gilt wieder eine Frist von 90 Tagen.
                    Sonst bitte unter «Löschen» entscheiden. Die fehlende
                    Anmeldung allein ist kein Grund für die Löschung.
                </Alert>
            ) : account.returns_by_login ? (
                <Alert variant="info">
                    {access.locked_by_ident
                        ? 'EduKSX-Ident hat dieses Konto gesperrt. Ist die Sperre dort aufgehoben, öffnet es sich mit der nächsten Anmeldung der Person über EduKSX-Ident. Von Hand geht es hier nicht. Hat auch die Schule gesperrt, bleibt ihre Sperre danach bestehen. Sonst bitte unter «Löschen» entscheiden.'
                        : 'Gesperrt, weil die Funktion in EduKSX-Ident weggefallen ist oder das Konto lange nicht benutzt wurde. Weisen Sie die Funktion dort wieder zu: Das Konto öffnet sich mit dem nächsten Abgleich oder der nächsten Anmeldung der Person, nach langer Nichtbenutzung nur mit der Anmeldung. Sonst bitte unter «Löschen» entscheiden.'}
                </Alert>
            ) : null}

            <PageSection id="stand" title="Stand" columns={1}>
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    <dt className="text-muted-foreground">Rolle</dt>
                    <dd>{account.role_label}</dd>
                    <dt className="text-muted-foreground">Zweiter Faktor</dt>
                    <dd>
                        {account.ident_only
                            ? 'bei EduKSX-Ident'
                            : account.two_factor
                              ? 'eingerichtet'
                              : 'nicht eingerichtet'}
                    </dd>
                    <dt className="text-muted-foreground">Gesperrt</dt>
                    <dd>
                        {account.disabled
                            ? access.cause
                                ? `ja, Grund: ${access.cause}`
                                : 'ja'
                            : 'nein'}
                    </dd>
                    {account.ident_hold_only_on && !account.disabled ? (
                        <>
                            <dt className="text-muted-foreground">
                                Nur für den Halt
                            </dt>
                            <dd>
                                {`seit ${formatDate(account.ident_hold_only_on)}: offen sind nur die Seiten zum Halt, bis zu einer Anmeldung mit einer Funktion der Schulverwaltung`}
                            </dd>
                        </>
                    ) : null}
                    {account.ident_login_due_on && !account.disabled ? (
                        <>
                            <dt className="text-muted-foreground">
                                Anmeldung nötig bis
                            </dt>
                            <dd>
                                {`${formatDate(account.ident_login_due_on)}, über EduKSX-Ident mit einer Funktion der Schulverwaltung${account.ident_hold_only_on ? '; danach bleiben nur die Seiten zum Halt offen' : '; sonst wieder gesperrt'}`}
                            </dd>
                        </>
                    ) : null}
                    <dt className="text-muted-foreground">Letzte Anmeldung</dt>
                    <dd>{formatDate(account.last_login_on)}</dd>
                    {/* für Halt und Zuweisungen (#415): dort stehen Konten nur mit Kennung */}
                    <dt className="text-muted-foreground">Kennung</dt>
                    <dd className="break-all">{account.id}</dd>
                </dl>
            </PageSection>

            <PageSection id="angaben" title="Angaben" columns={1}>
                <form
                    className="flex max-w-xl flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (emailCheck && details.data.check === '') {
                            details.setError('check', CHECK_MISSING);
                            return;
                        }
                        const saved = afterSave(details);
                        details.put(base, {
                            preserveScroll: true,
                            onSuccess: (page) => {
                                saved(page);
                                // die nächste Änderung braucht eine neue Angabe
                                details.setDefaults('check', '');
                                details.setData('check', '');
                            },
                        });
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
                                : `Nach einer Änderung erhält die bisherige Adresse eine Mitteilung; alle Sitzungen der Person enden.${identNote}${allowedDomains.length > 0 ? ` Erlaubt: ${allowedDomains.join(', ')}` : ''}`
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
                    {emailCheck ? (
                        <RequestCheck
                            checks={access.checks}
                            value={details.data.check}
                            onChange={(value) => {
                                details.setData('check', value);
                                details.clearErrors('check');
                            }}
                            error={details.errors.check}
                        />
                    ) : null}
                    <div>
                        <SaveButton
                            changed={details.isDirty}
                            type="submit"
                            loading={details.processing}
                        >
                            Speichern
                        </SaveButton>
                    </div>
                </form>
            </PageSection>

            {assignmentsOnly ? (
                <PageSection id="funktionen" title="Funktionen" columns={1}>
                    <p>
                        {account.role_label}. {functionsHint}
                    </p>
                </PageSection>
            ) : null}

            {!account.is_self && !account.role_fixed ? (
                <PageSection id="rolle" title="Rolle" columns={1}>
                    <form
                        className="flex max-w-xl flex-col gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            role.put(`${base}/rolle`, {
                                preserveScroll: true,
                                onSuccess: afterSave(role),
                            });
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
                            <SaveButton
                                changed={role.isDirty || account.role_dormant}
                                type="submit"
                                loading={role.processing}
                            >
                                Rolle ändern
                            </SaveButton>
                        </div>
                    </form>
                </PageSection>
            ) : null}

            {!account.is_self && !account.role_fixed ? (
                <PageSection
                    id="rollenantrag"
                    title="Administration oder sensible Rolle beantragen (Vier-Augen)"
                    description={
                        <p>
                            Eine zweite berechtigte Person muss den Antrag
                            innert {requestDays} Tagen bestätigen.
                        </p>
                    }
                    panel={false}
                >
                    {schoolHeadAddressMissing ? (
                        <Alert variant="warning">
                            Die Funktionsadresse der Schulleitung ist nicht
                            eingerichtet; die Mitteilung geht nur an die Person.
                        </Alert>
                    ) : null}
                    <form
                        className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5"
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
                                {requestable.map((r) => (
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
                    <TablePanel>
                        <RoleRequestTable
                            caption="Anträge für dieses Konto"
                            requests={roleRequests}
                            showTarget={false}
                        />
                    </TablePanel>
                </PageSection>
            ) : null}

            {!account.is_self && !assignmentsOnly ? (
                <PageSection
                    id="auskunft"
                    title="Zusatzrolle «Auskunft»"
                    description={
                        <p>
                            Erlaubt, eine Auskunft nach § 20 IDG als Datei
                            herunterzuladen. Sie gilt zusammen mit der Rolle des
                            Kontos und endet bei jedem Rollenwechsel. Vergabe
                            über einen Antrag, den eine zweite berechtigte
                            Person bestätigt; entziehen ohne zweite Person.
                        </p>
                    }
                    columns={1}
                >
                    <div className="flex max-w-xl flex-col gap-4">
                        {errors.subject_access ? (
                            <Alert variant="destructive">
                                {errors.subject_access}
                            </Alert>
                        ) : null}
                        <p>
                            {subjectAccess.since
                                ? subjectAccess.effective
                                    ? `Zugewiesen seit ${subjectAccess.since}.`
                                    : `Zugewiesen seit ${subjectAccess.since}, zurzeit nicht wirksam.${subjectAccess.denial ? ` ${subjectAccess.denial}` : ''}`
                                : 'Nicht zugewiesen.'}
                        </p>
                        {subjectAccess.since ? (
                            <form
                                className="flex flex-col gap-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    // ohne Geschäftsnummer kein Bestätigungsdialog: Fehler direkt am Feld
                                    if (
                                        accessRevoke.data.mandate_reference.trim() ===
                                        ''
                                    ) {
                                        accessRevoke.setError(
                                            'mandate_reference',
                                            'Bitte die Geschäfts- oder Beschlussnummer zum Entzug angeben.',
                                        );
                                        return;
                                    }
                                    accessRevoke.clearErrors(
                                        'mandate_reference',
                                    );
                                    setConfirm('revoke');
                                }}
                            >
                                <Field
                                    label="Geschäftsnummer zum Entzug"
                                    error={
                                        accessRevoke.errors.mandate_reference
                                    }
                                    hint="Geschäfts- oder Beschlussnummer, keine Namen."
                                    required
                                >
                                    <Input
                                        value={
                                            accessRevoke.data.mandate_reference
                                        }
                                        maxLength={50}
                                        onChange={(e) =>
                                            accessRevoke.setData(
                                                'mandate_reference',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        loading={accessRevoke.processing}
                                    >
                                        Zusatzrolle entziehen
                                    </Button>
                                </div>
                            </form>
                        ) : subjectAccess.denial ? (
                            <Alert variant="info">{subjectAccess.denial}</Alert>
                        ) : subjectAccess.pending_request ? (
                            <Alert variant="info">
                                Für dieses Konto ist bereits ein Antrag offen.
                                Ein weiterer Antrag ist erst möglich, wenn
                                darüber entschieden ist.
                            </Alert>
                        ) : (
                            <form
                                className="flex flex-col gap-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    accessRequest.post(`${base}/rollenantrag`, {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            accessRequest.reset(
                                                'mandate_reference',
                                            ),
                                    });
                                }}
                            >
                                {accessRequest.errors.role ? (
                                    <Alert variant="destructive">
                                        {accessRequest.errors.role}
                                    </Alert>
                                ) : null}
                                <Field
                                    label="Referenz des schriftlichen Auftrags"
                                    error={
                                        accessRequest.errors.mandate_reference
                                    }
                                    hint={`Geschäfts- oder Beschlussnummer, keine Namen. Eine zweite berechtigte Person muss den Antrag innert ${requestDays} Tagen bestätigen. Solange er offen ist, ist für dieses Konto kein weiterer Rollenantrag möglich.`}
                                    required
                                >
                                    <Input
                                        value={
                                            accessRequest.data.mandate_reference
                                        }
                                        maxLength={50}
                                        onChange={(e) =>
                                            accessRequest.setData(
                                                'mandate_reference',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div>
                                    <Button
                                        type="submit"
                                        loading={accessRequest.processing}
                                    >
                                        Zusatzrolle beantragen
                                    </Button>
                                </div>
                            </form>
                        )}
                    </div>
                </PageSection>
            ) : null}

            {!account.is_self ? (
                <AccountAccessSection
                    base={base}
                    access={access}
                    lockLabel={
                        account.returns_by_login && access.cause === null
                            ? 'Dauerhaft sperren'
                            : account.disabled
                              ? null
                              : 'Sperren'
                    }
                    lockNote={lockNote}
                    identNote={identNote}
                >
                    {access.can_lock &&
                    access.unlock_problem === null &&
                    account.disabled &&
                    (account.returns_by_login
                        ? account.reopenable
                        : account.reopening !== 'never' &&
                          account.reopening !== 'review' &&
                          (!account.replaced ||
                              account.replaced_primary?.correctable ===
                                  true)) ? (
                        <Button variant="outline" onClick={enable}>
                            Entsperren
                        </Button>
                    ) : null}
                    {!account.is_protected &&
                    !account.ident_only &&
                    account.never_signed_in ? (
                        <Button
                            variant="outline"
                            onClick={() => {
                                setCheck('');
                                setCheckMissing(false);
                                setConfirm('invitation');
                            }}
                        >
                            {account.unconfirmed
                                ? 'Stattdessen einladen'
                                : 'Einladung erneut senden'}
                        </Button>
                    ) : null}
                    {account.unconfirmed &&
                    !account.disabled &&
                    !account.is_protected ? (
                        <Button
                            variant="outline"
                            onClick={() => setConfirm('confirmation')}
                        >
                            Bestätigung erneut senden
                        </Button>
                    ) : null}
                </AccountAccessSection>
            ) : null}

            {ident !== null ? (
                <IdentLinkSection
                    base={base}
                    ident={ident}
                    request={identRequest}
                    disabled={account.disabled}
                    replaced={account.replaced}
                />
            ) : null}

            {reopeningReview !== null ? (
                <AccountReopeningSection base={base} review={reopeningReview} />
            ) : null}

            {deletion !== null && !account.is_self ? (
                <AccountDeletionSection base={base} deletion={deletion} />
            ) : null}

            {account.disclosable ? (
                <AccountDisclosureSection base={base} />
            ) : null}

            <AlertDialog
                open={confirm !== null}
                onOpenChange={(value) => (value ? null : setConfirm(null))}
                title={
                    confirm === 'revoke'
                        ? 'Zusatzrolle «Auskunft» entziehen?'
                        : confirm === 'enable'
                          ? account.replaced_primary !== null
                              ? 'Verwechseltes Konto entsperren?'
                              : lastReopening
                                ? 'Konto ein letztes Mal entsperren?'
                                : 'Konto entsperren?'
                          : confirm === 'confirmation'
                            ? 'Bestätigung erneut senden?'
                            : account.unconfirmed
                              ? 'Stattdessen einladen?'
                              : 'Einladung erneut senden?'
                }
                description={
                    confirm === 'revoke'
                        ? 'Die Person kann keine Auskunft mehr herunterladen. Sie und die Schulleitung erhalten eine Mitteilung.'
                        : confirm === 'enable'
                          ? account.replaced_primary !== null
                              ? 'Nur entsperren, wenn die Rechteverwaltung bei der Bestätigung ein falsches Konto genannt hat und diese Person keinen neuen Zugang über EduKSX-Ident hat. Sperren Sie danach das richtige bisherige Konto.'
                              : !lastReopening
                                ? 'Die Person kann sich danach wieder anmelden. Sie erhält eine Mitteilung.'
                                : `Die Person muss sich innert der Frist von höchstens 90 Tagen über EduKSX-Ident mit einer Funktion der Schulverwaltung anmelden. Sonst wird das Konto wieder gesperrt, und ${account.reopening === 'final' ? 'von Hand öffnet es niemand mehr' : 'von Hand geht es nur noch nach einer Prüfung durch zwei Personen auf'}. Die Person erhält eine Mitteilung mit dem Datum.`
                          : confirm === 'confirmation'
                            ? 'Die Person erhält eine neue E-Mail mit einem Link zum Bestätigen ihrer Adresse. Ein Startpasswort bleibt gleich.'
                            : account.unconfirmed
                              ? 'Das Startpasswort gilt danach nicht mehr. Die Person setzt ihr Passwort über den Link in der E-Mail.'
                              : 'Der bisherige Link wird ungültig; die Person erhält einen neuen.'
                }
                confirmLabel={
                    confirm === 'revoke'
                        ? 'Entziehen'
                        : confirm === 'enable'
                          ? 'Entsperren'
                          : 'Senden'
                }
                tone={confirm === 'revoke' ? 'destructive' : 'default'}
                onConfirm={() => {
                    if (confirm === 'revoke') {
                        setConfirm(null);
                        accessRevoke.post(`${base}/auskunft-entziehen`, {
                            preserveScroll: true,
                            onSuccess: () =>
                                accessRevoke.reset('mandate_reference'),
                        });
                        return;
                    }
                    if (confirm === 'enable') {
                        if (access?.check_required && check === '') {
                            setCheckMissing(true);
                            return;
                        }
                        setConfirm(null);
                        post('entsperren', {
                            letztes: lastReopening,
                            ...(access?.check_required ? { check } : {}),
                        });
                        return;
                    }
                    const path =
                        confirm === 'confirmation'
                            ? 'bestaetigung'
                            : 'einladung';
                    if (invitationCheck && check === '') {
                        setCheckMissing(true);
                        return;
                    }
                    setConfirm(null);
                    post(path, invitationCheck ? { check } : {});
                }}
            >
                {(confirm === 'enable' && access?.check_required) ||
                invitationCheck ? (
                    <RequestCheck
                        checks={access.checks}
                        value={check}
                        onChange={(value) => {
                            setCheck(value);
                            setCheckMissing(false);
                        }}
                        error={checkMissing ? CHECK_MISSING : undefined}
                    />
                ) : null}
                {confirm === 'confirmation' || confirm === 'invitation' ? (
                    <MailPreview
                        mails={[
                            {
                                template:
                                    confirm === 'confirmation'
                                        ? 'konto-bestaetigung'
                                        : account.municipality
                                          ? 'konto-primar'
                                          : 'konto-einladung',
                                variant:
                                    confirm === 'confirmation' &&
                                    account.last_login_on
                                        ? 'changed'
                                        : undefined,
                                values: {
                                    name: account.name,
                                    gemeinde: account.municipality ?? undefined,
                                },
                            },
                        ]}
                    />
                ) : null}
            </AlertDialog>
        </AdministrationLayout>
    );
}
