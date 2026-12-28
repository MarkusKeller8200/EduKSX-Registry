import { router } from '@inertiajs/react';
import { normalizeSearch } from '@eduksx/ui';
import { useMemo, useState } from 'react';
import {
    fullName,
    indexAssignment,
    placeCounts,
    placeFromKey,
    placementChecks,
} from '@/lib/placement-check';
import type { Check } from '@/lib/placement-check';
import { counts as countsWish, wishState } from '@/lib/wish-check';
import type { PlaceOf } from '@/lib/wish-check';
import type {
    AssignmentBoard,
    AssignmentFilters,
    Learner,
} from '@/types/class-assignment';

/** Werte für «Stand»; «all» steht in der Adresse, weil die Seite ohne Angabe mit den Lernenden ohne Klasse beginnt */
export const ASSIGNMENT_STATES = [
    { value: 'all', label: 'Alle' },
    { value: 'without_class', label: 'Ohne Klasse' },
    { value: 'unassigned', label: 'Noch nicht eingeteilt' },
    { value: 'house_only', label: 'Nur Schulhaus, Klasse noch offen' },
    { value: 'with_class', label: 'Mit Klasse' },
    { value: 'changed', label: 'Abteilung geändert seit Einteilung' },
];

/** Filter zum Ankreuzen; stehen als «1» in der Adresse */
export const ASSIGNMENT_FLAGS = [
    { key: 'open_wishes', label: 'Nur mit offenen Wünschen' },
    { key: 'missed_wishes', label: 'Nur mit nicht erfüllten Wünschen' },
    { key: 'proceedings', label: 'Nur mit offenem Verfahren' },
] as const;

const NO_FILTERS: AssignmentFilters = {
    division: '',
    house: '',
    class: '',
    state: 'all',
    school: '',
    open_wishes: false,
    missed_wishes: false,
    proceedings: false,
};

const STATE_CHECKS: Record<string, (s: Learner) => boolean> = {
    without_class: (s) => s.class_id === null,
    unassigned: (s) => s.house_id === null,
    house_only: (s) => s.house_id !== null && s.class_id === null,
    with_class: (s) => s.class_id !== null,
    changed: (s) => s.division_changed,
};

/** `missed`: Lernende mit einem Wunsch, den die gespeicherte Einteilung nicht erfüllt */
const matches = (
    s: Learner,
    f: AssignmentFilters,
    search: string,
    missed: ReadonlySet<string>,
): boolean =>
    (!f.division || s.division === f.division) &&
    (f.house === 'none'
        ? s.house_id === null
        : !f.house || s.house_id === f.house) &&
    (f.class === 'open'
        ? s.house_id !== null && s.class_id === null
        : !f.class || s.class_id === f.class) &&
    (STATE_CHECKS[f.state]?.(s) ?? true) &&
    (!f.school || s.primary_school === f.school) &&
    (!f.missed_wishes || missed.has(s.id)) &&
    (!f.proceedings || s.proceeding.open !== null) &&
    (!f.open_wishes || (s.wishes ?? []).some((w) => w.outcome === 'open')) &&
    normalizeSearch(`${fullName(s)} ${s.family_name} ${s.given_name}`).includes(
        normalizeSearch(search),
    );

/** Adresse mit Filtern (leere Werte weggelassen); der gesuchte Name bleibt auf der Seite */
function filterUrl(path: string, f: AssignmentFilters): string {
    const params = new URLSearchParams();
    for (const key of [
        'division',
        'house',
        'class',
        'state',
        'school',
    ] as const) {
        if (f[key]) {
            params.set(key, f[key]);
        }
    }
    for (const { key } of ASSIGNMENT_FLAGS) {
        if (f[key]) {
            params.set(key, '1');
        }
    }
    const query = params.toString();

    return query ? `${path}?${query}` : path;
}

/**
 * Filter, Auswahl, Prüfung und Speichern der Liste «Lernende einteilen» (#754), für beide Stile gleich. Kein automatisches
 * Speichern; die Auswahl umfasst nur angezeigte Lernende.
 */
export function useAssignmentList(
    { round, students, houses }: AssignmentBoard,
    initial: AssignmentFilters,
) {
    const path = `/verwaltung/einschulungen/${round.id}/klasseneinteilung`;
    const index = useMemo(
        () => indexAssignment(students, houses),
        [students, houses],
    );
    const placeOf: PlaceOf = (id) => index.students.get(id);
    const counts = useMemo(
        () => placeCounts(students, (id) => index.students.get(id)),
        [students, index],
    );
    const missed = useMemo(
        () =>
            new Set(
                index.wishes
                    .filter(
                        (w) =>
                            countsWish(w) &&
                            wishState(w, (id) => index.students.get(id)) ===
                                'missed',
                    )
                    .map((w) => w.student_id),
            ),
        [index],
    );
    const schools = useMemo(
        () =>
            [...new Set(students.map((s) => s.primary_school ?? ''))].sort(
                (a, b) => a.localeCompare(b, 'de-CH'),
            ),
        [students],
    );

    const [filters, setFilters] = useState<AssignmentFilters>(() => ({
        ...initial,
        state:
            initial.state ||
            // ohne Angabe zuerst, was zu tun ist; ein Verweis mit anderem Filter zeigt alle
            (Object.values(initial).every((v) => !v) &&
            students.some((s) => s.class_id === null)
                ? 'without_class'
                : 'all'),
    }));
    const [search, setSearchText] = useState('');
    const [selected, setSelected] = useState<ReadonlySet<string>>(new Set());
    const [processing, setProcessing] = useState(false);

    const shown = students.filter((s) => matches(s, filters, search, missed));
    const selectedRows = shown.filter((s) => selected.has(s.id));

    const keep = (f: AssignmentFilters, text: string) =>
        setSelected(
            (prev) =>
                new Set(
                    students
                        .filter(
                            (s) =>
                                prev.has(s.id) && matches(s, f, text, missed),
                        )
                        .map((s) => s.id),
                ),
        );
    const setFilter = (patch: Partial<AssignmentFilters>) => {
        const next = { ...filters, ...patch };
        setFilters(next);
        keep(next, search);
        router.replace({
            url: filterUrl(path, next),
            preserveState: true,
            preserveScroll: true,
        });
    };
    const setSearch = (text: string) => {
        setSearchText(text);
        keep(filters, text);
    };

    /** Einteilung speichern; `target` wie `placeKey`, leer entfernt sie */
    const save = (rows: Learner[], target: string, onDone: () => void) => {
        const versions = Object.fromEntries(
            rows.map((r) => [r.id, r.lock_version]),
        );
        const place = placeFromKey(target, index);
        router.post(
            target === '' ? `${path}/entfernen` : path,
            target === '' ? { versions } : { versions, ...place },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onDone,
                // Der angezeigte Stand ist jetzt neu: bewusst wieder auswählen, statt ihn mit dem nächsten Klick zu überschreiben
                onError: () => setSelected(new Set()),
            },
        );
    };

    return {
        path,
        index,
        placeOf,
        counts,
        schools,
        filters,
        search,
        shown,
        selected,
        selectedRows,
        processing,
        setFilter,
        setSearch,
        setSelected,
        save,
        reset: () => {
            setSearchText('');
            setFilter(NO_FILTERS);
        },
        checks: (rows: Learner[], target: string): Check[] =>
            placementChecks(
                rows.map((s) => s.id),
                placeFromKey(target, index),
                placeOf,
                index,
                counts,
            ),
    };
}

export type AssignmentList = ReturnType<typeof useAssignmentList>;
