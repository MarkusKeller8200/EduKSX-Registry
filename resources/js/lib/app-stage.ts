/**
 * Stufe des laufenden Builds nach dem Schema von EduKSX-Core (docs/GITHUB-ABLAUF.md › «Stufe in der Anwendung
 * anzeigen»): dev auf DEV, beta/rc auf TEST, stabil auf PROD. Fehlt die Angabe, gilt «dev» (sicherer Standard).
 */
export type AppStage = 'dev' | 'beta' | 'rc' | 'stabil';

const LABELS: Record<Exclude<AppStage, 'stabil'>, string> = {
    dev: 'DEV',
    beta: 'Beta',
    rc: 'RC',
};

/** Text des Stempels; bei «stabil» keiner. */
export function stageLabel(stage?: string | null): string | undefined {
    if (stage === 'stabil') return undefined;
    return LABELS[(stage ?? 'dev') as keyof typeof LABELS] ?? 'DEV';
}
