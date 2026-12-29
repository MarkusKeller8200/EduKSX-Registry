import { normalizeSearch } from '@eduksx/ui';
import type { ComboboxOption } from '@eduksx/ui';

type Municipality = [
    name: string,
    canton: string,
    places: [postalCode: string, place: string][],
];

/** So viele Treffer zeigt die Liste höchstens. */
export const MUNICIPALITY_LIMIT = 15;

/**
 * Gemeinden zu PLZ oder Anfangsbuchstaben: zuerst Gemeinden, die so beginnen, dann Gemeinden mit einer solchen Ortschaft.
 * Gesucht wird im Browser; was jemand tippt, verlässt das Gerät nicht.
 */
export function findMunicipalities(
    list: Municipality[],
    query: string,
): ComboboxOption[] {
    const search = normalizeSearch(query);
    if (search === '') {
        return [];
    }
    const direct: ComboboxOption[] = [];
    const own: ComboboxOption[] = [];
    const byPlace: ComboboxOption[] = [];
    for (const [name, canton, places] of list) {
        const label = `${name} ${canton}`;
        if (normalizeSearch(label).startsWith(search)) {
            direct.push({ value: label, label, hint: places[0][0] });
            continue;
        }
        const place = places.find(
            ([code, town]) =>
                code.startsWith(search) ||
                normalizeSearch(town).startsWith(search),
        );
        if (place) {
            (place[1] === name ? own : byPlace).push({
                value: label,
                label,
                hint: place[1] === name ? place[0] : place.join(' '),
            });
        }
    }

    return [...direct, ...own, ...byPlace].slice(0, MUNICIPALITY_LIMIT);
}

/** Die Liste (rund 40 KB gepackt) lädt erst, wenn jemand sucht. */
export const searchMunicipalities = async (query: string) =>
    findMunicipalities(
        (await import('@/data/municipalities.json'))
            .default as unknown as Municipality[],
        query,
    );
