import { countText } from '@eduksx/ui';
import type { NavGroup } from '@eduksx/ui';

/**
 * Anzahl hinter einem Menüeintrag (#658), nur für die Anzeige in der Seitenleiste: Pfad, Suche und Sitemap verwenden weiter
 * die Einträge ohne Zahl. `NavLink.label` ist in `@eduksx/ui` als Text typisiert, `SideNav` gibt ihn unverändert aus;
 * sobald `NavLink` eine Anzahl kennt, diese verwenden.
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
        items: group.items?.map((item) => {
            const count = counts[item.id] ?? 0;

            return count === 0
                ? item
                : {
                      ...item,
                      label: (
                          <NavCount label={item.label} count={count} />
                      ) as unknown as string,
                  };
        }),
    }));
}

function NavCount({ label, count }: { label: string; count: number }) {
    return (
        <span className="flex min-w-0 items-center gap-1">
            <span className="truncate">{label}</span>
            <span
                aria-hidden
                className="ml-auto inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground tabular-nums"
            >
                {countText(count)}
            </span>
            <span className="sr-only">, {count} offen</span>
        </span>
    );
}
