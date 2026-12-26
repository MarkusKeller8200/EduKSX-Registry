import { Button } from '@eduksx/ui';
import { textarea } from '@/components/mail-placeholders';

export type Tool = 'title' | 'heading' | 'bold' | 'item' | 'row';

const LABELS: Record<Tool, string> = {
    title: 'Titel',
    heading: 'Überschrift',
    bold: 'Fett',
    item: 'Aufzählung',
    row: 'Terminzeile',
};

/** Zeichen vor jeder Zeile der Auswahl. */
const PREFIX: Partial<Record<Tool, string>> = {
    title: '# ',
    heading: '## ',
    item: '- ',
};

/** Jede Zeile wird zur Terminzeile; Leerzeilen (bei mehreren Zeilen) und vorhandene Terminzeilen bleiben. */
function rows(lines: string): string {
    const several = lines.includes('\n');

    return lines
        .split('\n')
        .map((line) =>
            line.startsWith('|') || (several && line.trim() === '')
                ? line
                : `| Datum | ${line.trim() || 'Text'} |`,
        )
        .join('\n');
}

/**
 * Knöpfe der kleinen Auszeichnung (#579): wirken auf die Auswahl im Textfeld bzw. auf die Zeile der Schreibmarke. Wie
 * die Platzhalter nehmen sie den Fokus nicht (mousedown).
 */
export default function TemplateTools({
    fieldId,
    value,
    tools,
    disabled,
    onChange,
}: {
    fieldId: string;
    value: string;
    tools: Tool[];
    disabled?: boolean;
    onChange: (next: string) => void;
}) {
    const apply = (tool: Tool) => {
        const field = textarea(fieldId);
        let start = field?.selectionStart ?? value.length;
        let end = field?.selectionEnd ?? value.length;
        let insert: string;
        let select: [number, number];
        if (tool === 'bold') {
            const chosen = value.slice(start, end) || 'Text';
            // fett gilt je Zeile: Sternchen um den Text jeder Zeile, hinter dem Zeichen für Aufzählung oder Überschrift
            insert = chosen
                .split('\n')
                .map((line) =>
                    line.replace(
                        /^(\s*(?:(?:#+|-) )?)(.*?\S)(\s*)$/,
                        '$1**$2**$3',
                    ),
                )
                .join('\n');
            select = chosen.includes('\n')
                ? [start, start + insert.length]
                : [start + 2, start + 2 + chosen.length];
        } else {
            // ganze Zeilen
            start = value.lastIndexOf('\n', start - 1) + 1;
            const next = value.indexOf('\n', end);
            end = next === -1 ? value.length : next;
            const lines = value.slice(start, end);
            const prefix = PREFIX[tool];
            insert =
                prefix === undefined
                    ? rows(lines)
                    : lines
                          .split('\n')
                          .map((line) => prefix + line.replace(/^(#+|-) /, ''))
                          .join('\n');
            select = [start + insert.length, start + insert.length];
        }
        onChange(value.slice(0, start) + insert + value.slice(end));
        requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(...select);
        });
    };

    return (
        <div
            role="group"
            aria-label="Auszeichnung"
            className="flex flex-wrap gap-2"
        >
            {tools.map((tool) => (
                <Button
                    key={tool}
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => apply(tool)}
                >
                    {LABELS[tool]}
                </Button>
            ))}
        </div>
    );
}
