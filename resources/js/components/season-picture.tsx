import { cn } from '@eduksx/ui';
import type { CSSProperties } from 'react';
import type { Season, TitlePicture } from '@/lib/title-pictures';

/** Farben der Zeichnung (keine Farben der Oberfläche, darum nicht aus den Tokens) */
const SKY: Record<Season, [string, string]> = {
    winter: ['#c3d7e8', '#eef4f9'],
    fruehling: ['#cfeaf3', '#f1f9ee'],
    sommer: ['#a9dcf2', '#eaf7ee'],
    herbst: ['#cfe0ea', '#fbf0dc'],
};
const PETALS = ['#f6c1d3', '#f09cba', '#fbdfe8'];
const LEAVES = ['#e58a2b', '#cc6420', '#f3b544', '#97502a'];
const BUTTERFLIES = [
    { color: '#f7a531', left: 38, top: 74, seconds: 17 },
    { color: '#f7f3ea', left: 56, top: 84, seconds: 21 },
    { color: '#5aa9e6', left: 82, top: 70, seconds: 19 },
];

type Falling = {
    kind: 'flocke' | 'bluete' | 'blatt' | 'samen';
    style: CSSProperties;
};

/** Gleiche Zahlenfolge bei jedem Aufruf, damit das Bild beim Neuzeichnen nicht springt */
function numbers(seed: number) {
    let value = seed;

    return (from: number, to: number) => {
        value = (value * 16807) % 2147483647;

        return from + (value / 2147483647) * (to - from);
    };
}

function falling(
    kind: Falling['kind'],
    count: number,
    colors: string[],
    area: {
        left: [number, number];
        drift: [number, number];
        size: [number, number];
        seconds: [number, number];
    },
): Falling[] {
    const next = numbers(654 + count);

    return Array.from({ length: count }, (_, i) => ({
        kind,
        style: {
            left: `${next(...area.left).toFixed(1)}%`,
            '--gross': `${next(...area.size).toFixed(2)}cqh`,
            '--weit': `${next(...area.drift).toFixed(1)}cqw`,
            '--dreh': `${Math.round(next(180, 720))}deg`,
            '--dauer': `${next(...area.seconds).toFixed(1)}s`,
            '--phase': ((i + next(0, 1)) / count).toFixed(3),
            '--farbe': colors[i % colors.length],
        } as CSSProperties,
    }));
}

const FALLING: Record<Season, Falling[]> = {
    winter: falling('flocke', 40, ['#ffffff'], {
        left: [0, 104],
        drift: [-8, 3],
        size: [1, 2.6],
        seconds: [11, 22],
    }),
    fruehling: falling('bluete', 22, PETALS, {
        left: [62, 108],
        drift: [-38, -8],
        size: [1.8, 2.8],
        seconds: [13, 22],
    }),
    sommer: falling('samen', 10, ['#fffdf0'], {
        left: [30, 100],
        drift: [-14, 14],
        size: [0.9, 1.5],
        seconds: [24, 38],
    }),
    herbst: falling('blatt', 24, LEAVES, {
        left: [58, 108],
        drift: [-40, -8],
        size: [2.4, 3.8],
        seconds: [10, 18],
    }),
};

/** Bewegte Teile der Jahreszeit: Schnee, Blüten, Samen mit Schmetterlingen oder Blätter; auch über eigenen Bildern (#932). */
export function SeasonParts({ season }: { season: Season }) {
    return (
        <>
            {FALLING[season].map(({ kind, style }, i) => (
                <span
                    key={`${kind}${i}`}
                    className={`titelbild-teil titelbild-${kind}`}
                    style={style}
                />
            ))}
            {season === 'sommer'
                ? BUTTERFLIES.map((b) => (
                      <span
                          key={b.color}
                          className="titelbild-falter"
                          style={
                              {
                                  left: `${b.left}%`,
                                  top: `${b.top}%`,
                                  '--farbe': b.color,
                                  '--dauer': `${b.seconds}s`,
                              } as CSSProperties
                          }
                      />
                  ))
                : null}
        </>
    );
}

/**
 * Titelbild aus Ebenen (#654): Himmel, Wolken, Landschaft der Jahreszeit, Motiv, Vordergrund, grosser Baum und darüber
 * das Bewegte. Nur `span`, damit es auch in einem Knopf stehen darf. Reiner Schmuck, darum für Vorleseprogramme verborgen. Füllt seinen Rahmen wie `object-fit: cover`; die
 * Bewegung steht in resources/css/titelbild.css.
 */
export function SeasonPicture({
    picture,
    season,
    still = false,
    className,
}: {
    picture: TitlePicture;
    season: Season;
    /** `true` hält die Bewegung an, `'fest'` zeigt ein Bild ganz ohne Animation (Übersicht) */
    still?: boolean | 'fest';
    className?: string;
}) {
    const { clouds, still: layers, tree } = picture.layers(season);
    const [width, height] = picture.size;

    return (
        <span
            aria-hidden
            data-slot="season-picture"
            data-season={season}
            data-ruhig={still === 'fest' ? 'fest' : still ? '' : undefined}
            className={cn('titelbild', className)}
        >
            <span
                className="titelbild-buehne"
                style={
                    {
                        '--format': width / height,
                        '--baum': `${picture.treeAt}%`,
                        backgroundImage: `linear-gradient(${SKY[season][0]}, ${SKY[season][1]} 80%)`,
                    } as CSSProperties
                }
            >
                <span
                    className="titelbild-sonne"
                    style={{
                        left: `${(picture.sun[0] / width) * 100}%`,
                        top: `${(picture.sun[1] / height) * 100}%`,
                    }}
                />
                <img src={clouds} alt="" className="titelbild-wolken" />
                {layers.map((src) => (
                    <img key={src} src={src} alt="" />
                ))}
                <img src={tree} alt="" className="titelbild-baum" />
                <SeasonParts season={season} />
            </span>
        </span>
    );
}
