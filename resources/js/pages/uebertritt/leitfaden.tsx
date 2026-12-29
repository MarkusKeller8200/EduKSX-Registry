import { Head, Link, usePage } from '@inertiajs/react';
import {
    Badge,
    Button,
    Card,
    EmptyState,
    Field,
    NativeSelect,
    SearchField,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    FileText,
    GraduationCap,
    Handshake,
    Heart,
    Layers,
    Mail,
    Scale,
    Search,
    ShieldCheck,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useDeferredValue, useEffect, useMemo, useRef, useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { GuideChapterBody, MarkedText } from '@/components/guide-blocks';
import { GuidePrint } from '@/components/guide-print';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import type { SchoolContact } from '@/components/school-address';
import { TextButton } from '@/components/text-button';
import TransitionLayout from '@/layouts/transition-layout';
import { FOCUS_RING } from '@/lib/focus';
import {
    GUIDE_CHAPTERS,
    guideChapter,
    isGuideChapter,
    searchGuide,
    searchWords,
} from '@/lib/guide-content';
import type {
    GuideChapter,
    GuideChapterId,
    GuideHits,
} from '@/lib/guide-content';
import type { ScheduleEntry } from '@/lib/schedule-format';
import type { SharedProps } from '@/types/shared';

type Props = {
    round: string;
    school: SchoolContact;
    /** Leitfaden der Schule (#218, U54): nur https, sonst null */
    guide_url: string | null;
    entries: ScheduleEntry[];
};

const ICONS: Record<GuideChapterId, LucideIcon> = {
    gesamtbeurteilung: BookOpen,
    abteilungen: Layers,
    gespraeche: CalendarCheck,
    uneinigkeit: Handshake,
    beduerfnisse: Heart,
    uebergabe: Users,
    gymnasium: GraduationCap,
    termine: CalendarDays,
    formulare: FileText,
    datenschutz: ShieldCheck,
    recht: Scale,
    kontakt: Mail,
};

const TITLE_ID = 'leitfaden-titel';

/** Kapitel aus dem URL-Fragment (`#termine`), sonst das erste */
function chapterFromHash(): GuideChapterId {
    const id =
        typeof window === 'undefined' ? '' : window.location.hash.slice(1);

    return isGuideChapter(id) ? id : GUIDE_CHAPTERS[0].id;
}

/**
 * Leitfaden für die Primar-Klassenlehrperson (#152, #685), nur nach Anmeldung über Link und Code: Kapitel mit Suche und Druck.
 * Im Stil «Klassisch» stehen die Kapitel wie bisher untereinander.
 */
export default function TransitionGuide({
    round,
    school,
    guide_url: guideUrl,
    entries,
}: Props) {
    const classic = useStil() === 'klassisch';
    const [current, setCurrent] = useState<GuideChapterId>(chapterFromHash);
    const [query, setQuery] = useState('');
    /** Trefferliste offen; nach der Wahl einer Fundstelle zu, die Hervorhebung bleibt */
    const [listing, setListing] = useState(false);
    /** nach dem nächsten Zeichnen anspringen: Fundstelle oder, bei null, die Überschrift */
    const jump = useRef<{ id: GuideChapterId; hit: string | null } | null>(
        null,
    );
    const [jumps, setJumps] = useState(0);
    /** Zeitpunkt des letzten Sprungs, danach folgt die Navigation wieder dem Scrollen */
    const jumpedAt = useRef(0);

    const deferred = useDeferredValue(query);
    const words = useMemo(() => searchWords(deferred), [deferred]);
    const hits = useMemo(
        () =>
            searchGuide(
                words,
                entries.map((e) => e.label),
            ),
        [words, entries],
    );
    const searching = words.length > 0;
    const showHits = listing && searching;
    const content = { school, guideUrl, schedule: entries };
    const chapter = guideChapter(current);

    const open = (id: GuideChapterId, hit: string | null = null) => {
        jump.current = { id, hit };
        jumpedAt.current = Date.now();
        setListing(false);
        setCurrent(id);
        setJumps((n) => n + 1);
        if (window.location.hash !== `#${id}`) {
            // nicht `location.hash`: Inertia setzt danach das Scrollen zurück und die Fundstelle wäre weg
            window.history.replaceState(window.history.state, '', `#${id}`);
        }
    };

    // Link mit Kapitel, z. B. aus der Adresszeile
    useEffect(() => {
        const onHashChange = () => {
            setCurrent(chapterFromHash());
            setListing(false);
        };
        window.addEventListener('hashchange', onHashChange);

        return () => window.removeEventListener('hashchange', onHashChange);
    }, []);

    useEffect(() => {
        const target = jump.current;
        jump.current = null;
        if (target === null) {
            return;
        }
        const section = document.getElementById(
            classic ? target.id : 'leitfaden-kapitel',
        );
        const heading = section?.querySelector<HTMLElement>('h2');
        heading?.setAttribute('tabindex', '-1');
        heading?.focus({ preventScroll: true });
        const hit =
            target.hit === null
                ? null
                : [
                      ...(section?.querySelectorAll<HTMLElement>(
                          '[data-guide-hit]',
                      ) ?? []),
                  ].find((el) => el.dataset.guideHit === target.hit);
        if (hit) {
            hit.scrollIntoView({ block: 'center' });
        } else if (
            classic ||
            (section !== null && section.getBoundingClientRect().top < 0)
        ) {
            // steht der Anfang schon im Bild, springt nichts
            section?.scrollIntoView({ block: 'start' });
        }
    }, [jumps, classic]);

    // «Klassisch» zeigt alle Kapitel: Die Navigation folgt dem Scrollen
    useEffect(() => {
        if (!classic || showHits) {
            return;
        }
        const follow = () => {
            if (Date.now() - jumpedAt.current < 500) {
                return; // eben gewählt: gilt, auch wenn das Kapitel nicht bis oben rückt
            }
            const { scrollHeight, clientHeight } = document.documentElement;
            const atEnd =
                window.scrollY > 0 &&
                window.scrollY + clientHeight >= scrollHeight - 2;
            // das letzte Kapitel, das im oberen Drittel begonnen hat; kurze Schlusskapitel rücken nie so weit hinauf
            const reached = GUIDE_CHAPTERS.filter(({ id }) => {
                const top = document
                    .getElementById(id)
                    ?.getBoundingClientRect().top;

                return top !== undefined && (atEnd || top <= clientHeight / 3);
            });
            setCurrent((reached.at(-1) ?? GUIDE_CHAPTERS[0]).id);
        };
        window.addEventListener('scroll', follow, { passive: true });

        return () => window.removeEventListener('scroll', follow);
    }, [classic, showHits]);

    const print = (
        <GuidePrint
            chapter={classic ? undefined : chapter}
            round={round}
            {...content}
        />
    );
    const backToHits =
        searching && !showHits ? (
            <TextButton
                icon={<Search aria-hidden />}
                onClick={() => setListing(true)}
            >
                Zurück zu den Treffern
            </TextButton>
        ) : null;

    return (
        <TransitionLayout>
            <Head title="Leitfaden Übertritt – Übertritt" />
            <PictureHero
                eyebrow={round}
                title="Leitfaden zum Übertritt"
                page="teacher_guide"
            />
            <div className="grid items-start gap-5 lg:grid-cols-[17rem_minmax(0,1fr)]">
                <Card
                    className={cn(
                        'flex flex-col gap-4 p-4 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-8.5rem)] lg:overflow-y-auto',
                        classic && 'shadow-none',
                    )}
                >
                    <SearchField
                        aria-label="Leitfaden durchsuchen"
                        placeholder="Leitfaden durchsuchen"
                        value={query}
                        onValueChange={(next) => {
                            setQuery(next);
                            setListing(true);
                        }}
                    />
                    <div className="lg:hidden">
                        <Field label="Kapitel">
                            <NativeSelect
                                value={current}
                                onChange={(e) => {
                                    if (isGuideChapter(e.target.value)) {
                                        open(e.target.value);
                                    }
                                }}
                            >
                                {GUIDE_CHAPTERS.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.nav}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                    <ChapterNav
                        current={showHits ? null : current}
                        hits={searching ? hits : null}
                        onOpen={open}
                    />
                </Card>
                <div className="flex min-w-0 flex-col gap-5">
                    <p role="status" className="sr-only">
                        {showHits ? hitsText(hits) : ''}
                    </p>
                    {showHits ? (
                        <Hits hits={hits} words={words} onOpen={open} />
                    ) : classic ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                {backToHits}
                                <div className="ml-auto">{print}</div>
                            </div>
                            {GUIDE_CHAPTERS.map((c, index) => (
                                <PageSection
                                    key={c.id}
                                    id={c.id}
                                    number={index + 1}
                                    title={c.title}
                                    panel={false}
                                >
                                    <GuideChapterBody
                                        chapter={c}
                                        look="classic"
                                        words={words}
                                        {...content}
                                    />
                                    <ChapterLinks chapter={c} />
                                </PageSection>
                            ))}
                        </>
                    ) : (
                        <Card
                            id="leitfaden-kapitel"
                            role="region"
                            aria-labelledby={TITLE_ID}
                            className="flex scroll-mt-20 flex-col gap-5 p-4 sm:p-6"
                        >
                            {backToHits}
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <h2
                                    id={TITLE_ID}
                                    className="min-w-0 flex-1 basis-60 font-title text-2xl font-bold wrap-anywhere hyphens-auto outline-none"
                                >
                                    <MarkedText
                                        text={chapter.title}
                                        words={words}
                                    />
                                </h2>
                                {print}
                            </div>
                            <GuideChapterBody
                                // je Kapitel neu: offene Karten gehören zum Kapitel
                                key={chapter.id}
                                chapter={chapter}
                                look="rich"
                                words={words}
                                {...content}
                            />
                            <ChapterLinks chapter={chapter} />
                            <Neighbours current={current} onOpen={open} />
                        </Card>
                    )}
                </div>
            </div>
        </TransitionLayout>
    );
}

const countText = (n: number): string =>
    n === 1 ? '1 Treffer' : `${n} Treffer`;

function hitsText(hits: GuideHits[]): string {
    const total = hits.reduce((sum, { texts }) => sum + texts.length, 0);

    return total === 0
        ? 'Keine Treffer'
        : `${countText(total)} in ${hits.length === 1 ? '1 Kapitel' : `${hits.length} Kapiteln`}`;
}

/** Kapitel als Liste, ab «lg» fest neben dem Inhalt; während der Suche mit der Anzahl Treffer. */
function ChapterNav({
    current,
    hits,
    onOpen,
}: {
    current: GuideChapterId | null;
    hits: GuideHits[] | null;
    onOpen: (id: GuideChapterId) => void;
}) {
    return (
        <nav aria-label="Kapitel des Leitfadens" className="hidden lg:block">
            <ul className="flex flex-col">
                {GUIDE_CHAPTERS.map(({ id, nav }) => {
                    const Icon = ICONS[id];
                    const count =
                        hits?.find((h) => h.chapter.id === id)?.texts.length ??
                        0;
                    const active = id === current;

                    return (
                        <li
                            key={id}
                            className="border-b border-border last:border-b-0"
                        >
                            <a
                                href={`#${id}`}
                                aria-current={active ? 'true' : undefined}
                                onClick={(e) => {
                                    e.preventDefault();
                                    onOpen(id);
                                }}
                                className={cn(
                                    'my-0.5 flex min-h-10 items-center gap-3 rounded-lg px-3 py-1.5 text-sm hover:bg-muted',
                                    active &&
                                        'bg-secondary font-semibold text-secondary-foreground hover:bg-secondary',
                                    FOCUS_RING,
                                )}
                            >
                                <Icon
                                    className="size-5 shrink-0 text-link"
                                    aria-hidden
                                />
                                <span className="min-w-0 flex-1">{nav}</span>
                                {count > 0 ? (
                                    <Badge variant="outline">
                                        {count}
                                        <span className="sr-only">
                                            {' '}
                                            Treffer
                                        </span>
                                    </Badge>
                                ) : null}
                            </a>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

function Hits({
    hits,
    words,
    onOpen,
}: {
    hits: GuideHits[];
    words: string[];
    onOpen: (id: GuideChapterId, hit: string) => void;
}) {
    if (hits.length === 0) {
        return (
            <EmptyState
                icon={<Search />}
                title="Keine Treffer"
                description="Versuchen Sie es mit einem kürzeren oder einem anderen Wort."
            />
        );
    }

    return (
        <Card className="flex flex-col gap-5 p-4 sm:p-6">
            <h2 className="font-title text-2xl font-bold">{hitsText(hits)}</h2>
            {hits.map(({ chapter, texts }) => (
                <section key={chapter.id} className="flex flex-col gap-2">
                    <h3 className="font-semibold">{chapter.nav}</h3>
                    <ul className="flex flex-col divide-y divide-border rounded-lg border border-border">
                        {texts.map((text) => (
                            <li key={text}>
                                <button
                                    type="button"
                                    onClick={() => onOpen(chapter.id, text)}
                                    className={cn(
                                        'flex w-full cursor-pointer items-center gap-3 rounded-lg px-4 py-3 text-left hover:bg-muted',
                                        FOCUS_RING,
                                    )}
                                >
                                    <span className="min-w-0 flex-1">
                                        <MarkedText text={text} words={words} />
                                    </span>
                                    <ChevronRight
                                        className="size-4 shrink-0"
                                        aria-hidden
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </Card>
    );
}

/** Wege in der Anwendung, die zum Kapitel gehören */
function ChapterLinks({ chapter }: { chapter: GuideChapter }) {
    const { parentAccess } = usePage<SharedProps>().props;
    const links = (chapter.links ?? []).filter(
        (link) => !link.parents || parentAccess === true,
    );
    if (links.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            <h3 className="font-semibold">Direkt öffnen</h3>
            <ButtonRow>
                {links.map((link) => (
                    <Link
                        key={link.href}
                        href={link.href}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        {link.label}
                        <ArrowRight className="size-4" aria-hidden />
                    </Link>
                ))}
            </ButtonRow>
        </div>
    );
}

/** Vorheriges und nächstes Kapitel */
function Neighbours({
    current,
    onOpen,
}: {
    current: GuideChapterId;
    onOpen: (id: GuideChapterId) => void;
}) {
    const index = GUIDE_CHAPTERS.findIndex((c) => c.id === current);
    const previous = GUIDE_CHAPTERS[index - 1];
    const next = GUIDE_CHAPTERS[index + 1];

    return (
        <div className="grid gap-2 border-t border-border pt-4 sm:grid-cols-2">
            {previous ? (
                <Button
                    variant="ghost"
                    className="h-auto min-h-9 justify-start"
                    onClick={() => onOpen(previous.id)}
                >
                    <ChevronLeft className="size-4" aria-hidden />
                    <span className="sr-only">Vorheriges Kapitel: </span>
                    {previous.nav}
                </Button>
            ) : null}
            {next ? (
                <Button
                    variant="ghost"
                    className="h-auto min-h-9 justify-end sm:col-start-2"
                    onClick={() => onOpen(next.id)}
                >
                    <span className="sr-only">Nächstes Kapitel: </span>
                    {next.nav}
                    <ChevronRight className="size-4" aria-hidden />
                </Button>
            ) : null}
        </div>
    );
}
