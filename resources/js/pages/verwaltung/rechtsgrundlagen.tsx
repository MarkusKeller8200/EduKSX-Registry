import { Head, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Card,
    TableCell,
    TableRow,
    ValueBadge,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import {
    CalendarClock,
    CircleCheck,
    Copy,
    History,
    Pencil,
    Plus,
    Undo2,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import {
    LEGAL_URL,
    LegalReleaseWindow,
    LegalText,
    LegalTextWindow,
    LegalVersionWindow,
} from '@/components/legal-basis-windows';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import AdminLayout from '@/layouts/admin-layout';
import type {
    Edition,
    LegalContent,
    LegalRelease,
    LegalVersion,
} from '@/types/legal-bases';
import { formatDate } from '@/types/shared';

type Props = {
    round: {
        id: string;
        name: string;
        school_year: string;
        writable: boolean;
        legacy: boolean;
    } | null;
    rounds: { id: string; school_year: string }[];
    bundled: Edition & { current: boolean };
    releases: LegalRelease[];
    editions: Edition[];
    own: (Omit<LegalVersion, 'source' | 'key' | 'lock_version'> & {
        id: string;
        lock_version: number;
    })[];
    news: number | null;
    own_forms: string[];
    today: string;
    can_edit: boolean;
    can_release: boolean;
};

type Shown = { title: string; checked_on: string; content: LegalContent };
type Row = {
    id: string;
    label: string;
    note: string;
    badge: ReactNode;
    shown: Shown;
    actions: ReactNode;
};

const SOURCE = { eduksx: 'Von EduKSX', own: 'Eigene Fassung' };

const previewUrl = (source: string, key: string) =>
    `${LEGAL_URL}/vorschau/${source}/${key}/zuteilungsentscheid-1.pdf`;

/**
 * Übertritt › Rechtsgrundlagen (#832, U156): welcher Rechtsstand auf den Zuteilungsentscheiden einer Einschulung steht, was geplant
 * ist und was früher galt. Neue Fassungen gelten erst nach der Freigabe je Einschulung.
 */
export default function LegalBases({
    round,
    rounds,
    bundled,
    releases,
    editions,
    own,
    news,
    own_forms: ownForms,
    today,
    can_edit: canEdit,
    can_release: canRelease,
}: Props) {
    const classic = useStil() === 'klassisch';
    const [text, setText] = useState<Shown | null>(null);
    const [releasing, setReleasing] = useState<LegalVersion | null>(null);
    const [editing, setEditing] = useState<{
        version: LegalVersion | null;
        from: LegalVersion | null;
    } | null>(null);
    const [cancelling, setCancelling] = useState<LegalRelease | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    const current = releases.find((r) => r.state === 'current') ?? null;
    const shown = current ?? bundled;
    const versions: LegalVersion[] = [
        ...editions.map(({ number, ...edition }) => ({
            ...edition,
            source: 'eduksx' as const,
            key: String(number),
            lock_version: null,
        })),
        ...own.map(({ id, ...basis }) => ({
            ...basis,
            source: 'own' as const,
            key: id,
        })),
    ];

    const history: Row[] = releases
        .filter((r) => r.state !== 'current')
        .map((r) => ({
            id: r.id,
            label: r.label,
            note: `${r.state === 'planned' ? 'Gilt ab' : 'Galt ab'} ${formatDate(r.valid_from)}, freigegeben am ${formatDate(r.released_at)}${r.released_by ? ` von ${r.released_by}` : ''}`,
            badge:
                r.state === 'planned' ? (
                    <ValueBadge color="amber" className="gap-1.5">
                        <CalendarClock className="size-3.5" aria-hidden />
                        Geplant
                    </ValueBadge>
                ) : (
                    <ValueBadge color="slate" className="gap-1.5">
                        <History className="size-3.5" aria-hidden />
                        Früher
                    </ValueBadge>
                ),
            shown: { ...r, title: r.label },
            actions: (
                <>
                    <PdfPreviewLink
                        href={previewUrl('release', r.id)}
                        subject={r.label}
                    />
                    {r.cancellable && canRelease && round?.writable ? (
                        <Button
                            variant="outline"
                            onClick={() => setCancelling(r)}
                        >
                            <Undo2 className="size-4" aria-hidden />
                            Zurücknehmen
                            <span className="sr-only">: {r.label}</span>
                        </Button>
                    ) : null}
                </>
            ),
        }));
    const choices: Row[] = versions.map((v) => ({
        id: `${v.source}-${v.key}`,
        label: v.label,
        note: `Fachlich geprüft am ${formatDate(v.checked_on)}`,
        badge: (
            <span className="flex flex-wrap gap-1.5">
                <ValueBadge color={v.source === 'own' ? 'emerald' : 'slate'}>
                    {SOURCE[v.source]}
                </ValueBadge>
                {v.source === 'eduksx' && Number(v.key) === news ? (
                    <ValueBadge color="amber">Neu</ValueBadge>
                ) : null}
            </span>
        ),
        shown: { ...v, title: v.label },
        actions: (
            <>
                {canRelease && round?.writable ? (
                    <Button onClick={() => setReleasing(v)}>
                        <CircleCheck className="size-4" aria-hidden />
                        Freigeben
                        <span className="sr-only">: {v.label}</span>
                    </Button>
                ) : null}
                <PdfPreviewLink
                    href={previewUrl(v.source, v.key)}
                    subject={v.label}
                />
                {canEdit ? (
                    <Button
                        variant="outline"
                        onClick={() =>
                            setEditing(
                                v.source === 'own'
                                    ? { version: v, from: null }
                                    : { version: null, from: v },
                            )
                        }
                    >
                        {v.source === 'own' ? (
                            <Pencil className="size-4" aria-hidden />
                        ) : (
                            <Copy className="size-4" aria-hidden />
                        )}
                        {v.source === 'own' ? 'Bearbeiten' : 'Kopieren'}
                        <span className="sr-only">: {v.label}</span>
                    </Button>
                ) : null}
            </>
        ),
    }));
    const create = canEdit ? (
        <Button
            variant="outline"
            onClick={() => setEditing({ version: null, from: null })}
        >
            <Plus className="size-4" aria-hidden />
            Eigene Fassung
        </Button>
    ) : null;

    return (
        <AdminLayout>
            <Head title="Rechtsgrundlagen" />
            <PictureHero
                {...(round === null
                    ? {}
                    : { eyebrow: `Einschulung ${round.school_year}` })}
                title="Rechtsgrundlagen"
                page="legal_bases"
                tools={
                    round === null ? undefined : (
                        <RoundPicker
                            rounds={rounds}
                            current={round.id}
                            href={(id) => `${LEGAL_URL}?einschulung=${id}`}
                        />
                    )
                }
            />
            {failed ? (
                <Alert variant="destructive" announce>
                    {failed}
                </Alert>
            ) : null}
            {round === null ? (
                <Alert variant="info">
                    Es gibt noch keine Einschulung. Fassungen lassen sich schon
                    vorbereiten und danach freigeben.
                </Alert>
            ) : round.legacy ? (
                <Alert variant="info">
                    Diese Einschulung verwendet das frühere Formular. Es führt
                    keine Rechtsgrundlagen.
                </Alert>
            ) : null}
            {news !== null && round?.writable ? (
                <Alert variant="info" title="Neue Fassung von EduKSX">
                    {`Sie gilt erst, wenn Ihre Schule sie für ${round.school_year} freigibt.`}
                </Alert>
            ) : null}
            {ownForms.length > 0 ? (
                <Alert variant="warning" title="Eigene Formulare">
                    {`${ownForms.join(' und ')}: Ihre Schule verwendet ein eigenes PDF. Den Rechtstext darauf ändert diese Seite nicht. Laden Sie bei einem neuen Stand das Formular neu hoch.`}
                </Alert>
            ) : null}

            {round !== null && !round.legacy ? (
                <Card className="flex flex-col gap-4 p-5!">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 flex-col items-start gap-1.5">
                            <ValueBadge color="emerald" className="gap-1.5">
                                <CircleCheck className="size-3.5" aria-hidden />
                                Gilt jetzt
                            </ValueBadge>
                            <h2 className="text-xl font-semibold wrap-anywhere">
                                {shown.label}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {`Fachlich geprüft am ${formatDate(shown.checked_on)}`}
                                {current
                                    ? `, gilt seit ${formatDate(current.valid_from)}${current.released_by ? `, freigegeben von ${current.released_by}` : ''}`
                                    : ', Stand des mitgelieferten Formulars'}
                            </p>
                        </div>
                        <ButtonRow className="sm:w-fit">
                            <PdfPreviewLink
                                href={
                                    current
                                        ? previewUrl('release', current.id)
                                        : previewUrl(
                                              'eduksx',
                                              String(bundled.number),
                                          )
                                }
                                subject={shown.label}
                            />
                            {current?.cancellable &&
                            canRelease &&
                            round.writable ? (
                                <Button
                                    variant="outline"
                                    onClick={() => setCancelling(current)}
                                >
                                    <Undo2 className="size-4" aria-hidden />
                                    Zurücknehmen
                                </Button>
                            ) : null}
                        </ButtonRow>
                    </div>
                    <LegalText content={shown.content} />
                </Card>
            ) : null}

            {history.length > 0 ? (
                <Rows
                    title="Geplant und früher"
                    rows={history}
                    columns={2}
                    classic={classic}
                    onText={setText}
                />
            ) : null}
            <Rows
                title="Fassungen zur Auswahl"
                rows={choices}
                columns={3}
                classic={classic}
                actions={create}
                onText={setText}
            />

            {text ? (
                <LegalTextWindow
                    title={text.title}
                    checkedOn={text.checked_on}
                    content={text.content}
                    onClose={() => setText(null)}
                />
            ) : null}
            {releasing && round ? (
                <LegalReleaseWindow
                    round={round}
                    version={releasing}
                    today={today}
                    onClose={() => setReleasing(null)}
                />
            ) : null}
            {editing ? (
                <LegalVersionWindow
                    {...editing}
                    today={today}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            <AlertDialog
                open={cancelling !== null}
                onOpenChange={(open) => (open ? null : setCancelling(null))}
                title="Freigabe zurücknehmen?"
                description={`«${cancelling?.label ?? ''}» gilt dann nicht ab ${formatDate(cancelling?.valid_from)}. Es gilt die Fassung davor.`}
                confirmLabel="Zurücknehmen"
                onConfirm={() => {
                    if (cancelling) {
                        router.delete(
                            `${LEGAL_URL}/freigaben/${cancelling.id}`,
                            {
                                preserveScroll: true,
                                onStart: () => setFailed(null),
                                onError: (errors) =>
                                    setFailed(Object.values(errors)[0] ?? null),
                            },
                        );
                    }
                    setCancelling(null);
                }}
            />
        </AdminLayout>
    );
}

/** Liste der Fassungen: Tabelle im Stil «Klassisch», sonst Zeilen in einer Karte. Der Name öffnet den Wortlaut. */
function Rows({
    title,
    rows,
    columns,
    classic,
    actions,
    onText,
}: {
    title: string;
    rows: Row[];
    columns: 2 | 3;
    classic: boolean;
    actions?: ReactNode;
    onText: (shown: Shown) => void;
}) {
    const name = (row: Row) => (
        <>
            <button
                type="button"
                className="min-h-6 text-left font-medium underline underline-offset-4"
                onClick={() => onText(row.shown)}
            >
                {row.label}
                <span className="sr-only">: Wortlaut anzeigen</span>
            </button>
            <span className="block text-sm text-muted-foreground">
                {row.note}
            </span>
        </>
    );

    return classic ? (
        <ClassicTable
            title={title}
            actions={actions}
            empty="Keine Fassungen."
            columns={[
                { label: 'Fassung' },
                { label: 'Status', width: 'w-44' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[3] },
            ]}
        >
            {rows.map((row) => (
                <TableRow key={row.id}>
                    <TableCell>{name(row)}</TableCell>
                    <TableCell>{row.badge}</TableCell>
                    <TableCell>
                        <ButtonRow stack={false} className={BUTTON_COLUMNS[3]}>
                            {row.actions}
                        </ButtonRow>
                    </TableCell>
                </TableRow>
            ))}
        </ClassicTable>
    ) : (
        <Card className="flex flex-col gap-0! p-0!">
            <div className="flex min-h-16 flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3">
                <h2 className="text-lg font-semibold">{title}</h2>
                {actions}
            </div>
            <ul className="divide-y divide-border">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4"
                    >
                        <div className="min-w-60 flex-1">{name(row)}</div>
                        <div className="w-40">{row.badge}</div>
                        <ButtonRow
                            stack={false}
                            className={BUTTON_COLUMNS[columns]}
                        >
                            {row.actions}
                        </ButtonRow>
                    </li>
                ))}
            </ul>
        </Card>
    );
}
