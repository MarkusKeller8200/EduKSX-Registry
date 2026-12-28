import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Dialog,
    Field,
    Input,
    cn,
} from '@eduksx/ui';
import { CircleCheck, Clock, Mail, UserPlus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { flushSync } from 'react-dom';
import { MailPreview } from '@/components/mail-preview';
import {
    PORTAL_BUTTON,
    PortalNote,
    PortalStatus,
} from '@/components/parent-portal';
import { formatDate } from '@/types/shared';
import { msg, useParentText } from '@/lib/parent-language';

/** App\Transition\Parents\Second\PersonInvitations::stateFor */
export type PersonInvitation = {
    possible: boolean;
    /** checked: geprüft, die Person ist nicht erfasst */
    status: 'open' | 'submitted' | 'checked' | 'withdrawn' | 'expired' | null;
    name: string | null;
    email: string | null;
    code: string | null;
    expires_on: string | null;
    code_mails_left: number;
};

const ENDED: Partial<Record<NonNullable<PersonInvitation['status']>, string>> =
    {
        checked: msg(
            'Die Schule hat die Angaben der eingeladenen Person geprüft. Sie ist nicht erfasst. Bei Fragen wenden Sie sich bitte an das Sekretariat.',
        ),
        withdrawn: msg('Sie haben die Einladung zurückgezogen.'),
        expired: msg(
            'Die letzte Einladung gilt nicht mehr. Der Link ist abgelaufen, oder der Code war mehrmals falsch.',
        ),
    };

/**
 * Zweite erziehungsberechtigte Person einladen (#846, U122): Der Code steht nur hier (oder in der E-Mail an die einladende Person), nie in
 * der E-Mail an die eingeladene. So bleibt ein Tippfehler in der Adresse ohne Folgen.
 */
export function PersonInvitationPanel({
    invitation,
}: {
    invitation: PersonInvitation;
}) {
    const { t, ts } = useParentText();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [inviting, setInviting] = useState(false);
    const [withdrawing, setWithdrawing] = useState(false);
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    return (
        <div className="flex flex-col gap-4">
            {errors.invitation && !inviting ? (
                <Alert variant="destructive" announce>
                    {ts(errors.invitation)}
                </Alert>
            ) : null}
            {invitation.status === 'open' ? (
                <>
                    <PortalStatus icon={Clock} color="sky">
                        {t('Einladung gesendet')}
                    </PortalStatus>
                    <p className="wrap-anywhere">
                        {t(
                            'Die E-Mail an {0} ({1}) ist unterwegs. Link und Code gelten bis {2}.',
                            invitation.name,
                            invitation.email,
                            formatDate(invitation.expires_on),
                        )}
                    </p>
                    <div className="flex flex-col gap-2 rounded-xl border border-border bg-muted/40 p-4">
                        <p className="font-semibold">
                            {t('Diesen Code bitte selbst weitergeben')}
                        </p>
                        <p className="font-mono text-3xl font-bold tracking-widest">
                            {invitation.code}
                        </p>
                        <p>
                            {t(
                                'Am besten persönlich oder am Telefon. Der Code steht nicht in der E-Mail an die andere Person. So geschieht nichts, wenn die Adresse einen Tippfehler hat.',
                            )}
                        </p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Button
                            size="lg"
                            variant="outline"
                            className={cn(PORTAL_BUTTON, 'w-full')}
                            icon={<Mail className="size-5" aria-hidden />}
                            disabled={busy || invitation.code_mails_left === 0}
                            onClick={() =>
                                router.post(
                                    '/eltern/angaben/einladung/code',
                                    {},
                                    options,
                                )
                            }
                        >
                            {t('Code per E-Mail an mich')}
                        </Button>
                        <Button
                            size="lg"
                            variant="outline"
                            className={cn(PORTAL_BUTTON, 'w-full')}
                            disabled={busy}
                            onClick={() => setWithdrawing(true)}
                        >
                            {t('Einladung zurückziehen')}
                        </Button>
                    </div>
                    <MailPreview mails={[{ template: 'eltern-person-code' }]} />
                </>
            ) : invitation.status === 'submitted' ? (
                <>
                    <PortalStatus icon={CircleCheck} color="emerald">
                        {t('Angaben eingereicht')}
                    </PortalStatus>
                    <p>
                        {t(
                            'Die eingeladene Person hat ihre Angaben gesendet. Die Schule prüft sie. Was sie eingetragen hat, sehen Sie hier nicht.',
                        )}
                    </p>
                </>
            ) : (
                <>
                    {invitation.status ? (
                        <p>{t(ENDED[invitation.status] ?? '')}</p>
                    ) : null}
                    {invitation.possible ? (
                        <PortalNote>
                            <p>
                                {t(
                                    'Sie können die zweite erziehungsberechtigte Person einladen. Sie trägt ihre Angaben selbst ein. Angaben zu Ihrem Kind oder zu Ihnen sieht sie dabei nicht.',
                                )}
                            </p>
                        </PortalNote>
                    ) : (
                        <p>
                            {t(
                                'Eine Einladung ist hier nicht möglich. Bitte wenden Sie sich an das Sekretariat.',
                            )}
                        </p>
                    )}
                </>
            )}
            {invitation.possible ? (
                <Button
                    size="lg"
                    variant="outline"
                    className={`${PORTAL_BUTTON} self-start`}
                    icon={<UserPlus className="size-5" aria-hidden />}
                    onClick={() => setInviting(true)}
                >
                    {t('Zweite Person einladen')}
                </Button>
            ) : null}
            <InviteDialog open={inviting} onOpenChange={setInviting} />
            <AlertDialog
                open={withdrawing}
                onOpenChange={setWithdrawing}
                title={t('Einladung zurückziehen?')}
                description={t(
                    'Link und Code gelten sofort nicht mehr. Danach können Sie neu einladen, zum Beispiel mit einer anderen Adresse.',
                )}
                confirmLabel={t('Zurückziehen')}
                onConfirm={() => {
                    setWithdrawing(false);
                    router.delete('/eltern/angaben/einladung', options);
                }}
            />
        </div>
    );
}

const FIELDS = [
    { name: 'first_name', label: msg('Vorname'), type: 'text', max: 100 },
    { name: 'last_name', label: msg('Name'), type: 'text', max: 100 },
    { name: 'email', label: msg('E-Mail'), type: 'email', max: 254 },
    {
        name: 'email_repeat',
        label: msg('E-Mail wiederholen'),
        type: 'email',
        max: 254,
    },
] as const;

function InviteDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t, ts } = useParentText();
    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        email_repeat: '',
    });
    const failed = (form.errors as Record<string, string>).invitation;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/eltern/angaben/einladung', {
            preserveScroll: true,
            onSuccess: () => {
                // zuerst zu: Hinter dem offenen Fenster kann die Meldung den Fokus nicht erhalten
                flushSync(() => onOpenChange(false));
                form.reset();
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Zweite Person einladen')}
            description={t(
                'Sie erhält eine E-Mail mit einem Link. Den Code dazu sehen danach nur Sie und geben ihn selbst weiter.',
            )}
        >
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                {failed ? (
                    <Alert variant="destructive" announce>
                        {ts(failed)}
                    </Alert>
                ) : null}
                {FIELDS.map((field) => (
                    <Field
                        key={field.name}
                        label={t(field.label)}
                        error={ts(form.errors[field.name])}
                        required
                    >
                        <Input
                            type={field.type}
                            autoComplete="off"
                            maxLength={field.max}
                            value={form.data[field.name]}
                            onChange={(e) =>
                                form.setData(field.name, e.target.value)
                            }
                        />
                    </Field>
                ))}
                <MailPreview
                    mails={[{ template: 'eltern-person-einladung' }]}
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        {t('Abbrechen')}
                    </Button>
                    <Button type="submit" loading={form.processing}>
                        {t('Einladung senden')}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}
