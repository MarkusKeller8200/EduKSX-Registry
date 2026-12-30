import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Checkbox,
    Badge,
    Button,
    FieldError,
    FileDrop,
} from '@eduksx/ui';
import { Eye } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { PageBand, PageSection } from '@/components/page-layout';
import {
    TransferTables,
    TransferText,
    ViewButton,
    toggled,
} from '@/components/standard-transfer';
import type { TransferSection } from '@/components/standard-transfer';
import { StickyActions } from '@/components/sticky-actions';
import AdministrationLayout from '@/layouts/administration-layout';
import { postJson } from '@/lib/post-json';
import { fetchPdf } from '@/lib/post-pdf';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';

type Status = 'new' | 'changed' | 'unchanged' | 'customized' | 'rejected';

type Entry = {
    id: string;
    section: string;
    group: string;
    label: string;
    status: Status;
    reason: string | null;
    approval: boolean;
    /** Übertrittsformular: wird ein Entwurf */
    draft: boolean;
    stamp: string;
    fields: { label: string; file: string; own: string | null }[];
};

type Preview = { version: string; created_on: string; items: Entry[] };

const STATUS: Record<
    Status,
    {
        label: string;
        variant: 'success' | 'info' | 'outline' | 'warning' | 'destructive';
    }
> = {
    new: { label: 'Neu', variant: 'success' },
    changed: { label: 'Geändert', variant: 'info' },
    unchanged: { label: 'Unverändert', variant: 'outline' },
    customized: { label: 'Angepasst, bleibt', variant: 'warning' },
    rejected: { label: 'Abgelehnt', variant: 'destructive' },
};

const OPEN: Status[] = ['new', 'changed', 'customized'];

const FAILED =
    'Die Datei liess sich nicht prüfen. Bitte versuchen Sie es nochmals.';

/** Titelbild aus der Datei als Adresse im Browser; der Server speichert vor dem Übernehmen nichts. */
function pictureUrl(content: string, id: string): string | null {
    try {
        const data: unknown = JSON.parse(content).items[id].image;
        const bytes = Uint8Array.from(atob(String(data)), (c) =>
            c.charCodeAt(0),
        );

        return URL.createObjectURL(
            // PNG beginnt mit 0x89, sonst JPEG: andere Dateien lehnt der Server ab
            new Blob([bytes], {
                type: bytes[0] === 0x89 ? 'image/png' : 'image/jpeg',
            }),
        );
    } catch {
        return null;
    }
}

/** Administration › Standardwerte › Datei einlesen (#963): zuerst sehen, was sich ändert; Angepasstes bleibt ohne eigene Wahl. */
export default function StandardImport({
    sections,
    max_bytes: maxBytes,
}: {
    sections: TransferSection[];
    max_bytes: number;
}) {
    const { errors } = usePage<SharedProps>().props;
    const [file, setFile] = useState<File | null>(null);
    const [content, setContent] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [chosen, setChosen] = useState<string[]>([]);
    const [viewing, setViewing] = useState<string | null>(null);
    const [picture, setPicture] = useState<string | null>(null);
    /** angesehene Bilder */
    const [seen, setSeen] = useState<string[]>([]);
    const [cleared, setCleared] = useState(false);
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const check = async (text: string) => {
        setBusy(true);
        setError(null);
        setPreview(null);
        setSeen([]);
        setCleared(false);
        const result = await postJson<
            Preview & { errors?: Record<string, string[]> }
        >('/admin/standardwerte/einlesen/pruefen', { content: text }).catch(
            () => null,
        );
        if (result?.ok && result.data !== null) {
            setPreview(result.data);
            setChosen(
                result.data.items
                    // Bilder erst nach dem Ansehen
                    .filter(
                        (item) =>
                            ['new', 'changed'].includes(item.status) &&
                            item.section !== 'images',
                    )
                    .map((item) => item.id),
            );
        } else {
            setError(
                Object.values(result?.data?.errors ?? {})[0]?.[0] ?? FAILED,
            );
        }
        setBusy(false);
    };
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
        const text = await next.text();
        setContent(text);
        await check(text);
    };

    const items = preview?.items ?? [];
    // Einträge, die diese Version keinem Bereich zuordnen kann
    const unknown = items.filter((item) => item.section === '');
    const selected = items.filter((item) => chosen.includes(item.id));
    const overwritten = selected.filter(
        (item) => item.status === 'customized' && !item.draft,
    );
    const pictures = selected.some((item) => item.section === 'images');
    const approvals = selected.filter((item) => item.approval);
    const viewed = items.find((item) => item.id === viewing);
    const view = (item: Entry | null) => {
        if (picture !== null) {
            URL.revokeObjectURL(picture);
        }
        setPicture(
            item?.section === 'images' ? pictureUrl(content, item.id) : null,
        );
        setViewing(item?.id ?? null);
    };
    const take = () =>
        router.post(
            '/admin/standardwerte/einlesen',
            {
                content,
                take: selected.map(({ id, stamp }) => ({ id, stamp })),
                pictures_confirmed: pictures && cleared,
            },
            {
                // danach oben beginnen: Dort steht, was übernommen ist
                preserveScroll: 'errors',
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                // der Stand hat sich geändert: gleich neu prüfen
                onError: () => void check(content),
            },
        );
    const openForm = async (item: Entry) => {
        // sofort öffnen: Nach dem Warten auf den Server gälte das Fenster als unerwünscht
        const target = window.open('', '_blank');
        const pdf = await fetchPdf(
            '/admin/standardwerte/einlesen/vorschau',
            JSON.stringify({ content, item: item.id }),
        );
        if (pdf instanceof Blob && target !== null) {
            const url = URL.createObjectURL(pdf);
            target.location.href = url;
            window.setTimeout(() => URL.revokeObjectURL(url), 60_000);

            return;
        }
        target?.close();
        setError(
            typeof pdf === 'string'
                ? pdf
                : 'Die Vorschau lässt sich nicht öffnen.',
        );
    };

    return (
        <AdministrationLayout>
            <Head title="Standardwerte einlesen" />
            <PageBand
                title="Datei einlesen"
                back={{ href: '/admin/standardwerte', label: 'Standardwerte' }}
            >
                Übernehmen Sie Vorlagen und Vorgaben aus einer anderen
                Installation. Sie sehen zuerst, was sich ändert. Was Ihre Schule
                angepasst hat, bleibt, ausser Sie wählen es einzeln aus.
            </PageBand>
            {Object.keys(errors).length > 0 ? (
                <Alert variant="destructive">{Object.values(errors)[0]}</Alert>
            ) : null}
            <PageSection title="Datei" columns={1}>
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
                    Lesen Sie nur Dateien ein, deren Herkunft Sie kennen. Was
                    Sie übernehmen, gilt als Anpassung Ihrer Schule.
                </p>
            </PageSection>
            {preview !== null ? (
                <p role="status">
                    {items.length === 1
                        ? '1 Eintrag'
                        : `${items.length} Einträge`}
                    {preview.created_on === ''
                        ? ''
                        : `, erstellt am ${formatDate(preview.created_on)}`}
                    {preview.version === ''
                        ? ''
                        : ` mit EduKSX-Registry ${preview.version}`}
                    .
                </p>
            ) : null}
            <TransferTables
                sections={[...sections, { key: '', label: 'Unbekannt' }]}
                items={[
                    ...items.filter((item) => item.section !== ''),
                    ...unknown,
                ]}
                chosen={chosen}
                onChoose={(ids, on) => {
                    setCleared(false);
                    setChosen((before) => toggled(before, ids, on));
                }}
                // Angepasstes überschreiben geht nur einzeln
                single={(item) => item.status === 'customized'}
                selectable={(item) =>
                    OPEN.includes(item.status) &&
                    (item.section !== 'images' || seen.includes(item.id))
                }
                state={(item) => (
                    <span className="flex flex-col items-start gap-1">
                        <Badge
                            variant={
                                item.status === 'customized' &&
                                chosen.includes(item.id)
                                    ? 'destructive'
                                    : STATUS[item.status].variant
                            }
                        >
                            {item.status === 'customized' &&
                            chosen.includes(item.id)
                                ? item.draft
                                    ? 'Neuer Entwurf'
                                    : 'Wird überschrieben'
                                : item.draft && item.status === 'changed'
                                  ? 'Neuer Entwurf'
                                  : STATUS[item.status].label}
                        </Badge>
                        {item.reason === null ? null : (
                            <span className="text-sm">{item.reason}</span>
                        )}
                        {item.draft && OPEN.includes(item.status) ? (
                            <span className="text-sm">
                                gilt erst nach der Freigabe
                            </span>
                        ) : null}
                    </span>
                )}
                action={(item) =>
                    item.status === 'rejected' ? null : item.draft ? (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => void openForm(item)}
                        >
                            <Eye className="size-4" aria-hidden />
                            Vorschau
                            <span className="sr-only">
                                : {item.label} (PDF, neues Fenster)
                            </span>
                        </Button>
                    ) : (
                        <ViewButton
                            label={item.label}
                            onClick={() => view(item)}
                        />
                    )
                }
            />
            {selected.length > 0 ? (
                <StickyActions className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-md">
                    {approvals.length > 0 ? (
                        <Alert variant="warning">
                            {approvals
                                .map((item) => `«${item.label}»`)
                                .join(' und ')}{' '}
                            {approvals.length > 1 ? 'tragen' : 'trägt'} danach
                            den Vermerk «ENTWURF», bis die Schule den Wortlaut
                            unter «Bestätigungen» neu bestätigt.
                        </Alert>
                    ) : null}
                    {pictures ? (
                        <>
                            <Alert variant="info">
                                Auf Seiten der Klassenlehrpersonen und Eltern
                                ist ein Bild ohne Anmeldung abrufbar.
                            </Alert>
                            <Checkbox
                                label="Auf den gewählten Bildern ist keine Person erkennbar, und unsere Schule darf sie verwenden."
                                checked={cleared}
                                onChange={(e) => setCleared(e.target.checked)}
                            />
                        </>
                    ) : null}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <span role="status" className="font-medium">
                            {selected.length === 1
                                ? '1 Eintrag gewählt'
                                : `${selected.length} Einträge gewählt`}
                            {overwritten.length > 0
                                ? `, davon ${overwritten.length} angepasst`
                                : ''}
                        </span>
                        <Button
                            loading={busy}
                            disabled={pictures && !cleared}
                            onClick={
                                overwritten.length > 0
                                    ? () => setAsking(true)
                                    : take
                            }
                        >
                            Übernehmen
                        </Button>
                    </div>
                </StickyActions>
            ) : null}
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title={
                    overwritten.length === 1
                        ? `Eigene Fassung von «${overwritten[0].label}» überschreiben?`
                        : `${overwritten.length} eigene Fassungen überschreiben?`
                }
                description="Danach gilt der Inhalt der Datei. Zu Mailvorlagen, Signatur, Briefpapier, Ferien sowie Ländern und Sprachen gibt es keine früheren Fassungen; eigene Einträge, die in der Datei fehlen, gehen verloren."
                confirmLabel="Überschreiben"
                tone="destructive"
                onConfirm={() => {
                    setAsking(false);
                    take();
                }}
            />
            <InputWindow
                open={viewed !== undefined}
                onOpenChange={(open) => (open ? undefined : view(null))}
                title={viewed?.label ?? ''}
                footer={
                    <Button variant="outline" onClick={() => view(null)}>
                        Schliessen
                    </Button>
                }
            >
                <div className="flex flex-col gap-4">
                    {picture !== null ? (
                        <img
                            src={picture}
                            alt="Bild aus der Datei"
                            className="w-full rounded-lg border border-border"
                            onLoad={() =>
                                viewed === undefined
                                    ? undefined
                                    : setSeen((before) => [
                                          ...before,
                                          viewed.id,
                                      ])
                            }
                        />
                    ) : null}
                    {viewed?.fields.map((field) => (
                        <div key={field.label} className="grid gap-3">
                            <TransferText
                                title={field.label}
                                value={field.file}
                                badge="aus der Datei"
                            />
                            {viewed.section === 'images' ? null : field.own ===
                                  null || field.own === field.file ? (
                                <p className="text-sm text-muted-foreground">
                                    {field.own === null
                                        ? 'Gibt es an Ihrer Schule noch nicht.'
                                        : 'Gleich wie an Ihrer Schule.'}
                                </p>
                            ) : (
                                <TransferText
                                    title={field.label}
                                    value={field.own}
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
