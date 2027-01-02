import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { PageSection, SectionNote } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { useOpened } from '@/hooks/use-opened';
import AdminLayout from '@/layouts/admin-layout';
import { postJson } from '@/lib/post-json';
import { isStepUpRequest, requestStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';

type Row = {
    link_id: string;
    name: string;
    /** prüfen beide Personen: gehört die Adresse zur Lehrperson? */
    email: string;
    usable: boolean;
    ends_on: string;
    state: 'off' | 'requested' | 'active';
    requested_by: string | null;
    requested_by_me: boolean;
    decided_by: string | null;
    batch: string | null;
};

type Props = {
    class: { id: string; name: string; school: string };
    /** Erfassung abgeschlossen: nur noch beenden */
    closed: boolean;
    rows: Row[];
    may_release: boolean;
    may_issue: boolean;
    channels: { value: string; label: string }[];
    request_days: number;
    code_minutes: number;
};

/**
 * Klasse › Beilage «Fördermassnahmen» ohne Konto (#1044, KONZEPT-IDENT UT9): einschalten zu zweit, beenden und Code nennen.
 * Keine Angaben zu Kindern.
 */
export default function ClassSupplement(props: Props) {
    const { rows, closed } = props;
    const base = `/verwaltung/klassen/${props.class.id}/beilage`;
    const ending = useOpened<Row>();
    const naming = useOpened<Row>();
    const off = rows.filter((row) => row.state === 'off' && row.usable);
    const batches = [
        ...new Set(
            rows
                .filter((row) => row.state === 'requested')
                .map((row) => row.batch ?? ''),
        ),
    ];
    const active = rows.filter((row) => row.state === 'active');
    let number = 1;

    return (
        <AdminLayout>
            <Head title={`Beilage ohne Konto, Klasse ${props.class.name}`} />
            <PictureHero
                page="class"
                eyebrow={props.class.school}
                title="Beilage «Fördermassnahmen» ohne Konto"
                badges={
                    <Badge variant="outline">Klasse {props.class.name}</Badge>
                }
                back={{
                    href: `/verwaltung/klassen/${props.class.id}`,
                    label: `Klasse ${props.class.name}`,
                }}
            />
            {closed ? (
                <Alert variant="info">
                    Die Klasse hat die Erfassung abgeschlossen. Die Beilage
                    lässt sich nicht mehr öffnen.
                </Alert>
            ) : null}

            <PageSection
                number={number++}
                title="Eingeschaltet"
                columns={1}
                description={
                    <SectionNote>
                        Diese Lehrpersonen öffnen die Beilage je Kind mit einem
                        Code, den die Schulverwaltung am Telefon oder persönlich
                        nennt. Nach dem Abschluss der Klasse endet das von
                        selbst.
                    </SectionNote>
                }
            >
                {active.length === 0 ? (
                    <p>Für keine Lehrperson eingeschaltet.</p>
                ) : (
                    <ul className="flex flex-col divide-y divide-border">
                        {active.map((row) => (
                            <li
                                key={row.link_id}
                                className="flex flex-wrap items-center gap-3 py-3"
                            >
                                <span className="min-w-0 flex-1 basis-60">
                                    <span className="block font-medium">
                                        {row.name}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {row.usable
                                            ? `Bis ${formatDate(row.ends_on)}. `
                                            : 'Der Zugang gilt nicht mehr. '}
                                        Beantragt von {row.requested_by},
                                        bestätigt von {row.decided_by}.
                                    </span>
                                </span>
                                {props.may_issue && row.usable && !closed ? (
                                    <Button
                                        onClick={() => naming.show(row)}
                                        aria-label={`Code nennen: ${row.name}`}
                                    >
                                        Code nennen …
                                    </Button>
                                ) : null}
                                {props.may_release ? (
                                    <Button
                                        variant="outline"
                                        onClick={() => ending.show(row)}
                                        aria-label={`Beenden: ${row.name}`}
                                    >
                                        Beenden …
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </PageSection>

            {props.may_release && !closed
                ? batches.map((batch) => (
                      <RequestedBatch
                          key={batch}
                          number={number++}
                          base={base}
                          batch={batch}
                          rows={rows.filter((row) => row.batch === batch)}
                          days={props.request_days}
                      />
                  ))
                : null}

            {props.may_release && !closed ? (
                <RequestForm
                    key={off.map((row) => row.link_id).join()}
                    number={number++}
                    base={base}
                    rows={off}
                />
            ) : null}

            <AlertDialog
                open={ending.open}
                onOpenChange={(open) => (open ? undefined : ending.close())}
                title={`Beilage für ${ending.value?.name ?? ''} beenden?`}
                description="Die Lehrperson öffnet die Beilage ab sofort nicht mehr. Was sie erfasst hat, bleibt. Für ein erneutes Einschalten braucht es wieder zwei Personen."
                confirmLabel="Beenden"
                cancelLabel="Abbrechen"
                tone="destructive"
                onConfirm={() => {
                    const id = ending.value?.link_id;
                    ending.close();
                    router.delete(`${base}/${id}`, { preserveScroll: true });
                }}
            />
            <Dialog
                open={naming.open}
                onOpenChange={(open) => (open ? undefined : naming.close())}
                title={`Code für ${naming.value?.name ?? ''}`}
                size="sm"
                closeLabel="Schliessen"
            >
                {naming.open && naming.value ? (
                    <CodeForm
                        key={naming.key}
                        url={`${base}/${naming.value.link_id}/code`}
                        channels={props.channels}
                        minutes={props.code_minutes}
                    />
                ) : null}
            </Dialog>
        </AdminLayout>
    );
}

/** Auswahl der Lehrpersonen eines Antrags */
function People({
    rows,
    chosen,
    onChange,
    legend,
}: {
    rows: Row[];
    chosen: string[];
    onChange: (next: string[]) => void;
    legend: string;
}) {
    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 font-medium">{legend}</legend>
            {rows.map((row) => (
                <Checkbox
                    key={row.link_id}
                    label={`${row.name}, ${row.email}, Zugang bis ${formatDate(row.ends_on)}`}
                    checked={chosen.includes(row.link_id)}
                    onChange={(e) =>
                        onChange(
                            e.target.checked
                                ? [...chosen, row.link_id]
                                : chosen.filter((id) => id !== row.link_id),
                        )
                    }
                />
            ))}
        </fieldset>
    );
}

const CHECKED =
    'Ich habe geprüft, dass die E-Mail-Adressen zu diesen Lehrpersonen gehören.';

function RequestForm({
    number,
    base,
    rows,
}: {
    number: number;
    base: string;
    rows: Row[];
}) {
    const form = useForm<{ links: string[]; checked: boolean }>({
        links: [],
        checked: false,
    });

    return (
        <PageSection
            number={number}
            title="Einschalten"
            columns={1}
            description={
                <SectionNote>
                    Nur für Lehrpersonen ohne Konto, die für ein Kind
                    Fördermassnahmen angeben müssen. Eine zweite berechtigte
                    Person bestätigt.
                </SectionNote>
            }
        >
            {rows.length === 0 ? (
                <p>
                    Keine weitere Lehrperson mit gültigem Zugang. Zugänge
                    versenden Sie auf der Seite der Klasse.
                </p>
            ) : (
                <>
                    <People
                        rows={rows}
                        chosen={form.data.links}
                        onChange={(links) => form.setData('links', links)}
                        legend="Lehrpersonen"
                    />
                    <Checkbox
                        label={CHECKED}
                        checked={form.data.checked}
                        onChange={(e) =>
                            form.setData('checked', e.target.checked)
                        }
                    />
                    {(form.errors.links ?? form.errors.checked) ? (
                        <Alert variant="destructive">
                            {form.errors.links ?? form.errors.checked}
                        </Alert>
                    ) : null}
                    <div>
                        <Button
                            loading={form.processing}
                            disabled={form.data.links.length === 0}
                            onClick={() =>
                                form.post(base, { preserveScroll: true })
                            }
                        >
                            Einschalten beantragen
                        </Button>
                    </div>
                </>
            )}
        </PageSection>
    );
}

function RequestedBatch({
    number,
    base,
    batch,
    rows,
    days,
}: {
    number: number;
    base: string;
    batch: string;
    rows: Row[];
    days: number;
}) {
    const form = useForm<{
        batch: string;
        links: string[];
        checked: boolean;
    }>({
        batch,
        links: [],
        checked: false,
    });
    const mine = rows.some((row) => row.requested_by_me);
    const error = form.errors.batch ?? form.errors.links ?? form.errors.checked;

    return (
        <PageSection
            number={number}
            title="Beantragt"
            columns={1}
            description={
                <SectionNote>
                    Beantragt von {rows[0]?.requested_by}. Ohne Entscheid
                    verfällt der Antrag nach {days} Tagen.
                </SectionNote>
            }
        >
            {mine ? (
                <>
                    <ul className="flex flex-col divide-y divide-border">
                        {rows.map((row) => (
                            <li
                                key={row.link_id}
                                className="flex flex-wrap items-center gap-3 py-3"
                            >
                                <span className="min-w-0 flex-1 basis-60 wrap-anywhere">
                                    {row.name}, {row.email}
                                </span>
                                <Button
                                    variant="outline"
                                    aria-label={`Antrag zurückziehen: ${row.name}`}
                                    onClick={() =>
                                        router.delete(
                                            `${base}/${row.link_id}`,
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Zurückziehen
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <p>
                        Sie haben das beantragt. Eine andere berechtigte Person
                        bestätigt auf dieser Seite.
                    </p>
                </>
            ) : (
                <>
                    <People
                        rows={rows}
                        chosen={form.data.links}
                        onChange={(links) => form.setData('links', links)}
                        legend="Wen bestätigen Sie? Wer nicht gewählt ist, ist abgelehnt."
                    />
                    {form.data.links.length > 0 ? (
                        <Checkbox
                            label={CHECKED}
                            checked={form.data.checked}
                            onChange={(e) =>
                                form.setData('checked', e.target.checked)
                            }
                        />
                    ) : null}
                    {error ? (
                        <Alert variant="destructive">{error}</Alert>
                    ) : null}
                    <div>
                        <Button
                            variant={
                                form.data.links.length === 0
                                    ? 'outline'
                                    : undefined
                            }
                            loading={form.processing}
                            onClick={() =>
                                form.post(`${base}/bestaetigen`, {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {form.data.links.length === 0
                                ? 'Alle ablehnen'
                                : 'Auswahl bestätigen'}
                        </Button>
                    </div>
                </>
            )}
        </PageSection>
    );
}

type CodeAnswer = {
    code?: string;
    message?: string;
    errors?: Record<string, string[]>;
};

/** Der Code steht nur hier, bis das Fenster zugeht. */
function CodeForm({
    url,
    channels,
    minutes,
}: {
    url: string;
    channels: { value: string; label: string }[];
    minutes: number;
}) {
    const [channel, setChannel] = useState('');
    const [identified, setIdentified] = useState(false);
    const [code, setCode] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [busy, setBusy] = useState(false);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setErrors({});
        try {
            const { ok, status, data } = await postJson<CodeAnswer>(url, {
                channel,
                identified,
            });
            if (ok && data?.code) {
                setCode(data.code);
            } else if (status === 423 && isStepUpRequest(data)) {
                await requestStepUp(data);
            } else {
                setErrors(
                    data?.errors ?? {
                        form: [
                            status === 429
                                ? 'Zu viele Versuche. Bitte in einer Minute nochmals.'
                                : 'Der Code liess sich nicht erstellen. Bitte laden Sie die Seite neu.',
                        ],
                    },
                );
            }
        } catch {
            setErrors({
                form: ['Keine Verbindung. Bitte versuchen Sie es nochmals.'],
            });
        }
        setBusy(false);
    };

    if (code !== null) {
        return (
            <div className="flex flex-col gap-3" role="status">
                <p className="font-mono text-2xl font-semibold tracking-widest">
                    {code}
                </p>
                <p>
                    Nennen Sie den Code jetzt. Er gilt {minutes} Minuten, nur
                    einmal, und steht nach dem Schliessen nirgends mehr.
                    Schreiben Sie ihn nie in eine E-Mail oder Nachricht.
                </p>
            </div>
        );
    }

    return (
        <form
            onSubmit={(event) => void submit(event)}
            className="flex flex-col gap-4"
            noValidate
        >
            <Alert variant="info">
                Rufen Sie selbst zurück, über die Nummer der Schule aus deren
                Website oder Verzeichnis. Nie über eine Nummer aus einer E-Mail
                oder aus dem Anruf.
            </Alert>
            <Field
                label="Wie nennen Sie den Code?"
                error={errors.channel?.[0]}
                required
            >
                <NativeSelect
                    value={channel}
                    placeholder="Bitte wählen"
                    onChange={(e) => setChannel(e.target.value)}
                >
                    {channels.map(({ value, label }) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Checkbox
                label={
                    channel === 'in_person'
                        ? 'Ich habe die Person erkannt.'
                        : 'Ich habe die Nummer selbst nachgeschlagen und die Person erkannt.'
                }
                checked={identified}
                onChange={(e) => setIdentified(e.target.checked)}
            />
            {(errors.identified ?? errors.form) ? (
                <Alert variant="destructive">
                    {(errors.identified ?? errors.form)?.[0]}
                </Alert>
            ) : null}
            <div>
                <Button type="submit" loading={busy}>
                    Code anzeigen
                </Button>
            </div>
        </form>
    );
}
