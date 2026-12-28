import { clock, minutesOf } from '@/lib/day-time';
import type { ScheduleItem } from '@/lib/schedule-items';

/** Gespräch der eigenen Klasse, vom Server (App\Transition\Overview\TeacherCalendar). */
export type Conversation = {
    key: string;
    student_id: string;
    /** zweites Gespräch (#215): überall wie das erste, erst die Detailansicht nennt es beim Namen (Auflage 1815) */
    second: boolean;
    name: string;
    date: string;
    time: string;
    /** Minuten */
    duration: number;
    place: string | null;
    /** null ohne Elternzugang */
    status: 'booked' | 'sent' | 'open' | 'changed' | 'letter' | null;
    /** belegt ein Terminfenster, gebucht oder von der Lehrperson gewählt (#684) */
    in_slot: boolean;
    locked: boolean;
    lock_version: number;
    /** wechselt mit einer neuen Buchung (#697); null beim zweiten Gespräch */
    appointment_id: string | null;
    /** Hinweise auf Überschneidungen, nie sperrend */
    conflicts: string[];
};

/** Freies, künftiges Gesprächsfenster; nur mit Elternzugang. */
export type FreeSlot = {
    key: string;
    date: string;
    time: string;
    duration: number;
    place: string | null;
    released: boolean;
    conflicts: string[];
};

type Timed = { date: string; time: string; duration: number };

export const isConversation = (
    entry: Conversation | FreeSlot,
): entry is Conversation => 'student_id' in entry;

/** Uhrzeit von bis, z. B. «14:00–14:30». */
export const timeRange = ({ time, duration }: Timed): string =>
    `${time}–${clock((minutesOf(time) + duration) % (24 * 60))}`;

export const STATUS: Record<
    NonNullable<Conversation['status']>,
    { label: string; variant: 'success' | 'warning' | 'secondary' }
> = {
    booked: { label: 'Von den Eltern gebucht', variant: 'success' },
    sent: { label: 'Bestätigung gesendet', variant: 'success' },
    open: { label: 'Bestätigung offen', variant: 'warning' },
    changed: { label: 'Geändert seit Bestätigung', variant: 'warning' },
    // ohne bestätigte Adresse und beim zweiten Gespräch: Registry sendet nichts
    letter: { label: 'Selbst bestätigen', variant: 'secondary' },
};

export const slotLabel = (slot: FreeSlot): string =>
    slot.released ? 'Freies Fenster' : 'Fenster, nicht freigegeben';

/**
 * Gespräche und freie Fenster für Monat und Jahr: ein Eintrag je Tag, ohne Namen. Der Schlüssel beginnt mit `tag-`,
 * das Datum bestimmt die Woche, die der Klick öffnet.
 */
export function dayItems(
    conversations: Conversation[],
    slots: FreeSlot[],
): ScheduleItem[] {
    const days = <T extends Timed>(entries: T[]) =>
        [...new Set(entries.map((e) => e.date))].map((date) => ({
            date,
            found: entries.filter((e) => e.date === date),
        }));

    return [
        ...days(conversations).map(({ date, found }) => {
            const conflict = found.some((c) => c.conflicts.length > 0);

            return {
                key: `tag-gespraech-${date}`,
                label:
                    found.length === 1
                        ? `${found[0].time} Gespräch`
                        : `${found.length} Gespräche`,
                date,
                until: null,
                category: conflict
                    ? ('kollision' as const)
                    : ('gespraech' as const),
            };
        }),
        ...days(slots).map(({ date, found }) => ({
            key: `tag-fenster-${date}`,
            label:
                found.length === 1
                    ? `${found[0].time} frei`
                    : `${found.length} freie Fenster`,
            date,
            until: null,
            category: 'fenster' as const,
        })),
    ];
}

const PRESENTATION_KEY = 'registry-praesentation';

/** Präsentationsmodus: Nur ein Ja oder Nein, bis das Browserfenster geschlossen wird (Auflage 1819). */
export function readPresentation(): boolean {
    try {
        return sessionStorage.getItem(PRESENTATION_KEY) === '1';
    } catch {
        return false;
    }
}

export function writePresentation(on: boolean) {
    try {
        if (on) {
            sessionStorage.setItem(PRESENTATION_KEY, '1');
        } else {
            sessionStorage.removeItem(PRESENTATION_KEY);
        }
    } catch {
        // ohne Speicher gilt der Modus bis zum Neuladen
    }
}
