import { normalizeSearch } from '@eduksx/ui';
import { useCallback, useRef, useState } from 'react';
import { useBackGuard } from '@/hooks/use-back-guard';
import { FILTERS, FILTER_KEYS, type FilterKey } from '@/lib/board-case';
import type { BoardCase, BoardStep, StepKey } from '@/types/board-case';

/** Überschrift über den Eingaben; erhält den Fokus, wenn ein Schritt gewählt oder gespeichert ist */
export const STEP_HEADING = 'schritt-titel';

const focusHeading = () =>
    // erst nach dem Rendern des neuen Schritts
    setTimeout(() => document.getElementById(STEP_HEADING)?.focus(), 0);

/**
 * Filter, Suche und Auswahl für «Schulpflege und Rekurse» (#706), gleich für beide Fassungen. Alles bleibt im Browser, nichts
 * steht in der Adresse. Ohne eigene Wahl zeigt die Seite den Schritt, der an der Reihe ist.
 */
export function useBoardCases(cases: BoardCase[]) {
    const [filter, setFilter] = useState<FilterKey>('all');
    const [search, setSearch] = useState('');
    const [chosen, setChosen] = useState<string | null>(null);
    // undefined: Schritt an der Reihe; null: Eingaben geschlossen
    const [step, setStep] = useState<StepKey | null | undefined>(undefined);
    // in Bearbeitung oder eben gespeichert: bleibt sichtbar, auch wenn der Fall nicht mehr zum Filter passt
    const [kept, setKept] = useState<string | null>(null);
    const dirty = useRef(false);
    const [waiting, setWaiting] = useState<(() => void) | null>(null);
    useBackGuard(dirty, (go) => setWaiting(() => go));

    const query = normalizeSearch(search.trim());
    const found = cases.filter((c) =>
        normalizeSearch(`${c.display_name} ${c.name} ${c.class}`).includes(
            query,
        ),
    );
    const shown = cases.filter(
        (c) =>
            c.id === kept || (found.includes(c) && FILTERS[filter].matches(c)),
    );
    const current = shown.find((c) => c.id === chosen) ?? shown[0] ?? null;
    const currentId = current?.id ?? null;
    const key = step === undefined ? current?.current_step : step;
    const currentStep: BoardStep | null =
        current?.steps.find((s) => s.key === key && s.open) ?? null;

    const currentKey = currentStep?.key ?? null;

    /** Wechsel erst nach Rückfrage, wenn Eingaben noch nicht gespeichert sind */
    const guarded = (change: () => void) => {
        if (dirty.current) {
            setWaiting(() => change);
        } else {
            change();
        }
    };

    return {
        filter,
        search,
        shown,
        current,
        currentStep,
        counts: Object.fromEntries(
            FILTER_KEYS.map((k) => [
                k,
                found.filter(FILTERS[k].matches).length,
            ]),
        ) as Record<FilterKey, number>,
        setFilter: (next: FilterKey) =>
            guarded(() => {
                setFilter(next);
                setKept(null);
                setStep(undefined);
            }),
        setSearch: (next: string) =>
            guarded(() => {
                setSearch(next);
                setKept(null);
            }),
        reset: () => {
            setFilter('all');
            setSearch('');
            setKept(null);
        },
        selectCase: (id: string) =>
            guarded(() => {
                setChosen(id);
                setStep(undefined);
            }),
        selectStep: (id: string, next: StepKey) =>
            guarded(() => {
                setChosen(id);
                setStep(next);
                focusHeading();
            }),
        closeStep: (then?: () => void) =>
            guarded(() => {
                setStep(null);
                then?.();
            }),
        /** nach dem Speichern: der nächste offene Schritt desselben Kindes */
        saved: (id: string) => {
            dirty.current = false;
            setChosen(id);
            setKept(id);
            setStep(undefined);
            focusHeading();
        },
        setDirty: useCallback(
            (next: boolean) => {
                dirty.current = next;
                // Eingaben bleiben bei Kind und Schritt, auch wenn jemand das Verfahren inzwischen weitergeführt hat
                if (next && currentId !== null) {
                    setChosen(currentId);
                    setKept(currentId);
                    setStep(currentKey);
                }
            },
            [currentId, currentKey],
        ),
        discard: {
            open: waiting !== null,
            cancel: () => setWaiting(null),
            confirm: () => {
                dirty.current = false;
                waiting?.();
                setWaiting(null);
            },
        },
    };
}

export type BoardCasesState = ReturnType<typeof useBoardCases>;
