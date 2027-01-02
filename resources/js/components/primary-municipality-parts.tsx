import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Field,
    FieldError,
    Switch,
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
import { ButtonRow } from '@eduksx/ui/experimental';
import { useEffect, useState } from 'react';
import type { Logos } from '@/components/logo-fields';
import type { DeliveryRound } from '@/components/primary-delivery-lists';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';
import { formatDate } from '@/types/shared';

export type Person = {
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
    /** Geschütztes Konto: vor dem Zurücksetzen angeben, wie die Anfrage geprüft wurde (ZF11) */
    check_required: boolean;
};

export type Municipality = {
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

/** Verlauf der letzten Änderungen (#918): Tag, handelnde Person und Art, nie der Inhalt */
export type ChangeHistory = {
    entries: {
        on: string;
        actor: string;
        change: string;
        person: string | null;
    }[];
};

export type Round = { name: string; classes_url: string };

/** Was beide Darstellungen der Seite brauchen */
export type MunicipalityView = {
    municipality: Municipality;
    people: Person[];
    rounds: Round[];
    /** Einschulungen mit offener Lieferung (#1031); null = Listen ausgeschaltet */
    lists: DeliveryRound[] | null;
    canManage: boolean;
    pendingDays: number;
    /** erst nach dem Abruf da */
    history?: ChangeHistory | null;
    accountError?: string;
    onNew: () => void;
    onEdit: (person: Person) => void;
    onReset: (person: Person) => void;
};

export const SAMPLE_LETTER = '/primar/gemeinde/musterbrief.pdf';

export const ONLY_ADMIN =
    'Ändern kann diese Einstellungen nur eine Person mit Admin in Ihrer Schulgemeinde.';

export const STATUS: Record<Person['status'], string> = {
    active: 'aktiv',
    invited: 'eingeladen, noch nicht angemeldet',
    unconfirmed: 'E-Mail noch nicht bestätigt',
    disabled: 'gesperrt',
    paused: 'ausgesetzt, neues Konto mit der nächsten Einladung',
    pending: 'wartet auf Bestätigung durch die Sekundarschule',
};

/** Passwort zurücksetzen nur bei bestätigten, aktiven Konten und nie beim eigenen (Auflage 433) */
export const canReset = (p: Person): boolean =>
    !p.self && (p.status === 'active' || p.status === 'invited');

export const accountsHint = (canManage: boolean, days: number): string =>
    canManage
        ? `Neue Personen bestätigt die Sekundarschule; bis dahin bleibt das Konto gesperrt. Ohne Bestätigung wird es nach ${days} Tagen gelöscht.`
        : 'Personen erfassen und bearbeiten kann eine Person mit Admin in Ihrer Schulgemeinde.';

/**
 * Mail-Signatur der Gemeinde (#315, Entscheid Markus 14.12.2026): Mails an Klassenlehrpersonen und Eltern dieser
 * Gemeinde tragen sie; leer = Signatur der Sekundarschule. Ändern nur Primar-Admin (zweiter Faktor an der Route).
 */
export function SignatureForm({
    municipality,
    canManage,
}: {
    municipality: Municipality;
    canManage: boolean;
}) {
    const stored = { signature: municipality.mail_signature ?? '' };
    const form = useForm(stored);
    useStoredValues(form, stored);
    const [resetting, setResetting] = useState(false);
    const [busy, setBusy] = useState(false);
    const current = form.data.signature.trim();
    const reset = () => {
        setResetting(false);
        router.put(
            '/primar/gemeinde/signatur',
            { signature: '' },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    form.setDefaults({ signature: '' });
                    form.setData({ signature: '' });
                    form.clearErrors();
                },
            },
        );
    };

    return (
        <form
            className="grid min-w-0 gap-x-8 gap-y-4 md:grid-cols-2"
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
                label="Eigene Signatur"
                hint={`${form.data.signature.length} von ${municipality.signature_max} Zeichen`}
                error={form.errors.signature}
            >
                <Textarea
                    rows={6}
                    value={form.data.signature}
                    maxLength={municipality.signature_max}
                    disabled={!canManage}
                    onChange={(e) => form.setData('signature', e.target.value)}
                />
            </Field>
            <div className="flex min-w-0 flex-col gap-1.5">
                <p className="text-sm font-medium">Vorschau</p>
                <p className="text-sm text-muted-foreground">
                    {form.isDirty
                        ? current === ''
                            ? 'Noch nicht gespeichert. Ohne eigene Signatur gilt die der Sekundarschule.'
                            : 'Noch nicht gespeichert'
                        : current === ''
                          ? 'Es gilt die Signatur der Sekundarschule.'
                          : 'Gespeichert'}
                </p>
                <div className="grow rounded-md bg-muted px-3 py-2 text-sm wrap-anywhere whitespace-pre-wrap">
                    {'Freundliche Grüsse\n'}
                    {current !== ''
                        ? current
                        : municipality.secondary_signature}
                </div>
            </div>
            {canManage ? (
                <ButtonRow className="max-sm:flex-col sm:w-fit md:col-span-2">
                    <SaveButton
                        changed={form.isDirty}
                        type="submit"
                        loading={form.processing}
                        disabled={busy}
                    >
                        Signatur speichern
                    </SaveButton>
                    {municipality.mail_signature === null ? null : (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy || form.processing}
                            aria-label="Zurücksetzen …: Signatur"
                            onClick={() => setResetting(true)}
                        >
                            Zurücksetzen …
                        </Button>
                    )}
                </ButtonRow>
            ) : null}
            <AlertDialog
                open={resetting}
                onOpenChange={setResetting}
                title="Auf die Signatur der Sekundarschule zurücksetzen?"
                description={
                    municipality.logos.mail === null
                        ? 'Ihre eigene Signatur wird entfernt. E-Mails enden dann wieder mit der Signatur der Sekundarschule.'
                        : 'Ihre eigene Signatur wird entfernt. E-Mails enden dann wieder mit der Signatur der Sekundarschule, Ihr Logo für die E-Mail-Signatur erscheint nicht mehr.'
                }
                confirmLabel="Zurücksetzen"
                tone="destructive"
                onConfirm={reset}
            />
        </form>
    );
}

/**
 * Verzicht auf das Übertrittsgespräch (#879, U135): entscheidet jede Schulgemeinde selbst, ab Werk aus. In «Klassisch» mit
 * Kästchen wie bisher.
 */
export function TalkWaiverForm({
    municipality,
    canManage,
    classic = false,
}: {
    municipality: Municipality;
    canManage: boolean;
    classic?: boolean;
}) {
    const stored = { allowed: municipality.talk_waiver_allowed };
    const form = useForm(stored);
    useStoredValues(form, stored);
    const label = 'Eltern dürfen auf das Gespräch verzichten';

    return (
        <form
            className="flex min-w-0 flex-col items-start gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.put('/primar/gemeinde/gespraech', {
                    preserveScroll: true,
                });
            }}
        >
            <Alert variant="info" title="Vor dem Einschalten klären">
                Das Volksschulgesetz sieht vor, dass Eltern an den Gesprächen
                zum Übertritt teilnehmen. Bitte klären Sie mit Ihrer
                Schulpflege, ob ein Verzicht zulässig ist.
            </Alert>
            {municipality.talk_waiver_ready ? null : (
                <p className="text-sm">
                    Zurzeit ohne Wirkung: Die Sekundarschule lässt die
                    Unterschrift mit Deepsign noch nicht ohne Papier gelten.
                </p>
            )}
            {classic ? (
                <Checkbox
                    label={label}
                    checked={form.data.allowed}
                    disabled={!canManage}
                    error={form.errors.allowed}
                    onChange={(e) => form.setData('allowed', e.target.checked)}
                />
            ) : (
                <div className="flex flex-col gap-2">
                    <Switch
                        label={label}
                        checked={form.data.allowed}
                        disabled={!canManage}
                        onCheckedChange={(allowed) =>
                            form.setData('allowed', allowed)
                        }
                    />
                    {form.errors.allowed ? (
                        <div role="alert">
                            <FieldError>{form.errors.allowed}</FieldError>
                        </div>
                    ) : null}
                </div>
            )}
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
    );
}

export const LOGGED =
    'Änderungen an Personen und Einstellungen werden protokolliert. Personen mit Admin in Ihrer Schulgemeinde sehen 12 Monate zurück, wer wann was geändert hat.';

/**
 * Verlauf der letzten Änderungen (#918, Auflage 2403), in beiden Darstellungen als Tabelle. Er kommt erst auf Abruf: in
 * «Campus» beim Öffnen des Registers, in «Klassisch» auf Knopfdruck.
 */
export function ChangeHistoryPanel({
    history,
    initiallyOpen = false,
}: {
    history?: ChangeHistory | null;
    initiallyOpen?: boolean;
}) {
    const [open, setOpen] = useState(initiallyOpen);
    const missing = !history;
    useEffect(() => {
        if (open && missing) {
            router.reload({ only: ['history'] });
        }
    }, [open, missing]);

    return (
        <div className="flex min-w-0 flex-col items-start gap-4">
            <p className="text-sm text-muted-foreground">
                Änderungen an Personen und Einstellungen der letzten 12 Monate,
                höchstens 50, die neuste zuoberst. Was genau geändert wurde,
                steht hier nicht.
            </p>
            {!open ? (
                <Button variant="outline" onClick={() => setOpen(true)}>
                    Verlauf anzeigen
                </Button>
            ) : (
                <div className="w-full min-w-0" aria-live="polite">
                    {history ? (
                        <HistoryTable history={history} />
                    ) : (
                        <p className="text-sm">Verlauf wird geladen …</p>
                    )}
                </div>
            )}
        </div>
    );
}

function HistoryTable({ history }: { history: ChangeHistory }) {
    return (
        <Table scrollLabel="Verlauf der Änderungen">
            <TableCaption className="sr-only">
                Verlauf der Änderungen
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Datum</TableHead>
                    <TableHead>Geändert durch</TableHead>
                    <TableHead>Änderung</TableHead>
                    <TableHead>Betrifft</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {history.entries.length === 0 ? (
                    <TableEmpty colSpan={4}>
                        Noch keine Änderungen in diesem Zeitraum.
                    </TableEmpty>
                ) : (
                    history.entries.map((entry, index) => (
                        <TableRow key={`${entry.on}-${index}`}>
                            <TableCell className="whitespace-nowrap">
                                {formatDate(entry.on)}
                            </TableCell>
                            <TableCell>{entry.actor}</TableCell>
                            <TableCell>{entry.change}</TableCell>
                            <TableCell>
                                {entry.person ?? 'Schulgemeinde'}
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
