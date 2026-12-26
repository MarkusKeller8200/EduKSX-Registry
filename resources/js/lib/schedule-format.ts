import { formatDate } from '@/types/shared';

/** Termin des Terminplans (#564), Daten als JJJJ-MM-TT; `until` nur bei einem Zeitraum. */
export type ScheduleEntry = {
    key: string;
    label: string;
    date: string;
    until: string | null;
    /** interner Hinweis (#573), nur in den Daten der Verwaltung Sek */
    note?: string | null;
};

export function formatRange(from: string, until: string | null): string {
    return until === null || until === from
        ? formatDate(from)
        : `${formatDate(from)} bis ${formatDate(until)}`;
}

/** Trennstellen (bedingter Trennstrich) der langen Wörter in Terminen und Ferien. */
const SYLLABLES = [
    'Zu|tei|lungs|ent|scheid',
    'Zu|tei|lungs|brie|fe',
    'Zu|tei|lung',
    'Ein|tei|lungs|ge|su|che',
    'Ein|tei|lung',
    'Über|tritts|emp|feh|lung',
    'Über|tritts|ge|sprä|che',
    'Um|stu|fungs|ter|min',
    'Un|ei|nig|keit',
    'Ge|samt|be|ur|tei|lung',
    'Auf|nah|me|prü|fung',
    'Prü|fungs|ent|schei|de',
    'Gym|na|si|um',
    'Pri|mar|schul|ver|wal|tun|gen',
    'Pri|mar|schu|len',
    'Se|kun|dar|schu|le',
    'Klas|sen|lehr|per|so|nen',
    'In|fo|ver|an|stal|tung',
    'Vor|in|for|ma|ti|on',
    'Da|ten|lie|fe|rung',
    'Un|ter|schrif|ten',
    'Pro|mo|ti|ons|sit|zung',
    'Schul|pfle|ge',
    'Zweit|ge|sprä|che',
    'Link|ver|sand',
    'Weih|nachts|fe|ri|en',
    'Früh|lings|fe|ri|en',
    'Som|mer|fe|ri|en',
    'Herbst|fe|ri|en',
    'Sport|fe|ri|en',
].map((word) => ({
    plain: word.replaceAll('|', ''),
    soft: word.replaceAll('|', '\u00AD'),
}));

/**
 * Für schmale Kalenderzellen: trennt an Silben, auch in Browsern ohne deutsches Trennwörterbuch (`hyphens: auto` genügt
 * dort nicht und der Text bräche mitten im Wort).
 */
export function hyphenate(label: string): string {
    return SYLLABLES.reduce(
        (text, { plain, soft }) => text.replaceAll(plain, soft),
        label,
    );
}
