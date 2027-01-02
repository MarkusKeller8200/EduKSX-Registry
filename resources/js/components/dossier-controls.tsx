import { Link, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Field,
    Input,
    NativeSelect,
    formatDateTime,
} from '@eduksx/ui';
import { useState } from 'react';
import { SaveButton } from '@/components/save-button';
import { AUTHORITY_HINT } from '@/lib/guardian-authority';
import { hasChanges } from '@/lib/form-changes';
import type {
    Guardian,
    NumberNoteKind,
    SocialSecurityNumberProps,
} from '@/types/dossier';

/**
 * «Kontaktangaben schützen» (#841, Auflage 2214): Der Elternzugang zeigt dann keiner Person Adresse, Telefon und Notfallkontakte des
 * Kindes oder Angaben der anderen Person. Ohne Grund.
 */
export function ContactProtectionToggle({
    studentId,
    active,
}: {
    studentId: string;
    active: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const submit = () =>
        router.put(
            `/verwaltung/kinder/${studentId}/kontaktschutz`,
            { protected: !active },
            {
                preserveScroll: true,
                onSuccess: () => setError(null),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            'Der Schutz liess sich nicht speichern.',
                    ),
                onFinish: () => setConfirming(false),
            },
        );

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                onClick={() => setConfirming(true)}
            >
                {active
                    ? 'Schutz der Kontaktangaben aufheben'
                    : 'Kontaktangaben schützen'}
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={
                    active
                        ? 'Schutz der Kontaktangaben aufheben?'
                        : 'Kontaktangaben schützen?'
                }
                description={
                    active
                        ? 'Erziehungsberechtigte an der gleichen Anschrift sehen danach im Elternzugang wieder Anschrift, Telefon und Notfallkontakte des Kindes und die andere Person.'
                        : 'Im Elternzugang sieht danach niemand mehr Anschrift, Telefon und Notfallkontakte des Kindes, die Klassenlehrperson, den Ort des Gesprächs oder Angaben der anderen erziehungsberechtigten Person. Auf Zuteilungsentscheiden und Fördermassnahmen fehlen Schule, Klasse und Klassenlehrperson; schon gedruckte oder versendete Blätter ändern sich nicht. Den Ort des Gesprächs bitte persönlich mitteilen. In der Verwaltung sehen Anschrift, Telefon und E-Mail auf dieser Seite nur noch Schulverwaltung und Administration; Exporte und Briefe der Schulleitung sind davon noch nicht erfasst. Bitte keinen Grund notieren.'
                }
                confirmLabel={active ? 'Schutz aufheben' : 'Schützen'}
                onConfirm={submit}
            />
        </>
    );
}

/** Berechtigung einer Person (#877): Auswahl und Knopf, damit ein falscher Griff in der Liste nichts ändert. */
export function AuthoritySelect({
    studentId,
    position,
    name,
    value,
    options,
}: {
    studentId: string;
    position: number;
    name: string;
    value: Guardian['authority'];
    options: { value: string; label: string }[];
}) {
    const form = useForm({ authority: value as string });

    return (
        <form
            className="flex flex-wrap items-end gap-2 py-1"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(
                    `/verwaltung/kinder/${studentId}/eltern/${position}/berechtigung`,
                    { preserveScroll: true },
                );
            }}
        >
            <Field
                label={`Erziehungsberechtigt: ${name}`}
                error={form.errors.authority}
                hint={AUTHORITY_HINT}
            >
                <NativeSelect
                    value={form.data.authority}
                    onChange={(e) => form.setData('authority', e.target.value)}
                >
                    {options.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <SaveButton
                changed={form.data.authority !== value}
                loading={form.processing}
                aria-label={`Berechtigung speichern: ${name}`}
            />
        </form>
    );
}

/** Haken der Primarschule «Adresse des Kindes zeigen» entfernen (#881); setzen kann ihn nur die Primarschule. */
export function AddressReleaseRemove({
    studentId,
    position,
    name,
}: {
    studentId: string;
    position: number;
    name: string;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                aria-label={`Adresse des Kindes nicht mehr zeigen: ${name}`}
                onClick={() => setConfirming(true)}
            >
                Adresse nicht mehr zeigen
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Adresse nicht mehr zeigen?"
                description={`${name} sieht die Adresse des Kindes im Elternzugang danach nicht mehr. Wieder freigeben kann sie nur die Schulverwaltung der Primarschule.`}
                confirmLabel="Nicht mehr zeigen"
                onConfirm={() =>
                    router.delete(
                        `/verwaltung/kinder/${studentId}/eltern/${position}/adressfreigabe`,
                        {
                            preserveScroll: true,
                            onSuccess: () => setError(null),
                            onError: (errors) =>
                                setError(
                                    Object.values(errors)[0] ??
                                        'Die Freigabe liess sich nicht entfernen.',
                                ),
                            onFinish: () => setConfirming(false),
                        },
                    )
                }
            />
        </>
    );
}

/** Widerruf der Bildverwendung, der auf Papier, am Telefon oder per E-Mail eingeht (#886); ein Ja erfasst die Schule nie. */
export function ImageWithdrawal({
    studentId,
    guardians,
}: {
    studentId: string;
    guardians: { position: number; name: string }[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        position: String(guardians[0]?.position ?? ''),
        scope: '',
    });

    if (guardians.length === 0) {
        return null;
    }
    if (!open) {
        return (
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                onClick={() => setOpen(true)}
            >
                Widerruf erfassen
            </Button>
        );
    }

    return (
        <form
            className="flex flex-wrap items-end gap-2 py-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(({ scope }) => ({ scope }));
                form.put(
                    `/verwaltung/kinder/${studentId}/eltern/${form.data.position}/bildverwendung`,
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            setOpen(false);
                        },
                    },
                );
            }}
        >
            <Field label="Widerruf der Bildverwendung von">
                <NativeSelect
                    value={form.data.position}
                    onChange={(e) => form.setData('position', e.target.value)}
                >
                    {guardians.map((g) => (
                        <option key={g.position} value={g.position}>
                            {g.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field label="Was die Person widerruft" error={form.errors.scope}>
                <NativeSelect
                    value={form.data.scope}
                    onChange={(e) => form.setData('scope', e.target.value)}
                >
                    <option value="">Bitte wählen</option>
                    <option value="all">Aufnahmen und Weitergabe</option>
                    <option value="sharing">
                        nur die Weitergabe in der Klasse
                    </option>
                </NativeSelect>
            </Field>
            <SaveButton
                changed={form.data.scope !== ''}
                loading={form.processing}
                aria-label="Widerruf speichern"
            />
            <Button
                type="button"
                variant="outline"
                onClick={() => {
                    form.reset();
                    setOpen(false);
                }}
            >
                Abbrechen
            </Button>
            <p className="w-full text-sm text-muted-foreground">
                Es gilt sofort Nein. Den Grund bitte nicht notieren.
            </p>
        </form>
    );
}
/**
 * Vermerk «keine Zustellung» je erziehungsberechtigte Person (#327, U70): mit Nachfrage vor dem Setzen, Fehler (z. B.
 * abgeschlossene Einschulung) direkt beim Knopf, Beschriftung mit dem Namen der Person (WCAG 2.4.6).
 */
export function NoDeliveryToggle({
    studentId,
    position,
    name,
    active,
}: {
    studentId: string;
    position: number;
    name: string;
    active: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const submit = () =>
        router.put(
            `/verwaltung/kinder/${studentId}/eltern/${position}/zustellung`,
            { no_delivery: !active },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setConfirming(false);
                    setError(null);
                },
                onError: (errors) => {
                    setConfirming(false);
                    setError(
                        Object.values(errors)[0] ??
                            'Der Vermerk liess sich nicht speichern.',
                    );
                },
            },
        );

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                aria-label={
                    active
                        ? `«Keine Zustellung» aufheben für ${name}`
                        : `Keine Zustellung vermerken für ${name}`
                }
                onClick={() => (active ? submit() : setConfirming(true))}
            >
                {active
                    ? '«Keine Zustellung» aufheben'
                    : 'Keine Zustellung vermerken'}
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Keine Zustellung vermerken?"
                description={`${name} erhält danach keine Mitteilungen der Registry mehr (digitale Unterschrift, Elternzugang, Zuteilungsentscheid, Zweitgespräch). Bitte keinen Grund notieren.`}
                confirmLabel="Vermerken"
                onConfirm={submit}
            />
        </>
    );
}

/** Nachtrag oder Abweichung zur AHV-Nummer (#1081) */
export const NUMBER_NOTES: Record<
    NumberNoteKind,
    { title: string; short: string; text: string }
> = {
    supplement: {
        title: 'AHV-Nummer nachgetragen',
        short: 'nachgetragen',
        text: 'Die fehlende Nummer wurde nachgetragen und gespeichert. Bitte prüfen.',
    },
    supplement_ignored: {
        title: 'Nachtrag zur AHV-Nummer nicht gespeichert',
        short: 'Nachtrag nicht gespeichert',
        text: 'Es war schon eine Nummer erfasst, darum wurde der Nachtrag nicht gespeichert. Wer ihn gemacht hat, erfährt das nicht. Bitte die erfasste Nummer prüfen.',
    },
    delivery_ignored: {
        title: 'Gelieferte AHV-Nummer nicht gespeichert',
        short: 'Lieferung nicht gespeichert',
        text: 'Die Schulgemeinde, die Eltern oder eine Liste haben eine Nummer geliefert. Die erfasste ist gesperrt, darum wurde nichts gespeichert. Ausserhalb des Sekretariats erfährt das niemand. Bitte die erfasste Nummer prüfen.',
    },
    mismatch: {
        title: 'AHV-Nummer als falsch gemeldet',
        short: 'als falsch gemeldet',
        text: 'Die Klassenlehrperson hat gemeldet, dass die erfasste Nummer nicht stimmt. Bitte mit den Eltern klären und berichtigen.',
    },
};

/** AHV-Nummer erfassen, korrigieren oder löschen (RS11); leer speichern löscht sie. */
export function SocialSecurityNumberEditor({
    studentId,
    current,
    info,
}: {
    studentId: string;
    current: string | null;
    info: SocialSecurityNumberProps;
}) {
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [settling, setSettling] = useState(false);
    const [settleError, setSettleError] = useState<string | null>(null);
    const form = useForm({ social_security_number: current ?? '' });
    const save = (remove = false) =>
        new Promise<void>((resolve) => {
            form.transform((data) => ({
                social_security_number: remove
                    ? ''
                    : data.social_security_number,
                version: info.version,
            }));
            form.put(`/verwaltung/kinder/${studentId}/ahv-nummer`, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setOpen(false),
                // Fehler stehen beim Feld; der Dialog schliesst so oder so
                onFinish: () => resolve(),
            });
        });

    return (
        <>
            {info.problem ? (
                <Alert variant="warning" title="AHV-Nummer prüfen">
                    {info.problem}
                </Alert>
            ) : null}
            {info.note !== null ? (
                <Alert
                    variant="warning"
                    title={NUMBER_NOTES[info.note.kind].title}
                >
                    <p>{NUMBER_NOTES[info.note.kind].text}</p>
                    {info.note.at !== null ? (
                        <p>Eingegangen am {formatDateTime(info.note.at)}.</p>
                    ) : null}
                    {info.editable ? (
                        <Button
                            type="button"
                            variant="outline"
                            className="mt-2"
                            loading={settling}
                            onClick={() =>
                                router.post(
                                    `/verwaltung/kinder/${studentId}/ahv-nummer/geprueft`,
                                    { version: info.version },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onStart: () => {
                                            setSettling(true);
                                            setSettleError(null);
                                        },
                                        onError: (errors) =>
                                            setSettleError(
                                                errors.social_security_number ??
                                                    'Das hat nicht geklappt. Bitte die Seite neu laden.',
                                            ),
                                        onFinish: () => setSettling(false),
                                    },
                                )
                            }
                        >
                            Geprüft, Nummer stimmt
                        </Button>
                    ) : null}
                    {settleError !== null ? (
                        <p role="alert" className="mt-2 font-medium">
                            {settleError}
                        </p>
                    ) : null}
                </Alert>
            ) : null}
            {info.duplicates.length > 0 ? (
                <Alert variant="warning" title="AHV-Nummer mehrfach erfasst">
                    <p>Dieselbe Nummer steht auch bei:</p>
                    <ul className="list-disc pl-5">
                        {info.duplicates.map((d) => (
                            <li key={d.id}>
                                <Link
                                    href={`/verwaltung/kinder/${d.id}`}
                                    className="underline underline-offset-4"
                                >
                                    {d.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Alert>
            ) : null}
            {info.deletable ? (
                <Alert
                    variant="info"
                    title="AHV-Nummer ist noch nicht freigeschaltet"
                >
                    <p>
                        Zu diesem Kind ist eine Nummer gespeichert. Die Registry
                        zeigt und verwendet sie nicht, bis die Schule die
                        Voraussetzungen bestätigt hat.
                    </p>
                    {form.errors.social_security_number ? (
                        <p role="alert" className="text-destructive">
                            {form.errors.social_security_number}
                        </p>
                    ) : null}
                    <Button
                        type="button"
                        variant="outline"
                        className="mt-2"
                        loading={form.processing}
                        onClick={() => setDeleting(true)}
                    >
                        AHV-Nummer löschen
                    </Button>
                </Alert>
            ) : null}
            {info.editable && !open ? (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            form.setData(
                                'social_security_number',
                                current ?? '',
                            );
                            form.clearErrors();
                            setOpen(true);
                        }}
                    >
                        AHV-Nummer bearbeiten
                    </Button>
                </div>
            ) : null}
            {info.editable && open ? (
                <form
                    className="flex max-w-md flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (
                            current &&
                            form.data.social_security_number.trim() === ''
                        ) {
                            setDeleting(true);
                        } else {
                            void save();
                        }
                    }}
                >
                    <Field
                        label="AHV-Nummer"
                        hint="Beispiel: 756.1234.5678.97. Leer speichern löscht die Nummer."
                        error={form.errors.social_security_number}
                    >
                        <Input
                            type="text"
                            autoComplete="off"
                            maxLength={16}
                            value={form.data.social_security_number}
                            onChange={(e) =>
                                form.setData(
                                    'social_security_number',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <SaveButton
                            changed={hasChanges(form.data, {
                                social_security_number: current,
                            })}
                            type="submit"
                            loading={form.processing}
                        >
                            Speichern
                        </SaveButton>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                    </div>
                </form>
            ) : null}
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="AHV-Nummer löschen?"
                description={
                    info.deletable
                        ? 'Die Nummer wird bei diesem Kind entfernt.'
                        : 'Die Nummer wird bei diesem Kind entfernt und gilt danach als fehlend.'
                }
                tone="destructive"
                confirmLabel="Löschen"
                onConfirm={() => save(true)}
            />
        </>
    );
}
