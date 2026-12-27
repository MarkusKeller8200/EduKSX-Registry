import { router } from '@inertiajs/react';
import { useState } from 'react';
import { isPending } from '@/components/review-badge';
import { matchingRows, reviewChoices, reviewListUrl } from '@/lib/form-review';
import type {
    ReviewRow,
    ReviewSelection,
    ReviewStatus,
} from '@/types/form-review';

export type ReviewList = ReturnType<typeof useReviewList>;

/**
 * Suche, Filter und Sortierung der Prüfliste (#691). Die Auswahl steht in der Adresse, damit sie nach dem Prüfen und beim
 * Zurückgehen noch gilt. Der Suchtext bleibt im Arbeitsspeicher: Er kann ein Name sein (Auflage 1903).
 */
export function useReviewList(
    roundId: string,
    rows: ReviewRow[],
    selection: ReviewSelection,
    secondTalk = false,
) {
    const [search, setSearch] = useState('');
    const select = (change: Partial<ReviewSelection>) => {
        const next = { ...selection, ...change };
        router.replace({
            url: reviewListUrl(roundId, next, secondTalk),
            props: (props) => ({ ...props, selection: next }),
            preserveScroll: true,
            preserveState: true,
        });
    };
    const matching = matchingRows(rows, selection, search);
    const shown = matching.filter(
        (r) => selection.status === null || r.state === selection.status,
    );

    return {
        rows,
        shown,
        selection,
        search,
        setSearch,
        select,
        choices: reviewChoices(rows, selection),
        total: matching.length,
        count: (state: ReviewStatus) =>
            matching.filter((r) => r.state === state).length,
        filtered: shown.length !== rows.length,
        firstPending: shown.find((r) => isPending(r.state)) ?? null,
        reset: () => {
            setSearch('');
            select({
                gemeinde: null,
                schulhaus: null,
                klasse: null,
                status: null,
            });
        },
    };
}
