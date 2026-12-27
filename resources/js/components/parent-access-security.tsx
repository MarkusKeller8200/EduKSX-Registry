import { cn } from '@eduksx/ui';
import { ChevronDown, ShieldCheck } from '@eduksx/ui/lucide';
import { FOCUS_RING } from '@/lib/focus';

const RULES = [
    'Nach 10 falschen Codes ist ein Zugang gesperrt.',
    'Entsperren kann nur die Verwaltung.',
    'Entsperren, Widerrufen und der Vermerk «kein Elternzugang» verlangen eine erneute Zwei-Faktor-Bestätigung, wenn die letzte mehr als 60 Minuten zurückliegt. Beim Entfernen des Vermerks sind es 10 Minuten.',
    'Beim Abschluss der Einschulung werden alle Elternzugänge automatisch gelöscht.',
];

/** Regeln im Stil «Klassisch»: immer offen, als Liste im Abschnitt. */
export function ParentAccessRules() {
    return (
        <ul className="flex list-disc flex-col gap-2 pl-5 text-sm">
            {RULES.map((rule) => (
                <li key={rule} className="max-w-4xl">
                    {rule}
                </li>
            ))}
        </ul>
    );
}

/** Regeln der Elternzugänge (#224, #590), aufklappbar unter der Liste. */
export function ParentAccessSecurity() {
    return (
        <details className="group rounded-xl border border-border bg-muted/60">
            <summary
                className={cn(
                    'flex cursor-pointer list-none items-center gap-3 rounded-xl px-4 py-3 [&::-webkit-details-marker]:hidden',
                    FOCUS_RING,
                )}
            >
                <ShieldCheck className="size-6 text-primary-mark" aria-hidden />
                <h2 className="text-lg font-semibold">
                    Sicherheit und Löschung
                </h2>
                <ChevronDown
                    className="ml-auto size-5 transition-transform group-open:rotate-180"
                    aria-hidden
                />
            </summary>
            <ul className="flex list-disc flex-col gap-2 border-t border-border py-4 pr-4 pl-10 text-sm">
                {RULES.map((rule) => (
                    <li key={rule} className="max-w-3xl">
                        {rule}
                    </li>
                ))}
            </ul>
        </details>
    );
}

/** Die zwei wichtigsten Regeln, solange es noch keine Zugänge gibt. */
export function ParentAccessSecurityNote() {
    return (
        <section
            aria-labelledby="sicherheit-titel"
            className="flex items-center gap-4 rounded-xl border border-border bg-muted/60 p-5 sm:gap-6 sm:px-8"
        >
            <ShieldCheck
                className="size-10 shrink-0 text-primary-mark sm:size-12"
                strokeWidth={1.5}
                aria-hidden
            />
            <div className="flex flex-col gap-1 border-l border-border pl-4 sm:pl-6">
                <h2 id="sicherheit-titel" className="text-lg font-semibold">
                    Sicherheit und Löschung
                </h2>
                <p className="text-sm">
                    Nach 10 falschen Codes kann nur die Verwaltung den Zugang
                    entsperren.
                </p>
                <p className="text-sm">
                    Beim Abschluss der Einschulung werden alle Elternzugänge
                    gelöscht.
                </p>
            </div>
        </section>
    );
}
