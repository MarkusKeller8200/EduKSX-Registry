import type { AppFooterProps } from '@eduksx/ui';

/** Gemeinsame Angaben aller Seiten (App\Http\Middleware\HandleInertiaRequests). */
export type SharedProps = {
    name: string;
    auth: {
        user: { name: string; role: string };
        can: Record<string, boolean>;
    } | null;
    flash: { status: string | null };
    /** Fusszeile (#93): Angaben für `AppFooter` aus `@eduksx/ui`, ohne Personendaten. */
    footer: Omit<AppFooterProps, 'widthClassName' | 'className'>;
    /** Seitenleiste (#165): Name der Schule aus den Einstellungen, kurzer Commit, Bezeichnung der Rolle. */
    shell: {
        organization: string;
        build: string | null;
        roleLabel: string;
    } | null;
    /** Testmodus (KONZEPT-ADMIN AD23, nur dev); null ausser für festgelegte Tester:innen. */
    testMode?: {
        tester: string;
        persona: { id: string; name: string; role: string } | null;
        personas: { id: string; name: string; role: string; active: boolean }[];
        classes: { id: string; label: string }[];
        transition: boolean;
    } | null;
};

/** Datum TT.MM.JJJJ aus JJJJ-MM-TT (de-CH, ohne Zeitzonenverschiebung). */
export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }
    const [year, month, day] = value.slice(0, 10).split('-');

    return `${day}.${month}.${year}`;
}
