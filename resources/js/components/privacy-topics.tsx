import { cn } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import { ChevronDown, ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { PortalIcon } from '@/components/parent-portal';
import { FOCUS_RING } from '@/lib/focus';

export type PrivacyTopic<T extends string = string> = {
    id: T;
    icon: LucideIcon;
    color: ValueColor;
    title: string;
    content: ReactNode;
};

const ROW =
    'flex min-h-16 w-full items-center gap-4 px-4 py-2.5 text-left hover:bg-muted/50 sm:px-6';
const TITLE =
    'min-w-0 flex-1 font-title text-lg font-bold wrap-anywhere hyphens-auto';

/** Themen auf grossen Bildschirmen: klappen auf, mehrere zugleich; das erste bzw. das aus der Adresse ist offen (#924). */
export function TopicAccordion({
    topics,
    target,
}: {
    topics: PrivacyTopic[];
    target: string | null;
}) {
    const [open, setOpen] = useState<string[]>([target ?? topics[0].id]);
    useEffect(() => {
        if (target !== null) {
            setOpen((ids) => (ids.includes(target) ? ids : [...ids, target]));
            document.getElementById(target)?.scrollIntoView();
        }
    }, [target]);
    const toggle = (id: string) =>
        setOpen((ids) =>
            ids.includes(id) ? ids.filter((i) => i !== id) : [...ids, id],
        );

    return (
        <div className="divide-y divide-border rounded-xl border border-border bg-card text-card-foreground shadow-card">
            {topics.map(({ id, icon, color, title, content }) => {
                const shown = open.includes(id);

                return (
                    <section
                        key={id}
                        id={id}
                        aria-labelledby={`${id}-titel`}
                        className="scroll-mt-24"
                    >
                        <h2 id={`${id}-titel`}>
                            <button
                                type="button"
                                aria-expanded={shown}
                                aria-controls={`${id}-inhalt`}
                                onClick={() => toggle(id)}
                                className={cn(
                                    ROW,
                                    'cursor-pointer rounded-xl',
                                    FOCUS_RING,
                                )}
                            >
                                <PortalIcon icon={icon} color={color} small />
                                <span className={TITLE}>{title}</span>
                                <ChevronDown
                                    aria-hidden
                                    className={cn(
                                        'size-6 shrink-0 text-primary-mark transition-transform motion-reduce:transition-none',
                                        shown && 'rotate-180',
                                    )}
                                />
                            </button>
                        </h2>
                        {/* gedruckt erscheint jedes Thema */}
                        <div
                            id={`${id}-inhalt`}
                            className={cn(
                                'flex-col gap-4 px-6 pb-6 pl-22',
                                shown ? 'flex' : 'hidden print:flex',
                            )}
                        >
                            {content}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}

/** Themen auf dem Handy: Liste von Links, jedes öffnet als eigene Ansicht. `from` erhält nach dem Zurück wieder den Fokus. */
export function TopicList({
    topics,
    from,
}: {
    topics: PrivacyTopic[];
    from: string | null;
}) {
    const last = useRef<HTMLAnchorElement>(null);
    useEffect(() => last.current?.focus(), []);

    return (
        <ul className="divide-y divide-border rounded-xl border border-border bg-card text-card-foreground shadow-card">
            {topics.map(({ id, icon, color, title }) => (
                <li key={id}>
                    <a
                        ref={id === from ? last : undefined}
                        href={`#${id}`}
                        className={cn(ROW, 'rounded-xl', FOCUS_RING)}
                    >
                        <PortalIcon icon={icon} color={color} small />
                        <span className={TITLE}>{title}</span>
                        <ChevronRight
                            aria-hidden
                            className="size-6 shrink-0 text-primary-mark"
                        />
                    </a>
                </li>
            ))}
        </ul>
    );
}

/** Ein Thema als eigene Ansicht auf dem Handy, mit Link zurück zur Liste */
export function TopicView({
    topic,
    back,
}: {
    topic: PrivacyTopic;
    back: string;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => {
        window.scrollTo(0, 0);
        heading.current?.focus({ preventScroll: true });
    }, [topic.id]);

    return (
        <article className="flex flex-col gap-4">
            <a
                href="#themen"
                className={cn(
                    'inline-flex min-h-11 w-fit items-center gap-2 font-semibold text-primary-mark hover:underline',
                    FOCUS_RING,
                )}
            >
                <ChevronLeft className="size-5 shrink-0" aria-hidden />
                {back}
            </a>
            <h1
                ref={heading}
                tabIndex={-1}
                className="font-title text-3xl leading-tight font-bold tracking-tight wrap-anywhere hyphens-auto outline-none"
            >
                {topic.title}
            </h1>
            {topic.content}
        </article>
    );
}
