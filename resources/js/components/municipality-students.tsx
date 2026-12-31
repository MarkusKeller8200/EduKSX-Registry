import { Link } from '@inertiajs/react';
import { Alert, Badge, Button, DataTable } from '@eduksx/ui';
import { EyeOff, LockKeyhole } from '@eduksx/ui/lucide';
import { useMemo } from 'react';
import type { DataView } from '@eduksx/ui';
import type { Round } from '@/components/municipality-classes';
import {
    ExcelExport,
    ListBar,
    tableColumns,
    type ListRights,
} from '@/components/person-list-parts';
import { GRID_CLASS } from '@/lib/grid-table';
import { usePersonTable, useProtectedTable } from '@/lib/person-list';

const CONTACTS = [
    'family_name',
    'given_name',
    'class',
    'street_address',
    'postal_code',
    'locality',
    'contact_protected',
    'guardian1_name',
    'guardian1_mobile_phone',
    'guardian1_email',
    'guardian2_name',
    'guardian2_mobile_phone',
    'guardian2_email',
];

/** Neben den geschützten Angaben sichtbar */
const BESIDE_PROTECTED = [
    'family_name',
    'given_name',
    'status',
    'class',
    'school',
    'contact_protected',
];

const CELLS: Parameters<typeof tableColumns>[1] = {
    family_name: {
        cell: (s) => (
            <Link
                href={`/verwaltung/kinder/${s.id}`}
                className="font-medium text-link hover:underline"
            >
                {s.family_name}
            </Link>
        ),
    },
    status: {
        cell: (s) =>
            s.status === null ? null : (
                <Badge variant="outline">{s.status}</Badge>
            ),
    },
    contact_protected: {
        cell: (s) =>
            s.contact_protected === null ? null : (
                <Badge variant="warning">{s.contact_protected}</Badge>
            ),
    },
    missing: {
        cell: (s) =>
            s.missing === 0 ? (
                <Badge variant="success">vollständig</Badge>
            ) : (
                <Badge variant="warning">{s.missing} fehlen</Badge>
            ),
    },
};

/**
 * Alle Lernenden der Schulgemeinde in einer Einschulung als Tabelle im Stil einer Tabellenkalkulation (#1029). Geladen erst beim
 * Öffnen; geschützte Angaben erst nach dem Knopf und einer neuen Bestätigung mit dem zweiten Faktor.
 */
export function MunicipalityStudents({
    base,
    rounds,
    round,
    onRound,
    rights,
}: {
    /** Adresse der Schulgemeinde */
    base: string;
    rounds: Round[];
    round: Round;
    onRound: (id: string) => void;
    rights: ListRights;
}) {
    const url = `${base}/einschulungen/${round.id}/listen/lernende`;
    const list = usePersonTable(url);
    const secret = useProtectedTable(`${url}/geschuetzt`);
    const { columns, rows, views } = useMemo(() => {
        const own = list.table?.columns ?? [];
        const plain = list.table?.rows ?? [];
        if (secret.table === null) {
            const keys = own.map((c) => c.key);

            return {
                columns: tableColumns(own, CELLS),
                rows: plain,
                views: [
                    {
                        id: 'kontakt',
                        label: 'Adressen und Eltern',
                        columns: CONTACTS.filter((key) => keys.includes(key)),
                    },
                    { id: 'alle', label: 'Alle Felder', columns: keys },
                ] satisfies DataView[],
            };
        }
        const byId = new Map(secret.table.rows.map((row) => [row.id, row]));
        const beside = (key: string) => BESIDE_PROTECTED.includes(key);

        return {
            columns: tableColumns(
                [
                    ...own
                        .filter((c) => beside(c.key))
                        .map((c) => ({ ...c, main: true })),
                    ...secret.table.columns,
                    ...own
                        .filter((c) => !beside(c.key))
                        .map((c) => ({ ...c, main: false })),
                ],
                CELLS,
            ),
            rows: plain.map((row) => ({ ...row, ...byId.get(row.id) })),
            views: [],
        };
    }, [list.table, secret.table]);
    const open = secret.table !== null;

    return (
        <div className="flex min-w-0 flex-col gap-4">
            <ListBar rounds={rounds} round={round} onRound={onRound}>
                {rights.protected ? (
                    <Button
                        variant="outline"
                        loading={secret.busy}
                        disabled={secret.busy || rows.length === 0}
                        onClick={open ? secret.hide : () => void secret.show()}
                    >
                        {open ? <EyeOff /> : <LockKeyhole />}
                        {open
                            ? 'Geschützte Angaben ausblenden'
                            : 'Geschützte Angaben anzeigen'}
                    </Button>
                ) : null}
                {rights.export ? (
                    <ExcelExport
                        url={`${url}/excel`}
                        count={list.table?.rows.length ?? null}
                        options={{ protected: rights.protected }}
                    />
                ) : null}
            </ListBar>
            <div role="status">
                {open ? (
                    <Alert
                        variant="warning"
                        title="Geschützte Angaben sichtbar"
                    >
                        Sie werden nach 10 Minuten wieder ausgeblendet. Der
                        Abruf ist protokolliert.
                    </Alert>
                ) : null}
            </div>
            {secret.error !== null ? (
                <Alert variant="destructive">{secret.error}</Alert>
            ) : null}
            <DataTable
                // andere Spalten, darum neu aufgebaut
                key={`${url}:${open}:${list.table === null}`}
                caption="Lernende der Schulgemeinde"
                columns={columns}
                rows={rows}
                views={views}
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
