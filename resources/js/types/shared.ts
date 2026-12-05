/** Gemeinsame Angaben aller Seiten (App\Http\Middleware\HandleInertiaRequests). */
export type SharedProps = {
    name: string;
    auth: {
        user: { name: string; role: string };
        can: Record<string, boolean>;
    } | null;
    flash: { status: string | null };
};

/** Datum TT.MM.JJJJ aus JJJJ-MM-TT (de-CH, ohne Zeitzonenverschiebung). */
export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }
    const [year, month, day] = value.slice(0, 10).split('-');

    return `${day}.${month}.${year}`;
}
