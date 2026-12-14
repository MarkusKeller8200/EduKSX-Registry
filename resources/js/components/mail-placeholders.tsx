import { Badge } from '@eduksx/ui';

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
 * Liste der Platzhalter einer Mail-Vorlage (#315): Name, Bedeutung und Beispiel; ein Klick fügt den Platzhalter an der
 * Schreibmarke ein. Die Knöpfe nehmen den Fokus nicht (mousedown), damit die Schreibmarke im Feld bleibt.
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
            <ul className="flex flex-col gap-2">
                {placeholders.map((p) => {
                    const off =
                        disabled || (target === 'Betreff' && p.bodyOnly);

                    return (
                        <li key={p.name}>
                            <button
                                type="button"
                                disabled={off}
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => onInsert(p.name)}
                                aria-label={`Platzhalter {${p.name}} einfügen: ${p.label}`}
                                className="flex w-full flex-col items-start gap-0.5 rounded-md border border-border px-2.5 py-1.5 text-left text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span className="flex flex-wrap items-center gap-2">
                                    <code className="rounded bg-muted px-1 font-mono text-xs">
                                        {`{${p.name}}`}
                                    </code>
                                    {p.required ? (
                                        <Badge variant="warning">Pflicht</Badge>
                                    ) : null}
                                </span>
                                <span>{p.label}</span>
                                {p.example !== '' ? (
                                    <span className="line-clamp-1 text-xs text-muted-foreground">
                                        z. B. {p.example.split('\n')[0]}
                                    </span>
                                ) : null}
                            </button>
                        </li>
                    );
                })}
            </ul>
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
