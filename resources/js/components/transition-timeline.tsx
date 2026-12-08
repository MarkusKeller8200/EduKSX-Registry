import { Card } from '@eduksx/ui';

/**
 * Zeitleiste des Übertritts Primar → Sekundarschule für den Eröffnungsbildschirm (#150). Allgemeine Zeiträume nach
 * dem Ablauf des VSA, keine Termine einer bestimmten Einschulung (AD22) und kein Orts- oder Schulname (#120).
 */
const STEPS: { title: string; period: string; text: string }[] = [
    {
        title: 'Information der Eltern',
        period: 'August bis Januar · 1. oder 2. Quartal',
        text: 'Information über das Sekundarschulmodell, die Abteilungen, Anforderungsstufen und weiterführenden Schulen.',
    },
    {
        title: 'Standortgespräch',
        period: 'Mitte Februar',
        text: 'Besprechung der schulischen Entwicklung und der zukünftigen Schullaufbahn.',
    },
    {
        title: 'Erstes Übertrittsgespräch',
        period: 'Bis Ende März',
        text: 'Zuteilungsempfehlung der Primarlehrperson und gemeinsamer Entscheid bei Einigkeit.',
    },
    {
        title: 'Zweites Übertrittsgespräch bei Uneinigkeit',
        period: 'April',
        text: 'Einbezug der Schulleitung und einer Lehrperson der Sekundarschule.',
    },
    {
        title: 'Entscheid durch die Schulpflege bei Uneinigkeit',
        period: 'Mai / Juni',
        text: 'Rechtliches Gehör, Entscheid und Möglichkeit eines Rekurses.',
    },
];

export default function TransitionTimeline() {
    return (
        <Card className="flex flex-col gap-4 p-6">
            <ol className="flex flex-col">
                {STEPS.map((step, index) => (
                    <li
                        key={step.title}
                        className="grid grid-cols-[1.5rem_1fr] gap-x-3"
                    >
                        <span
                            aria-hidden="true"
                            className="pt-0.5 text-center font-semibold tabular-nums"
                        >
                            {index + 1}
                        </span>
                        <h3 className="font-semibold">
                            <span className="sr-only">
                                Schritt {index + 1}:{' '}
                            </span>
                            {step.title}
                        </h3>
                        <span
                            aria-hidden="true"
                            className={
                                index < STEPS.length - 1
                                    ? 'mx-auto my-1 w-0.5 rounded bg-border'
                                    : ''
                            }
                        />
                        <div className="flex flex-col gap-1 pt-1 pb-5">
                            <p className="text-sm text-muted-foreground">
                                {step.period}
                            </p>
                            <p>{step.text}</p>
                        </div>
                    </li>
                ))}
            </ol>
            <div className="flex items-start gap-3 border-t border-border pt-4">
                <svg
                    aria-hidden="true"
                    viewBox="0 0 24 24"
                    width="24"
                    height="24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    className="mt-0.5 shrink-0 text-success"
                >
                    <path d="M22 10 12 5 2 10l10 5 10-5Z" />
                    <path d="M6 12v5c3 3 9 3 12 0v-5" />
                    <path d="M22 10v6" />
                </svg>
                <div>
                    <p className="font-semibold">
                        Eintritt in die Sekundarschule
                    </p>
                    <p className="text-sm text-muted-foreground">
                        August · Beginn des neuen Schuljahres
                    </p>
                </div>
            </div>
        </Card>
    );
}
