import { cn } from '@eduksx/ui';
import type { CSSProperties } from 'react';
import { type HouseColor, houseMark } from '@/lib/house-colors';

/** Ton des Schulhauses, mit der Kartenfläche gemischt: hell wie dunkel aus denselben Tokens */
const tone = (percent: number) =>
    `color-mix(in oklab, var(--haus) ${percent}%, var(--card))`;

function Windows({
    x,
    y,
    columns,
    rows = 1,
    width = 13,
    height = 13,
}: {
    x: number;
    y: number;
    columns: number;
    rows?: number;
    width?: number;
    height?: number;
}) {
    return Array.from({ length: columns * rows }, (_, i) => (
        <rect
            key={i}
            x={x + (i % columns) * (width + 3)}
            y={y + Math.floor(i / columns) * (height + 12)}
            width={width}
            height={height}
            fill={tone(i % 4 === 1 ? 45 : 65)}
        />
    ));
}

function Block({
    x,
    y,
    width,
    height,
}: {
    x: number;
    y: number;
    width: number;
    height: number;
}) {
    return (
        <>
            <rect x={x} y={y} width={width} height={height} fill={tone(7)} />
            <rect
                x={x + width * 0.82}
                y={y}
                width={width * 0.18}
                height={height}
                fill={tone(16)}
            />
            <rect
                x={x - 4}
                y={y - 5}
                width={width + 8}
                height={5}
                fill={tone(85)}
            />
        </>
    );
}

function Door({ x }: { x: number }) {
    return (
        <>
            <rect x={x - 8} y={92} width={44} height={4} fill={tone(85)} />
            <rect x={x} y={96} width={28} height={24} fill={tone(75)} />
            <path
                d={`M${x + 14} 96v24`}
                stroke={tone(20)}
                strokeWidth="1.500"
            />
        </>
    );
}

/** Drei erfundene Gebäude, damit sich benachbarte Schulhäuser auch ohne Farbe unterscheiden */
const BUILDINGS = [
    <g key="fluegel">
        <Block x={196} y={74} width={108} height={46} />
        <Windows x={206} y={86} columns={5} width={14} />
        <Block x={392} y={74} width={112} height={46} />
        <Windows x={402} y={86} columns={5} width={14} />
        <Block x={296} y={46} width={106} height={74} />
        <Windows x={306} y={56} columns={5} />
        <Door x={335} />
    </g>,
    <g key="turm">
        <Block x={208} y={66} width={214} height={54} />
        <Windows x={220} y={78} columns={8} width={14} height={16} />
        <Block x={412} y={34} width={84} height={86} />
        <Windows x={422} y={44} columns={4} rows={2} />
        <Door x={428} />
    </g>,
    <g key="giebel">
        <Block x={330} y={62} width={172} height={58} />
        <Windows x={344} y={72} columns={8} height={11} />
        <rect x={222} y={64} width={116} height={56} fill={tone(7)} />
        <path d="M212 66L280 24L348 66z" fill={tone(85)} />
        <circle cx={280} cy={50} r={8} fill={tone(7)} />
        <path
            d="M280 45v5l4 2"
            fill="none"
            stroke={tone(85)}
            strokeWidth="1.800"
        />
        <Windows x={234} y={76} columns={6} height={12} />
        <Door x={266} />
    </g>,
];

const TREES = [
    [70, 1.1],
    [118, 0.8],
    [168, 0.95],
    [528, 0.85],
    [572, 1.25],
];

/**
 * Bild eines Sek-Schulhauses in seiner Standortfarbe (#710). Beispielhafte Zeichnung, kein wirkliches Gebäude; Bilder der
 * tatsächlichen Schulhäuser sind für später vorgesehen. Reiner Schmuck.
 */
export function HousePicture({
    color,
    variant,
    className,
}: {
    color: HouseColor;
    /** Reihenfolge des Schulhauses, wählt das Gebäude */
    variant: number;
    className?: string;
}) {
    return (
        <svg
            viewBox="0 0 640 140"
            preserveAspectRatio="xMidYMax slice"
            aria-hidden
            className={cn('block', className)}
            style={{ '--haus': houseMark(color) } as CSSProperties}
        >
            <rect width="640" height="140" fill={tone(16)} />
            <circle cx="96" cy="32" r="15" fill={tone(4)} />
            <g fill={tone(6)}>
                <rect x="424" y="16" width="66" height="9" rx="4.500" />
                <rect x="444" y="9" width="30" height="12" rx="6" />
                <rect x="150" y="24" width="50" height="8" rx="4" />
            </g>
            <path
                fill={tone(28)}
                d="M0 96L58 52L96 78L160 34L214 74L272 30L336 72L402 26L468 70L530 40L590 76L640 50V140H0z"
            />
            <path
                fill={tone(6)}
                d="M160 34l-17 12l10-1l6 7l7-6l11 1zM272 30l-19 14l11-2l8 8l7-7l13 2zM402 26l-20 13l12-1l7 8l8-8l14 3z"
            />
            <path
                fill={tone(38)}
                d="M0 106C90 78 170 92 260 98S450 84 540 94S620 98 640 92V140H0z"
            />
            <path fill={tone(26)} d="M0 120H640V140H0z" />
            {BUILDINGS[variant % BUILDINGS.length]}
            <path
                fill={tone(10)}
                d="M326 120h52l34 20H270zM0 126c60-6 120-4 170 0v14H0z"
            />
            {TREES.map(([x, scale]) => (
                <g key={x} transform={`translate(${x} 128) scale(${scale})`}>
                    <rect
                        x="-2.500"
                        y="-8"
                        width="5"
                        height="10"
                        fill={tone(90)}
                    />
                    <path
                        d="M0-62L14-40H8L20-22H11L25-6H-25L-11-22H-20L-8-40H-14z"
                        fill={tone(62)}
                    />
                    <path d="M0-62L14-40H8L20-22H11L25-6H0z" fill={tone(76)} />
                </g>
            ))}
        </svg>
    );
}

/** Zwei Pulte für ein Schulhaus ohne Klasse */
export function DesksPicture({ color }: { color: HouseColor }) {
    const desk = (x: number) => (
        <path
            d={`M${x} 50h44v8H${x}zM${x + 5} 58v28M${x + 39} 58v28M${x + 10} 50v-9h24v9M${x + 10} 70h24M${x + 14} 70v16M${x + 30} 70v16`}
        />
    );

    return (
        <svg
            viewBox="0 0 160 96"
            aria-hidden
            className="h-24 w-40"
            fill="none"
            stroke={houseMark(color)}
            strokeWidth="2.500"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <path
                d="M8 86a72 72 0 0 1 144 0"
                strokeDasharray="6 6"
                opacity="0.5"
            />
            <path d="M80 4v14M58 10l6 10M102 10l-6 10" opacity="0.7" />
            {desk(32)}
            {desk(84)}
        </svg>
    );
}
