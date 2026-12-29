export type ImageConsent = {
    recording: 'yes' | 'no' | 'open';
    sharing: 'yes' | 'no' | 'open';
    answered: number;
    persons: number;
};

const RESULT = { yes: 'Ja', no: 'Nein', open: 'nicht beantwortet' };

/** Bildverwendung nach den Antworten der Eltern (#878), für die Schule: ein Nein geht vor, ohne Antwort ist nichts erlaubt. */
export function ImageConsentResult({ consent }: { consent: ImageConsent }) {
    return (
        <>
            Aufnahmen, auf denen das Kind erkennbar ist:{' '}
            <strong>{RESULT[consent.recording]}</strong>. Weitergabe in der
            Klasse: <strong>{RESULT[consent.sharing]}</strong>. Geantwortet
            haben {consent.answered} von {consent.persons} Personen. Ohne
            Antwort ist nichts erlaubt, Veröffentlichen nie.
        </>
    );
}
