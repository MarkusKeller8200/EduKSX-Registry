import { Alert, DataTable } from '@eduksx/ui';
import { useMemo, useState } from 'react';
import type { DataView } from '@eduksx/ui';
import type { Round } from '@/components/municipality-classes';
import { ListBar, tableColumns } from '@/components/person-list-parts';
import { GRID_CLASS } from '@/lib/grid-table';
import { usePersonTable } from '@/lib/person-list';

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

export const LIST_TITLES = {
    lernende: 'Lernende',
    personal: 'Personal',
} as const;

export type ListKind = keyof typeof LIST_TITLES;

const ABOUT: Record<ListKind, string> = {
    lernende:
        'Zeigt, was Ihre Schulgemeinde selbst erfasst oder hochgeladen hat, bis die Lieferung abgeschlossen ist. Früher Geliefertes kann fehlen. Änderungen der Sekundarschule erscheinen hier nicht. AHV-Nummer, Herkunft, Sprache und besondere Angaben stehen nie in dieser Liste. Kontaktangaben können fehlen. Jeder Abruf wird protokolliert.',
    personal:
        'Zeigt die Klassenlehrpersonen und Schulleitungen Ihrer Schulgemeinde und die Personen Ihrer Schulverwaltung, bis die Lieferung abgeschlossen ist. Die Liste dient dazu, die Lieferung zu prüfen. Jeder Abruf wird protokolliert.',
};

/** Listen der Primarschulgemeinde bis zum Abschluss ihrer Lieferung (#1031, RS12): nur ansehen; geladen erst beim Öffnen. */
export function PrimaryDeliveryList({
    kind,
    rounds,
}: {
    kind: ListKind;
    rounds: Round[];
}) {
    const [chosen, setChosen] = useState<string | null>(null);
    const round = rounds.find((r) => r.id === chosen) ?? rounds[0];

    return (
        <div className="flex min-w-0 flex-col gap-4">
            <p className="max-w-prose text-sm text-muted-foreground">
                {ABOUT[kind]}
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
    rounds: Round[];
    round: Round;
    onRound: (id: string) => void;
}) {
    const url = `/primar/einschulungen/${round.id}/listen/${kind}`;
    const list = usePersonTable(url);
    const { columns, views } = useMemo(() => {
        const own = list.table?.columns ?? [];
        const keys = own.map((c) => c.key);
        const all = { id: 'alle', label: 'Alle Felder', columns: keys };

        return {
            columns: tableColumns(own, ROLES),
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
    }, [kind, list.table]);

    return (
        <>
            <ListBar rounds={rounds} round={round} onRound={onRound} />
            {list.table?.rows.length === 0 ? (
                <Alert>
                    {kind === 'lernende'
                        ? 'Noch keine Lernenden geliefert. Erfassen Sie ein Kind oder laden Sie Ihre Klassenliste hoch; danach erscheint es hier.'
                        : 'Noch kein Personal erfasst. Lehrpersonen und Schulleitungen erfassen Sie unter «Klassen».'}
                </Alert>
            ) : null}
            <DataTable
                key={`${url}:${list.table === null}`}
                caption={`${LIST_TITLES[kind]} der Lieferung`}
                columns={columns}
                rows={list.table?.rows ?? []}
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
