import { useSyncExternalStore } from 'react';

/** Grenze zum Handy wie `sm` in Tailwind */
const SMALL = '(max-width: 39.99rem)';

const onHash = (changed: () => void) => {
    window.addEventListener('hashchange', changed);
    window.addEventListener('popstate', changed);

    return () => {
        window.removeEventListener('hashchange', changed);
        window.removeEventListener('popstate', changed);
    };
};

const onWidth = (changed: () => void) => {
    const query = window.matchMedia(SMALL);
    query.addEventListener('change', changed);

    return () => query.removeEventListener('change', changed);
};

export const topicOf = <T extends string>(
    hash: string,
    topics: readonly T[],
): T | null => topics.find((topic) => `#${topic}` === hash) ?? null;

/**
 * Thema aus der Adresse (`#rechte`): Der Teil nach `#` geht nie an den Server, kein Protokoll zeigt also, was jemand liest.
 * Unbekannte Werte gelten als kein Thema.
 */
export function useTopicHash<T extends string>(topics: readonly T[]): T | null {
    return topicOf(
        useSyncExternalStore(onHash, () => window.location.hash),
        topics,
    );
}

/** Handy: Themen öffnen als eigene Ansicht statt aufzuklappen */
export const useSmallScreen = (): boolean =>
    useSyncExternalStore(onWidth, () => window.matchMedia(SMALL).matches);
