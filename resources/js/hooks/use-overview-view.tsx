import { useState } from 'react';

export type OverviewView = 'cards' | 'compact';

const KEY = 'registry:schulgemeinden-ansicht';

/** Gewählte Ansicht der Schulgemeinden, nur im Browser gemerkt (feste Werte, ohne Personenbezug, Auflage 96). */
export function useOverviewView(): [
    OverviewView,
    (view: OverviewView) => void,
] {
    const [view, setView] = useState<OverviewView>(() => {
        try {
            return window.localStorage.getItem(KEY) === 'compact'
                ? 'compact'
                : 'cards';
        } catch {
            return 'cards';
        }
    });

    return [
        view,
        (next) => {
            setView(next);
            try {
                window.localStorage.setItem(KEY, next);
            } catch {
                // gesperrter Speicher: Die Wahl gilt bis zum Neuladen
            }
        },
    ];
}
