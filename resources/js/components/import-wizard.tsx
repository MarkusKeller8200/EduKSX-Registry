import { Head } from '@inertiajs/react';
import { Alert, Stepper, cn, todayIso } from '@eduksx/ui';
import type { ReactNode } from 'react';
import primaryImage from '@/../images/schulgemeinde.svg';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';
import { PictureHero } from '@/components/picture-hero';
import { seasonImage } from '@/lib/season-image';

export type ImportUrls = {
    mapping: string;
    preview: string;
    errors: string;
    apply: string;
    discard: string;
    /** Einzelne Zeile lesen und korrigieren: `${rows}/${id}` */
    rows: string;
    decide: string;
};

const STEPS = [
    { id: 'datei', title: 'Datei wählen' },
    { id: 'spalten', title: 'Spalten zuordnen' },
    { id: 'pruefen', title: 'Daten prüfen' },
    { id: 'importieren', title: 'Importieren' },
];

/**
 * Rahmen des Importassistenten (#626): Kopf mit Bild und Schrittanzeige, gleich in allen Schritten und für die Verwaltung
 * der Sekundarschule und der Primarschulgemeinde.
 */
export function ImportWizard({
    layout,
    round,
    step,
    tools,
    children,
}: {
    layout: ImportLayout;
    round: string;
    /** 0 bis 3; 4 = alles erledigt */
    step: number;
    tools?: ReactNode;
    children: ReactNode;
}) {
    return (
        <ImportFrame layout={layout}>
            <Head
                title={
                    step < STEPS.length
                        ? `Klassenlisten importieren: ${STEPS[step].title}`
                        : 'Klassenlisten importieren: Ergebnis'
                }
            />
            <div className="flex flex-col gap-6">
                <PictureHero
                    eyebrow={round}
                    title="Klassenlisten importieren"
                    image={
                        layout === 'primary'
                            ? primaryImage
                            : seasonImage(todayIso())
                    }
                    size="low"
                />
                {tools}
                <Stepper
                    label="Schritte des Imports"
                    steps={STEPS}
                    current={step}
                />
                {children}
            </div>
        </ImportFrame>
    );
}

/** Karte eines Schritts mit Überschrift; `footer` sind die Knöpfe Zurück und Weiter. */
export function WizardCard({
    title,
    subtitle,
    footer,
    className,
    children,
}: {
    title: string;
    subtitle?: ReactNode;
    footer?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6',
                className,
            )}
        >
            <div>
                <h2 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h2>
                {subtitle ? (
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {subtitle}
                    </p>
                ) : null}
            </div>
            {children}
            {footer ? (
                <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5">
                    {footer}
                </div>
            ) : null}
        </section>
    );
}

/** Feldgruppen, die diese Rolle nicht importieren darf (RS8). */
export function DeniedGroups({ groups }: { groups: string[] }) {
    return groups.length > 0 ? (
        <Alert variant="warning">
            Mit deiner Rolle lassen sich diese Angaben nicht importieren:{' '}
            {groups.join(', ')}. Diese Spalten und Spalten mit unklarem Namen
            wurden nicht gespeichert. Fehlt eine andere Spalte, sie in der Datei
            eindeutig benennen und die Liste neu hochladen. Sollen auch die
            genannten Angaben mitkommen, diesen Import verwerfen und die Liste
            von einer Person mit diesem Recht hochladen lassen: Bei schon
            erfassten Kindern trägt ein Import nichts nach.
        </Alert>
    ) : null;
}
