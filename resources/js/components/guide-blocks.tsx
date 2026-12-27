import {
    Alert,
    Badge,
    Card,
    Checkbox,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    cn,
    todayIso,
} from '@eduksx/ui';
import {
    ArrowDown,
    ArrowRight,
    BookOpen,
    Brain,
    ChevronDown,
    ClipboardList,
    ExternalLink,
    FileText,
    Info,
    Lightbulb,
    RotateCcw,
    Sprout,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { createContext, useContext, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { DateTile } from '@/components/date-tile';
import { ICON_TONES } from '@/components/icon-card';
import { LEGAL_PARAGRAPHS, VSG_URL, VSV_URL } from '@/components/legal-basis';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { TextButton } from '@/components/text-button';
import { useGuideChecks } from '@/hooks/use-guide-checks';
import { FOCUS_RING } from '@/lib/focus';
import { markParts, matches } from '@/lib/guide-content';
import type {
    GuideBlock,
    GuideChapter,
    GuideCriteria,
    GuideDecision,
    GuideDocument,
    GuidePhase,
    GuideTone,
} from '@/lib/guide-content';
import { isPast } from '@/lib/schedule-dates';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';

/**
 * Darstellung der Bausteine des Leitfadens (#685):
 * - `rich`: Karten, Entscheidungsbaum, Zeitleiste (Stil «Campus» und die übrigen Stile, Hilfefenster)
 * - `classic`: Listen und Tabellen wie in der Ursprungsfassung, Checkliste zum Abhaken
 * - `static`: ohne Bedienung, für den Druck und die Infoseite der Verwaltung
 */
export type GuideLook = 'rich' | 'classic' | 'static';

type GuideContext = {
    look: GuideLook;
    school: SchoolContact | null;
    /** Leitfaden der Schule (#218, U54): nur https, sonst null */
    guideUrl: string | null;
    schedule: ScheduleEntry[];
    /** Suchwörter, die im Text hervorgehoben werden */
    words: string[];
    /** Überschriften der Bausteine liegen unter der Kapitelüberschrift */
    heading: 'h3' | 'h4';
};

const Context = createContext<GuideContext>({
    look: 'static',
    school: null,
    guideUrl: null,
    schedule: [],
    words: [],
    heading: 'h3',
});

const BULLETS = 'list-disc space-y-1 pl-6';
const EXTERNAL = cn('text-link underline underline-offset-2', FOCUS_RING);

const TONE_BORDERS: Record<GuideTone, string> = {
    teal: 'border-l-value-teal',
    violet: 'border-l-value-violet',
    amber: 'border-l-value-amber',
    sky: 'border-l-value-sky',
    rose: 'border-l-value-rose',
    emerald: 'border-l-value-emerald',
};

const CRITERIA_ICONS: Record<string, LucideIcon> = {
    fachlich: BookOpen,
    kognitiv: Brain,
    arbeit: ClipboardList,
    lernen: Lightbulb,
    sozial: Users,
    entwicklung: Sprout,
};

/** Inhalt eines Kapitels, ohne Überschrift. */
export function GuideChapterBody({
    chapter,
    ...context
}: { chapter: GuideChapter } & Partial<GuideContext>) {
    const {
        look = 'static',
        school = null,
        guideUrl = null,
        schedule = [],
        words = [],
        heading = 'h3',
    } = context;

    return (
        <Context value={{ look, school, guideUrl, schedule, words, heading }}>
            <div className="@container flex min-w-0 flex-col gap-4">
                {chapter.blocks.map((block, index) => (
                    <Block key={index} block={block} />
                ))}
            </div>
        </Context>
    );
}

/** Text mit hervorgehobenen Suchwörtern; `data-guide-hit` ist das Sprungziel der Suche. */
export function Marked({ children: text }: { children: string }) {
    const { words } = useContext(Context);

    return <MarkedText text={text} words={words} />;
}

export function MarkedText({ text, words }: { text: string; words: string[] }) {
    if (!matches(text, words)) {
        return text;
    }

    return (
        <span data-guide-hit={text}>
            {markParts(text, words).map((part, index) =>
                part.hit ? (
                    <mark
                        key={index}
                        className="rounded-sm bg-warning-soft text-foreground underline decoration-warning decoration-2 underline-offset-2"
                    >
                        {part.text}
                    </mark>
                ) : (
                    part.text
                ),
            )}
        </span>
    );
}

function Heading({ children }: { children: string }) {
    const { heading: Tag } = useContext(Context);

    return (
        <Tag className="font-semibold">
            <Marked>{children}</Marked>
        </Tag>
    );
}

function ExternalAnchor({ href, text }: { href: string; text: string }) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            referrerPolicy="no-referrer"
            className={EXTERNAL}
        >
            <Marked>{text}</Marked>
            <span className="sr-only"> (öffnet in neuem Fenster)</span>
        </a>
    );
}

function Block({ block }: { block: GuideBlock }) {
    const { look, school, guideUrl } = useContext(Context);
    const rich = look === 'rich';

    switch (block.type) {
        case 'text':
            return (
                <p
                    className={cn(
                        'max-w-prose',
                        block.small && 'text-sm text-muted-foreground',
                    )}
                >
                    <Marked>{block.text}</Marked>
                </p>
            );
        case 'list':
            return <TitledList title={block.title} items={block.items} />;
        case 'table':
            return (
                <div className="flex flex-col gap-2">
                    {block.title ? <Heading>{block.title}</Heading> : null}
                    <TwoColumns {...block} />
                </div>
            );
        case 'comparison':
            return <TwoColumns {...block} badge={rich} />;
        case 'criteria':
            return rich ? (
                <ul className="grid items-start gap-4 @2xl:grid-cols-2">
                    {block.groups.map((group) => (
                        <CriteriaCard key={group.id} group={group} />
                    ))}
                </ul>
            ) : (
                <div className="grid gap-4 @lg:grid-cols-2">
                    {block.groups.map((group) => (
                        <TitledList
                            key={group.id}
                            title={group.title}
                            items={group.items}
                        />
                    ))}
                </div>
            );
        case 'checklist':
            return look === 'static' ? (
                block.phases.map((phase) => (
                    <TitledList
                        key={phase.id}
                        title={phase.title}
                        items={phase.items}
                    />
                ))
            ) : (
                <GuideChecklist phases={block.phases} />
            );
        case 'decisions':
            return (
                <div className="flex flex-col gap-3">
                    <Heading>{block.title}</Heading>
                    {rich ? (
                        <DecisionTree steps={block.steps} />
                    ) : (
                        <DecisionList steps={block.steps} />
                    )}
                </div>
            );
        case 'steps':
            return rich ? (
                <Steps rows={block.rows} />
            ) : (
                <TwoColumns {...block} />
            );
        case 'schedule':
            return <Schedule title={block.title} />;
        case 'documents':
            return rich ? (
                <div className="flex flex-col gap-3">
                    <p>
                        <Marked>{block.title}</Marked>
                    </p>
                    <Documents items={block.items} />
                </div>
            ) : (
                <div className="flex flex-col gap-2">
                    <p>
                        <Marked>{block.title}</Marked>
                    </p>
                    <TitledList items={block.items.map((d) => d.title)} />
                </div>
            );
        case 'link':
            return (
                <p className="flex items-center gap-2">
                    {rich ? (
                        <ExternalLink
                            className="size-4 shrink-0 text-link"
                            aria-hidden
                        />
                    ) : null}
                    <ExternalAnchor href={block.href} text={block.text} />
                </p>
            );
        case 'laws':
            return (
                <ul className={BULLETS}>
                    {block.items.map((item) => (
                        <li key={item.text}>
                            {item.href ? (
                                <ExternalAnchor
                                    href={item.href}
                                    text={item.text}
                                />
                            ) : (
                                <Marked>{item.text}</Marked>
                            )}
                            {item.note ? (
                                <>
                                    , <Marked>{item.note}</Marked>
                                </>
                            ) : null}
                        </li>
                    ))}
                </ul>
            );
        case 'paragraphs':
            return (
                <div className="flex flex-col gap-2">
                    <Heading>{block.title}</Heading>
                    <Paragraphs />
                </div>
            );
        case 'alert':
            return (
                <Alert variant="warning" title={<Marked>{block.title}</Marked>}>
                    <Marked>{block.text}</Marked>
                </Alert>
            );
        case 'schoolGuide':
            return guideUrl ? (
                <p>
                    Ausführlich beschreibt es der{' '}
                    <ExternalAnchor
                        href={guideUrl}
                        text="Leitfaden der Schule für Gespräche ohne Einigung"
                    />
                    .
                </p>
            ) : null;
        case 'contact':
            return school ? <SchoolAddress school={school} /> : null;
    }
}

function TitledList({ title, items }: { title?: string; items: string[] }) {
    return (
        <div className="flex max-w-prose flex-col gap-1">
            {title ? <Heading>{title}</Heading> : null}
            <ul className={BULLETS}>
                {items.map((item) => (
                    <li key={item}>
                        <Marked>{item}</Marked>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function TwoColumns({
    label,
    head,
    rows,
    badge = false,
}: {
    label: string;
    head: [string, string];
    rows: [string, string][];
    /** erste Spalte als Kennzeichen, für Abteilungen und Stufen */
    badge?: boolean;
}) {
    return (
        <Table scrollLabel={label}>
            <TableHeader>
                <TableRow>
                    <TableHead
                        scope="col"
                        className={badge ? 'w-44' : undefined}
                    >
                        {head[0]}
                    </TableHead>
                    <TableHead scope="col">{head[1]}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map(([a, b]) => (
                    <TableRow key={a}>
                        <TableCell>
                            {badge ? (
                                <span className="inline-flex size-9 items-center justify-center rounded-lg bg-secondary font-title text-lg font-bold text-secondary-foreground">
                                    <Marked>{a}</Marked>
                                </span>
                            ) : (
                                <Marked>{a}</Marked>
                            )}
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            <Marked>{b}</Marked>
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

function Tile({ icon: Icon, tone }: { icon: LucideIcon; tone: GuideTone }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-14 shrink-0 items-center justify-center rounded-lg',
                ICON_TONES[tone],
            )}
        >
            <Icon className="size-8" strokeWidth={1.5} />
        </span>
    );
}

/** Themenkarte: geschlossen zwei Beispiele, offen alle Kriterien; ein Suchtreffer öffnet sie. */
function CriteriaCard({ group }: { group: GuideCriteria }) {
    const { words, heading: Tag } = useContext(Context);
    const [chosen, setChosen] = useState<boolean | null>(null);
    const listId = useId();
    const open = chosen ?? group.items.some((item) => matches(item, words));

    return (
        <li>
            <Card
                className={cn(
                    'flex flex-row items-start gap-4 border-l-4 p-4',
                    TONE_BORDERS[group.tone],
                )}
            >
                <Tile icon={CRITERIA_ICONS[group.id]} tone={group.tone} />
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <Tag className="font-title text-lg font-bold wrap-anywhere hyphens-auto">
                        <Marked>{group.title}</Marked>
                    </Tag>
                    <ul id={listId} className="list-disc space-y-1 pl-5">
                        {(open ? group.items : group.preview).map((item) => (
                            <li key={item}>
                                <Marked>{item}</Marked>
                            </li>
                        ))}
                    </ul>
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls={listId}
                        onClick={() => setChosen(!open)}
                        className={cn(
                            'inline-flex min-h-8 w-fit cursor-pointer items-center gap-1 rounded-sm text-sm font-semibold text-link hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        {open ? 'Weniger anzeigen' : 'Alle Kriterien anzeigen'}
                        <span className="sr-only">: {group.title}</span>
                        <ChevronDown
                            className={cn(
                                'size-4 transition-transform motion-reduce:transition-none',
                                open && 'rotate-180',
                            )}
                            aria-hidden
                        />
                    </button>
                </div>
            </Card>
        </li>
    );
}

function GuideChecklist({ phases }: { phases: GuidePhase[] }) {
    const { look, heading: Tag } = useContext(Context);
    const { checked, toggle, clear } = useGuideChecks();
    const ids = phases.flatMap((p) => p.items.map((_, i) => `${p.id}-${i}`));
    const any = ids.some((id) => checked.includes(id));

    return (
        <div className="flex flex-col gap-3">
            <div
                className={cn(
                    'grid items-start gap-4',
                    phases.length > 1 && '@4xl:grid-cols-3',
                )}
            >
                {phases.map((phase) => {
                    const done = phase.items.filter((_, i) =>
                        checked.includes(`${phase.id}-${i}`),
                    ).length;

                    return (
                        <Card
                            key={phase.id}
                            className={cn(
                                'flex flex-col gap-3 p-4',
                                look === 'classic' && 'shadow-none',
                            )}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <Tag className="font-semibold">
                                    <Marked>{phase.title}</Marked>
                                </Tag>
                                <Badge
                                    variant={
                                        done === phase.items.length
                                            ? 'success'
                                            : 'secondary'
                                    }
                                >
                                    {done} von {phase.items.length}
                                </Badge>
                            </div>
                            <ul className="flex flex-col gap-2">
                                {phase.items.map((item, index) => {
                                    const id = `${phase.id}-${index}`;

                                    return (
                                        <li key={id}>
                                            <Checkbox
                                                label={<Marked>{item}</Marked>}
                                                checked={checked.includes(id)}
                                                onChange={() => toggle(id)}
                                            />
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    );
                })}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm">
                <p className="text-muted-foreground">
                    Persönliche Merkhilfe, nur in diesem Browser gespeichert.
                    Der Stand je Kind steht in der Checkliste der Klasse.
                </p>
                <TextButton
                    icon={<RotateCcw aria-hidden />}
                    disabled={!any}
                    onClick={() => clear(ids)}
                >
                    Haken zurücksetzen
                </TextButton>
            </div>
        </div>
    );
}

/** Entscheidungsbaum: links der Weg bei Uneinigkeit von oben nach unten, rechts das Ergebnis bei Einigung. */
function DecisionTree({ steps }: { steps: GuideDecision[] }) {
    return (
        <ol className="flex flex-col">
            {steps.map((step, index) => (
                <li key={step.title} className="flex flex-col">
                    <div className="grid items-center gap-x-2 @2xl:grid-cols-[minmax(0,3fr)_5.5rem_minmax(0,2fr)]">
                        <div className="flex gap-3 rounded-xl border border-border bg-muted/60 p-4">
                            <span
                                aria-hidden
                                className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                            >
                                {index + 1}
                            </span>
                            <div className="flex min-w-0 flex-col gap-1">
                                <p className="font-semibold">
                                    <Marked>{step.title}</Marked>
                                </p>
                                <p className="text-sm">
                                    <Marked>{step.text}</Marked>
                                </p>
                            </div>
                        </div>
                        {step.agreed ? (
                            <>
                                <Way label="Einigung" to="right" />
                                <p className="ml-8 rounded-xl border border-success bg-success-soft p-4 font-semibold @2xl:ml-0">
                                    <Marked>{step.agreed}</Marked>
                                </p>
                            </>
                        ) : null}
                    </div>
                    {index < steps.length - 1 ? (
                        <Way
                            label={step.agreed ? 'Keine Einigung' : null}
                            to="down"
                        />
                    ) : null}
                </li>
            ))}
        </ol>
    );
}

function Way({ label, to }: { label: string | null; to: 'right' | 'down' }) {
    return (
        <p
            className={cn(
                'flex items-center gap-1 px-6 py-2 text-sm font-semibold',
                to === 'right' &&
                    'ml-8 text-success @2xl:ml-0 @2xl:flex-col-reverse @2xl:justify-self-center @2xl:px-0',
            )}
        >
            <ArrowDown
                className={cn('size-5', to === 'right' && '@2xl:hidden')}
                aria-hidden
            />
            {to === 'right' ? (
                <ArrowRight className="hidden size-5 @2xl:block" aria-hidden />
            ) : null}
            {label}
        </p>
    );
}

function DecisionList({ steps }: { steps: GuideDecision[] }) {
    return (
        <ol className="max-w-prose list-decimal space-y-2 pl-6">
            {steps.map((step) => (
                <li key={step.title}>
                    <strong>
                        <Marked>{step.title}</Marked>
                    </strong>
                    <br />
                    <Marked>{step.text}</Marked>
                    {step.agreed ? (
                        <>
                            <br />
                            Einigung: <Marked>{step.agreed}</Marked>. Keine
                            Einigung: weiter mit dem nächsten Schritt.
                        </>
                    ) : null}
                </li>
            ))}
        </ol>
    );
}

function Steps({ rows }: { rows: [string, string][] }) {
    return (
        <ol className="grid gap-x-8 @2xl:grid-flow-col @2xl:grid-cols-2 @2xl:grid-rows-4">
            {rows.map(([area, text], index) => (
                <li key={area} className="grid grid-cols-[auto_1fr] gap-x-4">
                    <span
                        aria-hidden
                        className="flex size-9 items-center justify-center rounded-full bg-primary font-semibold text-primary-foreground tabular-nums"
                    >
                        {index + 1}
                    </span>
                    <div className="pb-5">
                        <p className="font-semibold">
                            <Marked>{area}</Marked>
                        </p>
                        <p className="text-sm">
                            <Marked>{text}</Marked>
                        </p>
                    </div>
                </li>
            ))}
        </ol>
    );
}

type Phase = 'past' | 'now' | 'next' | 'later';
const PHASES: Record<
    Phase,
    { label: string; variant: 'secondary' | 'success' | 'info' } | null
> = {
    past: { label: 'Vorbei', variant: 'secondary' },
    now: { label: 'Läuft', variant: 'success' },
    next: { label: 'Als Nächstes', variant: 'info' },
    later: null,
};

/** Termine der Einschulung mit dem Stand von heute; Datenquelle wie auf der Seite «Terminplan». */
function Schedule({ title }: { title: string }) {
    const { look, schedule } = useContext(Context);
    if (schedule.length === 0) {
        return null;
    }
    const today = todayIso();
    const next = schedule.find((e) => e.date > today)?.date;
    const phaseOf = (entry: ScheduleEntry): Phase => {
        if (isPast(entry, today)) {
            return 'past';
        }
        if (entry.date <= today) {
            return 'now';
        }

        return entry.date === next ? 'next' : 'later';
    };

    return (
        <div className="flex flex-col gap-3">
            <Heading>{title}</Heading>
            {look === 'rich' ? (
                <ol className="flex flex-col">
                    {schedule.map((entry, index) => {
                        const phase = phaseOf(entry);
                        const badge = PHASES[phase];

                        return (
                            <li
                                key={entry.key}
                                aria-current={
                                    phase === 'now' ? 'step' : undefined
                                }
                                className="grid grid-cols-[auto_1rem_1fr] gap-x-3"
                            >
                                <div className="pb-3">
                                    <DateTile
                                        date={entry.date}
                                        until={entry.until}
                                    />
                                </div>
                                <span
                                    aria-hidden
                                    className="flex flex-col items-center"
                                >
                                    <span
                                        className={cn(
                                            'mt-4 size-3 shrink-0 rounded-full border-2 border-primary-mark',
                                            phase === 'past' &&
                                                'border-muted-foreground bg-muted-foreground',
                                            phase === 'now' &&
                                                'bg-primary-mark',
                                        )}
                                    />
                                    {index < schedule.length - 1 ? (
                                        <span className="-mb-4 w-0.5 flex-1 bg-border" />
                                    ) : null}
                                </span>
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 self-start pt-1 pb-4">
                                    <div className="min-w-0">
                                        <p className="font-semibold wrap-anywhere hyphens-auto">
                                            <Marked>{entry.label}</Marked>
                                        </p>
                                        <p
                                            aria-hidden
                                            className="text-sm text-muted-foreground"
                                        >
                                            {formatRange(
                                                entry.date,
                                                entry.until,
                                            )}
                                        </p>
                                    </div>
                                    {badge ? (
                                        <Badge variant={badge.variant}>
                                            {badge.label}
                                        </Badge>
                                    ) : null}
                                </div>
                            </li>
                        );
                    })}
                </ol>
            ) : (
                <Table scrollLabel={title}>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Datum</TableHead>
                            <TableHead scope="col">Termin</TableHead>
                            {look === 'classic' ? (
                                <TableHead scope="col">Stand</TableHead>
                            ) : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {schedule.map((entry) => (
                            <TableRow key={entry.key}>
                                <TableCell>
                                    {formatRange(entry.date, entry.until)}
                                </TableCell>
                                <TableCell className="whitespace-normal">
                                    <Marked>{entry.label}</Marked>
                                </TableCell>
                                {look === 'classic' ? (
                                    <TableCell>
                                        {PHASES[phaseOf(entry)]?.label ?? '–'}
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </div>
    );
}

const DOCUMENT_TONES: Record<
    GuideDocument['kind'],
    { icon: LucideIcon; tone: GuideTone }
> = {
    Formular: { icon: FileText, tone: 'sky' },
    Broschüre: { icon: BookOpen, tone: 'violet' },
    Information: { icon: Info, tone: 'teal' },
};

function Documents({ items }: { items: GuideDocument[] }) {
    return (
        <ul className="grid gap-3 @2xl:grid-cols-2">
            {items.map((item) => {
                const { icon: Icon, tone } = DOCUMENT_TONES[item.kind];

                return (
                    <li
                        key={item.title}
                        className="flex items-center gap-3 rounded-lg border border-border p-3"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-10 shrink-0 items-center justify-center rounded-lg',
                                ICON_TONES[tone],
                            )}
                        >
                            <Icon className="size-5" />
                        </span>
                        <div className="min-w-0">
                            <p className="font-semibold wrap-anywhere hyphens-auto">
                                <Marked>{item.title}</Marked>
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {item.kind}
                            </p>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

function Paragraphs(): ReactNode {
    return (
        <Table scrollLabel="Paragrafen zum Übertritt">
            <TableHeader>
                <TableRow>
                    <TableHead scope="col">Rechtsgrundlage</TableHead>
                    <TableHead scope="col">Regelungsinhalt</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {LEGAL_PARAGRAPHS.map((row) => (
                    <TableRow key={`${row.paragraph}-${row.law}`}>
                        <TableCell className="whitespace-nowrap">
                            <ExternalAnchor
                                href={row.law === 'VSG' ? VSG_URL : VSV_URL}
                                text={`${row.paragraph} ${row.law}`}
                            />
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            <Marked>{row.content}</Marked>
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
