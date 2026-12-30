import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Card,
    Checkbox,
    Dialog,
    Switch,
    TableCell,
    TableRow,
    ToggleGroup,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { ArrowLeft, CircleCheck, Eye, Upload } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { FieldLayer } from '@/components/form-field-layer';
import type { Mark } from '@/components/form-field-layer';
import { FormPaper, usePdf } from '@/components/form-paper';
import {
    FormStatus,
    type FormVersion,
    isStandard,
    previewUrl,
    versionName,
} from '@/components/form-parts';
import { FieldList, OpenFields, SelectedField } from '@/components/form-side';
import { FormUpload } from '@/components/form-upload';
import type { SeenDraft } from '@/components/form-upload';
import { PageSection } from '@/components/page-layout';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { PictureHero } from '@/components/picture-hero';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import AdminLayout from '@/layouts/admin-layout';
import { isCovered } from '@/lib/form-pdf';
import { collisions, openEntries, samePlacement } from '@/lib/form-placement';
import type { Entry, Kind, Placement, Spot } from '@/lib/form-placement';
import { fetchPdf } from '@/lib/post-pdf';
import { formatDate } from '@/types/shared';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

type Props = {
    school_year: string | null;
    form: { slug: string; title: string; text: string };
    entries: Entry[];
    /** Unterschriftsfelder: Schlüssel → Bezeichnung */
    signatures: Record<string, string>;
    placement: Placement;
    standard: Placement;
    code_size: { w: number; h: number };
    minimum: Record<Kind | 'signature', readonly number[]>;
    current: FormVersion | null;
    /** neue Ausgabe des Standards, über die die Schule noch nicht entschieden hat */
    news: number | null;
    draft: {
        id: string;
        lock: number;
        own: boolean;
        updated_at: string;
    } | null;
    /** Fassung des gezeigten Hintergrunds oder «standard» */
    background: string;
    versions: (FormVersion & {
        current: boolean;
        locked: boolean;
        /** unterschriebene Blätter im Original (#833) */
        stored: number;
    })[];
    can_edit: boolean;
    /** Zuteilungsentscheid: darf nicht auf die Fördermassnahmen hinweisen */
    decision: boolean;
    max_bytes: number;
};

/**
 * Ein Übertrittsformular (#933, U146): Felder platzieren, ausgefülltes Beispiel ansehen, neue Datei hochladen, freigeben, frühere
 * Fassungen. Nach Hochladen, Verwerfen und Freigeben beginnt der Editor neu; bei einem Fehler, etwa weil jemand anderes gespeichert
 * hat, bleiben die Eingaben stehen.
 */
export default function FormEditor(props: Props) {
    const { errors } = usePage().props;
    const [uploads, setUploads] = useState(0);
    const next = `${props.form.slug}-${props.current?.id}-${uploads}`;
    const [key, setKey] = useState(next);
    if (key !== next && Object.keys(errors).length === 0) {
        setKey(next);
    }

    return (
        <Editor
            key={key}
            {...props}
            onReplaced={() => setUploads((count) => count + 1)}
        />
    );
}

function Editor({
    school_year: schoolYear,
    form,
    entries,
    signatures,
    placement: saved,
    standard,
    code_size: codeSize,
    minimum,
    current,
    news,
    draft,
    background,
    versions,
    can_edit: canEdit,
    decision,
    max_bytes: maxBytes,
    onReplaced,
}: Props & { onReplaced: () => void }) {
    const classic = useStil() === 'klassisch';
    const base = `/verwaltung/formulare/${form.slug}`;
    const [placement, setPlacement] = useState(saved);
    // Stand, auf dem die Eingaben beruhen: Ein fremdes Speichern dazwischen darf nicht überschrieben werden
    // Die ID gehört dazu: Ein neu hochgeladener Entwurf beginnt wieder bei 0 (#940)
    const [seen, setSeen] = useState(seenDraft(draft));
    const [basis] = useState(current?.id ?? null);
    const [side, setSide] = useState(1);
    const [selected, setSelected] = useState<string | null>(null);
    const [example, setExample] = useState(!canEdit);
    const [open, setOpen] = useState<'upload' | 'release' | 'discard' | null>(
        null,
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [covered, setCovered] = useState<Record<number, HTMLCanvasElement>>(
        {},
    );
    const dirty = !samePlacement(placement, saved);
    const guard = useLeaveGuard(
        dirty,
        'Die geänderten Felder sind noch nicht gespeichert.',
    );

    const missing = openEntries(entries, placement);
    const omitted = entries.filter(({ id }) => placement.omitted.includes(id));
    const problems = collisions(entries, signatures, placement, codeSize);
    const code = placement.code[side];
    const sheet = covered[side];
    const codeCovered =
        sheet !== undefined && isCovered(sheet, { ...code, ...codeSize });

    const body = JSON.stringify({ layout: placement });
    const backgroundPdf = usePdf(`${base}/hintergrund/${background}.pdf`);

    const fieldMarks = entries
        .filter(({ id }) => placement.fields[id]?.page === side)
        .map((entry) => ({
            entry,
            mark: {
                id: entry.id,
                label: entry.label,
                kind: entry.kind === 'box' ? 'box' : 'field',
                spot: placement.fields[entry.id],
                min: minimum[entry.kind],
                resize: true,
            } satisfies Mark,
        }));
    const signatureMarks: Mark[] = Object.entries(placement.signatures)
        .filter(([, spot]) => spot.page === side)
        .map(([key, spot]) => ({
            id: `signature:${key}`,
            label: `Unterschrift: ${signatures[key]}`,
            kind: 'signature',
            spot,
            min: minimum.signature,
            resize: true,
        }));
    const codeMark: Mark = {
        id: 'code',
        label: 'Dokumentcode',
        kind: 'code',
        spot: { page: side, ...code, ...codeSize },
        min: [codeSize.w, codeSize.h],
        resize: false,
    };
    const marks = [
        ...fieldMarks.map(({ mark }) => mark),
        ...signatureMarks,
        codeMark,
    ];
    const mark = marks.find(({ id }) => id === selected) ?? null;
    const entry = entries.find(({ id }) => id === selected);
    const groups = [
        ...[...new Set(entries.map(({ group }) => group))].map((name) => ({
            name,
            marks: fieldMarks
                .filter((item) => item.entry.group === name)
                .map((item) => item.mark),
        })),
        {
            name: 'Unterschriften und Code',
            marks: [...signatureMarks, codeMark],
        },
    ].filter((group) => group.marks.length > 0);

    const change = (id: string, spot: Spot) => {
        setPlacement((now) =>
            id === 'code'
                ? {
                      ...now,
                      code: {
                          ...now.code,
                          [spot.page]: { x: spot.x, y: spot.y },
                      },
                  }
                : id.startsWith('signature:')
                  ? {
                        ...now,
                        signatures: { ...now.signatures, [id.slice(10)]: spot },
                    }
                  : { ...now, fields: { ...now.fields, [id]: spot } },
        );
        // auf die andere Seite verschoben: mitgehen
        setSide(spot.page);
    };
    const place = (target: Entry) => {
        // steht die gleiche Angabe schon auf dieser Seite, gehört das Feld auf seine bisherige
        const taken = fieldMarks.some((item) => item.entry.key === target.key);
        const page = taken ? standard.fields[target.id].page : side;
        setPlacement((now) => ({
            ...now,
            omitted: now.omitted.filter((id) => id !== target.id),
            fields: {
                ...now.fields,
                [target.id]: {
                    ...standard.fields[target.id],
                    page,
                },
            },
        }));
        setSide(page);
        setExample(false);
        setSelected(target.id);
    };
    const omit = (id: string) => {
        setPlacement((now) => {
            const { [id]: _, ...fields } = now.fields;

            return { ...now, fields, omitted: [...now.omitted, id] };
        });
        setSelected(null);
    };
    const visit = {
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setError(null);
        },
        onFinish: () => setBusy(false),
        onError: (errors: Record<string, string>) =>
            setError(
                Object.values(errors)[0] ??
                    'Das hat nicht geklappt. Versuchen Sie es noch einmal.',
            ),
    };
    const save = () =>
        router.put(
            `${base}/entwurf`,
            { layout: placement, ...seen, basis },
            {
                ...visit,
                onSuccess: (page) => {
                    const { placement: stored, draft: now } =
                        page.props as unknown as Props;
                    // was während des Speicherns verschoben wurde, bleibt
                    setPlacement((shown) =>
                        shown === placement ? stored : shown,
                    );
                    setSeen(seenDraft(now));
                },
            },
        );
    const preview = async () => {
        // sofort öffnen: Nach dem Warten auf den Server gälte das Fenster als unerwünscht
        const target = window.open('', '_blank');
        const pdf = await fetchPdf(`${base}/vorschau`, body);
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

    const blocked =
        draft === null
            ? 'zuerst eine Datei hochladen oder ein Feld verschieben.'
            : dirty
              ? 'den Entwurf speichern.'
              : missing.length > 0
                ? 'die fehlenden Felder zuordnen.'
                : problems.length > 0
                  ? 'die Überdeckungen beheben.'
                  : null;

    const actions = canEdit ? (
        <>
            <Button variant="outline" onClick={() => setOpen('upload')}>
                <Upload className="size-4" aria-hidden />
                Neue Datei hochladen
            </Button>
            <Button variant="outline" onClick={() => void preview()}>
                <Eye className="size-4" aria-hidden />
                Vorschau
            </Button>
            <SaveButton
                variant="outline"
                changed={dirty}
                loading={busy && open === null}
                onClick={save}
            >
                Entwurf speichern
            </SaveButton>
            <Button
                onClick={() => setOpen('release')}
                disabled={blocked !== null}
            >
                <CircleCheck className="size-4" aria-hidden />
                Freigeben
            </Button>
        </>
    ) : (
        <PdfPreviewLink
            href={previewUrl(form.slug, 'aktuell')}
            subject={form.title}
        />
    );

    const hints = (
        <>
            {error !== null && open !== 'release' ? (
                <Alert variant="destructive">{error}</Alert>
            ) : null}
            {news !== null ? (
                <Alert variant="info" title="Neues Standardformular von EduKSX">
                    Bis Sie es übernehmen und freigeben, gilt das bisherige
                    Formular. Gedruckte und unterschriebene Blätter behalten
                    ihre Fassung.
                    {draft !== null || dirty ? (
                        <span className="block">
                            Zum Übernehmen zuerst den Entwurf freigeben oder
                            verwerfen.
                        </span>
                    ) : null}
                    <span className="mt-3 grid gap-2 *:w-full sm:grid-cols-3 lg:max-w-3xl">
                        <PdfPreviewLink
                            href={`${base}/standard/${news}.pdf`}
                            subject={`Neues Standardformular ${form.title}`}
                        />
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={() =>
                                router.post(
                                    `${base}/standard/${news}/behalten`,
                                    {},
                                    visit,
                                )
                            }
                        >
                            Bisheriges behalten
                        </Button>
                        <Button
                            disabled={busy || draft !== null || dirty}
                            onClick={() =>
                                router.post(
                                    `${base}/standard/${news}`,
                                    {},
                                    { ...visit, onSuccess: onReplaced },
                                )
                            }
                        >
                            Als Entwurf übernehmen
                        </Button>
                    </span>
                </Alert>
            ) : null}
            {canEdit && draft !== null ? (
                <Alert variant="info">
                    {/* der Grund steht als Text da: Ein gesperrter Knopf ist mit der Tastatur nicht erreichbar */}
                    Sie bearbeiten einen Entwurf. Bis zur Freigabe gilt{' '}
                    {isStandard(current)
                        ? 'der Standard'
                        : 'die bisherige Fassung'}
                    .{' '}
                    <button
                        type="button"
                        onClick={() => setOpen('discard')}
                        className="font-semibold underline underline-offset-2"
                    >
                        Entwurf verwerfen
                    </button>
                    {blocked === null ? null : (
                        <span className="block">Zum Freigeben: {blocked}</span>
                    )}
                </Alert>
            ) : null}
            {canEdit && (problems.length > 0 || codeCovered) ? (
                <Alert variant="warning" title="Bitte prüfen">
                    <ul className="list-disc pl-5">
                        {problems.map((text) => (
                            <li key={text}>{text}</li>
                        ))}
                        {codeCovered ? (
                            <li>
                                Seite {side}: Unter dem Dokumentcode steht etwas
                                auf dem Formular. Der Scan kann ihn dort
                                vielleicht nicht lesen.
                            </li>
                        ) : null}
                    </ul>
                </Alert>
            ) : null}
        </>
    );

    const editor = (
        <div
            className={
                canEdit
                    ? 'grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]'
                    : 'mx-auto w-full max-w-5xl'
            }
        >
            <Card className="gap-0! overflow-hidden p-0! py-0!">
                <div className="flex flex-wrap items-center gap-4 border-b border-border p-3 sm:px-5">
                    <ToggleGroup
                        label="Seite"
                        value={String(side)}
                        onChange={(value) => {
                            setSide(Number(value));
                            setSelected(null);
                        }}
                        options={[
                            { value: '1', label: 'Seite 1' },
                            { value: '2', label: 'Seite 2' },
                        ]}
                    />
                    {canEdit ? (
                        <div className="ml-auto">
                            <Switch
                                checked={example}
                                onCheckedChange={setExample}
                                label="Mit Beispiel ausgefüllt"
                            />
                        </div>
                    ) : null}
                </div>
                <div className="bg-muted p-2 sm:p-6">
                    {example ? (
                        <ExamplePaper
                            url={
                                canEdit
                                    ? `${base}/vorschau`
                                    : previewUrl(form.slug, 'aktuell')
                            }
                            body={canEdit ? body : null}
                            page={side}
                            title={form.title}
                        />
                    ) : (
                        <FormPaper
                            // eigene Zeichenfläche je Seite: `covered` prüft sie später
                            key={side}
                            pdf={backgroundPdf}
                            page={side}
                            label={`${form.title}, Seite ${side}`}
                            className="mx-auto max-w-[56rem]"
                            onDrawn={(canvas) =>
                                setCovered((now) => ({
                                    ...now,
                                    [side]: canvas,
                                }))
                            }
                        >
                            <FieldLayer
                                marks={marks}
                                selected={selected}
                                onSelect={setSelected}
                                onChange={change}
                            />
                        </FormPaper>
                    )}
                </div>
            </Card>
            {canEdit ? (
                <div className="flex flex-col gap-5">
                    {missing.length > 0 ? (
                        <OpenFields
                            entries={missing}
                            onPlace={place}
                            onOmit={({ id }) => omit(id)}
                        />
                    ) : null}
                    <SelectedField
                        marks={marks}
                        mark={mark}
                        removable={entry !== undefined && !entry.required}
                        reason={
                            entry === undefined
                                ? 'Dieses Feld braucht jedes Formular: Es lässt sich verschieben, aber nicht weglassen.'
                                : 'Ohne diese Angabe wäre das Formular nicht vollständig. Sie lässt sich nur verschieben.'
                        }
                        onSelect={(id) => {
                            setExample(false);
                            setSelected(id);
                        }}
                        onChange={change}
                        onRemove={omit}
                    />
                    <FieldList
                        side={side}
                        groups={groups}
                        selected={selected}
                        omitted={omitted}
                        onSelect={(id) => {
                            setExample(false);
                            setSelected(id);
                        }}
                        onPlace={place}
                    />
                </div>
            ) : null}
        </div>
    );

    const history = (
        <Versions
            form={form}
            versions={versions}
            canEdit={canEdit}
            unsaved={dirty}
            onDeleted={onReplaced}
            standard={isStandard(current)}
        />
    );
    const back = {
        href: '/verwaltung/formulare',
        label: 'Übertrittsformulare',
    };
    const status = <FormStatus version={current} draft={draft !== null} />;

    return (
        <AdminLayout>
            <Head title={form.title} />
            <PictureHero
                {...(schoolYear === null
                    ? {}
                    : { eyebrow: `Einschulung ${schoolYear}` })}
                title={classic ? form.title : 'Übertrittsformulare'}
                {...(classic ? { back, badges: status } : {})}
                page="transition_forms"
            />
            {classic ? (
                <>
                    <PageSection
                        number={1}
                        title="Formular"
                        panel={false}
                        description={<p>{form.text}</p>}
                    >
                        <ButtonRow className="ml-auto sm:w-fit">
                            {actions}
                        </ButtonRow>
                        {hints}
                        {editor}
                    </PageSection>
                    <PageSection number={2} title="Fassungen" panel={false}>
                        {history}
                    </PageSection>
                </>
            ) : (
                <>
                    <div className="flex flex-wrap items-end gap-x-4 gap-y-3">
                        <div className="flex min-w-0 flex-1 basis-80 flex-col gap-2">
                            <TextLink
                                href={back.href}
                                className="gap-1 no-underline hover:underline"
                            >
                                <ArrowLeft className="size-4" aria-hidden />
                                Alle Formulare
                            </TextLink>
                            <div className="flex flex-wrap items-center gap-3">
                                <h2 className="font-title text-3xl font-bold hyphens-auto">
                                    {form.title}
                                </h2>
                                {status}
                            </div>
                        </div>
                        <ButtonRow className="sm:w-fit">{actions}</ButtonRow>
                    </div>
                    {hints}
                    {editor}
                    {history}
                </>
            )}
            {open === 'upload' ? (
                <FormUpload
                    slug={form.slug}
                    entries={entries}
                    placement={placement}
                    minimum={minimum}
                    seen={seen}
                    onUploaded={onReplaced}
                    hasDraft={draft !== null}
                    maxBytes={maxBytes}
                    onClose={() => setOpen(null)}
                />
            ) : null}
            {open === 'release' && draft !== null ? (
                <ReleaseDialog
                    form={form}
                    draft={draft}
                    seen={seen}
                    decision={decision}
                    omitted={omitted}
                    onClose={() => setOpen(null)}
                />
            ) : null}
            <AlertDialog
                open={open === 'discard'}
                onOpenChange={(next) => (next ? undefined : setOpen(null))}
                title="Entwurf verwerfen?"
                description="Die Datei und die geänderten Felder dieses Entwurfs gehen verloren. Die geltende Fassung bleibt."
                confirmLabel="Verwerfen"
                tone="destructive"
                onConfirm={() =>
                    router.delete(`${base}/entwurf`, {
                        ...visit,
                        data: seen,
                        onSuccess: onReplaced,
                    })
                }
            />
            {guard}
        </AdminLayout>
    );
}

const seenDraft = (draft: Props['draft']): SeenDraft => ({
    draft: draft?.id ?? null,
    lock: draft?.lock ?? null,
});

/** Ausgefüllt mit erfundenen Angaben; eigene Komponente, damit das Beispiel erst geladen wird, wenn es sichtbar ist */
function ExamplePaper({
    url,
    body,
    page,
    title,
}: {
    url: string;
    body: string | null;
    page: number;
    title: string;
}) {
    const pdf = usePdf(url, body);

    return (
        <FormPaper
            pdf={pdf}
            page={page}
            label={`${title}, Seite ${page}, mit erfundenen Angaben ausgefüllt`}
            className="mx-auto max-w-[56rem]"
        />
    );
}

function ReleaseDialog({
    form,
    draft,
    seen,
    decision,
    omitted,
    onClose,
}: {
    form: Props['form'];
    draft: NonNullable<Props['draft']>;
    seen: SeenDraft;
    decision: boolean;
    omitted: Entry[];
    onClose: () => void;
}) {
    const [blank, setBlank] = useState(false);
    const [questions, setQuestions] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    // zuerst das leere Blatt: Nur dort fallen Angaben auf, die schon in der Datei stehen (Auflage 2331)
    const [filled, setFilled] = useState(!draft.own);
    // beide hochgeladenen Seiten gezeichnet? Sonst hätte niemand gesehen, was freigegeben wird (#947)
    const [viewed, setViewed] = useState<number[]>([]);
    const complete = [1, 2].every((page) => viewed.includes(page));
    const pdf = usePdf(
        filled
            ? previewUrl(form.slug, draft.id)
            : `/verwaltung/formulare/${form.slug}/hintergrund/${draft.id}.pdf`,
    );

    const release = () =>
        router.post(
            `/verwaltung/formulare/${form.slug}/freigeben`,
            { ...seen, blank, questions },
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: setErrors,
            },
        );

    return (
        <Dialog
            open
            size="lg"
            onOpenChange={(next) => (next || busy ? undefined : onClose())}
            title={`${form.title} freigeben?`}
            description="Die neue Fassung gilt sofort für alle Kinder, deren Formular noch nicht gedruckt oder unterschrieben ist."
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        Abbrechen
                    </Button>
                    <Button
                        onClick={release}
                        loading={busy}
                        disabled={
                            draft.own && !(blank && questions && complete)
                        }
                    >
                        Freigeben
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {draft.own ? (
                    <ToggleGroup
                        label="Ansicht"
                        value={filled ? 'filled' : 'blank'}
                        onChange={(value) => setFilled(value === 'filled')}
                        options={[
                            { value: 'blank', label: 'Hochgeladenes Formular' },
                            { value: 'filled', label: 'Mit Beispiel' },
                        ]}
                    />
                ) : null}
                {draft.own && !complete ? (
                    <p className="text-sm text-muted-foreground" role="status">
                        «Freigeben» geht erst, wenn beide Seiten unter
                        «Hochgeladenes Formular» angezeigt wurden.
                    </p>
                ) : null}
                <div className="grid grid-cols-2 gap-3 rounded-lg bg-muted p-3">
                    {[1, 2].map((page) => (
                        <FormPaper
                            key={page}
                            pdf={pdf}
                            page={page}
                            label={`Seite ${page}, ${filled ? 'mit erfundenen Angaben ausgefüllt' : 'ohne Angaben'}`}
                            onDrawn={() => {
                                if (!filled) {
                                    setViewed((now) => [
                                        ...new Set([...now, page]),
                                    ]);
                                }
                            }}
                            onFailed={() => {
                                if (!filled) {
                                    setViewed((now) =>
                                        now.filter((seite) => seite !== page),
                                    );
                                }
                            }}
                        />
                    ))}
                </div>
                {omitted.length > 0 ? (
                    <p className="text-sm">
                        <strong>Weggelassen:</strong>{' '}
                        {omitted.map(({ label }) => label).join(', ')}. Diese
                        Angaben fehlen auf jedem Blatt.
                    </p>
                ) : null}
                {draft.own ? (
                    <>
                        <Checkbox
                            label="Das Formular ist leer und enthält keine Angaben zu Personen."
                            checked={blank}
                            onChange={(event) => setBlank(event.target.checked)}
                        />
                        <Checkbox
                            label={`Es fragt nicht nach AHV-Nummer, Gesundheit oder Konfession${decision ? ' und weist nicht auf die Fördermassnahmen hin' : ''}.`}
                            checked={questions}
                            onChange={(event) =>
                                setQuestions(event.target.checked)
                            }
                        />
                    </>
                ) : null}
                {Object.keys(errors).length > 0 ? (
                    <Alert variant="destructive">
                        {Object.values(errors).join(' ')}
                    </Alert>
                ) : null}
            </div>
        </Dialog>
    );
}

/** Gespeicherte unterschriebene Blätter bleiben beim Löschen einer Fassung (#833, Auflage 2440). */
function storedNote(stored: number): string {
    return stored === 0
        ? ''
        : stored === 1
          ? ' 1 unterschriebenes Blatt mit dieser Fassung ist gespeichert und bleibt bis zu seiner Löschfrist.'
          : ` ${stored} unterschriebene Blätter mit dieser Fassung sind gespeichert und bleiben bis zu ihrer Löschfrist.`;
}

function Versions({
    form,
    versions,
    canEdit,
    unsaved,
    onDeleted,
    standard,
}: {
    form: Props['form'];
    versions: Props['versions'];
    canEdit: boolean;
    /** Der Editor zeigt Änderungen, die noch nicht gespeichert sind */
    unsaved: boolean;
    /** auch der Entwurf mit derselben Datei ist weg: Der Editor beginnt neu */
    onDeleted: () => void;
    /** es gilt der Standard */
    standard: boolean;
}) {
    const [ask, setAsk] = useState<{
        id: string;
        name: string;
        action: 'restore' | 'delete';
        stored: number;
    } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const base = `/verwaltung/formulare/${form.slug}/fassungen`;
    // «Standard wiederherstellen» legt eine Fassung ohne Inhalt an: hier steht dafür nur die Zeile «Standard»
    const own = versions.filter(
        (version) => version.withdrawn || !isStandard(version),
    );
    const rows: {
        id: string;
        name: string;
        note: ReactNode;
        current: boolean;
        withdrawn: boolean;
        locked: boolean;
        stored: number;
    }[] = [
        ...own.map((version) => ({
            id: version.id,
            name: version.withdrawn
                ? `Fassung ${version.number}`
                : versionName(version),
            note: version.withdrawn
                ? 'gelöscht'
                : `${version.edition !== null ? (version.adapted ? 'Formular von EduKSX, Felder angepasst' : 'Formular von EduKSX') : version.own ? 'Eigene Datei' : 'Felder verschoben'}, freigegeben am ${version.released_at === null ? '–' : formatDate(version.released_at)}`,
            current: version.current,
            withdrawn: version.withdrawn,
            locked: version.locked,
            stored: version.stored,
        })),
        {
            id: 'standard',
            name: 'Standard',
            note: 'Mitgeliefertes Formular, Ausgabe 1 (V8)',
            current: standard,
            withdrawn: false,
            locked: false,
            stored: 0,
        },
    ];

    return (
        <>
            {error !== null ? (
                <Alert variant="destructive">{error}</Alert>
            ) : null}
            <ClassicTable
                title="Fassungen"
                empty="Keine Fassungen."
                minWidth="min-w-[48rem]"
                columns={[
                    { label: 'Fassung', width: 'w-48' },
                    { label: 'Angaben' },
                    {
                        label: 'Aktionen',
                        width: canEdit ? ACTIONS_WIDTH[3] : ACTIONS_WIDTH[1],
                    },
                ]}
            >
                {rows.map((row) => (
                    <TableRow key={row.id}>
                        <TableCell className="font-medium">
                            {row.name}
                            {row.current ? (
                                <span className="block text-sm font-normal text-value-emerald-foreground">
                                    gilt jetzt
                                </span>
                            ) : null}
                        </TableCell>
                        <TableCell>{row.note}</TableCell>
                        <TableCell>
                            {row.withdrawn ? null : (
                                <ButtonRow
                                    stack={false}
                                    className={BUTTON_COLUMNS[canEdit ? 3 : 1]}
                                >
                                    <PdfPreviewLink
                                        href={previewUrl(form.slug, row.id)}
                                        subject={`${form.title}, ${row.name}`}
                                    />
                                    {canEdit && !row.current ? (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setAsk({
                                                    ...row,
                                                    action: 'restore',
                                                })
                                            }
                                        >
                                            Gelten lassen
                                            <span className="sr-only">
                                                : {row.name}
                                            </span>
                                        </Button>
                                    ) : null}
                                    {canEdit &&
                                    !row.current &&
                                    !row.locked &&
                                    row.id !== 'standard' ? (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setAsk({
                                                    ...row,
                                                    action: 'delete',
                                                })
                                            }
                                        >
                                            Löschen
                                            <span className="sr-only">
                                                : {row.name}
                                            </span>
                                        </Button>
                                    ) : null}
                                </ButtonRow>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
            <AlertDialog
                open={ask !== null}
                onOpenChange={(next) => (next ? undefined : setAsk(null))}
                title={
                    ask?.action === 'delete'
                        ? `${ask.name} löschen?`
                        : `${ask?.name ?? ''} gelten lassen?`
                }
                description={
                    (ask?.action === 'delete'
                        ? 'Die Datei und die Stellen der Felder werden endgültig gelöscht. Das gilt auch für andere Fassungen und Entwürfe mit derselben Datei. Unterschriebene Formulare mit dieser Fassung lassen sich danach nur noch ausgeben, wenn sie als Datei gespeichert sind.' +
                          storedNote(ask.stored)
                        : 'Sie gilt sofort für alle Kinder, deren Formular noch nicht gedruckt oder unterschrieben ist. Ein gespeicherter Entwurf bleibt bestehen.') +
                    (unsaved
                        ? ' Achtung: Die geänderten Felder im Editor sind noch nicht gespeichert und gehen verloren.'
                        : '')
                }
                confirmLabel={
                    ask?.action === 'delete' ? 'Löschen' : 'Gelten lassen'
                }
                tone={ask?.action === 'delete' ? 'destructive' : 'default'}
                onConfirm={() => {
                    if (ask === null) {
                        return;
                    }
                    const visit = {
                        preserveScroll: true,
                        onError: (errors: Record<string, string>) =>
                            setError(Object.values(errors)[0] ?? null),
                    };
                    setError(null);
                    if (ask.action === 'delete') {
                        router.delete(`${base}/${ask.id}`, {
                            ...visit,
                            onSuccess: onDeleted,
                        });
                    } else {
                        router.post(
                            `${base}/${ask.id}/gelten-lassen`,
                            {},
                            visit,
                        );
                    }
                    setAsk(null);
                }}
            />
        </>
    );
}
