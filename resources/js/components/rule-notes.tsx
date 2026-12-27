import { cn } from '@eduksx/ui';
import { ChevronDown, ShieldCheck } from '@eduksx/ui/lucide';
import { useId } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/** Regeln einer Seite, aufklappbar unter dem Inhalt (z. B. «Sicherheit und Löschung»). */
export function RuleDetails({
    title,
    rules,
}: {
    title: string;
    rules: string[];
}) {
    return (
        <details className="group rounded-xl border border-border bg-muted/60">
            <summary
                className={cn(
                    'flex cursor-pointer list-none items-center gap-3 rounded-xl px-4 py-3 [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <ShieldCheck className="size-6 text-primary-mark" aria-hidden />
                <h2 className="text-lg font-semibold">{title}</h2>
                <ChevronDown
                    className="ml-auto size-5 transition-transform group-open:rotate-180"
                    aria-hidden
                />
            </summary>
            <ul className="flex list-disc flex-col gap-2 border-t border-border py-4 pr-4 pl-10 text-sm">
                {rules.map((rule) => (
                    <li key={rule} className="max-w-3xl">
                        {rule}
                    </li>
                ))}
            </ul>
        </details>
    );
}

/** Die wichtigsten Regeln offen sichtbar, solange die Seite noch leer ist. */
export function RuleNote({ title, rules }: { title: string; rules: string[] }) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="flex items-center gap-4 rounded-xl border border-border bg-muted/60 p-5 sm:gap-6 sm:px-8"
        >
            <ShieldCheck
                className="size-10 shrink-0 text-primary-mark sm:size-12"
                strokeWidth={1.5}
                aria-hidden
            />
            <div className="flex flex-col gap-1 border-l border-border pl-4 sm:pl-6">
                <h2 id={id} className="text-lg font-semibold">
                    {title}
                </h2>
                {rules.map((rule) => (
                    <p key={rule} className="text-sm">
                        {rule}
                    </p>
                ))}
            </div>
        </section>
    );
}
