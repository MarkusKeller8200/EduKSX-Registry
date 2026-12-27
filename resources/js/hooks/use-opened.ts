import { useState } from 'react';

/**
 * Gegenstand einer Detailansicht. Geschlossen bleibt sie im DOM, damit der Fokus an den Knopf zurückgeht; `key` baut sie bei
 * jedem Öffnen neu auf.
 */
export function useOpened<T>() {
    const [state, setState] = useState<{
        value: T | null;
        open: boolean;
        key: number;
    }>({ value: null, open: false, key: 0 });

    return {
        ...state,
        show: (value: T) =>
            setState((s) => ({ value, open: true, key: s.key + 1 })),
        close: () => setState((s) => ({ ...s, open: false })),
    };
}
