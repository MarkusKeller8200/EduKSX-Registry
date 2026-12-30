import { useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Avatar,
    Button,
    Field,
    Input,
    Skeleton,
    Tabs,
    formatDateTime,
} from '@eduksx/ui';
import {
    BellRing,
    Clock,
    KeyRound,
    Link2Off,
    Mail,
    MailX,
    Send,
    ShieldCheck,
} from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { InputWindow } from '@/components/input-window';
import { SaveButton } from '@/components/save-button';
import { StateBadge, type StateTone } from '@/components/state-badge';
import { useBackGuard } from '@/hooks/use-back-guard';
import { useLoaded } from '@/hooks/use-loaded';
import type {
    AccessClass,
    AccessRound,
    AccessTeacher,
} from '@/types/class-access';
import { formatDate } from '@/types/shared';

export type AccessTab = 'link' | 'adresse' | 'verlauf';

const LINK_STATES: Record<
    NonNullable<AccessTeacher['link']>['state'] | 'none',
    { label: string; tone: StateTone; icon: ReactNode }
> = {
    none: { label: 'Nicht versendet', tone: 'gray', icon: <Mail /> },
    queued: { label: 'Wird versendet', tone: 'blue', icon: <Clock /> },
    sent: { label: 'Versendet', tone: 'green', icon: <Send /> },
    failed: { label: 'Versand gescheitert', tone: 'red', icon: <MailX /> },
    expired: { label: 'Abgelaufen', tone: 'red', icon: <Clock /> },
    revoked: { label: 'Widerrufen', tone: 'gray', icon: <Link2Off /> },
    locked: { label: 'Gesperrt', tone: 'red', icon: <KeyRound /> },
};

/** Versandstatus des Zugangslinks mit Datum. */
export function LinkStatus({ teacher }: { teacher: AccessTeacher }) {
    const link = teacher.link;
    const { label, tone, icon } = LINK_STATES[link?.state ?? 'none'];

    return (
        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
            <StateBadge tone={tone} icon={icon}>
                {label}
            </StateBadge>
            {link?.state === 'sent' ? (
                <span className="text-muted-foreground">
                    {formatDate(link.sent_at)}, gültig bis{' '}
                    {formatDate(link.expires_at)}
                    {link.last_reminder_at
                        ? `, erinnert am ${formatDate(link.last_reminder_at)}`
                        : ''}
                </span>
            ) : link?.state === 'locked' ? (
                <span className="text-muted-foreground">
                    zu viele falsche Codes
                </span>
            ) : null}
        </span>
    );
}

/** Was eine Aktion auslöst, eine Zeile je Folge. */
function Effect({
    icon,
    title,
    children,
}: {
    icon: ReactNode;
    title: string;
    children: ReactNode;
}) {
    return (
        <li className="flex items-start gap-4 py-4">
            <span
                aria-hidden
                className="mt-0.5 text-primary-mark [&_svg]:size-6"
            >
                {icon}
            </span>
            <span className="min-w-0">
                <span className="block font-semibold">{title}</span>
                <span className="block text-sm wrap-anywhere text-muted-foreground">
                    {children}
                </span>
            </span>
        </li>
    );
}

/** Warum gerade kein Link hinausgeht, oder null. */
export function sendBlocked(round: AccessRound): string | null {
    return round.accessible
        ? null
        : round.status === 'closed'
          ? 'Die Einschulung ist abgeschlossen.'
          : round.held
            ? 'Nach dem Zurückspielen einer Sicherung ist die Einschulung gesperrt. Links gehen erst nach dem Bestätigen des Standes hinaus.'
            : round.status === 'draft'
              ? 'Links lassen sich erst versenden, wenn die Einschulung eröffnet ist.'
              : 'Die Einschulung ist nicht mehr zugänglich.';
}

type HistoryEntry = {
    id: string;
    type: 'access_link' | 'reminder';
    at: string | null;
    email: string;
    status: 'sent' | 'queued' | 'failed';
    ended_at: string | null;
};

function History({ url }: { url: string }) {
    const data = useLoaded<{ entries: HistoryEntry[] }>(url);
    if (data === undefined) {
        return (
            <div role="status" className="flex flex-col gap-3">
                <span className="sr-only">Verlauf wird geladen</span>
                <Skeleton className="h-14" />
                <Skeleton className="h-14" />
            </div>
        );
    }
    if (data === null) {
        return (
            <Alert variant="destructive">
                Der Verlauf konnte nicht geladen werden. Bitte die Seite neu
                laden.
            </Alert>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {data.entries.length === 0 ? (
                <p>Noch nichts versendet.</p>
            ) : (
                <ol className="divide-y divide-border">
                    {data.entries.map((entry) => {
                        const state = LINK_STATES[entry.status];

                        return (
                            <li
                                key={entry.id}
                                className="flex items-start gap-4 py-4 first:pt-0"
                            >
                                <span
                                    aria-hidden
                                    className="mt-0.5 text-primary-mark [&_svg]:size-5"
                                >
                                    {entry.type === 'reminder' ? (
                                        <BellRing />
                                    ) : (
                                        <Mail />
                                    )}
                                </span>
                                <div className="flex min-w-0 flex-1 flex-col gap-1">
                                    <p className="font-semibold">
                                        {entry.type === 'reminder'
                                            ? 'Erinnerung'
                                            : 'Zugangslink'}
                                    </p>
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        {entry.at
                                            ? formatDateTime(entry.at)
                                            : '–'}
                                        , an {entry.email}
                                    </p>
                                    {entry.ended_at ? (
                                        <p className="text-sm text-muted-foreground">
                                            Link ungültig seit{' '}
                                            {formatDateTime(entry.ended_at)}
                                        </p>
                                    ) : null}
                                </div>
                                <StateBadge tone={state.tone} icon={state.icon}>
                                    {state.label}
                                </StateBadge>
                            </li>
                        );
                    })}
                </ol>
            )}
            <p className="text-sm text-muted-foreground">
                Zeigt Zugangslinks und Erinnerungen, nicht die Mitteilung bei
                einer geänderten Adresse. Der Verlauf wird nach dem Übertritt
                gelöscht.
            </p>
        </div>
    );
}

/**
 * Zugang einer Klassenlehrperson in einem Fenster (#633): Link senden oder erneuern, Adresse ändern (C3) und
 * Verlauf des Versands. Vor jeder Aktion steht, was sie auslöst; die Folgen einer neuen Adresse kommen vom Server.
 */
export function ClassAccessSheet({
    round,
    klass,
    teacher,
    initialTab,
    canChangeEmail,
    open,
    onClose,
}: {
    round: AccessRound;
    klass: AccessClass;
    teacher: AccessTeacher;
    initialTab: AccessTab;
    canChangeEmail: boolean;
    open: boolean;
    onClose: () => void;
}) {
    const [tab, setTab] = useState<string>(initialTab);
    const [revoking, setRevoking] = useState(false);
    /** Rückfrage offen; `go` geht nach dem Verwerfen weiter, bei der Zurück-Taste */
    const [discarding, setDiscarding] = useState<{ go?: () => void } | null>(
        null,
    );
    const change = useForm({});
    const invite = useForm({ teacher_id: teacher.id });
    const address = useForm({ email: teacher.email ?? '' });
    const formId = useId();
    const link = teacher.link;
    const closed = round.status === 'closed';
    const blocked = sendBlocked(round);
    const active = link !== null && !link.revoked && link.state !== 'expired';
    const newLinks = teacher.new_link_classes;
    const inviteErrors = invite.errors as Record<string, string | undefined>;
    const changeErrors = change.errors as Record<string, string | undefined>;
    const busy = invite.processing || address.processing || change.processing;
    const linkError = inviteErrors.teacher_id ?? changeErrors.link;

    // eine getippte Adresse geht nur nach einer Rückfrage verloren (#651)
    const close = () => (address.isDirty ? setDiscarding({}) : onClose());
    useBackGuard(address.isDirty, (go) => setDiscarding({ go }));
    // Stand beim Eintreffen der Antwort, nicht beim Klick: auch während des Sendens Getipptes bleibt
    const typed = useRef(false);
    useEffect(() => {
        typed.current = address.isDirty;
    });
    const finished = () => (typed.current ? setTab('adresse') : onClose());

    const send = () =>
        invite.post(`/verwaltung/klassen/${klass.id}/einladungen`, {
            preserveScroll: true,
            onSuccess: finished,
        });
    const saveAddress = () =>
        address.put(`/verwaltung/lehrpersonen/${teacher.id}/email`, {
            preserveScroll: true,
            onSuccess: onClose,
        });

    return (
        <>
            <InputWindow
                open={open}
                onOpenChange={(next) => (next || busy ? undefined : close())}
                title="Zugang verwalten"
                description={`Klasse ${klass.name} · ${klass.school}`}
                size="lg"
                footer={
                    <>
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={close}
                        >
                            {tab === 'verlauf' ? 'Schliessen' : 'Abbrechen'}
                        </Button>
                        {tab === 'link' ? (
                            <Button
                                disabled={blocked !== null || change.processing}
                                loading={invite.processing}
                                onClick={send}
                            >
                                <Send aria-hidden />
                                {link ? 'Link erneuern' : 'Link senden'}
                            </Button>
                        ) : null}
                        {tab === 'adresse' && canChangeEmail && !closed ? (
                            <SaveButton
                                form={formId}
                                changed={address.isDirty}
                                loading={address.processing}
                            >
                                {newLinks.length > 0
                                    ? 'Ändern und Link senden'
                                    : 'Adresse ändern'}
                            </SaveButton>
                        ) : null}
                    </>
                }
            >
                <div className="flex flex-col gap-5">
                    <div className="flex items-center gap-4">
                        <span aria-hidden>
                            <Avatar name={teacher.name} size="lg" />
                        </span>
                        <div className="flex min-w-0 flex-col gap-1">
                            <p className="text-lg font-semibold wrap-anywhere">
                                {teacher.name}
                            </p>
                            <p className="wrap-anywhere text-muted-foreground">
                                {teacher.email}
                            </p>
                            <LinkStatus teacher={teacher} />
                        </div>
                    </div>
                    {teacher.note ? (
                        <p className="text-sm text-muted-foreground">
                            Notiz der Primar: {teacher.note}
                        </p>
                    ) : null}
                    <Tabs
                        label="Zugang"
                        value={tab}
                        onValueChange={setTab}
                        tabs={[
                            {
                                id: 'link',
                                title: link ? 'Link erneuern' : 'Link senden',
                                content: (
                                    <div className="flex flex-col gap-4">
                                        {blocked ? (
                                            <Alert variant="warning">
                                                {blocked}
                                            </Alert>
                                        ) : null}
                                        {linkError ? (
                                            <Alert variant="destructive">
                                                {linkError}
                                            </Alert>
                                        ) : null}
                                        <ul className="divide-y divide-border">
                                            <Effect
                                                icon={<Mail />}
                                                title="Persönlicher Link"
                                            >
                                                Geht an {teacher.email} und gilt
                                                nur für die Klasse {klass.name}.
                                            </Effect>
                                            {active ? (
                                                <Effect
                                                    icon={<Link2Off />}
                                                    title="Bisheriger Link"
                                                >
                                                    Gilt danach nicht mehr.
                                                </Effect>
                                            ) : null}
                                            <Effect
                                                icon={<ShieldCheck />}
                                                title="Erfasste Angaben"
                                            >
                                                Bleiben erhalten.
                                            </Effect>
                                        </ul>
                                        <MailPreview
                                            mails={[
                                                {
                                                    template: 'zugang-klp',
                                                    values: {
                                                        name: teacher.name,
                                                        klasse: klass.name,
                                                        schulhaus: klass.school,
                                                    },
                                                },
                                            ]}
                                        />
                                        {!closed && link && !link.revoked ? (
                                            <div className="flex flex-wrap gap-2 border-t border-border pt-4">
                                                {link.locked ? (
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            change.post(
                                                                `/verwaltung/zugaenge/${link.id}/entsperren`,
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess:
                                                                        finished,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Zugang entsperren
                                                    </Button>
                                                ) : null}
                                                <Button
                                                    variant="outline"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        setRevoking(true)
                                                    }
                                                >
                                                    Link widerrufen …
                                                </Button>
                                            </div>
                                        ) : null}
                                    </div>
                                ),
                            },
                            {
                                id: 'adresse',
                                title: 'Adresse ändern',
                                content: closed ? (
                                    <p>
                                        Die Einschulung ist abgeschlossen. Die
                                        Adresse lässt sich nicht mehr ändern.
                                    </p>
                                ) : !canChangeEmail ? (
                                    <p>
                                        Die Adresse einer Klassenlehrperson
                                        ändert nur die Administration.
                                    </p>
                                ) : (
                                    <form
                                        id={formId}
                                        noValidate
                                        className="flex flex-col gap-4"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (
                                                address.isDirty &&
                                                !address.processing
                                            ) {
                                                saveAddress();
                                            }
                                        }}
                                    >
                                        <Field
                                            label="Neue E-Mail-Adresse"
                                            hint="Dienstliche Adresse der Lehrperson"
                                            error={address.errors.email}
                                            required
                                        >
                                            <Input
                                                type="email"
                                                autoComplete="off"
                                                maxLength={254}
                                                value={address.data.email}
                                                onChange={(e) =>
                                                    address.setData(
                                                        'email',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Alert variant="warning">
                                            Alle bisherigen Links von{' '}
                                            {teacher.name} werden ungültig, auch
                                            für andere Klassen.
                                        </Alert>
                                        <ul className="divide-y divide-border">
                                            <Effect
                                                icon={<Mail />}
                                                title="Neue Adresse"
                                            >
                                                {newLinks.length > 0
                                                    ? `Erhält einen neuen Zugangslink für ${newLinks.length === 1 ? 'die Klasse' : 'die Klassen'} ${newLinks.join(', ')}.`
                                                    : (blocked ??
                                                      'Erhält noch keinen Link. Bitte ihn danach mit «Link senden» versenden.')}
                                            </Effect>
                                            <Effect
                                                icon={<Mail />}
                                                title="Bisherige Adresse"
                                            >
                                                Erhält eine Mitteilung ohne
                                                Link.
                                            </Effect>
                                        </ul>
                                        <MailPreview
                                            mails={[
                                                ...(newLinks.length > 0
                                                    ? [
                                                          {
                                                              template:
                                                                  'zugang-klp',
                                                              label: 'An die neue Adresse',
                                                              values: {
                                                                  name: teacher.name,
                                                                  klasse: klass.name,
                                                                  schulhaus:
                                                                      klass.school,
                                                              },
                                                          },
                                                      ]
                                                    : []),
                                                {
                                                    template: 'klp-adresse',
                                                    variant: 'teacher',
                                                    label: 'An die bisherige Adresse',
                                                    values: {
                                                        name: teacher.name,
                                                        hinweis_neuer_link:
                                                            newLinks.length > 0
                                                                ? ' Ein neuer Link ging an die neue Adresse.'
                                                                : '',
                                                    },
                                                },
                                            ]}
                                        />
                                    </form>
                                ),
                            },
                            {
                                id: 'verlauf',
                                title: 'Verlauf',
                                content:
                                    tab === 'verlauf' ? (
                                        <History
                                            url={`/verwaltung/klassen/${klass.id}/lehrpersonen/${teacher.id}/versand`}
                                        />
                                    ) : null,
                            },
                        ]}
                    />
                </div>
            </InputWindow>
            <AlertDialog
                open={revoking}
                onOpenChange={setRevoking}
                title="Link widerrufen?"
                description="Der Link gilt sofort nicht mehr. Bereits erfasste Angaben bleiben erhalten."
                confirmLabel="Widerrufen"
                tone="destructive"
                onConfirm={() => {
                    setRevoking(false);
                    change.post(`/verwaltung/zugaenge/${link?.id}/widerrufen`, {
                        preserveScroll: true,
                        onSuccess: finished,
                    });
                }}
            />
            <AlertDialog
                open={discarding !== null}
                onOpenChange={(next) =>
                    next ? undefined : setDiscarding(null)
                }
                title="Änderungen verwerfen?"
                description="Die neue E-Mail-Adresse ist noch nicht gespeichert."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    setDiscarding(null);
                    onClose();
                    discarding?.go?.();
                }}
            />
        </>
    );
}
