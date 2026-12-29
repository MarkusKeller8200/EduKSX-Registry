import { cn } from '@eduksx/ui';
import { Check, CircleAlert, CircleCheck } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';

export type Fact = {
    label: string;
    value: string | null | undefined;
    icon?: LucideIcon;
    /** Text ohne Wert, Vorgabe «–» */
    empty?: string;
    /** ganze Zeile, für längere Texte */
    wide?: boolean;
};

/** Angaben eines abgeschlossenen Formulars zum Lesen (#919): Bezeichnung und Wert statt gesperrter Felder. */
export function Facts({
    items,
    columns = 3,
}: {
    items: Fact[];
    columns?: 2 | 3;
}) {
    return (
        <dl
            className={cn(
                'grid gap-x-6 gap-y-4 sm:grid-cols-2',
                columns === 3 && 'lg:grid-cols-3',
            )}
        >
            {items.map(({ label, value, icon: Icon, empty = '–', wide }) => (
                <div
                    key={label}
                    className={cn(
                        'flex min-w-0 items-center gap-3',
                        wide && 'sm:col-span-full',
                    )}
                >
                    {Icon ? (
                        <Icon
                            aria-hidden
                            className="size-5 shrink-0 text-primary"
                        />
                    ) : null}
                    <div className="min-w-0">
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            className={cn(
                                'wrap-anywhere whitespace-pre-line',
                                !wide && 'font-semibold',
                            )}
                        >
                            {value || empty}
                        </dd>
                    </div>
                </div>
            ))}
        </dl>
    );
}

/** Getroffene Wahl unter allen Möglichkeiten, z. B. Abteilung A · B · C; Haken statt nur Farbe. */
export function ChosenOption({
    label,
    options,
    value,
}: {
    label: string;
    options: { value: string; label: string }[];
    value: string;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1">
            <p className="text-sm text-muted-foreground">{label}</p>
            <ul className="flex flex-wrap gap-2">
                {options.map((option) => {
                    const chosen = option.value === value;

                    return (
                        <li
                            key={option.value}
                            className={cn(
                                'inline-flex min-h-9 min-w-16 items-center justify-center gap-1.5 rounded-md border px-3 text-sm',
                                chosen
                                    ? 'border-primary bg-primary font-semibold text-primary-foreground'
                                    : 'border-border text-muted-foreground',
                            )}
                        >
                            {chosen ? (
                                <Check aria-hidden className="size-4" />
                            ) : null}
                            {option.label}
                            {chosen ? (
                                <span className="sr-only"> (gewählt)</span>
                            ) : null}
                        </li>
                    );
                })}
            </ul>
            {value === '' ? <p className="text-sm">Nicht erfasst</p> : null}
        </div>
    );
}

/** Ergebnis als Zeile: grün mit Haken oder gelb mit Ausrufezeichen. */
export function ResultLine({
    good,
    note,
    children,
}: {
    good: boolean;
    note?: string;
    children: ReactNode;
}) {
    const Icon = good ? CircleCheck : CircleAlert;

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg px-4 py-3 text-sm',
                good
                    ? 'bg-value-emerald-soft text-value-emerald-foreground'
                    : 'bg-value-amber-soft text-value-amber-foreground',
            )}
        >
            <Icon aria-hidden className="size-5 shrink-0" />
            <p className="min-w-0 flex-1 basis-48 font-semibold">{children}</p>
            {note ? <p>{note}</p> : null}
        </div>
    );
}

const names = (type: 'language' | 'region'): Intl.DisplayNames | null =>
    typeof Intl.DisplayNames === 'function'
        ? new Intl.DisplayNames('de-CH', { type })
        : null;

/** «Portugiesisch (pt)»; ein unbekanntes Kürzel bleibt, wie es ist. */
export function codeLabel(type: 'language' | 'region', code: string): string {
    if (code === '') {
        return '';
    }
    try {
        const label = names(type)?.of(
            type === 'region' ? code.toUpperCase() : code.toLowerCase(),
        );

        return label && label.toLowerCase() !== code.toLowerCase()
            ? `${label} (${code})`
            : code;
    } catch {
        return code;
    }
}
