import { useEffect, useState } from 'react';
import { postJson } from '@/lib/post-json';

export type Run = {
    text: string;
    bold: boolean;
    /** offener Punkt «[OFFEN: …]» oder fehlende Angabe «[fehlt: …]» */
    open?: boolean;
    /** vom System gesetzter Link einer Mail */
    link?: string | null;
};

export type Block = { type: string; runs: Run[]; right?: Run[] };

/**
 * Vorschau des ungespeicherten Texts (#579): fragt kurz nach der letzten Eingabe beim Server nach. Bis die Antwort da
 * ist, bleibt die vorige Vorschau stehen.
 */
export function useTemplatePreview<T>(
    url: string,
    body: Record<string, string>,
): T | null {
    return usePreviewState<T>(url, body).preview;
}

/** Wie `useTemplatePreview`; `failed`: die letzte Anfrage ist gescheitert. */
export function usePreviewState<T>(
    url: string,
    body: Record<string, string>,
): { preview: T | null; failed: boolean } {
    const [failed, setFailed] = useState(false);
    const [preview, setPreview] = useState<T | null>(null);
    const payload = JSON.stringify(body);

    useEffect(() => {
        let current = true;
        const timer = window.setTimeout(() => {
            void postJson<T>(
                url,
                JSON.parse(payload) as Record<string, unknown>,
            )
                .catch(() => null)
                .then((result) => {
                    if (!current) {
                        return;
                    }
                    setFailed(!result?.ok || result.data === null);
                    if (result?.ok && result.data !== null) {
                        setPreview(result.data);
                    }
                });
        }, 400);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
    }, [url, payload]);

    return { preview, failed };
}

/** Stücke als Text setzen: nie als HTML; ein Link ist nur gekennzeichnet, nicht anklickbar. */
function Runs({ runs }: { runs: Run[] }) {
    return runs.map((run, index) => {
        const text = run.link ? (
            <span className="underline underline-offset-4">{run.text}</span>
        ) : (
            run.text
        );
        // die eckige Klammer kennzeichnet die Stelle auch ohne Farbe
        const className = run.open
            ? 'rounded-sm bg-value-amber-soft box-decoration-clone px-0.5 py-0.5 text-value-amber-foreground'
            : undefined;

        return run.bold ? (
            <strong key={index} className={className}>
                {text}
            </strong>
        ) : (
            <span key={index} className={className}>
                {text}
            </span>
        );
    });
}

/** Blöcke einer Vorlage: Titel, Überschrift, Absatz, Aufzählung, zweispaltige Zeile, neue Seite, Unterschriften. */
export default function TemplateBlocks({ blocks }: { blocks: Block[] }) {
    const groups: Block[][] = [];
    for (const block of blocks) {
        const last = groups.at(-1);
        if (
            last &&
            last[0].type === block.type &&
            (block.type === 'item' || block.type === 'row')
        ) {
            last.push(block);
        } else {
            groups.push([block]);
        }
    }

    return (
        <div className="flex min-w-0 flex-col gap-3 text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">
            {groups.map((group, index) => {
                const [block] = group;
                switch (block.type) {
                    case 'title':
                        return (
                            <p key={index} className="text-xl font-semibold">
                                <Runs runs={block.runs} />
                            </p>
                        );
                    case 'heading':
                        return (
                            <p key={index} className="font-semibold">
                                <Runs runs={block.runs} />
                            </p>
                        );
                    case 'item':
                        return (
                            <ul key={index} className="list-disc pl-5">
                                {group.map((item, i) => (
                                    <li key={i}>
                                        <Runs runs={item.runs} />
                                    </li>
                                ))}
                            </ul>
                        );
                    case 'row':
                        return (
                            <dl
                                key={index}
                                className="grid grid-cols-[minmax(0,2fr)_minmax(0,5fr)] gap-x-3 gap-y-1"
                            >
                                {group.map((row, i) => (
                                    <div key={i} className="contents">
                                        <dt>
                                            <Runs runs={row.runs} />
                                        </dt>
                                        <dd>
                                            <Runs runs={row.right ?? []} />
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        );
                    case 'page_break':
                        return (
                            <p
                                key={index}
                                className="border-t border-dashed border-border pt-1 text-center text-xs text-muted-foreground"
                            >
                                neue Seite
                            </p>
                        );
                    case 'signatures':
                        return (
                            <p
                                key={index}
                                className="rounded-md border border-dashed border-border p-3 text-muted-foreground"
                            >
                                Block mit den Unterschriften
                            </p>
                        );
                    default:
                        return (
                            <p key={index}>
                                <Runs runs={block.runs} />
                            </p>
                        );
                }
            })}
        </div>
    );
}
