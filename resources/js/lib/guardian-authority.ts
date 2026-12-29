import { msg } from '@/lib/parent-language';

/** Erläuterung zur Frage «Erziehungsberechtigt» in den Formularen der Schule (#877, App\Transition\GuardianAuthority). */
export const AUTHORITY_HINT =
    'Nur informationsberechtigt: sieht den Elternzugang, meldet nichts, wählt keinen Termin und unterschreibt nicht. Nein: erhält keinen Zugang und keine Mitteilungen.';

/** Erläuterung zur Frage «Erziehungsberechtigt» (#877) */
export const AUTHORITY_NOTE = msg(
    'Informationsberechtigte Personen erhalten Einblick, können aber nichts melden, keinen Termin wählen und nicht unterschreiben. Die Schule prüft die Angabe.',
);
