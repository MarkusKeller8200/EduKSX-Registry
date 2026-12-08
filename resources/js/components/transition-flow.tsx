/**
 * Ablaufdiagramm des Übertritts (#152): Gesamtbeurteilung bis Zuteilungsentscheid. SVG mit Farben aus den Tokens
 * von @eduksx/ui (hell/dunkel); die Textalternative steht als Liste für Bildschirmleser daneben.
 */
const W = 360;
const X = 100;
const CX = X + W / 2;
const RIGHT = 580;

function Box({
    y,
    h = 56,
    wide = false,
    tone,
    title,
    subtitle,
    bold = false,
}: {
    y: number;
    h?: number;
    wide?: boolean;
    tone: 'start' | 'step' | 'board' | 'result';
    title: string;
    subtitle?: string;
    bold?: boolean;
}) {
    const x = wide ? X - 20 : X;
    const w = wide ? W + 40 : W;
    const tones = {
        start: 'fill-muted stroke-muted-foreground',
        step: 'fill-info-soft stroke-info',
        board: 'fill-destructive-soft stroke-destructive',
        result: 'fill-success-soft stroke-success',
    } as const;
    return (
        <g>
            <rect
                x={x}
                y={y}
                width={w}
                height={h}
                rx={tone === 'start' ? h / 2 : 10}
                className={tones[tone]}
                strokeWidth={2}
            />
            <text
                x={CX}
                y={subtitle ? y + h / 2 - 6 : y + h / 2 + 7}
                textAnchor="middle"
                className="fill-foreground"
                fontSize={20}
                fontWeight={bold || tone === 'start' ? 600 : 400}
            >
                {title}
            </text>
            {subtitle ? (
                <text
                    x={CX}
                    y={y + h / 2 + 20}
                    textAnchor="middle"
                    className="fill-foreground"
                    fontSize={15}
                >
                    {subtitle}
                </text>
            ) : null}
        </g>
    );
}

function Decision({ cy }: { cy: number }) {
    return (
        <g>
            <polygon
                points={`${CX - 130},${cy} ${CX},${cy - 50} ${CX + 130},${cy} ${CX},${cy + 50}`}
                className="fill-warning-soft stroke-warning"
                strokeWidth={2}
            />
            <text
                x={CX}
                y={cy + 7}
                textAnchor="middle"
                className="fill-foreground"
                fontSize={20}
            >
                Einigkeit?
            </text>
            <line
                x1={CX + 130}
                y1={cy}
                x2={RIGHT}
                y2={cy}
                className="stroke-success"
                strokeWidth={3}
            />
            <text
                x={CX + 165}
                y={cy - 10}
                className="fill-success"
                fontSize={17}
                fontWeight={600}
            >
                Ja
            </text>
            <line
                x1={CX}
                y1={cy + 50}
                x2={CX}
                y2={cy + 90}
                className="stroke-destructive"
                strokeWidth={3}
            />
            <text
                x={CX + 12}
                y={cy + 77}
                className="fill-destructive"
                fontSize={17}
                fontWeight={600}
            >
                Nein
            </text>
        </g>
    );
}

function Connector({ from, to }: { from: number; to: number }) {
    return (
        <line
            x1={CX}
            y1={from}
            x2={CX}
            y2={to}
            className="stroke-muted-foreground"
            strokeWidth={2}
        />
    );
}

export default function TransitionFlow() {
    return (
        <figure className="flex flex-col gap-3">
            <svg
                viewBox="0 0 640 900"
                className="h-auto w-full max-w-xl"
                aria-hidden="true"
                focusable="false"
            >
                <Box
                    y={20}
                    tone="start"
                    title="Gesamtbeurteilung Primarschule"
                />
                <Connector from={76} to={110} />
                <Box y={110} tone="step" title="Zuteilungsempfehlung" />
                <Connector from={166} to={200} />
                <Box y={200} tone="step" title="1. Übertrittsgespräch" />
                <Connector from={256} to={290} />
                <Decision cy={340} />
                <Box
                    y={430}
                    h={72}
                    wide
                    tone="step"
                    title="2. Übertrittsgespräch"
                    subtitle="Mit Schulleitung und Sek-Lehrperson"
                />
                <Connector from={502} to={540} />
                <Decision cy={590} />
                <Box
                    y={680}
                    wide
                    tone="board"
                    title="Entscheid Schulpflege Sekundarschule"
                />
                <Connector from={736} to={770} />
                <Box y={770} tone="result" title="Zuteilungsentscheid" bold />
                <polyline
                    points={`${RIGHT},${340} ${RIGHT},${798} ${X + W},${798}`}
                    fill="none"
                    className="stroke-success"
                    strokeWidth={3}
                />
                <Connector from={826} to={856} />
                <text
                    x={CX}
                    y={884}
                    textAnchor="middle"
                    className="fill-foreground"
                    fontSize={18}
                >
                    Administrative Weiterverarbeitung
                </text>
            </svg>
            <figcaption className="sr-only">
                Ablauf als Text:
                <ol>
                    <li>Gesamtbeurteilung der Primarschule.</li>
                    <li>Zuteilungsempfehlung der Primarlehrperson.</li>
                    <li>
                        Erstes Übertrittsgespräch. Bei Einigkeit folgt direkt
                        der Zuteilungsentscheid.
                    </li>
                    <li>
                        Bei Uneinigkeit zweites Übertrittsgespräch mit
                        Schulleitung und Sek-Lehrperson. Bei Einigkeit folgt der
                        Zuteilungsentscheid.
                    </li>
                    <li>
                        Bei weiterer Uneinigkeit entscheidet die Schulpflege der
                        Sekundarschule.
                    </li>
                    <li>
                        Zuteilungsentscheid, danach administrative
                        Weiterverarbeitung.
                    </li>
                </ol>
            </figcaption>
        </figure>
    );
}
