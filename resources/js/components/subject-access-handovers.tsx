import { useForm } from '@inertiajs/react';
import { Alert, Button, DatePicker, Field, RadioGroup } from '@eduksx/ui';
import { Check, Hourglass, PackageCheck } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { DossierSection } from '@/components/dossier-section';
import { InputWindow } from '@/components/input-window';
import { StateBadge } from '@/components/state-badge';

export type SubjectAccessHandover = {
    /** Kennung des Eintrags im Sicherheitsprotokoll */
    id: string;
    created_on: string;
    created_at: string;
    subject: string;
    reference: string;
    format: string;
    handed_over_on: string | null;
    method: string | null;
};

function HandoverWindow({
    url,
    entry,
    today,
    onClose,
    onConfirmed,
}: {
    url: string;
    entry: SubjectAccessHandover;
    today: string;
    onClose: () => void;
    onConfirmed: () => void;
}) {
    const form = useForm<{
        export: string;
        handed_over_on: string;
        method: string | null;
    }>({ export: entry.id, handed_over_on: today, method: null });

    return (
        <InputWindow
            open
            onOpenChange={(open) =>
                open || form.processing ? undefined : onClose()
            }
            title="Übergabe bestätigen"
            description={`Geschäftsnummer ${entry.reference}, erstellt am ${entry.created_at}`}
            footer={
                <>
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={onClose}
                    >
                        Abbrechen
                    </Button>
                    <Button
                        loading={form.processing}
                        disabled={
                            form.data.method === null ||
                            form.data.handed_over_on === ''
                        }
                        onClick={() =>
                            form.post(url, {
                                preserveScroll: true,
                                preserveState: true,
                                onSuccess: onConfirmed,
                            })
                        }
                    >
                        Übergabe bestätigen
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-5">
                <Field
                    label="Datum der Übergabe"
                    required
                    error={form.errors.handed_over_on}
                >
                    <DatePicker
                        value={form.data.handed_over_on || null}
                        min={entry.created_on}
                        max={today}
                        onChange={(value) =>
                            form.setData('handed_over_on', value ?? '')
                        }
                    />
                </Field>
                <RadioGroup
                    legend="Art der Übergabe"
                    name="method"
                    required
                    value={form.data.method}
                    onChange={(value) => form.setData('method', value)}
                    error={form.errors.method}
                    options={[
                        {
                            value: 'in_person',
                            label: 'Persönlich übergeben',
                        },
                        {
                            value: 'registered_mail',
                            label: 'Eingeschrieben gesendet',
                        },
                    ]}
                />
                {form.errors.export ? (
                    <Alert variant="destructive" announce>
                        {form.errors.export}
                    </Alert>
                ) : null}
                <p className="text-sm text-muted-foreground">
                    Im Protokoll stehen Datum, Art und Geschäftsnummer, ohne
                    Namen. Der Eintrag wird nach einem Jahr gelöscht. Danach
                    bitte die Datei vom Computer löschen.
                </p>
            </div>
        </InputWindow>
    );
}

/** Erstellte Auskünfte und ihre Übergabe (#1023), aus dem Sicherheitsprotokoll; leer erscheint nichts. */
export function SubjectAccessHandovers({
    url,
    entries,
    today,
}: {
    url: string;
    entries: SubjectAccessHandover[];
    today: string;
}) {
    const [confirming, setConfirming] = useState<SubjectAccessHandover | null>(
        null,
    );
    if (entries.length === 0) {
        return null;
    }

    return (
        <>
            <DossierSection
                icon={PackageCheck}
                tone="teal"
                number={5}
                title="Erstellte Auskünfte und Übergabe"
                description="Aus dem Protokoll des letzten Jahres. Bitte jede Übergabe bestätigen."
                columns={1}
            >
                <ul className="divide-y divide-border">
                    {entries.map((entry) => (
                        <li
                            key={entry.id}
                            id={`auskunft-${entry.id}`}
                            tabIndex={-1}
                            className="grid items-center gap-x-4 gap-y-2 rounded-md py-3 outline-none first:pt-0 last:pb-0 focus-visible:ring-2 focus-visible:ring-ring sm:grid-cols-[minmax(0,1fr)_auto_12rem]"
                        >
                            <div className="min-w-0">
                                <p className="font-medium wrap-anywhere">
                                    {entry.reference}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {entry.subject}, {entry.format}, erstellt am{' '}
                                    {entry.created_at}
                                </p>
                            </div>
                            {entry.handed_over_on === null ? (
                                <>
                                    <StateBadge
                                        tone="orange"
                                        icon={<Hourglass />}
                                    >
                                        Übergabe offen
                                    </StateBadge>
                                    <Button
                                        variant="outline"
                                        aria-label={`Übergabe bestätigen, ${entry.reference}, erstellt am ${entry.created_at}`}
                                        onClick={() => setConfirming(entry)}
                                    >
                                        Übergabe bestätigen
                                    </Button>
                                </>
                            ) : (
                                <>
                                    <StateBadge tone="green" icon={<Check />}>
                                        Übergeben
                                    </StateBadge>
                                    <p className="text-sm">
                                        {entry.handed_over_on}
                                        <br />
                                        {entry.method}
                                    </p>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            </DossierSection>
            {confirming !== null ? (
                <HandoverWindow
                    key={confirming.id}
                    url={url}
                    entry={confirming}
                    today={today}
                    onClose={() => setConfirming(null)}
                    onConfirmed={() => {
                        const { id } = confirming;
                        setConfirming(null);
                        // Der Knopf ist weg: Fokus auf die Zeile, nachdem das Fenster ihn zurückgeben wollte
                        window.setTimeout(
                            () =>
                                document
                                    .getElementById(`auskunft-${id}`)
                                    ?.focus(),
                            100,
                        );
                    }}
                />
            ) : null}
        </>
    );
}
