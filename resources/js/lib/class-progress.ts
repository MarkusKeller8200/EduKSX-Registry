export type ProgressItem = {
    key: string;
    label: string;
    done: number;
    total: number;
    /** Liste der offenen Lernenden, ohne offene alle; null, wo es keine Liste gibt */
    href: string | null;
};

/** Reihenfolge der Arbeit: Unterschrieben wird erst nach dem Abschluss des Formulars. */
const ORDER = ['conversation', 'form', 'submitted', 'signature'];

const WHAT: Record<string, string> = {
    conversation: 'steht das Gespräch noch aus',
    form: 'ist das Formular noch offen',
    submitted: 'fehlt noch der Abschluss',
    signature: 'steht die Unterschrift noch aus',
};

/** Der nächste offene Schritt der Klasse als Satz, null wenn alles erledigt ist. */
export function nextHint(
    items: ProgressItem[],
): { text: string; href: string | null } | null {
    const item = ORDER.map((key) => items.find((i) => i.key === key)).find(
        (i) => i !== undefined && i.done < i.total,
    );
    if (item === undefined) {
        return null;
    }
    const open = item.total - item.done;
    const who =
        item.total === 1
            ? 'Bei einem Kind'
            : open === item.total
              ? `Bei allen ${item.total} Lernenden`
              : `Bei ${open} von ${item.total} Lernenden`;

    return { text: `${who} ${WHAT[item.key]}.`, href: item.href };
}
