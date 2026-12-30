import { Head, router, usePage } from '@inertiajs/react';
import { Alert, Badge, Button, FieldError, FileDrop } from '@eduksx/ui';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { PageBand, PageSection } from '@/components/page-layout';
import {
    TransferTables,
    TransferText,
    ViewButton,
} from '@/components/standard-transfer';
import type { TransferSection } from '@/components/standard-transfer';
import { StickyActions } from '@/components/sticky-actions';
import AdministrationLayout from '@/layouts/administration-layout';
import { postJson } from '@/lib/post-json';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';

type Status =
    | 'follows'
    | 'customized'
    | 'held'
    | 'form'
    | 'same'
    | 'locked'
    | 'removed';

type Entry = {
    id: string;
    section: string;
    group: string;
    label: string;
    status: Status;
    fields: { label: string; file: string; own: string | null }[];
};

type Preview = {
    version: string;
    created_on: string;
    release: string;
    items: Entry[];
};

const STATUS: Record<
    Status,
    {
        label: string;
        variant: 'success' | 'info' | 'outline' | 'warning';
        hint?: string;
    }
> = {
    follows: { label: 'Gilt sofort', variant: 'success' },
    customized: {
        label: 'Angepasst, bleibt',
        variant: 'warning',
        hint: 'Den neuen Standard finden Sie danach unter «Vergleichen».',
    },
    held: {
        label: 'Erst nach Übernahme',
        variant: 'info',
        hint: 'Der bisherige Text gilt, bis Sie den neuen unter «Vergleichen» übernehmen.',
    },
    form: {
        label: 'Erst nach Übernahme',
        variant: 'info',
        hint: 'Der Hinweis erscheint unter «Übertritt › Übertrittsformulare».',
    },
    same: { label: 'Unverändert', variant: 'outline' },
    locked: { label: 'Vom Server vorgegeben', variant: 'outline' },
    removed: {
        label: 'Zurück zum mitgelieferten Standard',
        variant: 'warning',
        hint: 'Steht nur in der bisherigen Eildatei.',
    },
};

const FAILED =
    'Die Datei liess sich nicht prüfen. Bitte versuchen Sie es nochmals.';

/** Administration › Standardwerte › Eildatei (#969): signierter neuer Standard von EduKSX zwischen zwei Updates. */
export default function StandardPackage({
    sections,
    max_bytes: maxBytes,
    shipped,
    current,
    ready,
}: {
    sections: TransferSection[];
    max_bytes: number;
    /** Fassung des mitgelieferten Standards */
    shipped: string;
    current: { version: string; imported_at: string; count: number } | null;
    ready: boolean;
}) {
    const { errors } = usePage<SharedProps>().props;
    const [file, setFile] = useState<File | null>(null);
    const [content, setContent] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [viewing, setViewing] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const pick = async (next: File | undefined) => {
        setPreview(null);
        setError(null);
        setFile(next ?? null);
        if (next === undefined) {
            return;
        }
        if (next.size > maxBytes) {
            setError(`Die Datei ist grösser als ${maxBytes / 1024 / 1024} MB.`);

            return;
        }
        setBusy(true);
        const text = await next.text();
        setContent(text);
        const result = await postJson<
            Preview & { errors?: Record<string, string[]> }
        >('/admin/standardwerte/eildatei/pruefen', { content: text }).catch(
            () => null,
        );
        if (result?.ok && result.data !== null) {
            setPreview(result.data);
        } else {
            setError(
                Object.values(result?.data?.errors ?? {})[0]?.[0] ?? FAILED,
            );
        }
        setBusy(false);
    };
    const store = () =>
        router.post(
            '/admin/standardwerte/eildatei',
            { content },
            {
                preserveScroll: 'errors',
                preserveState: 'errors',
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    const items = preview?.items ?? [];
    const viewed = items.find((item) => item.id === viewing);

    return (
        <AdministrationLayout>
            <Head title="Eildatei von EduKSX" />
            <PageBand
                title="Eildatei von EduKSX"
                back={{ href: '/admin/standardwerte', label: 'Standardwerte' }}
                badges={
                    <Badge variant={current === null ? 'outline' : 'info'}>
                        {current === null
                            ? 'Mitgelieferter Standard gilt'
                            : `Eildatei ${current.version}`}
                    </Badge>
                }
            >
                Mit einer Eildatei liefert EduKSX eine dringende Korrektur vor
                dem nächsten Update. Was Ihre Schule angepasst hat, bleibt. Das
                nächste Update löst die Datei von selbst ab.
            </PageBand>
            {Object.keys(errors).length > 0 ? (
                <Alert variant="destructive">{Object.values(errors)[0]}</Alert>
            ) : null}
            <PageSection title="Datei" columns={1}>
                <p className="text-sm text-muted-foreground">
                    Mitgelieferter Standard: {shipped}.
                    {current === null
                        ? ''
                        : ` Eingespielt am ${formatDate(current.imported_at)}: Eildatei ${current.version} mit ${current.count === 1 ? '1 Eintrag' : `${current.count} Einträgen`}.`}
                </p>
                {ready ? (
                    <>
                        <FileDrop
                            label="Datei hierher ziehen oder auswählen"
                            accept="application/json,.json"
                            typeLabel="JSON"
                            maxSize={maxBytes}
                            files={file === null ? [] : [file]}
                            onFilesChange={(files) => void pick(files.at(-1))}
                            disabled={busy}
                        />
                        {error !== null ? (
                            <div role="alert">
                                <FieldError>{error}</FieldError>
                            </div>
                        ) : null}
                        <p className="text-sm text-muted-foreground">
                            Registry nimmt nur Dateien an, die EduKSX signiert
                            hat.
                        </p>
                    </>
                ) : (
                    <Alert variant="info">
                        In dieser Version ist noch kein Schlüssel von EduKSX
                        hinterlegt. Eildateien lassen sich erst nach einem
                        späteren Update einspielen.
                    </Alert>
                )}
            </PageSection>
            {preview !== null ? (
                <p role="status">
                    Signatur gültig. Fassung {preview.version}, erstellt am{' '}
                    {formatDate(preview.created_on)}.
                </p>
            ) : null}
            <TransferTables
                sections={sections}
                items={items}
                state={(item) => (
                    <span className="flex flex-col items-start gap-1">
                        <Badge variant={STATUS[item.status].variant}>
                            {STATUS[item.status].label}
                        </Badge>
                        {STATUS[item.status].hint === undefined ? null : (
                            <span className="text-sm">
                                {STATUS[item.status].hint}
                            </span>
                        )}
                    </span>
                )}
                action={(item) =>
                    item.fields.length === 0 ? null : (
                        <ViewButton
                            label={item.label}
                            onClick={() => setViewing(item.id)}
                        />
                    )
                }
            />
            {preview !== null ? (
                <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-md">
                    <span className="font-medium">
                        {items.length === 1
                            ? '1 Eintrag'
                            : `${items.length} Einträge`}
                    </span>
                    <Button loading={busy} onClick={store}>
                        Einspielen
                    </Button>
                </StickyActions>
            ) : null}
            <InputWindow
                open={viewed !== undefined}
                onOpenChange={(open) => (open ? undefined : setViewing(null))}
                title={viewed?.label ?? ''}
                footer={
                    <Button variant="outline" onClick={() => setViewing(null)}>
                        Schliessen
                    </Button>
                }
            >
                <div className="flex flex-col gap-4">
                    {viewed?.fields.map((field) => (
                        <div key={field.label} className="grid gap-3">
                            <TransferText
                                title={field.label}
                                value={field.file}
                                badge="neuer Standard"
                            />
                            {field.own === field.file ? (
                                <p className="text-sm text-muted-foreground">
                                    Gleich wie an Ihrer Schule.
                                </p>
                            ) : (
                                <TransferText
                                    title={field.label}
                                    value={field.own ?? ''}
                                    badge="gilt jetzt"
                                />
                            )}
                        </div>
                    ))}
                </div>
            </InputWindow>
        </AdministrationLayout>
    );
}
