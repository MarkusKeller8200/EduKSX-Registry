import { router, useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Dialog, RadioGroup } from '@eduksx/ui';
import { useState, type ReactNode } from 'react';
import { PageSection } from '@/components/page-layout';
import { CHECK_MISSING, RequestCheck } from '@/components/request-check';
import type { AccountAccess } from '@/types/accounts';

/**
 * Sperren mit Grund und zweiten Faktor zurücksetzen (#532, KONZEPT-ANMELDUNG §3c). Bei einem geschützten Konto bestätigt eine zweite
 * Person; sie erhält den Code, den die Person zum Link braucht. Wer was darf, prüft der Server.
 */
export default function AccountAccessSection({
    base,
    access,
    lockLabel,
    lockNote,
    identNote,
    children,
}: {
    base: string;
    access: AccountAccess;
    /** null = Sperren wird nicht angeboten */
    lockLabel: string | null;
    lockNote: string;
    identNote: string;
    children?: ReactNode;
}) {
    const [open, setOpen] = useState<'lock' | 'reset' | 'confirm' | null>(null);
    const [busy, setBusy] = useState(false);
    const lock = useForm({ reason: '' });
    const [proof, setProof] = useState('password');
    const [check, setCheck] = useState('');
    const [checkMissing, setCheckMissing] = useState(false);
    const { request } = access;
    const post = (step: string, data: Record<string, boolean | string> = {}) =>
        router.post(`${base}/${step}`, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const close = () => setOpen(null);

    return (
        <PageSection id="zugang" title="Zugang" columns={1}>
            {access.code ? (
                <Alert variant="warning" title="Nur jetzt sichtbar" announce>
                    <p>
                        Code für die Person:{' '}
                        <strong className="font-mono" translate="no">
                            {access.code}
                        </strong>
                    </p>
                    <p>
                        Geben Sie ihn persönlich oder über eine bekannte
                        Telefonnummer weiter, nie per E-Mail. Er gilt 60 Minuten
                        und nur zusammen mit dem Link.
                    </p>
                </Alert>
            ) : null}
            {request ? (
                <div className="flex flex-col gap-3">
                    <Alert variant="info">
                        {`${request.requester_name} möchte den zweiten Faktor zurücksetzen. Der Antrag gilt bis ${request.expires_at} Uhr. Bitte vor dem Bestätigen selbst bei der Person nachfragen, ob sie es verlangt hat.`}
                    </Alert>
                    {request.block_reason ? (
                        <Alert variant="warning">{request.block_reason}</Alert>
                    ) : null}
                    <div className="flex flex-wrap gap-2">
                        {!request.is_own && request.block_reason === null ? (
                            <Button
                                loading={busy}
                                onClick={() => setOpen('confirm')}
                            >
                                Bestätigen und zurücksetzen
                            </Button>
                        ) : null}
                        <Button
                            variant="outline"
                            loading={busy}
                            onClick={() => post('zwei-faktor-ablehnen')}
                        >
                            {request.is_own
                                ? 'Antrag zurückziehen'
                                : 'Antrag ablehnen'}
                        </Button>
                    </div>
                </div>
            ) : null}
            {access.waiting ? (
                <Alert variant="info">
                    Der zweite Faktor ist zurückgesetzt, aber noch nicht neu
                    eingerichtet. Bis dahin kann sich die Person nicht anmelden.
                    Ist der Link abgelaufen, setzen Sie ihn nochmals zurück.
                </Alert>
            ) : null}
            {access.can_reset && access.contact_missing ? (
                <Alert variant="info">
                    Den zweiten Faktor kann zurzeit niemand zurücksetzen: Es
                    fehlt die Adresse für die Kontrolle. Der Betrieb trägt sie
                    auf dem Server ein (EDUKSX_ACCOUNT_CONTACT).
                </Alert>
            ) : null}
            {access.on_server ? (
                <p className="text-sm text-muted-foreground">
                    Den zweiten Faktor dieses Kontos setzt nur der Betrieb auf
                    dem Server zurück, mit schriftlichem Auftrag der Schule.
                </p>
            ) : null}
            {access.unlock_problem ? (
                <Alert variant="info">{access.unlock_problem}</Alert>
            ) : null}
            <div className="flex flex-wrap gap-2">
                {lockLabel !== null && access.can_lock ? (
                    <Button
                        variant="destructive"
                        onClick={() => {
                            lock.reset();
                            lock.clearErrors();
                            setOpen('lock');
                        }}
                    >
                        {lockLabel}
                    </Button>
                ) : null}
                {access.can_reset && !request && !access.contact_missing ? (
                    <Button
                        variant="outline"
                        onClick={() => {
                            setProof(
                                access.code_required ? 'code' : 'password',
                            );
                            setCheck('');
                            setCheckMissing(false);
                            setOpen('reset');
                        }}
                    >
                        Zweiten Faktor zurücksetzen
                    </Button>
                ) : null}
                {children}
            </div>

            <Dialog
                open={open === 'lock'}
                onOpenChange={(value) => (value ? null : close())}
                title={
                    lockLabel === 'Sperren'
                        ? 'Konto sperren?'
                        : 'Konto dauerhaft sperren?'
                }
                footer={
                    <>
                        <Button variant="outline" onClick={close}>
                            Abbrechen
                        </Button>
                        <Button
                            variant="destructive"
                            loading={lock.processing}
                            onClick={() =>
                                lock.post(`${base}/sperren`, {
                                    preserveScroll: true,
                                    onSuccess: close,
                                })
                            }
                        >
                            Sperren
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <p>{lockNote}</p>
                    <RadioGroup
                        legend="Grund"
                        name="reason"
                        required
                        value={lock.data.reason}
                        onChange={(value) => lock.setData('reason', value)}
                        error={lock.errors.reason}
                        options={access.causes}
                    />
                    <p className="text-sm text-muted-foreground">
                        Den Grund sieht nur, wer Konten sperren darf. In der
                        Mitteilung an die Person steht er nicht, in einer
                        Auskunft zum Konto schon.
                    </p>
                </div>
            </Dialog>

            <Dialog
                open={open === 'reset'}
                onOpenChange={(value) => (value ? null : close())}
                title="Zweiten Faktor zurücksetzen?"
                footer={
                    <>
                        <Button variant="outline" onClick={close}>
                            Abbrechen
                        </Button>
                        <Button
                            loading={busy}
                            onClick={() => {
                                if (access.check_required && check === '') {
                                    setCheckMissing(true);
                                    return;
                                }
                                close();
                                post('zwei-faktor-zuruecksetzen', {
                                    with_code: proof === 'code',
                                    ...(access.check_required ? { check } : {}),
                                });
                            }}
                        >
                            {access.second_person
                                ? 'Beantragen'
                                : 'Zurücksetzen'}
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <p>
                        {access.second_person
                            ? `${access.address_changed ? 'Die E-Mail-Adresse dieses Kontos wurde geändert' : 'Dieses Konto ist geschützt'}: Eine zweite Person der Benutzerverwaltung muss innert 7 Tagen bestätigen und erhält den Code für die Person. Bis dahin ändert sich nichts. Gibt es keine zweite Person, hilft der Betrieb.`
                            : `Alle Sitzungen enden sofort. Die Person erhält einen Link, der 60 Minuten gilt, und richtet damit den zweiten Faktor neu ein. Bis dahin kann sie sich nicht anmelden.${identNote}`}
                    </p>
                    {access.second_person ? null : access.code_required ? (
                        <p>
                            Das Passwort wurde in den letzten 7 Tagen gesetzt.
                            Darum braucht die Person zum Link einen Code. Sie
                            sehen ihn danach einmal und übergeben ihn
                            persönlich.
                        </p>
                    ) : (
                        <RadioGroup
                            legend="Womit weist sich die Person beim Link aus?"
                            name="proof"
                            value={proof}
                            onChange={setProof}
                            options={[
                                {
                                    value: 'password',
                                    label: 'mit ihrem Passwort',
                                },
                                {
                                    value: 'code',
                                    label: 'mit einem Code, den ich persönlich übergebe',
                                },
                            ]}
                        />
                    )}
                    {access.check_required ? (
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
                </div>
            </Dialog>

            <AlertDialog
                open={open === 'confirm'}
                onOpenChange={(value) => (value ? null : close())}
                title="Zurücksetzen bestätigen?"
                description={`Alle Sitzungen enden sofort. Die Person erhält einen Link; Sie sehen danach einmal den Code, den Sie ihr persönlich übergeben. Beides gilt 60 Minuten.${identNote}`}
                confirmLabel="Bestätigen"
                onConfirm={() => {
                    close();
                    post('zwei-faktor-bestaetigen');
                }}
            />
        </PageSection>
    );
}
