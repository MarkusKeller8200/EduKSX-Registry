import type { NavGroup } from '@eduksx/ui';

/**
 * Anzahl offener Einträge an den Menüpunkten (#658), nur für die Seitenleiste: Pfad, Suche und Sitemap verwenden weiter die
 * Einträge ohne Zahl.
 */
export function withNavCounts(
    groups: NavGroup[],
    counts: Record<string, number> | undefined,
): NavGroup[] {
    if (!counts) {
        return groups;
    }

    return groups.map((group) => ({
        ...group,
        items: group.items?.map((item) => ({
            ...item,
            count: counts[item.id],
        })),
    }));
}
