import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Avatar, Badge, Button, cn } from '@eduksx/ui';
import { Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { InputWindow } from '@/components/input-window';

export type Account = {
    id: string;
    name: string;
    status:
        | 'active'
        | 'invited'
        | 'unconfirmed'
        | 'disabled'
        | 'paused'
        | 'pending';
    /** Bestätigung gilt einer geänderten Adresse eines benutzten Kontos */
    address_changed: boolean;
    admin: boolean;
    /** Rolle gilt seit dem Rückweg vom neuen Rollenmodell nicht (#322) */
    dormant: boolean;
    /** Funktion steht in EduKSX-Ident und ist hier nicht bekannt (#433) */
    ident: boolean;
    // nur bei «wartet auf Bestätigung» (Identität prüfen, Auflage 430)
    email?: string;
    function_title?: string | null;
};

type ActionKind =
    | 'confirm'
    | 'reject'
    | 'resend'
    | 'grant'
    | 'revoke'
    | 'renew';

const STATUS: Record<Account['status'], string> = {
    active: 'Aktiv',
    invited: 'Eingeladen · Noch nicht angemeldet',
    unconfirmed: 'E-Mail noch nicht bestätigt',
    disabled: 'Gesperrt',
    paused: 'Ausgesetzt, neues Konto mit der nächsten Einladung',
    pending: 'Wartet auf Bestätigung',
};

const ACTION_TEXT: Record<
    ActionKind,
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
        label: 'Bestätigung senden',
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

/** Was für ein Konto möglich ist; das Recht prüft die Seite, den Zustand nochmals der Server. */
function actionsFor(account: Account, assignmentsOnly: boolean): ActionKind[] {
    if (account.status === 'pending') {
        return ['confirm', 'reject'];
    }
    const actions: ActionKind[] =
        account.status === 'unconfirmed' ? ['resend'] : [];
    if (
        assignmentsOnly ||
        account.status === 'disabled' ||
        account.status === 'paused'
    ) {
        return actions;
    }
    if (account.dormant) {
        actions.push('renew');
    }
    if (account.admin) {
        actions.push('revoke');
    } else if (account.status !== 'unconfirmed') {
        actions.push('grant');
    }

    return actions;
}

/** Konto mit Name, Admin und Anmeldestand; `pending` hebt hervor, dass die Sekundarschule bestätigen muss. */
export function AccountSummary({ account }: { account: Account }) {
    return (
        <div className="flex items-center gap-3">
            <span aria-hidden className="contents">
                <Avatar name={account.name} size="lg" />
            </span>
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium">
                    <span className="wrap-anywhere">{account.name}</span>
                    {account.admin ? <Badge variant="info">Admin</Badge> : null}
                    {account.ident ? (
                        <Badge variant="secondary">
                            Funktion in EduKSX-Ident
                        </Badge>
                    ) : null}
                </p>
                <p
                    className={cn(
                        'text-sm',
                        account.status === 'pending'
                            ? 'font-medium text-value-amber-foreground'
                            : 'text-muted-foreground',
                    )}
                >
                    {STATUS[account.status]}
                </p>
            </div>
        </div>
    );
}

/** Konten der Schulverwaltung einer Schulgemeinde (#157, #159, #593) in einem Fenster, jede Aktion mit Rückfrage. */
export function MunicipalityAccountsSheet({
    municipality,
    open,
    onClose,
    canInvite,
    assignmentsOnly,
    createBlocked,
    onCreate,
    error,
}: {
    municipality: { name: string; accounts: Account[] } | null;
    open: boolean;
    onClose: () => void;
    canInvite: boolean;
    /** Rechte geben nur noch die Zuweisungen (#322) */
    assignmentsOnly: boolean;
    /** Grund, warum «Konto anlegen» inaktiv ist; null = verfügbar */
    createBlocked: string | null;
    onCreate: () => void;
    error: string | undefined;
}) {
    const [action, setAction] = useState<{
        kind: ActionKind;
        account: Account;
    } | null>(null);
    const text = action === null ? null : ACTION_TEXT[action.kind];
    const run = () => {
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
            // «Rolle bestätigen» setzt wie bisher ohne Admin
            router.put(
                `${base}/admin`,
                { admin: action.kind === 'grant' },
                options,
            );
        }
    };

    return (
        <>
            <InputWindow
                open={open}
                onOpenChange={(next) => (next ? undefined : onClose())}
                title={`Konten von ${municipality?.name ?? ''}`}
                description="Personen der Schulverwaltung, die die Klassenliste liefern."
                size="lg"
                footer={
                    <Button variant="outline" onClick={onClose}>
                        Schliessen
                    </Button>
                }
            >
                <div className="flex flex-col gap-4">
                    {error !== undefined ? (
                        <Alert variant="destructive">{error}</Alert>
                    ) : null}
                    {municipality?.accounts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Noch kein Konto. Es entsteht mit der Einladung zur
                            Listenabgabe oder direkt mit «Konto anlegen».
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {municipality?.accounts.map((account) => (
                                <li
                                    key={account.id}
                                    className="flex flex-col gap-3 py-4 first:pt-0"
                                >
                                    <AccountSummary account={account} />
                                    {account.status === 'pending' ? (
                                        <p className="text-sm wrap-anywhere text-muted-foreground">
                                            {[
                                                account.email,
                                                account.function_title,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </p>
                                    ) : null}
                                    {canInvite ? (
                                        <div className="flex flex-wrap gap-2 empty:hidden">
                                            {actionsFor(
                                                account,
                                                assignmentsOnly,
                                            ).map((kind) => (
                                                <Button
                                                    key={kind}
                                                    variant="outline"
                                                    aria-label={`${ACTION_TEXT[kind].label}, ${account.name}`}
                                                    onClick={() =>
                                                        setAction({
                                                            kind,
                                                            account,
                                                        })
                                                    }
                                                >
                                                    {ACTION_TEXT[kind].label} …
                                                </Button>
                                            ))}
                                        </div>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="flex flex-col gap-2 border-t border-border pt-4">
                        <Button
                            className="w-fit"
                            disabled={createBlocked !== null}
                            aria-describedby={
                                createBlocked !== null
                                    ? 'konto-anlegen-grund'
                                    : undefined
                            }
                            onClick={onCreate}
                        >
                            <Plus aria-hidden />
                            Konto anlegen …
                        </Button>
                        {createBlocked !== null ? (
                            <p
                                id="konto-anlegen-grund"
                                className="text-sm text-muted-foreground"
                            >
                                {createBlocked}
                            </p>
                        ) : null}
                    </div>
                </div>
            </InputWindow>
            <AlertDialog
                open={action !== null}
                onOpenChange={(value) => (value ? undefined : setAction(null))}
                title={text?.title ?? ''}
                description={
                    action !== null
                        ? `${action.account.name} (${municipality?.name ?? ''}): ${text?.description ?? ''}`
                        : ''
                }
                confirmLabel={text?.label ?? ''}
                tone={action?.kind === 'reject' ? 'destructive' : 'default'}
                onConfirm={run}
            >
                {action?.kind === 'confirm' || action?.kind === 'resend' ? (
                    <MailPreview
                        mails={[
                            {
                                template:
                                    action.kind === 'confirm'
                                        ? 'konto-primar'
                                        : 'konto-bestaetigung',
                                variant:
                                    action.kind === 'resend' &&
                                    action.account.address_changed
                                        ? 'changed'
                                        : undefined,
                                values: {
                                    name: action.account.name,
                                    gemeinde: municipality?.name,
                                },
                            },
                        ]}
                    />
                ) : null}
            </AlertDialog>
        </>
    );
}
