import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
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
import { MailPreview } from '@/components/mail-preview';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import { LogoFields, type Logos } from '@/components/logo-fields';
import PrimaryLayout from '@/layouts/primary-layout';
import type { SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';

type Person = {
    id: string;
    name: string;
    email: string;
    given_name: string | null;
    family_name: string | null;
    function_title: string | null;
    contact_for: string | null;
    phone_direct: string | null;
    note: string | null;
    lock_version: number | null;
    admin: boolean;
    /** Funktion steht in EduKSX-Ident und ist hier nicht bekannt (#433) */
    ident: boolean;
    status:
        | 'active'
        | 'invited'
        | 'unconfirmed'
        | 'disabled'
        | 'paused'
        | 'pending';
    self: boolean;
};

type Municipality = {
    name: string;
    domain: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    /** Mail-Signatur der Gemeinde (#315); leer = Signatur der Sekundarschule */
    mail_signature: string | null;
    secondary_signature: string;
    signature_max: number;
    logos: Logos;
    /** Eltern dürfen auf das Übertrittsgespräch verzichten (#879) */
    talk_waiver_allowed: boolean;
    talk_waiver_ready: boolean;
};

const STATUS: Record<Person['status'], string> = {
    active: 'aktiv',
    invited: 'eingeladen, noch nicht angemeldet',
    unconfirmed: 'E-Mail noch nicht bestätigt',
    disabled: 'gesperrt',
    paused: 'ausgesetzt, neues Konto mit der nächsten Einladung',
    pending: 'wartet auf Bestätigung durch die Sekundarschule',
};

const NOTE_HINT =
    'Keine Angaben zu Lernenden, Gesundheit oder Beurteilungen. Höchstens 200 Zeichen; sichtbar für alle Personen Ihrer Schulgemeinde, auch für die betroffene Person.';

const EMPTY = {
    given_name: '',
    family_name: '',
    email: '',
    function_title: '',
    contact_for: '',
    phone_direct: '',
    note: '',
    lock_version: '' as string | number,
};

const personValues = (p: Person) => ({
    given_name: p.given_name ?? '',
    family_name: p.family_name ?? '',
    email: p.email,
    function_title: p.function_title ?? '',
    contact_for: p.contact_for ?? '',
    phone_direct: p.phone_direct ?? '',
    note: p.note ?? '',
    lock_version: p.lock_version ?? '',
});

/**
 * Seite «Gemeinde» der Schulverwaltung einer Primarschulgemeinde (#159 Teil A): Angaben der Gemeinde nur lesend
 * (ändert die Sekundarschule) und die Personen der eigenen Gemeinde mit Stand. Mit Admin: neue Person (wartet auf
 * Bestätigung durch die Sekundarschule), bearbeiten ohne E-Mail und Passwort zurücksetzen. Stand immer als Text
 * (WCAG 1.4.1).
 */
export default function PrimaryMunicipality({
    municipality,
    people,
    rounds,
    can_manage: canManage,
    pending_days: pendingDays,
}: {
    municipality: Municipality | null;
    people: Person[];
    rounds: { name: string; classes_url: string }[];
    can_manage: boolean;
    pending_days: number;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const [editing, setEditing] = useState<Person | 'new' | null>(null);
    const [resetting, setResetting] = useState<Person | null>(null);
    const form = useForm({ ...EMPTY });

    const startNew = () => {
        form.clearErrors();
        form.setData({ ...EMPTY });
        setEditing('new');
    };

    const startEdit = (p: Person) => {
        form.clearErrors();
        form.setData(personValues(p));
        setEditing(p);
    };

    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing === 'new') {
            form.post('/primar/gemeinde/personen', options);
        } else if (editing !== null) {
            form.put(`/primar/gemeinde/personen/${editing.id}`, options);
        }
    };

    return (
        <PrimaryLayout>
            <Head title="Schulgemeinde und Personen" />
            <PrimaryBand
                title="Schulgemeinde und Personen"
                back={{ href: '/primar', label: 'Zurück zu den Listen' }}
                municipality={municipality?.name}
                plain
                actions={
                    municipality !== null && canManage ? (
                        <Button onClick={startNew}>Neue Person</Button>
                    ) : undefined
                }
            />
            {municipality === null ? (
                <Alert variant="warning">
                    Ihre Schulgemeinde ist nicht mehr aktiv. Bitte wenden Sie
                    sich an die Sekundarschule.
                </Alert>
            ) : (
                <PageSection
                    id="angaben"
                    number={1}
                    title="Angaben der Schulgemeinde"
                    description={
                        <p>
                            Diese Angaben ändert die Sekundarschule. Bitte
                            melden Sie Änderungen dort.
                        </p>
                    }
                    columns={1}
                >
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-[max-content_1fr]">
                        <dt className="font-medium">Name</dt>
                        <dd>{municipality.name}</dd>
                        <dt className="font-medium">Domain</dt>
                        <dd>{municipality.domain ?? '–'}</dd>
                        <dt className="font-medium">Funktions-E-Mail</dt>
                        <dd>{municipality.contact_email ?? '–'}</dd>
                        <dt className="font-medium">Telefon</dt>
                        <dd>{municipality.contact_phone ?? '–'}</dd>
                    </dl>
                </PageSection>
            )}

            {municipality !== null ? (
                <PageSection
                    id="klassen"
                    number={2}
                    title="Schulhäuser und Klassen"
                    columns={1}
                >
                    {rounds.length === 0 ? (
                        <p>
                            Zurzeit gibt es keine offene Einschulung.
                            Schulhäuser und Klassen erfassen Sie je Einschulung.
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-1">
                            {rounds.map((r) => (
                                <li key={r.classes_url}>
                                    <Link
                                        href={r.classes_url}
                                        className="underline underline-offset-4"
                                    >
                                        Schulhäuser und Klassen: {r.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </PageSection>
            ) : null}

            {municipality !== null ? (
                <PageSection
                    id="personen"
                    number={3}
                    title="Personen der Schulverwaltung"
                    panel={false}
                    description={
                        <p>
                            {canManage
                                ? `Neue Personen bestätigt die Sekundarschule; bis dahin bleibt das Konto gesperrt. Ohne Bestätigung wird es nach ${pendingDays} Tagen gelöscht.`
                                : 'Personen erfassen und bearbeiten kann eine Person mit Admin in Ihrer Schulgemeinde.'}
                        </p>
                    }
                >
                    {errors.account !== undefined && resetting === null ? (
                        <Alert variant="destructive">{errors.account}</Alert>
                    ) : null}
                    <TablePanel>
                        <Table scrollLabel="Personen der Schulverwaltung">
                            <TableCaption>
                                Personen der Schulverwaltung {municipality.name}
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>
                                        Funktion und Ansprechperson für
                                    </TableHead>
                                    <TableHead>Kontakt</TableHead>
                                    <TableHead>Notiz</TableHead>
                                    <TableHead>Stand</TableHead>
                                    {canManage ? (
                                        <TableHead>Aktionen</TableHead>
                                    ) : null}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {people.length === 0 ? (
                                    <TableEmpty colSpan={canManage ? 6 : 5}>
                                        Noch keine Person erfasst.
                                    </TableEmpty>
                                ) : (
                                    people.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell>
                                                <span className="flex flex-wrap items-center gap-2">
                                                    {p.name}
                                                    {p.admin ? (
                                                        <Badge variant="secondary">
                                                            Admin
                                                        </Badge>
                                                    ) : null}
                                                    {p.ident ? (
                                                        <Badge variant="secondary">
                                                            Funktion in
                                                            EduKSX-Ident
                                                        </Badge>
                                                    ) : null}
                                                    {p.self ? (
                                                        <span className="text-sm text-muted-foreground">
                                                            (Sie)
                                                        </span>
                                                    ) : null}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <span className="flex flex-col">
                                                    <span>
                                                        {p.function_title ??
                                                            '–'}
                                                    </span>
                                                    {p.contact_for !== null ? (
                                                        <span className="text-sm text-muted-foreground">
                                                            Ansprechperson für:{' '}
                                                            {p.contact_for}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <span className="flex flex-col">
                                                    <span>{p.email}</span>
                                                    {p.phone_direct !== null ? (
                                                        <span className="text-sm text-muted-foreground">
                                                            {p.phone_direct}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                {p.note ?? '–'}
                                            </TableCell>
                                            <TableCell>
                                                {STATUS[p.status]}
                                            </TableCell>
                                            {canManage ? (
                                                <TableCell>
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            variant="outline"
                                                            aria-label={`${p.name} bearbeiten`}
                                                            onClick={() =>
                                                                startEdit(p)
                                                            }
                                                        >
                                                            Bearbeiten
                                                        </Button>
                                                        {!p.self &&
                                                        (p.status ===
                                                            'active' ||
                                                            p.status ===
                                                                'invited') ? (
                                                            <Button
                                                                variant="outline"
                                                                aria-label={`Passwort von ${p.name} zurücksetzen`}
                                                                onClick={() =>
                                                                    setResetting(
                                                                        p,
                                                                    )
                                                                }
                                                            >
                                                                Passwort
                                                                zurücksetzen …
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
                    </TablePanel>
                </PageSection>
            ) : null}

            {municipality !== null ? (
                <>
                    <SignatureSection
                        municipality={municipality}
                        canManage={canManage}
                    />
                    <PageSection
                        id="logos"
                        number={5}
                        title="Logos"
                        columns={1}
                    >
                        <LogoFields
                            logos={municipality.logos}
                            base="/primar/gemeinde"
                            owner="municipality"
                            signed={
                                (municipality.mail_signature ?? '').trim() !==
                                ''
                            }
                            editable={canManage}
                        />
                    </PageSection>
                    <TalkWaiverSection
                        municipality={municipality}
                        canManage={canManage}
                    />
                </>
            ) : null}

            <Dialog
                open={editing !== null}
                onOpenChange={(o) => (o ? null : setEditing(null))}
                title={
                    editing === 'new'
                        ? 'Neue Person'
                        : `${editing?.name ?? ''} bearbeiten`
                }
                description={
                    editing === 'new'
                        ? `Adresse in der Domain ${municipality?.domain ?? 'Ihrer Schulgemeinde'}. Das Konto bleibt gesperrt, bis die Sekundarschule es bestätigt; dann erhält die Person eine Einladung per E-Mail.`
                        : 'Die E-Mail-Adresse ändert die Sekundarschule.'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                form.data,
                                editing === null || editing === 'new'
                                    ? EMPTY
                                    : personValues(editing),
                            )}
                            loading={form.processing}
                            onClick={save}
                        >
                            {editing === 'new' ? 'Erfassen' : 'Speichern'}
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field
                        label="Vorname"
                        error={form.errors.given_name}
                        required
                    >
                        <Input
                            autoComplete="off"
                            maxLength={60}
                            value={form.data.given_name}
                            onChange={(e) =>
                                form.setData('given_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Name"
                        error={form.errors.family_name}
                        required
                    >
                        <Input
                            autoComplete="off"
                            maxLength={59}
                            value={form.data.family_name}
                            onChange={(e) =>
                                form.setData('family_name', e.target.value)
                            }
                        />
                    </Field>
                    {editing === 'new' ? (
                        <Field
                            label="E-Mail"
                            error={form.errors.email}
                            hint="Persönliche Adresse der Schulverwaltung, keine private Adresse."
                            required
                        >
                            <Input
                                type="email"
                                autoComplete="off"
                                maxLength={254}
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                            />
                        </Field>
                    ) : (
                        <p className="text-sm">
                            E-Mail: {editing !== null ? editing.email : ''}
                        </p>
                    )}
                    <Field label="Funktion" error={form.errors.function_title}>
                        <Input
                            maxLength={80}
                            value={form.data.function_title}
                            onChange={(e) =>
                                form.setData('function_title', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Ansprechperson für"
                        error={form.errors.contact_for}
                    >
                        <Input
                            maxLength={200}
                            value={form.data.contact_for}
                            onChange={(e) =>
                                form.setData('contact_for', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Telefon direkt"
                        error={form.errors.phone_direct}
                    >
                        <Input
                            type="tel"
                            maxLength={40}
                            value={form.data.phone_direct}
                            onChange={(e) =>
                                form.setData('phone_direct', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Notiz"
                        hint={NOTE_HINT}
                        error={form.errors.note}
                    >
                        <Textarea
                            rows={3}
                            maxLength={200}
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                        />
                    </Field>
                    {(form.errors as Record<string, string | undefined>)
                        .account !== undefined ? (
                        <Alert variant="destructive">
                            {
                                (
                                    form.errors as Record<
                                        string,
                                        string | undefined
                                    >
                                ).account
                            }
                        </Alert>
                    ) : null}
                </div>
            </Dialog>

            <AlertDialog
                open={resetting !== null}
                onOpenChange={(o) => (o ? null : setResetting(null))}
                title="Passwort zurücksetzen?"
                description={`${resetting?.name ?? ''} erhält per E-Mail einen Link zum Setzen eines neuen Passworts. Das bisherige Passwort gilt nicht mehr, laufende Sitzungen enden. Der zweite Faktor bleibt.`}
                confirmLabel="Zurücksetzen"
                onConfirm={() => {
                    if (resetting !== null) {
                        router.post(
                            `/primar/gemeinde/personen/${resetting.id}/passwort`,
                            {},
                            {
                                preserveScroll: true,
                                onFinish: () => setResetting(null),
                            },
                        );
                    }
                }}
            >
                <MailPreview
                    mails={[
                        {
                            template: 'passwort-primar',
                            values: { name: resetting?.name },
                        },
                    ]}
                />
            </AlertDialog>
        </PrimaryLayout>
    );
}

/**
 * Mail-Signatur der Gemeinde (#315, Entscheid Markus 14.12.2026): Mails an Klassenlehrpersonen und Eltern dieser
 * Gemeinde tragen sie; leer = Signatur der Sekundarschule. Ändern nur Primar-Admin (zweiter Faktor an der Route).
 */
function SignatureSection({
    municipality,
    canManage,
}: {
    municipality: Municipality;
    canManage: boolean;
}) {
    const stored = { signature: municipality.mail_signature ?? '' };
    const form = useForm(stored);
    useStoredValues(form, stored);
    const current = form.data.signature.trim();

    return (
        <PageSection
            id="signatur"
            number={4}
            title="Signatur in Mails"
            description={
                <p>
                    Mails der Registry an die Klassenlehrpersonen und Eltern
                    Ihrer Schulgemeinde enden mit dieser Signatur. Ohne eigene
                    Signatur steht die Signatur der Sekundarschule. Nur
                    Funktionsangaben (Stelle, Adresse, Telefon,
                    Funktionsadresse), keine Namen von Personen und keine
                    Angaben zu Lernenden.
                </p>
            }
        >
            <form
                id="signatur-form"
                className="contents"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/primar/gemeinde/signatur', {
                        preserveScroll: true,
                        onSuccess: keepTyping(form, (props) => ({
                            signature:
                                (props.municipality as Municipality | null)
                                    ?.mail_signature ?? '',
                        })),
                    });
                }}
            >
                <Field
                    label="Signatur"
                    hint={`${form.data.signature.length} von ${municipality.signature_max} Zeichen.`}
                    error={form.errors.signature}
                >
                    <Textarea
                        rows={6}
                        value={form.data.signature}
                        maxLength={municipality.signature_max}
                        disabled={!canManage}
                        onChange={(e) =>
                            form.setData('signature', e.target.value)
                        }
                    />
                </Field>
                <div className="flex flex-col gap-1">
                    <p className="text-sm font-medium">So endet die Mail</p>
                    <div className="rounded-md bg-muted px-3 py-2 text-sm wrap-anywhere whitespace-pre-wrap">
                        {'Freundliche Grüsse\n'}
                        {current !== ''
                            ? current
                            : municipality.secondary_signature}
                    </div>
                    {current === '' ? (
                        <p className="text-xs text-muted-foreground">
                            Signatur der Sekundarschule (keine eigene Signatur).
                        </p>
                    ) : null}
                </div>
                {canManage ? (
                    <div className="sm:col-span-2">
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            loading={form.processing}
                        >
                            Signatur speichern
                        </SaveButton>
                    </div>
                ) : null}
            </form>
        </PageSection>
    );
}

/** Verzicht auf das Übertrittsgespräch (#879, U135): entscheidet jede Schulgemeinde selbst, ab Werk aus. */
function TalkWaiverSection({
    municipality,
    canManage,
}: {
    municipality: Municipality;
    canManage: boolean;
}) {
    const stored = { allowed: municipality.talk_waiver_allowed };
    const form = useForm(stored);
    useStoredValues(form, stored);

    return (
        <PageSection
            id="gespraech"
            number={6}
            title="Verzicht auf das Übertrittsgespräch"
            columns={1}
            description={
                <p>
                    Ausgeschaltet braucht jedes Formular ein Gespräch mit den
                    Eltern. Eingeschaltet kann die Klassenlehrperson «Kein
                    Gespräch gewünscht» wählen. Das Übertrittsformular gilt dann
                    nur mit der digitalen Unterschrift (Deepsign) aller
                    Erziehungsberechtigten. Abgeschlossene Formulare bleiben
                    unverändert.
                </p>
            }
        >
            <form
                className="flex flex-col items-start gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/primar/gemeinde/gespraech', {
                        preserveScroll: true,
                    });
                }}
            >
                <Alert variant="info" title="Vor dem Einschalten klären">
                    Das Volksschulgesetz sieht vor, dass Eltern an den
                    Gesprächen zum Übertritt teilnehmen. Bitte klären Sie mit
                    Ihrer Schulpflege, ob ein Verzicht zulässig ist.
                </Alert>
                {municipality.talk_waiver_ready ? null : (
                    <p className="text-sm">
                        Zurzeit ohne Wirkung: Die Sekundarschule lässt die
                        Unterschrift mit Deepsign noch nicht ohne Papier gelten.
                    </p>
                )}
                <Checkbox
                    label="Eltern dürfen auf das Gespräch verzichten"
                    checked={form.data.allowed}
                    disabled={!canManage}
                    error={form.errors.allowed}
                    onChange={(e) => form.setData('allowed', e.target.checked)}
                />
                {canManage ? (
                    <SaveButton
                        changed={form.isDirty}
                        type="submit"
                        loading={form.processing}
                    >
                        Speichern
                    </SaveButton>
                ) : null}
            </form>
        </PageSection>
    );
}
