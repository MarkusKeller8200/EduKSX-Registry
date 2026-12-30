import { Link } from '@inertiajs/react';
import { Alert, TableCell, TableRow, buttonClasses, cn } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { ArrowRight } from '@eduksx/ui/lucide';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { FOCUS_RING } from '@/lib/focus';
import { kinder } from '@/lib/kinder';

export type ClassChoiceRow = {
    id: string;
    name: string;
    /** Schule bzw. Schulhaus */
    place: string;
    children: number;
    state: string;
};

/** Klasse wählen, bevor die Seite ihre Kinder zeigt: im Stil «Klassisch» als Tabelle, sonst als Kacheln. */
export function ClassChoice({
    classic,
    title,
    placeLabel,
    empty,
    rows,
    selected,
    href,
}: {
    classic: boolean;
    title: string;
    placeLabel: string;
    empty: string;
    rows: ClassChoiceRow[];
    selected: string | null;
    href: (id: string) => string;
}) {
    if (classic) {
        return (
            <ClassicTable
                title={title}
                empty={empty}
                columns={[
                    { label: 'Klasse', width: 'w-48' },
                    { label: placeLabel },
                    { label: 'Kinder', width: 'w-24', numeric: true },
                    { label: 'Stand', width: 'w-64' },
                    { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {rows.map((row) => (
                    <TableRow
                        key={row.id}
                        data-state={
                            row.id === selected ? 'selected' : undefined
                        }
                    >
                        <TableCell className="font-medium">
                            {row.name}
                        </TableCell>
                        <TableCell>{row.place || '–'}</TableCell>
                        <TableCell numeric>{row.children}</TableCell>
                        <TableCell>{row.state}</TableCell>
                        <TableCell>
                            <ButtonRow
                                stack={false}
                                className={BUTTON_COLUMNS[1]}
                            >
                                <Link
                                    href={href(row.id)}
                                    preserveScroll
                                    aria-current={
                                        row.id === selected ? 'true' : undefined
                                    }
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    Ansehen
                                    <span className="sr-only">
                                        : {row.name} {row.place}
                                    </span>
                                </Link>
                            </ButtonRow>
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        );
    }

    return rows.length === 0 ? (
        <Alert variant="info">{empty}</Alert>
    ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {rows.map((row) => (
                <li key={row.id}>
                    <Link
                        href={href(row.id)}
                        preserveScroll
                        aria-current={row.id === selected ? 'true' : undefined}
                        className={cn(
                            'flex h-full items-center gap-3 rounded-xl border bg-card p-4 shadow-card hover:bg-muted',
                            row.id === selected
                                ? 'border-2 border-foreground'
                                : 'border-border',
                            FOCUS_RING,
                        )}
                    >
                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                            <span className="font-title text-lg font-bold wrap-anywhere">
                                {row.name}
                            </span>
                            {row.place ? (
                                <span className="text-sm wrap-anywhere text-muted-foreground">
                                    {row.place}
                                </span>
                            ) : null}
                            <span className="text-sm">
                                {kinder(row.children)}, {row.state}
                            </span>
                        </span>
                        <ArrowRight className="size-4 shrink-0" aria-hidden />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
