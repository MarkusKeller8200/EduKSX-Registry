import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Collapsible,
    ToggleGroup,
    buttonClasses,
} from '@eduksx/ui';
import { Eye, EyeOff } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { StickyActions } from '@/components/sticky-actions';
import TemplateBlocks, { usePreviewState } from '@/components/template-preview';
import type { Block } from '@/components/template-preview';
import AdministrationLayout from '@/layouts/administration-layout';
import { wordDiff } from '@/lib/word-diff';
import type { DiffPart } from '@/lib/word-diff';
import type { SharedProps } from '@/types/shared';

type Kind = 'same' | 'standard' | 'own' | 'both' | 'unknown';

type Chunk = {
    kind: Kind;
    /** bisheriger Standard */
    base: string[];
    standard: string[];
    own: string[];
};

type Field = {
    key: string;
    label: string;
    /** sonst ein kurzer Wert, z. B. ein Datum */
    text: boolean;
    base_known: boolean;
    chunks: Chunk[];
};

type Item = {
    id: string;
    label: string;
    section: string;
    href: string;
    approval: boolean;
    /** Adresse der Vorschau und Feld je Schlüssel */
    preview: { url: string; fields: Record<string, string> } | null;
};

type ComparisonProps = {
    item: Item;
    comparison: {
        state: 'standard' | 'customized' | 'locked';
        news: boolean;
        stamp: string;
        fields: Field[];
    };
};

type Choice = 'own' | 'standard';

const KINDS: Record<
    Exclude<Kind, 'same'>,
    { label: string; variant: 'info' | 'outline' | 'warning' }
> = {
    standard: { label: 'Von EduKSX geändert', variant: 'info' },
    own: { label: 'Von Ihrer Schule geändert', variant: 'outline' },
    both: { label: 'Von beiden geändert', variant: 'warning' },
    unknown: { label: 'Unterschied', variant: 'outline' },
};

const paragraphs = (parts: string[]) => parts.join('\n\n');

/** So viele gleiche Absätze stehen offen da, längere Stücke sind zugeklappt. */
const SHOWN_SAME = 2;

/** Gleiche Absätze nacheinander als ein Stück; `index` ist die Stelle beim Server. */
function pieces(chunks: Chunk[]): { index: number; chunk: Chunk }[] {
    const result: { index: number; chunk: Chunk }[] = [];
    chunks.forEach((chunk, index) => {
        const last = result.at(-1);
        if (chunk.kind === 'same' && last?.chunk.kind === 'same') {
            last.chunk = {
                ...last.chunk,
                own: [...last.chunk.own, ...chunk.own],
            };
        } else {
            result.push({ index, chunk });
        }
    });

    return result;
}

const place = (field: Field, index: number) => `${field.key}#${index}`;

/** Fassung eines Absatzes; Unterschiede sind unterstrichen und hinterlegt, nicht nur farbig. */
function Version({
    title,
    parts,
    chosen,
}: {
    title: string;
    parts: DiffPart[];
    chosen?: boolean;
}) {
    const empty = parts.every((part) => part.text === '');

    return (
        <div
            className={`flex min-w-0 flex-col gap-2 rounded-lg border p-4 ${chosen ? 'border-primary bg-card' : 'border-border bg-muted/40'}`}
        >
            <p className="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold">
                {title}
                {chosen ? <Badge variant="success">gilt danach</Badge> : null}
            </p>
            {empty ? (
                <p className="text-sm text-muted-foreground">
                    kein Text an dieser Stelle
                </p>
            ) : (
                <p className="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">
                    {parts.map((part, index) =>
                        part.changed ? (
                            <mark
                                key={index}
                                className="rounded-sm bg-info-soft text-foreground underline decoration-info decoration-2 underline-offset-4"
                            >
                                <span className="sr-only">[anders: </span>
                                {part.text}
                                <span className="sr-only">]</span>
                            </mark>
                        ) : (
                            <span key={index}>{part.text}</span>
                        ),
                    )}
                </p>
            )}
        </div>
    );
}

function Difference({
    field,
    chunk,
    number,
    total,
    value,
    onChange,
}: {
    field: Field;
    chunk: Chunk;
    number: number;
    total: number;
    value: Choice;
    onChange: (value: Choice) => void;
}) {
    const [own, standard] = wordDiff(
        paragraphs(chunk.own),
        paragraphs(chunk.standard),
    );
    const kind = KINDS[chunk.kind as Exclude<Kind, 'same'>];
    const name = total > 1 ? `${field.label}, Stelle ${number}` : field.label;

    return (
        <section
            aria-label={name}
            className="flex min-w-0 flex-col gap-3 rounded-xl border border-border bg-card p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="flex flex-wrap items-center gap-2">
                    {total > 1 ? (
                        <span className="font-semibold">
                            Stelle {number} von {total}
                        </span>
                    ) : null}
                    <Badge variant={kind.variant}>{kind.label}</Badge>
                </span>
                <ToggleGroup
                    label={`${name}: Was soll gelten?`}
                    value={value}
                    onChange={onChange}
                    options={[
                        { value: 'own', label: 'Eigene Fassung' },
                        { value: 'standard', label: 'Standard' },
                    ]}
                />
            </div>
            {chunk.kind === 'both' ? (
                <Version
                    title="Bisheriger Standard"
                    parts={[{ text: paragraphs(chunk.base), changed: false }]}
                />
            ) : null}
            <div className="grid gap-3 lg:grid-cols-2">
                <Version
                    title={
                        chunk.kind === 'standard'
                            ? 'Eigene Fassung, gleich wie der bisherige Standard'
                            : 'Eigene Fassung'
                    }
                    parts={own}
                    chosen={value === 'own'}
                />
                <Version
                    title={
                        chunk.kind === 'own'
                            ? 'Standard, unverändert'
                            : 'Aktueller Standard'
                    }
                    parts={standard}
                    chosen={value === 'standard'}
                />
            </div>
        </section>
    );
}

/** Zusammengesetzter Text mit erfundenen Werten, wie auf der Seite der Vorlage */
function Preview({
    url,
    values,
}: {
    url: string;
    values: Record<string, string>;
}) {
    const { preview, failed } = usePreviewState<{
        subject?: string;
        blocks: Block[];
    }>(url, values);

    return (
        <PageSection
            title="Vorschau"
            columns={1}
            description={
                <p>So sieht das Ergebnis aus, mit erfundenen Werten.</p>
            }
        >
            {failed ? (
                <Alert variant="destructive">
                    Die Vorschau ist zurzeit nicht erreichbar. Schliessen und
                    öffnen Sie sie erneut.
                </Alert>
            ) : preview === null ? (
                <p role="status">Vorschau wird geladen.</p>
            ) : (
                <div className="flex max-w-3xl flex-col gap-3 rounded-lg border border-border bg-muted/40 p-4">
                    {preview.subject ? (
                        <p className="font-semibold wrap-anywhere">
                            <span className="sr-only">Betreff: </span>
                            {preview.subject}
                        </p>
                    ) : null}
                    <TemplateBlocks blocks={preview.blocks} />
                </div>
            )}
        </PageSection>
    );
}

/** Administration › Standardwerte › Vergleich (#961): eigene Fassung und aktueller Standard, stellenweise übernehmen. */
export default function StandardComparison(props: ComparisonProps) {
    // anderer Stand: Auswahl neu beginnen, die Stellen sind nicht mehr dieselben
    return <Comparison key={props.comparison.stamp} {...props} />;
}

function Comparison({ item, comparison }: ComparisonProps) {
    const { errors } = usePage<SharedProps>().props;
    const { fields, news } = comparison;
    const open = comparison.state === 'customized';
    const places = fields.flatMap((field) =>
        field.chunks.flatMap((chunk, index) =>
            chunk.kind === 'same' ? [] : [{ id: place(field, index), chunk }],
        ),
    );
    // was nur EduKSX geändert hat, ist vorgewählt; eigene Änderungen bleiben
    const [taken, setTaken] = useState<string[]>(() =>
        places.filter((p) => p.chunk.kind === 'standard').map((p) => p.id),
    );
    const [preview, setPreview] = useState(false);
    const [saving, setSaving] = useState(false);
    const list = `/admin/standardwerte?reiter=${item.section}`;
    const merged = Object.fromEntries(
        fields.map((field) => [
            item.preview?.fields[field.key] ?? field.key,
            paragraphs(
                field.chunks.flatMap((chunk, index) =>
                    taken.includes(place(field, index))
                        ? chunk.standard
                        : chunk.own,
                ),
            ),
        ]),
    );
    const visit = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };
    const save = () =>
        taken.length === 0
            ? router.post(
                  '/admin/standardwerte/behalten',
                  { items: [{ id: item.id, stamp: comparison.stamp }] },
                  visit,
              )
            : router.post(
                  `/admin/standardwerte/vergleich/${item.id}`,
                  {
                      stamp: comparison.stamp,
                      take: fields.map((field) => ({
                          key: field.key,
                          places: field.chunks.flatMap((_, index) =>
                              taken.includes(place(field, index))
                                  ? [index]
                                  : [],
                          ),
                      })),
                  },
                  visit,
              );
    const unknown = fields.some((field) => !field.base_known);

    return (
        <AdministrationLayout>
            <Head title={`Vergleich «${item.label}»`} />
            <PageBand
                title={item.label}
                back={{ href: list, label: 'Standardwerte' }}
                badges={
                    news ? (
                        <Badge variant="warning">Neuer Standard</Badge>
                    ) : open ? (
                        <Badge variant="info">Angepasst</Badge>
                    ) : (
                        <Badge variant="secondary">
                            {comparison.state === 'locked'
                                ? 'Vom Server vorgegeben'
                                : 'Standard'}
                        </Badge>
                    )
                }
                actions={
                    <Link
                        href={item.href}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Eigene Fassung bearbeiten
                    </Link>
                }
            >
                Vergleichen Sie Ihre Fassung mit dem aktuellen Standard und
                wählen Sie an jeder Stelle, was gelten soll.
            </PageBand>
            {Object.keys(errors).length > 0 ? (
                <Alert variant="destructive">{Object.values(errors)[0]}</Alert>
            ) : null}
            {!open ? (
                <Alert variant="info">
                    {comparison.state === 'locked'
                        ? 'Der Server gibt diesen Wert vor. Er lässt sich hier nicht ändern.'
                        : 'Hier gilt der aktuelle Standard. Es gibt nichts zu vergleichen.'}
                </Alert>
            ) : null}
            {open && unknown ? (
                <Alert variant="info" title="Grundlage unbekannt">
                    Diese Anpassung ist älter als die Seite «Standardwerte».
                    Darum zeigt der Vergleich nur die Unterschiede zum aktuellen
                    Standard, nicht, wer sie gemacht hat.
                </Alert>
            ) : null}
            {open && item.approval && taken.length > 0 ? (
                <Alert variant="warning">
                    Übernehmen Sie etwas, trägt der Brief danach den Vermerk
                    «ENTWURF», bis die Schule den Wortlaut unter «Bestätigungen»
                    neu bestätigt.
                </Alert>
            ) : null}
            {open
                ? fields.map((field) => {
                      const different = field.chunks.filter(
                          (chunk) => chunk.kind !== 'same',
                      ).length;
                      let number = 0;

                      return (
                          <PageSection
                              key={field.key}
                              title={field.label}
                              columns={1}
                              panel={false}
                          >
                              {different === 0 ? (
                                  <p className="text-muted-foreground">
                                      Gleich wie der Standard.
                                  </p>
                              ) : null}
                              {different > 0
                                  ? pieces(field.chunks).map(
                                        ({ chunk, index }) => {
                                            const id = place(field, index);
                                            if (chunk.kind === 'same') {
                                                const text = (
                                                    <p className="max-w-4xl px-4 text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                                        {paragraphs(chunk.own)}
                                                    </p>
                                                );

                                                return chunk.own.length >
                                                    SHOWN_SAME ? (
                                                    <Collapsible
                                                        key={id}
                                                        title={`${chunk.own.length} gleiche Absätze`}
                                                    >
                                                        {text}
                                                    </Collapsible>
                                                ) : (
                                                    <div key={id}>{text}</div>
                                                );
                                            }
                                            number += 1;

                                            return (
                                                <Difference
                                                    key={id}
                                                    field={field}
                                                    chunk={chunk}
                                                    number={number}
                                                    total={different}
                                                    value={
                                                        taken.includes(id)
                                                            ? 'standard'
                                                            : 'own'
                                                    }
                                                    onChange={(value) =>
                                                        setTaken((before) =>
                                                            value === 'standard'
                                                                ? [
                                                                      ...before,
                                                                      id,
                                                                  ]
                                                                : before.filter(
                                                                      (other) =>
                                                                          other !==
                                                                          id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                            );
                                        },
                                    )
                                  : null}
                          </PageSection>
                      );
                  })
                : null}
            {open && preview && item.preview !== null ? (
                <Preview url={item.preview.url} values={merged} />
            ) : null}
            {open ? (
                <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-md">
                    <span role="status" className="font-medium">
                        {taken.length === 0
                            ? 'Ihre Fassung bleibt, wie sie ist'
                            : `Standard an ${taken.length} von ${places.length} ${places.length === 1 ? 'Stelle' : 'Stellen'}`}
                    </span>
                    <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                        {item.preview !== null ? (
                            <Button
                                variant="outline"
                                aria-expanded={preview}
                                onClick={() => setPreview(!preview)}
                            >
                                {preview ? (
                                    <EyeOff aria-hidden />
                                ) : (
                                    <Eye aria-hidden />
                                )}
                                {preview ? 'Vorschau schliessen' : 'Vorschau'}
                            </Button>
                        ) : null}
                        <Button
                            variant="outline"
                            disabled={taken.length === places.length}
                            onClick={() => setTaken(places.map((p) => p.id))}
                        >
                            Überall Standard
                        </Button>
                        <Button
                            loading={saving}
                            disabled={taken.length === 0 && !news}
                            onClick={save}
                        >
                            {taken.length === 0
                                ? 'Eigene Fassung behalten'
                                : 'Standard übernehmen'}
                        </Button>
                    </span>
                </StickyActions>
            ) : null}
        </AdministrationLayout>
    );
}
