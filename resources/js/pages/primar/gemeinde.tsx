import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Field, Input, Textarea } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import type { DeliveryRound } from '@/components/primary-delivery-lists';
import { MailPreview } from '@/components/mail-preview';
import { CHECK_MISSING, RequestCheck } from '@/components/request-check';
import { PrimaryBand } from '@/components/primary-band';
import { MunicipalityCampus } from '@/components/primary-municipality-campus';
import { MunicipalityClassic } from '@/components/primary-municipality-classic';
import type {
    ChangeHistory,
    Municipality,
    Person,
    Round,
} from '@/components/primary-municipality-parts';
import PrimaryLayout from '@/layouts/primary-layout';
import { hasChanges } from '@/lib/form-changes';
import type { AccountAccess } from '@/types/accounts';
import type { SharedProps } from '@/types/shared';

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
 * (WCAG 1.4.1). In «Campus» zwei Register (#907), in «Klassisch» nummerierte Abschnitte.
 */
export default function PrimaryMunicipality({
    municipality,
    people,
    rounds,
    lists,
    can_manage: canManage,
    checks,
    pending_days: pendingDays,
    history,
}: {
    municipality: Municipality | null;
    people: Person[];
    rounds: Round[];
    lists: DeliveryRound[] | null;
    can_manage: boolean;
    checks: AccountAccess['checks'];
    pending_days: number;
    /** erst auf Abruf und nur für Admin (#918) */
    history?: ChangeHistory | null;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const [editing, setEditing] = useState<Person | 'new' | null>(null);
    const [resetting, setResetting] = useState<Person | null>(null);
    const [check, setCheck] = useState('');
    const [checkMissing, setCheckMissing] = useState(false);
    const form = useForm({ ...EMPTY });
    const View =
        useStil() === 'klassisch' ? MunicipalityClassic : MunicipalityCampus;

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
            {municipality === null ? (
                <>
                    <PrimaryBand
                        page="primary_municipality"
                        title="Schulgemeinde und Personen"
                        back={{
                            href: '/primar',
                            label: 'Zurück zu den Listen',
                        }}
                    />
                    <Alert variant="warning">
                        Ihre Schulgemeinde ist nicht mehr aktiv. Bitte wenden
                        Sie sich an die Sekundarschule.
                    </Alert>
                </>
            ) : (
                <View
                    municipality={municipality}
                    people={people}
                    rounds={rounds}
                    lists={lists}
                    canManage={canManage}
                    pendingDays={pendingDays}
                    history={history}
                    accountError={
                        resetting === null && editing === null
                            ? (errors.account ?? errors.check)
                            : undefined
                    }
                    onNew={startNew}
                    onEdit={startEdit}
                    onReset={(person) => {
                        setCheck('');
                        setCheckMissing(false);
                        setResetting(person);
                    }}
                />
            )}

            <EditSheet
                open={editing !== null}
                onClose={() => setEditing(null)}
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
                changed={hasChanges(
                    form.data,
                    editing === null || editing === 'new'
                        ? EMPTY
                        : personValues(editing),
                )}
                loading={form.processing}
                onSave={save}
            >
                <Field label="Vorname" error={form.errors.given_name} required>
                    <Input
                        autoComplete="off"
                        maxLength={60}
                        value={form.data.given_name}
                        onChange={(e) =>
                            form.setData('given_name', e.target.value)
                        }
                    />
                </Field>
                <Field label="Name" error={form.errors.family_name} required>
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
                <Field label="Telefon direkt" error={form.errors.phone_direct}>
                    <Input
                        type="tel"
                        maxLength={40}
                        value={form.data.phone_direct}
                        onChange={(e) =>
                            form.setData('phone_direct', e.target.value)
                        }
                    />
                </Field>
                <Field label="Notiz" hint={NOTE_HINT} error={form.errors.note}>
                    <Textarea
                        rows={3}
                        maxLength={200}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </Field>
                <SheetError
                    errors={form.errors}
                    fields={Object.keys(EMPTY).filter(
                        (key) => key !== 'lock_version',
                    )}
                />
            </EditSheet>

            <AlertDialog
                open={resetting !== null}
                onOpenChange={(o) => (o ? null : setResetting(null))}
                title="Passwort zurücksetzen?"
                description={`${resetting?.name ?? ''} erhält per E-Mail einen Link zum Setzen eines neuen Passworts. Das bisherige Passwort gilt nicht mehr, laufende Sitzungen enden. Der zweite Faktor bleibt.`}
                confirmLabel="Zurücksetzen"
                onConfirm={() => {
                    if (resetting?.check_required && check === '') {
                        setCheckMissing(true);
                        return;
                    }
                    if (resetting !== null) {
                        router.post(
                            `/primar/gemeinde/personen/${resetting.id}/passwort`,
                            resetting.check_required ? { check } : {},
                            {
                                preserveScroll: true,
                                onFinish: () => setResetting(null),
                            },
                        );
                    }
                }}
            >
                {resetting?.check_required ? (
                    <RequestCheck
                        checks={checks}
                        value={check}
                        onChange={(value) => {
                            setCheck(value);
                            setCheckMissing(false);
                        }}
                        error={checkMissing ? CHECK_MISSING : undefined}
                    />
                ) : null}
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
