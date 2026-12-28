import { AlertDialog } from '@eduksx/ui';
import { closingLists } from '@/lib/closing-text';

/** Rückfrage vor dem Abschluss der Einschulung (#869), gleich auf beiden Seiten mit diesem Knopf */
export function ClosingDialog({
    open,
    onOpenChange,
    effects,
    openPoints = [],
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    effects: Parameters<typeof closingLists>[0];
    /** offene Punkte der Abschlusskontrolle */
    openPoints?: string[];
    onConfirm: () => void;
}) {
    const lists = closingLists(effects);
    const first = lists[0]?.title === 'Noch offen' ? lists[0].items : [];
    const all = [
        ...(openPoints.length + first.length > 0
            ? [{ title: 'Noch offen', items: [...openPoints, ...first] }]
            : []),
        ...lists.filter((list) => list.title !== 'Noch offen'),
    ];

    return (
        <AlertDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Einschulung abschliessen?"
            description="Zugänge enden sofort, einige Angaben werden endgültig gelöscht. Fertig unterschriebene Dokumente bleiben. Die Löschfristen beginnen mit dem Sek-Schuljahr."
            confirmLabel="Abschliessen"
            tone="destructive"
            onConfirm={onConfirm}
        >
            <div
                // scrollt auf kleinen Bildschirmen, darum mit der Tastatur erreichbar
                role="region"
                aria-label="Folgen des Abschlusses"
                tabIndex={0}
                className="flex max-h-[50vh] flex-col gap-3 overflow-y-auto text-sm"
            >
                {all.map(({ title, items }) => (
                    <section key={title}>
                        <h3 className="font-semibold">{title}</h3>
                        <ul className="list-disc pl-5">
                            {items.map((item) => (
                                <li key={item}>{item}</li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AlertDialog>
    );
}
