import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Field,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { InputWindow } from '@/components/input-window';
import { getJson } from '@/lib/post-json';
import { formatDate } from '@/types/shared';

type RowField = {
    key: string;
    label: string;
    type: string;
    /** Auswahl statt Freitext, z. B. Beziehung */
    options: { value: string; label: string }[] | null;
    required: boolean;
    value: string;
    /** ersetzen, aber nie anzeigen: AHV-Nummer (Auflage 39), Angaben ohne Leserecht (Auflage 1680) */
    hidden: boolean;
    problem: string | null;
};

type RowDetail = {
    fields: RowField[];
    comparison: {
        /** Zeile der Liste; null = schon erfasstes Kind */
        line: number | null;
        fields: {
            key: string;
            label: string;
            file: string | null;
            other: string | null;
            different: boolean;
        }[];
    } | null;
};

/** Angaben einer Zeile, erst beim Öffnen geladen (Auflage 1680); `undefined` lädt noch, `null` nicht erreichbar. */
function useRowDetail(url: string): RowDetail | null | undefined {
    const [detail, setDetail] = useState<RowDetail | null>();
    useEffect(() => {
        let current = true;
        void getJson<RowDetail>(url).then((data) => {
            if (current) {
                setDetail(data);
            }
        });

        return () => {
            current = false;
        };
    }, [url]);

    return detail;
}

const NOT_LOADED =
    'Die Angaben konnten nicht geladen werden. Bitte die Seite neu laden.';

function inputType(field: RowField): string {
    return field.type === 'date' || field.type === 'any_date'
        ? 'date'
        : field.type === 'email'
          ? 'email'
          : 'text';
}

/** Zeile direkt im Import korrigieren (#627). */
export function CorrectRow({
    url,
    line,
    onClose,
}: {
    url: string;
    line: number;
    onClose: () => void;
}) {
    const detail = useRowDetail(url);
    const form = useForm<{ values: Record<string, string> }>({ values: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const fields = detail?.fields ?? [];
    // nur Geändertes senden: Unveränderte Angaben prüft der Server nicht neu
    const changed = Object.fromEntries(
        Object.entries(form.data.values).filter(
            ([key, value]) =>
                value !== fields.find((field) => field.key === key)?.value,
        ),
    );
    const change = (field: RowField, value: string) => {
        form.clearErrors(`values.${field.key}` as never);
        form.setData('values', { ...form.data.values, [field.key]: value });
    };

    return (
        <EditSheet
            open
            onClose={onClose}
            title={`Zeile ${line} korrigieren`}
            description="Die Korrektur gilt für diesen Import. Die ursprüngliche Liste bleibt unverändert."
            changed={Object.keys(changed).length > 0}
            loading={form.processing}
            onSave={() => {
                form.transform(() => ({ values: changed }));
                form.post(url, { preserveScroll: true, onSuccess: onClose });
            }}
        >
            {detail === undefined ? (
                <p role="status">Angaben werden geladen …</p>
            ) : null}
            {detail === null ? (
                <Alert variant="destructive">{NOT_LOADED}</Alert>
            ) : null}
            <SheetError
                errors={errors}
                fields={fields.map((field) => `values.${field.key}`)}
            />
            {fields.map((field) => (
                <Field
                    key={field.key}
                    label={field.label}
                    required={field.required}
                    hint={
                        field.hidden
                            ? 'Wird nicht angezeigt. Zum Ersetzen neu eingeben.'
                            : undefined
                    }
                    error={
                        errors[`values.${field.key}`] ??
                        // der Hinweis der Prüfung, bis das Feld geändert ist
                        (field.key in changed
                            ? undefined
                            : (field.problem ?? undefined))
                    }
                >
                    {field.options ? (
                        <NativeSelect
                            value={form.data.values[field.key] ?? field.value}
                            onChange={(e) => change(field, e.target.value)}
                        >
                            <option value="">Keine Angabe</option>
                            {field.options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    ) : (
                        <Input
                            type={inputType(field)}
                            autoComplete="off"
                            value={form.data.values[field.key] ?? field.value}
                            onChange={(e) => change(field, e.target.value)}
                        />
                    )}
                </Field>
            ))}
        </EditSheet>
    );
}

/** Mögliche Dublette: Zeile der Liste neben dem erfassten Kind bzw. der ersten gleichen Zeile (#627). */
export function CompareRow({
    url,
    decideUrl,
    row,
    line,
    onClose,
}: {
    url: string;
    decideUrl: string;
    row: string;
    line: number;
    onClose: () => void;
}) {
    const detail = useRowDetail(url);
    const [saving, setSaving] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);
    const comparison = detail?.comparison ?? null;
    const inFile = comparison !== null && comparison.line !== null;
    const decide = (resolution: 'skip' | 'include') =>
        router.post(
            decideUrl,
            { row, resolution },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onError: (errors) => setFailed(Object.values(errors)[0]),
                onFinish: () => setSaving(false),
                onSuccess: onClose,
            },
        );
    const show = (key: string, value: string | null) =>
        value === null ? '–' : key === 'born_on' ? formatDate(value) : value;
    const other = inFile ? `Zeile ${comparison?.line}` : 'Schon erfasst';

    return (
        <InputWindow
            open
            onOpenChange={(open) => (open ? undefined : onClose())}
            size="lg"
            title={`Zeile ${line} vergleichen`}
            description={
                comparison === null
                    ? undefined
                    : inFile
                      ? 'Dieses Kind steht mehrmals in der Liste.'
                      : 'Dieses Kind ist schon erfasst. Der Import ergänzt leere Angaben und überschreibt nie.'
            }
            footer={
                comparison === null ? null : inFile ? (
                    <>
                        <Button
                            variant="outline"
                            disabled={saving}
                            onClick={() => decide('include')}
                        >
                            Als eigenes Kind importieren
                        </Button>
                        <Button loading={saving} onClick={() => decide('skip')}>
                            Zeile {line} auslassen
                        </Button>
                    </>
                ) : (
                    <Button loading={saving} onClick={() => decide('skip')}>
                        Bestehende Angaben behalten
                    </Button>
                )
            }
        >
            {detail === undefined ? (
                <p role="status">Angaben werden geladen …</p>
            ) : null}
            {failed !== null ? (
                <Alert variant="destructive" className="mb-4">
                    {failed}
                </Alert>
            ) : null}
            {detail === null || (detail && comparison === null) ? (
                <Alert variant="destructive">{NOT_LOADED}</Alert>
            ) : null}
            {comparison !== null ? (
                <div className="flex flex-col gap-4">
                    <Table scrollLabel="Vergleich">
                        <TableCaption className="sr-only">
                            Vergleich der Zeile {line} mit: {other}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Angabe</TableHead>
                                <TableHead>{other}</TableHead>
                                <TableHead>Zeile {line}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {comparison.fields.map((field) => (
                                <TableRow
                                    key={field.key}
                                    className={
                                        field.different ? 'bg-muted' : undefined
                                    }
                                >
                                    <TableCell>{field.label}</TableCell>
                                    <TableCell>
                                        {show(field.key, field.other)}
                                    </TableCell>
                                    <TableCell>
                                        <span className="flex flex-wrap items-center gap-2">
                                            {show(field.key, field.file)}
                                            {field.different ? (
                                                <Badge variant="warning">
                                                    abweichend
                                                </Badge>
                                            ) : null}
                                        </span>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    {inFile ? null : (
                        <p className="text-sm text-muted-foreground">
                            Stimmt die Angabe der Liste, danach auf der Seite
                            des Kindes anpassen.
                        </p>
                    )}
                </div>
            ) : null}
        </InputWindow>
    );
}
