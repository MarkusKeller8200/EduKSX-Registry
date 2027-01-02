import { Alert, Button, DataTable } from '@eduksx/ui';
import { EyeOff, LockKeyhole } from '@eduksx/ui/lucide';
import { useMemo, useState } from 'react';
import type { DataView } from '@eduksx/ui';
import type { Round } from '@/components/municipality-classes';
import {
    ExcelExport,
    ListBar,
    tableColumns,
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
    'guardian1_name',
    'guardian1_mobile_phone',
    'guardian1_email',
    'guardian2_name',
    'guardian2_mobile_phone',
    'guardian2_email',
];

const ROLES: Parameters<typeof tableColumns>[1] = {
    role: {
        type: 'select',
        options: ['Klassenlehrperson', 'Schulleitung', 'Schulverwaltung'],
        colors: {
            Klassenlehrperson: 'sky',
            Schulleitung: 'violet',
            Schulverwaltung: 'amber',
        },
    },
};

/** Einschulung mit den freigegebenen Gruppen dieser Person; der Server prüft sie bei jedem Abruf neu */
export type DeliveryRound = Round & { rights: string[]; releasable: boolean };

const GROUPS = [
    { value: 'ahv', label: 'AHV-Nummer' },
    {
        value: 'special',
        label: 'Besondere Angaben wie Sonderschulung, Gesundheit und Konfession',
    },
    { value: 'origins', label: 'Herkunft' },
    { value: 'languages', label: 'Sprache' },
];

/** Neben den geschützten Angaben sichtbar */
const BESIDE_PROTECTED = ['family_name', 'given_name', 'class', 'school'];

export const LIST_TITLES = {
    lernende: 'Lernende',
    personal: 'Personal',
} as const;

export type ListKind = keyof typeof LIST_TITLES;

const ABOUT: Record<ListKind, string> = {
    lernende:
        'Zeigt, was Ihre Schulgemeinde selbst erfasst oder hochgeladen hat, bis die Lieferung abgeschlossen ist. Früher Geliefertes kann fehlen. Änderungen der Sekundarschule erscheinen hier nicht. AHV-Nummer, Herkunft, Sprache und besondere Angaben stehen nicht in dieser Liste. Kontaktangaben können fehlen. Jeder Abruf wird protokolliert.',
    personal:
        'Zeigt die Klassenlehrpersonen und Schulleitungen Ihrer Schulgemeinde und die Personen Ihrer Schulverwaltung, bis die Lieferung abgeschlossen ist. Die Liste dient dazu, die Lieferung zu prüfen. Jeder Abruf wird protokolliert.',
};

/** Listen der Primarschulgemeinde bis zum Abschluss ihrer Lieferung (#1031, RS12), geladen erst beim Öffnen. */
export function PrimaryDeliveryList({
    kind,
    rounds,
}: {
    kind: ListKind;
    rounds: DeliveryRound[];
}) {
    const [chosen, setChosen] = useState<string | null>(null);
    const round = rounds.find((r) => r.id === chosen) ?? rounds[0];

    return (
        <div className="flex min-w-0 flex-col gap-4">
            <p className="max-w-prose text-sm text-muted-foreground">
                {ABOUT[kind]}
                {kind === 'lernende' &&
                    round?.releasable &&
                    ' Die Sekundarschule kann geschützte Angaben für einzelne Personen Ihrer Schulverwaltung freigeben.'}
            </p>
            {round === undefined ? (
                <Alert>
                    Zurzeit ist keine Lieferung offen. Nach dem Abschluss ist
                    diese Liste nicht mehr verfügbar.
                </Alert>
            ) : (
                <ListTable
                    kind={kind}
                    rounds={rounds}
                    round={round}
                    onRound={setChosen}
                />
            )}
        </div>
    );
}

function ListTable({
    kind,
    rounds,
    round,
    onRound,
}: {
    kind: ListKind;
    rounds: DeliveryRound[];
    round: DeliveryRound;
    onRound: (id: string) => void;
}) {
    const url = `/primar/einschulungen/${round.id}/listen/${kind}`;
    const list = usePersonTable(url);
    const released = GROUPS.filter((g) => round.rights.includes(g.value));
    const secret = useProtectedTable(
        `${url}/geschuetzt`,
        'AHV-Nummer, Herkunft, Sprache und besondere Angaben sind besonders geschützt.',
    );
    const open = secret.table !== null;
    const { columns, rows, views } = useMemo(() => {
        const own = list.table?.columns ?? [];
        const plain = list.table?.rows ?? [];
        if (secret.table !== null) {
            const byId = new Map(secret.table.rows.map((row) => [row.id, row]));
            const beside = (key: string) => BESIDE_PROTECTED.includes(key);

            return {
                columns: tableColumns([
                    ...own.filter((c) => beside(c.key)),
                    ...secret.table.columns,
                    ...own
                        .filter((c) => !beside(c.key))
                        .map((c) => ({ ...c, main: false })),
                ]),
                rows: plain.map((row) => ({ ...row, ...byId.get(row.id) })),
                views: [],
            };
        }
        const keys = own.map((c) => c.key);
        const all = { id: 'alle', label: 'Alle Felder', columns: keys };

        return {
            columns: tableColumns(own, ROLES),
            rows: plain,
            views: (kind === 'personal'
                ? [all]
                : [
                      {
                          id: 'kontakt',
                          label: 'Adressen und Eltern',
                          columns: CONTACTS.filter((key) => keys.includes(key)),
                      },
                      all,
                  ]) satisfies DataView[],
        };
    }, [kind, list.table, secret.table]);

    return (
        <>
            <ListBar rounds={rounds} round={round} onRound={onRound}>
                {kind === 'lernende' && released.length > 0 ? (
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
                {round.rights.includes('export') ? (
                    <ExcelExport
                        url={`${url}/excel`}
                        count={list.table?.rows.length ?? null}
                        groups={kind === 'lernende' ? released : undefined}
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
            {list.table?.rows.length === 0 ? (
                <Alert>
                    {kind === 'lernende'
                        ? 'Noch keine Lernenden geliefert. Erfassen Sie ein Kind oder laden Sie Ihre Klassenliste hoch; danach erscheint es hier.'
                        : 'Noch kein Personal erfasst. Lehrpersonen und Schulleitungen erfassen Sie unter «Klassen».'}
                </Alert>
            ) : null}
            <DataTable
                key={`${url}:${open}:${list.table === null}`}
                caption={`${LIST_TITLES[kind]} der Lieferung`}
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
        </>
    );
}
