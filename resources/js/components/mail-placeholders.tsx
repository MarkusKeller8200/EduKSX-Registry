import { Badge, Field, Input } from '@eduksx/ui';
import { useState } from 'react';

export type Placeholder = {
    /** Name ohne Klammern, z. B. «klasse» */
    name: string;
    label: string;
    /** Beispielwert für die Vorschau (erfunden bzw. Angaben der Schule) */
    example: string;
    /** Pflicht: Registry setzt ihn immer ein; fehlt er im Text, folgt er am Schluss */
    required: boolean;
    /** nur im Text erlaubt, nicht im Betreff (Links, Codes, Signatur) */
    bodyOnly: boolean;
    /** Überschrift in der Legende */
    group: string;
};

const TOKEN = /\{([a-z_]+)\}/g;

/** Platzhalter durch Beispielwerte ersetzen; fehlende Pflicht-Platzhalter folgen am Schluss (wie beim Versand). */
export function renderExample(
    text: string,
    placeholders: Placeholder[],
    appendRequired: boolean,
): string {
    const byName = new Map(placeholders.map((p) => [p.name, p]));
    let out = text.replace(/\r\n?/g, '\n');
    if (appendRequired) {
        const missing = placeholders.filter(
            (p) => p.required && !out.includes(`{${p.name}}`),
        );
        // Signatur zuletzt
        missing.sort(
            (a, b) =>
                Number(a.name === 'signatur') - Number(b.name === 'signatur'),
        );
        for (const p of missing) {
            out = `${out.trimEnd()}\n\n{${p.name}}`;
        }
    }

    return out
        .replace(TOKEN, (match, name: string) =>
            byName.has(name) ? byName.get(name)!.example : match,
        )
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

/** Platzhalter im Text, die es nicht gibt. */
export function unknownTokens(
    text: string,
    placeholders: Placeholder[],
): string[] {
    const known = new Set(placeholders.map((p) => p.name));

    return [...new Set([...text.matchAll(TOKEN)].map((m) => m[1]))].filter(
        (name) => !known.has(name),
    );
}

/**
 * Legende der Platzhalter einer Mail- oder Dokumentvorlage (#315, #579): nach Gruppen und durchsuchbar, mit Name,
 * Bedeutung und Beispiel; ein Klick fügt den Platzhalter an der Schreibmarke ein. Die Knöpfe nehmen den Fokus nicht
 * (mousedown), damit die Schreibmarke im Feld bleibt.
 */
export default function MailPlaceholders({
    placeholders,
    target,
    onInsert,
    disabled = false,
}: {
    placeholders: Placeholder[];
    /** Feld, in das eingefügt wird (Anzeige) */
    target: string;
    onInsert: (name: string) => void;
    disabled?: boolean;
}) {
    const [search, setSearch] = useState('');
    const needle = search.trim().toLowerCase();
    const found = placeholders.filter((p) =>
        `{${p.name}} ${p.label} ${p.example}`.toLowerCase().includes(needle),
    );
    const groups = [...new Set(found.map((p) => p.group))];

    return (
        <aside
            aria-label="Platzhalter"
            className="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-card p-4"
        >
            <h3 className="text-sm font-semibold">
                Platzhalter
                <span className="ml-2 font-normal text-muted-foreground">
                    einfügen in {target}
                </span>
            </h3>
            <Field label="Platzhalter suchen">
                <Input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </Field>
            <p aria-live="polite" className="sr-only">
                {found.length} Platzhalter
            </p>
            {found.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Kein Platzhalter passt zur Suche.
                </p>
            ) : null}
            <div
                tabIndex={0}
                role="group"
                aria-label="Liste der Platzhalter"
                className="relative flex max-h-96 flex-col gap-3 overflow-y-auto p-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:max-h-[36rem]"
            >
                {groups.map((group) => (
                    <section key={group}>
                        <h4 className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            {group}
                        </h4>
                        <ul className="flex flex-col gap-2">
                            {found
                                .filter((p) => p.group === group)
                                .map((p) => {
                                    const off =
                                        disabled ||
                                        (target === 'Betreff' && p.bodyOnly);

                                    return (
                                        <li key={p.name}>
                                            <button
                                                type="button"
                                                disabled={off}
                                                onMouseDown={(e) =>
                                                    e.preventDefault()
                                                }
                                                onClick={() => onInsert(p.name)}
                                                className="flex w-full flex-col items-start gap-0.5 rounded-md border border-border px-2.5 py-1.5 text-left text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <span className="sr-only">
                                                        Einfügen:{' '}
                                                    </span>
                                                    <code className="rounded bg-muted px-1 font-mono text-xs">
                                                        {`{${p.name}}`}
                                                    </code>
                                                    {p.required ? (
                                                        <Badge variant="warning">
                                                            Pflicht
                                                        </Badge>
                                                    ) : null}
                                                </span>
                                                <span>{p.label}</span>
                                                {p.example !== '' ? (
                                                    <span className="line-clamp-1 text-xs text-muted-foreground">
                                                        z. B.{' '}
                                                        {
                                                            p.example.split(
                                                                '\n',
                                                            )[0]
                                                        }
                                                    </span>
                                                ) : null}
                                            </button>
                                        </li>
                                    );
                                })}
                        </ul>
                    </section>
                ))}
            </div>
        </aside>
    );
}

/** Text an der Schreibmarke eines Feldes einfügen und die Marke dahinter setzen. */
/** Textfeld per id (Textarea aus @eduksx/ui nimmt keinen ref); null, wenn es fehlt. */
export function textarea(id: string): HTMLTextAreaElement | null {
    const element = document.getElementById(id);

    return element instanceof HTMLTextAreaElement ? element : null;
}

export function insertAt(
    field: HTMLInputElement | HTMLTextAreaElement | null,
    value: string,
    token: string,
    set: (next: string) => void,
): void {
    const start = field?.selectionStart ?? value.length;
    const end = field?.selectionEnd ?? value.length;
    set(value.slice(0, start) + token + value.slice(end));
    requestAnimationFrame(() => {
        field?.focus();
        field?.setSelectionRange(start + token.length, start + token.length);
    });
}
