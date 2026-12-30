import { useRef, useState } from 'react';
import { useBackGuard } from '@/hooks/use-back-guard';
import { matchesName } from '@/lib/second-talk';
import type { TalkCase, TalkState } from '@/types/second-talk';

export type TalkList = ReturnType<typeof useTalkList>;

const unassigned = (row: TalkCase) =>
    row.state === 'recorded' || row.state === 'requested';

const matchesFilter = (row: TalkCase, filter: string) =>
    filter === 'all' ||
    (filter === 'unassigned' && unassigned(row)) ||
    (filter === 'dated' && row.state === 'scheduled') ||
    row.state === filter;

/** Suche, Filter und gewählter Fall der Zweitgespräche (#702); nichts davon steht in der Adresse. */
export function useTalkList(rows: TalkCase[]) {
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [selected, select] = useState<string | null>(null);
    // Fall mit nicht gespeicherten Eingaben: bleibt offen, auch wenn Suche oder Filter ihn ausblenden
    const [edited, setEdited] = useState<string | null>(null);
    const [discard, setDiscard] = useState<(() => void) | null>(null);
    useBackGuard(edited !== null, (go) => setDiscard(() => go));
    const [editing, setEditing] = useState<string | null>(null);
    /** nach dem Speichern: Fokus auf die neu aufgebaute Planung */
    const refocus = useRef(false);
    const shown = rows.filter(
        (row) => matchesFilter(row, filter) && matchesName(row.name, search),
    );

    return {
        rows,
        shown,
        search,
        setSearch,
        filter,
        setFilter,
        /** gewählter Fall, sonst der erste ohne Lehrperson */
        current:
            rows.find((row) => row.id === edited) ??
            shown.find((row) => row.id === selected) ??
            shown.find(unassigned) ??
            shown[0] ??
            null,
        /** Fall öffnen; mit offenen Eingaben bei einem anderen zuerst nachfragen */
        open: (id: string, then?: () => void) => {
            const go = () => {
                setEdited((current) => (current === id ? current : null));
                select(id);
                then?.();
            };
            if (edited !== null && edited !== id) {
                setDiscard(() => go);
            } else {
                go();
            }
        },
        edited,
        setEdited,
        discard,
        keep: () => setDiscard(null),
        refocus,
        /** Stil «Klassisch»: Fall im Fenster */
        editing,
        setEditing,
        count: (state: TalkState) =>
            rows.filter((row) => row.state === state).length,
        cases: rows.filter((row) => row.state !== 'cancelled').length,
        unassigned: rows.filter(unassigned).length,
        dated: rows.filter((row) => row.state === 'scheduled').length,
        reset: () => {
            setSearch('');
            setFilter('all');
        },
    };
}
