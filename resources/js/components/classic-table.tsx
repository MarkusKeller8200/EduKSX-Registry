import {
    Table,
    TableBody,
    TableCaption,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { TablePanel } from '@/components/page-layout';

/** Breite der Spalte «Aktionen» für zwei bzw. drei Knöpfe aus `ButtonRow fixed` */
export const TWO_ACTIONS = 'w-[18.5rem]';
export const THREE_ACTIONS = 'w-[27.5rem]';

/**
 * Tabelle im Rahmen für den Stil «Klassisch»: Titel links, Knöpfe rechts darüber, feste Spaltenbreiten. Tabellen
 * untereinander mit denselben Breiten fluchten so auch untereinander.
 */
export function ClassicTable({
    title,
    note,
    actions,
    columns,
    empty,
    minWidth = 'min-w-[56rem]',
    children,
}: {
    title: string;
    /** Zusatz neben dem Titel, z. B. «freiwillig» oder die Anzahl */
    note?: ReactNode;
    /** Knöpfe rechts über der Tabelle, mehrere in `ButtonRow` */
    actions?: ReactNode;
    columns: { label: string; width?: string }[];
    /** Text ohne Einträge */
    empty: string;
    minWidth?: string;
    /** `TableRow` je Eintrag; leer zeigt `empty` */
    children: ReactNode[];
}) {
    return (
        <TablePanel>
            <div className="flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-border px-4 py-3">
                <div className="flex min-w-0 flex-wrap items-baseline gap-x-2">
                    <h3 className="text-base font-semibold wrap-anywhere">
                        {title}
                    </h3>
                    {note ? (
                        <span className="text-sm text-muted-foreground">
                            {note}
                        </span>
                    ) : null}
                </div>
                {actions}
            </div>
            <Table
                scrollLabel={title}
                className={cn(
                    'table-fixed [&_td]:wrap-anywhere [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4 [&_th:last-child]:pr-4',
                    minWidth,
                )}
            >
                <TableCaption className="sr-only">{title}</TableCaption>
                <TableHeader>
                    <TableRow>
                        {columns.map(({ label, width }) => (
                            <TableHead key={label} className={width}>
                                {label}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {children.length === 0 ? (
                        <TableEmpty colSpan={columns.length}>
                            {empty}
                        </TableEmpty>
                    ) : (
                        children
                    )}
                </TableBody>
            </Table>
        </TablePanel>
    );
}
