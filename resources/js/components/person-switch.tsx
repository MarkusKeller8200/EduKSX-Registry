import { EntrySwitch } from '@/components/entry-switch';

/** Wechsel zu einer anderen Person der Klasse, ohne Umweg über die Übersicht (#919). Der Schritt bleibt derselbe. */
export function PersonSwitch({
    persons,
    ...rest
}: {
    persons: { id: string; name: string }[];
    current: string;
    busy: boolean;
    onSelect: (id: string) => void;
}) {
    return (
        <EntrySwitch
            {...rest}
            entries={persons}
            label="Lernende wechseln"
            listLabel="Lernende der Klasse"
            texts={{
                previous: 'Vorherige Person',
                next: 'Nächste Person',
                noPrevious: 'Keine vorherige Person',
                noNext: 'Keine nächste Person',
            }}
        />
    );
}
