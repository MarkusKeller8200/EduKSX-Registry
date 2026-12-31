import { Badge, DataTable } from '@eduksx/ui';
import { useMemo } from 'react';
import type { Round } from '@/components/municipality-classes';
import {
    ExcelExport,
    ListBar,
    tableColumns,
    type ListRights,
} from '@/components/person-list-parts';
import { GRID_CLASS } from '@/lib/grid-table';
import { usePersonTable } from '@/lib/person-list';

const TONE: Record<string, 'success' | 'warning' | 'outline'> = {
    aktiv: 'success',
    eingeladen: 'warning',
    'wartet auf Bestätigung': 'warning',
};

const CELLS: Parameters<typeof tableColumns>[1] = {
    role: {
        type: 'select',
        options: ['Klassenlehrperson', 'Schulleitung', 'Schulverwaltung'],
        colors: {
            Klassenlehrperson: 'sky',
            Schulleitung: 'violet',
            Schulverwaltung: 'amber',
        },
    },
    access: {
        type: 'select',
        options: [
            'aktiv',
            'eingeladen',
            'wartet auf Bestätigung',
            'gesperrt',
            'kein Zugang',
        ],
        cell: (p) => (
            <Badge variant={TONE[String(p.access)] ?? 'outline'}>
                {p.access}
            </Badge>
        ),
    },
};

/** Klassenlehrpersonen, Schulleitungen und Schulverwaltung einer Schulgemeinde in einer Tabelle (#1029). */
export function MunicipalityStaff({
    base,
    rounds,
    round,
    onRound,
    rights,
}: {
    base: string;
    rounds: Round[];
    round: Round;
    onRound: (id: string) => void;
    rights: ListRights;
}) {
    const url = `${base}/einschulungen/${round.id}/listen/personal`;
    const list = usePersonTable(url);
    const columns = useMemo(
        () => tableColumns(list.table?.columns ?? [], CELLS),
        [list.table],
    );

    return (
        <div className="flex min-w-0 flex-col gap-4">
            <ListBar rounds={rounds} round={round} onRound={onRound}>
                {rights.export ? (
                    <ExcelExport
                        url={`${url}/excel`}
                        count={list.table?.rows.length ?? null}
                    />
                ) : null}
            </ListBar>
            <DataTable
                key={`${url}:${list.table === null}`}
                caption="Personal der Schulgemeinde"
                columns={columns}
                rows={list.table?.rows ?? []}
                views={[
                    {
                        id: 'alle',
                        label: 'Alle Felder',
                        columns: columns.map((c) => c.key),
                    },
                ]}
                loading={list.loading}
                error={list.error}
                onRetry={list.retry}
                exportable={false}
                filterable
                resizable
                reorderable
                scroll="page"
                className={GRID_CLASS}
            />
        </div>
    );
}
