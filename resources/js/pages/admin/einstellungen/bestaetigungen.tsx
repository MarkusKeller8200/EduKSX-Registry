import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import { EditSheet } from '@/components/edit-sheet';
import { PageBand, PageSection } from '@/components/page-layout';
import SettingsTabs from '@/components/settings-tabs';
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { formatDate } from '@/types/shared';

type Option = { value: string; label: string };

type Approval = {
    subject: string;
    label: string;
    statement: string;
    effect: string;
    approvers: Option[];
    /** nur digitale Unterschrift: Wege */
    scopes: Option[];
    template: string | null;
    /** Prüfwert des Wortlauts, den die Bestätigung meint */
    text_hash: string | null;
    open_points: number;
    /** Dokument, das vorher vollständig sein muss */
    incomplete: string | null;
    allowed: boolean;
    state: 'confirmed' | 'outdated' | 'open';
    warning: string | null;
    /** zurückgezogene oder ersetzte, neueste zuerst */
    earlier: {
        id: string;
        approved_by: string;
        approved_on: string;
        reference: string;
        withdrawn_on: string | null;
    }[];
    approval: {
        scope: string | null;
        approved_by: string;
        approved_on: string;
        reference: string;
        recorded_on: string;
        recorded_by: string | null;
    } | null;
};

const STATES = {
    confirmed: { label: 'Bestätigt', variant: 'success' },
    outdated: { label: 'Seither geändert', variant: 'warning' },
    open: { label: 'Offen', variant: 'warning' },
} as const;

const BASE = '/admin/einstellungen/bestaetigungen';

/**
 * Administration › Einstellungen › Bestätigungen (#780): festhalten, was Schule und Schulpflege bestätigt haben. Funktion, Datum und
 * Grundlage, keine Namen der bestätigenden Personen.
 */
export default function SchoolApprovals({
    approvals,
    max_reference: maxReference,
    today,
}: {
    approvals: Approval[];
    max_reference: number;
    today: string;
}) {
    const [recording, setRecording] = useState<Approval | null>(null);
    const [withdrawing, setWithdrawing] = useState<Approval | null>(null);
    const [refused, setRefused] = useState<string | null>(null);

    return (
        <AdministrationLayout>
            <Head title="Administration – Bestätigungen" />
            <PageBand title="Bestätigungen">
                Hier hält die Administration fest, was Schule und Schulpflege
                bestätigt haben. Tragen Sie nur ein, was Ihnen schriftlich
                vorliegt.
            </PageBand>
            <SettingsTabs />
            {refused !== null ? (
                <Alert variant="destructive" announce>
                    {refused}
                </Alert>
            ) : null}
            {approvals.map((row, index) => (
                <PageSection
                    key={row.subject}
                    id={row.subject}
                    number={index + 1}
                    title={row.label}
                    columns={1}
                >
                    <div className="flex flex-col items-start gap-3 text-sm">
                        <Badge variant={STATES[row.state].variant}>
                            {STATES[row.state].label}
                        </Badge>
                        <p>{row.statement}</p>
                        <p className="text-muted-foreground">{row.effect}</p>
                        {row.warning !== null ? (
                            <Alert variant="warning">{row.warning}</Alert>
                        ) : null}
                        {row.template !== null ? (
                            <TextLink
                                href={`/admin/mail/dokumente/${row.template}`}
                            >
                                Wortlaut ansehen
                            </TextLink>
                        ) : null}
                        {row.approval !== null ? (
                            <ApprovalDetails approval={row.approval} />
                        ) : null}
                        {row.earlier.length > 0 ? (
                            <details>
                                <summary className="cursor-pointer">
                                    Frühere Bestätigungen ({row.earlier.length})
                                </summary>
                                <ul className="mt-2 list-disc pl-5 text-muted-foreground">
                                    {row.earlier.map((item) => (
                                        <li key={item.id}>
                                            {`${item.approved_by}, ${formatDate(item.approved_on)}, ${item.reference}, gültig bis ${formatDate(item.withdrawn_on)}`}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        ) : null}
                        {row.open_points > 0 ? (
                            <p>
                                Die Vorlage hat noch offene Punkte. Bestätigen
                                lässt sie sich erst danach.
                            </p>
                        ) : null}
                        {row.incomplete !== null ? (
                            <p>{row.incomplete}</p>
                        ) : null}
                        {row.allowed ? null : (
                            <p>
                                Festhalten und zurückziehen kann das nur ein
                                Konto, das auch Benutzer verwaltet.
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                disabled={
                                    row.open_points > 0 ||
                                    row.incomplete !== null ||
                                    !row.allowed
                                }
                                onClick={() => {
                                    setRefused(null);
                                    setRecording(row);
                                }}
                                aria-label={`Bestätigung ${row.approval === null ? 'festhalten' : 'erneuern'}: ${row.label}`}
                            >
                                {row.approval === null
                                    ? 'Bestätigung festhalten'
                                    : 'Bestätigung erneuern'}
                            </Button>
                            {row.approval !== null ? (
                                <Button
                                    variant="outline"
                                    disabled={!row.allowed}
                                    onClick={() => {
                                        setRefused(null);
                                        setWithdrawing(row);
                                    }}
                                    aria-label={`Bestätigung zurückziehen: ${row.label}`}
                                >
                                    Bestätigung zurückziehen
                                </Button>
                            ) : null}
                        </div>
                    </div>
                </PageSection>
            ))}
            {recording !== null ? (
                <RecordDialog
                    key={recording.subject}
                    row={recording}
                    maxReference={maxReference}
                    today={today}
                    onClose={() => setRecording(null)}
                />
            ) : null}
            <AlertDialog
                open={withdrawing !== null}
                onOpenChange={(open) => (open ? null : setWithdrawing(null))}
                title="Bestätigung zurückziehen?"
                description={`${withdrawing?.label ?? ''}. Der bisherige Eintrag bleibt als Nachweis gespeichert.`}
                confirmLabel="Zurückziehen"
                tone="destructive"
                onConfirm={() => {
                    const row = withdrawing;
                    setWithdrawing(null);
                    if (row !== null) {
                        router.delete(`${BASE}/${row.subject}`, {
                            preserveScroll: true,
                            onError: (errors) =>
                                setRefused(errors.subject ?? null),
                        });
                    }
                }}
            />
        </AdministrationLayout>
    );
}

function ApprovalDetails({
    approval,
}: {
    approval: NonNullable<Approval['approval']>;
}) {
    const rows = [
        ['Bestätigt durch', approval.approved_by],
        ['Bestätigt am', formatDate(approval.approved_on)],
        ['Grundlage', approval.reference],
        ...(approval.scope !== null ? [['Umfang', approval.scope]] : []),
        [
            'Erfasst',
            `${formatDate(approval.recorded_on)}, ${approval.recorded_by ?? 'Konto gelöscht'}`,
        ],
    ];

    return (
        <dl className="grid gap-x-6 gap-y-1 sm:grid-cols-[max-content_1fr]">
            {rows.map(([label, value]) => (
                <div key={label} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd>{value}</dd>
                </div>
            ))}
        </dl>
    );
}

function RecordDialog({
    row,
    maxReference,
    today,
    onClose,
}: {
    row: Approval;
    maxReference: number;
    today: string;
    onClose: () => void;
}) {
    const form = useForm({
        approved_by:
            row.approvers.length === 1 ? (row.approvers[0]?.value ?? '') : '',
        approved_on: '',
        reference: '',
        scope: row.scopes.length > 0 ? '' : null,
        text_hash: row.text_hash,
        statement: false,
    });

    return (
        <EditSheet
            open
            onClose={onClose}
            title={row.label}
            changed={form.isDirty}
            loading={form.processing}
            onSave={() => {
                form.transform(({ scope, ...data }) =>
                    scope === null ? data : { ...data, scope },
                );
                form.put(`${BASE}/${row.subject}`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                });
            }}
        >
            {form.errors.text_hash ? (
                <Alert variant="destructive" announce>
                    {form.errors.text_hash}
                </Alert>
            ) : null}
            <Field
                label="Bestätigt durch"
                error={form.errors.approved_by}
                required
            >
                <NativeSelect
                    value={form.data.approved_by}
                    onChange={(e) =>
                        form.setData('approved_by', e.target.value)
                    }
                >
                    <option value="">Bitte wählen</option>
                    {row.approvers.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {row.scopes.length > 0 ? (
                <Field label="Gilt für" error={form.errors.scope} required>
                    <NativeSelect
                        value={form.data.scope ?? ''}
                        onChange={(e) => form.setData('scope', e.target.value)}
                    >
                        <option value="">Bitte wählen</option>
                        {row.scopes.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            <Field
                label="Bestätigt am"
                error={form.errors.approved_on}
                required
            >
                <Input
                    type="date"
                    max={today}
                    value={form.data.approved_on}
                    onChange={(e) =>
                        form.setData('approved_on', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Grundlage"
                hint="Geschäftsnummer oder Protokoll. Keine Namen von Personen."
                error={form.errors.reference}
                required
            >
                <Input
                    maxLength={maxReference}
                    value={form.data.reference}
                    onChange={(e) => form.setData('reference', e.target.value)}
                />
            </Field>
            <Checkbox
                label={`Das liegt schriftlich vor: ${row.statement}`}
                checked={form.data.statement}
                error={form.errors.statement}
                onChange={(e) => form.setData('statement', e.target.checked)}
            />
        </EditSheet>
    );
}
