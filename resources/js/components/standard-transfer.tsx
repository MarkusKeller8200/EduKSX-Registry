import {
    Badge,
    Button,
    Checkbox,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { PageSection, TablePanel } from '@/components/page-layout';

/** Bereiche der Datei in der Reihenfolge der Seite (#963) */
export type TransferSection = { key: string; label: string };

type Row = { id: string; section: string; group: string; label: string };

/** Einträge je Bereich mit Auswahl, Stand und Aktion; dieselbe Tabelle beim Ausgeben und beim Einlesen; ohne `onChoose` nur zum Ansehen. */
export function TransferTables<T extends Row>({
    sections,
    items,
    chosen = [],
    onChoose,
    selectable = () => false,
    single = () => false,
    state,
    action,
}: {
    sections: TransferSection[];
    items: T[];
    chosen?: string[];
    onChoose?: (ids: string[], on: boolean) => void;
    selectable?: (item: T) => boolean;
    /** nur einzeln wählbar, nie mit «Alle» */
    single?: (item: T) => boolean;
    state: (item: T) => ReactNode;
    action: (item: T) => ReactNode;
}) {
    return sections.map((section) => {
        const rows = items.filter((item) => item.section === section.key);
        const open = rows.filter((item) => selectable(item) && !single(item));
        const picked = open.filter((item) => chosen.includes(item.id));

        return rows.length === 0 ? null : (
            <PageSection
                key={section.key}
                title={section.label}
                columns={1}
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel={section.label}>
                        <TableCaption className="sr-only">
                            {section.label}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                {onChoose ? (
                                    <TableHead className="w-12">
                                        <Checkbox
                                            label={
                                                <span className="sr-only">
                                                    Alle wählbaren wählen
                                                </span>
                                            }
                                            disabled={open.length === 0}
                                            checked={
                                                open.length > 0 &&
                                                picked.length === open.length
                                            }
                                            indeterminate={
                                                picked.length > 0 &&
                                                picked.length < open.length
                                            }
                                            onChange={(e) =>
                                                onChoose(
                                                    open.map((item) => item.id),
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                    </TableHead>
                                ) : null}
                                <TableHead>Eintrag</TableHead>
                                <TableHead className="w-80">Stand</TableHead>
                                <TableHead className="w-40">Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((item) => (
                                <TableRow key={item.id}>
                                    {onChoose ? (
                                        <TableCell>
                                            <Checkbox
                                                label={
                                                    <span className="sr-only">
                                                        {item.label} wählen
                                                    </span>
                                                }
                                                disabled={!selectable(item)}
                                                checked={chosen.includes(
                                                    item.id,
                                                )}
                                                onChange={(e) =>
                                                    onChoose(
                                                        [item.id],
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    ) : null}
                                    <TableHead
                                        scope="row"
                                        className="py-3 font-normal whitespace-normal"
                                    >
                                        <span className="font-medium wrap-anywhere text-foreground">
                                            {item.label}
                                        </span>
                                        {item.group === '' ? null : (
                                            <span className="block text-sm text-muted-foreground">
                                                {item.group}
                                            </span>
                                        )}
                                    </TableHead>
                                    <TableCell className="whitespace-normal">
                                        {state(item)}
                                    </TableCell>
                                    <TableCell>{action(item)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        );
    });
}

export function ViewButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <Button variant="outline" size="sm" onClick={onClick}>
            Ansehen<span className="sr-only">: {label}</span>
        </Button>
    );
}

/** Text oder kurzer Wert, als Text gesetzt und nie als HTML */
export function TransferText({
    title,
    value,
    badge,
}: {
    title: string;
    value: string;
    badge?: string;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-2 rounded-lg border border-border bg-muted/40 p-4">
            <p className="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold">
                {title}
                {badge ? <Badge variant="outline">{badge}</Badge> : null}
            </p>
            {value === '' ? (
                <p className="text-sm text-muted-foreground">leer</p>
            ) : (
                <p className="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">
                    {value}
                </p>
            )}
        </div>
    );
}

export const toggled = (before: string[], ids: string[], on: boolean) =>
    on
        ? [...new Set([...before, ...ids])]
        : before.filter((id) => !ids.includes(id));
