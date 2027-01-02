import { Head } from '@inertiajs/react';
import { Alert, Stepper, cn } from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import ImportFrame, { type ImportLayout } from '@/components/import-frame';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';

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
    const classic = useStil() === 'klassisch';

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
                    page={layout === 'primary' ? 'primary_import' : 'import'}
                    tools={classic ? tools : undefined}
                />
                {classic ? null : tools}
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

/** Karte eines Schritts mit Überschrift; im Stil «Klassisch» ein nummerierter Abschnitt. */
export function WizardCard({
    title,
    number,
    subtitle,
    back,
    note,
    next,
    children,
}: {
    title: string;
    /** Nummer des Abschnitts im Stil «Klassisch» */
    number: number;
    subtitle?: ReactNode;
    /** Knopf zurück, links */
    back?: ReactNode;
    /** Hinweis oder Stand neben den Knöpfen */
    note?: ReactNode;
    /** Knopf weiter, rechts */
    next?: ReactNode;
    children: ReactNode;
}) {
    if (useStil() === 'klassisch') {
        return (
            <PageSection
                number={number}
                title={title}
                description={subtitle}
                columns={1}
            >
                {children}
                {back || note || next ? (
                    <div className="flex flex-wrap items-center justify-end gap-x-4 gap-y-3 border-t border-border pt-4">
                        {note}
                        <ButtonRow className="sm:w-fit">
                            {back}
                            {next}
                        </ButtonRow>
                    </div>
                ) : null}
            </PageSection>
        );
    }

    return (
        <section className="flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6">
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
            {back || note || next ? (
                <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5">
                    {back ?? note}
                    <div className="ml-auto flex flex-wrap items-center justify-end gap-3">
                        {back ? note : null}
                        {next}
                    </div>
                </div>
            ) : null}
        </section>
    );
}

/** Feldgruppen, die diese Rolle nicht importieren darf (RS8). */
export function DeniedGroups({
    groups,
    numberOff,
}: {
    groups: string[];
    /** Die Schule hat die Verwendung der AHV-Nummer noch nicht bestätigt (#1081) */
    numberOff: boolean;
}) {
    return (
        <>
            {numberOff ? (
                <Alert variant="warning">
                    Die AHV-Nummern wurden nicht gespeichert: Die Schule hat
                    ihre Verwendung noch nicht bestätigt. Das geht in den
                    Einstellungen unter «Bestätigungen».
                </Alert>
            ) : null}
            {groups.length > 0 ? (
                <Alert variant="warning">
                    Mit deiner Rolle lassen sich diese Angaben nicht
                    importieren: {groups.join(', ')}. Diese Spalten und Spalten
                    mit unklarem Namen wurden nicht gespeichert. Fehlt eine
                    andere Spalte, sie in der Datei eindeutig benennen und die
                    Liste neu hochladen. Sollen auch die genannten Angaben
                    mitkommen, diesen Import verwerfen und die Liste von einer
                    Person mit diesem Recht hochladen lassen: Bei schon
                    erfassten Kindern trägt ein Import nichts nach.
                </Alert>
            ) : null}
        </>
    );
}

/** Zahlen eines Imports: Kacheln, im Stil «Klassisch» eine Liste. */
export function ImportNumbers({
    numbers,
}: {
    numbers: readonly (readonly [string, number])[];
}) {
    if (useStil() === 'klassisch') {
        return (
            <dl className="grid w-fit grid-cols-[auto_auto] gap-x-8 gap-y-2 text-sm">
                {numbers.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="text-right font-semibold tabular-nums">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
        );
    }

    return (
        <dl
            className={cn(
                'grid gap-3',
                numbers.length > 3
                    ? 'sm:grid-cols-2 lg:grid-cols-5'
                    : 'sm:grid-cols-3',
            )}
        >
            {numbers.map(([label, value]) => (
                <div
                    key={label}
                    className="flex flex-col-reverse justify-end rounded-lg border border-border p-4"
                >
                    <dt className="text-sm text-muted-foreground">{label}</dt>
                    <dd
                        className={cn(
                            'font-semibold tabular-nums',
                            numbers.length > 3 ? 'text-2xl' : 'text-3xl',
                        )}
                    >
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
