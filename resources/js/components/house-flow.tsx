import type {
    Flow,
    HouseForecast,
    RuleSchool,
    SchoolCounts,
} from '@/lib/house-forecast';
import { totalOf } from '@/lib/house-forecast';
import { NO_HOUSE_MARK, houseMark } from '@/lib/house-colors';
import { kinder } from '@/lib/kinder';
import { softHyphens } from '@/lib/soft-hyphens';

/** Angestrebte Höhe aller Kinder zusammen, Grenzen je Kind, Mindesthöhe eines Feldes (Platz für drei Textzeilen) und Abstand dazwischen, in Pixel */
const TARGET_HEIGHT = 560;
const PER_CHILD = { min: 1.5, max: 5 };
const MIN_HEIGHT = 60;
const GAP = 12;

type Node = {
    id: string;
    name: string;
    children: number;
    mark: string;
    top: number;
    height: number;
};

/** Felder einer Seite untereinander, beide Seiten gleich hoch (mittig). */
function stack(
    items: Omit<Node, 'top' | 'height'>[],
    total: number,
    perChild: number,
): { nodes: Node[]; height: number } {
    const heights = items.map((i) =>
        Math.max(MIN_HEIGHT, i.children * perChild),
    );
    const height =
        heights.reduce((a, b) => a + b, 0) + GAP * (items.length - 1);
    let top = Math.max(0, (total - height) / 2);
    const nodes = items.map((item, index) => {
        const node = { ...item, top, height: heights[index] };
        top += heights[index] + GAP;

        return node;
    });

    return { nodes, height };
}

/**
 * Grafische Verteilung (#709): links die Primarschulhäuser, rechts die Sek-Schulhäuser, dazwischen Bänder in der Farbe des
 * Ziels, breiter bei mehr Kindern. Kleine Felder haben eine Mindesthöhe, darum steht die Anzahl immer dabei. Das Bild ist Schmuck; dieselben Zahlen stehen als Liste für Bildschirmleser.
 */
export function HouseFlow({
    schools,
    withoutSchool,
    houses,
    flows,
}: {
    schools: RuleSchool[];
    withoutSchool: SchoolCounts;
    houses: HouseForecast[];
    flows: Flow[];
}) {
    const left = [
        ...schools,
        { ...withoutSchool, id: '', name: 'Ohne Primarklasse' },
    ]
        .map((s) => ({
            id: s.id,
            name: s.name,
            children: totalOf(s),
            mark: NO_HOUSE_MARK,
        }))
        .filter((s) => s.children > 0);
    const into = (house: string | null) =>
        flows
            .filter((f) => f.house === house)
            .reduce((total, f) => total + f.children, 0);
    const right = [
        ...houses.map((h) => ({
            id: h.house.id,
            name: softHyphens(h.house.name),
            children: into(h.house.id),
            mark: houseMark(h.house.color),
        })),
        {
            id: '',
            name: 'Ohne Regel',
            children: into(null),
            mark: NO_HOUSE_MARK,
        },
    ].filter((h) => h.children > 0);

    if (left.length === 0) {
        return (
            <p className="text-muted-foreground">
                Die Verteilung erscheint, sobald Kinder erfasst sind.
            </p>
        );
    }

    const all = left.reduce((n, s) => n + s.children, 0);
    const perChild = Math.min(
        PER_CHILD.max,
        Math.max(PER_CHILD.min, TARGET_HEIGHT / all),
    );
    const total = Math.max(
        stack(left, 0, perChild).height,
        stack(right, 0, perChild).height,
    );
    const from = stack(left, total, perChild).nodes;
    const to = stack(right, total, perChild).nodes;

    // Bänder je Feld von oben nach unten anlegen, damit sie sich möglichst wenig kreuzen
    const usedLeft: Record<string, number> = {};
    const usedRight: Record<string, number> = {};
    const bands = from.flatMap((source) =>
        to.flatMap((target) => {
            const flow = flows.find(
                (f) => f.school === source.id && (f.house ?? '') === target.id,
            );
            if (!flow) {
                return [];
            }
            const a = (flow.children / source.children) * source.height;
            const b = (flow.children / target.children) * target.height;
            const y1 = source.top + (usedLeft[source.id] ?? 0);
            const y2 = target.top + (usedRight[target.id] ?? 0);
            usedLeft[source.id] = (usedLeft[source.id] ?? 0) + a;
            usedRight[target.id] = (usedRight[target.id] ?? 0) + b;

            return [
                {
                    key: `${source.id}-${target.id}`,
                    mark: target.mark,
                    path: `M0,${y1} C50,${y1} 50,${y2} 100,${y2} L100,${y2 + b} C50,${y2 + b} 50,${y1 + a} 0,${y1 + a} Z`,
                    text: `${source.name}: ${kinder(flow.children)} ${target.id === '' ? 'ohne Regel' : `ins ${target.name}`}`,
                },
            ];
        }),
    );

    return (
        <figure>
            <figcaption className="sr-only">
                <p>Verteilung der Kinder auf die Sek-Schulhäuser</p>
                <ul>
                    {bands.map((band) => (
                        <li key={band.key}>{band.text}</li>
                    ))}
                </ul>
            </figcaption>
            <div
                aria-hidden
                className="grid grid-cols-[minmax(0,2fr)_minmax(3rem,3fr)_minmax(0,2fr)]"
                style={{ height: total }}
            >
                <Column nodes={from} side="left" />
                <svg
                    viewBox={`0 0 100 ${total}`}
                    preserveAspectRatio="none"
                    className="size-full"
                >
                    {bands.map((band) => (
                        <path
                            key={band.key}
                            d={band.path}
                            fill={band.mark}
                            fillOpacity={0.3}
                        />
                    ))}
                </svg>
                <Column nodes={to} side="right" />
            </div>
            <p aria-hidden className="mt-3 text-sm text-muted-foreground">
                Kleine Felder sind zur Lesbarkeit grösser gezeichnet; es gilt
                die Anzahl.
            </p>
        </figure>
    );
}

function Column({ nodes, side }: { nodes: Node[]; side: 'left' | 'right' }) {
    return (
        <div className="relative">
            {nodes.map((node) => (
                <div
                    key={node.id}
                    className={
                        side === 'left'
                            ? 'absolute inset-x-0 flex flex-col justify-center border-r-8 pr-2 text-right text-xs sm:pr-3 sm:text-sm'
                            : 'absolute inset-x-0 flex flex-col justify-center border-l-8 pl-2 text-xs sm:pl-3 sm:text-sm'
                    }
                    style={{
                        top: node.top,
                        height: node.height,
                        borderColor: node.mark,
                    }}
                >
                    <span className="line-clamp-2 font-semibold wrap-anywhere hyphens-auto">
                        {node.name}
                    </span>
                    <span className="text-muted-foreground tabular-nums">
                        {kinder(node.children)}
                    </span>
                </div>
            ))}
        </div>
    );
}
