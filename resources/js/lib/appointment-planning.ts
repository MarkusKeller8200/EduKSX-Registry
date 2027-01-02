import type { StateTone } from '@/components/state-badge';
import { hasChanges } from '@/lib/form-changes';
import { minutesOf, nowMinutes, today } from '@/lib/day-time';
import { weekday } from '@/lib/ics-busy';

/** Kind mit Termin auf «Gespräche planen» (App\Http\Controllers\Uebertritt\AppointmentController). */
export type PlanningStudent = {
    id: string;
    family_name: string;
    given_name: string;
    /** Frist abgelaufen oder Einschulung abgeschlossen: nur lesen */
    locked: boolean;
    /** Datum (Y-m-d) und Zeit (H:i) in Europe/Zurich; null ohne Termin */
    date: string | null;
    time: string | null;
    /** Minuten; ohne Termin die Vorgabe */
    duration: number;
    place: string | null;
    /** 0 = noch kein Termin */
    lock_version: number;
    /** wechselt, wenn die Eltern absagen und neu buchen (#697) */
    appointment_id: string | null;
    /** von den Eltern online gebucht (#227) */
    booked_online: boolean;
    /** die Buchung hat einen Verzicht der Eltern aufgehoben (#1046) */
    waiver_lifted: boolean;
    /** Termin liegt in einem Terminfenster (#684) */
    in_slot: boolean;
    /** Hinweise auf Überschneidungen des gespeicherten Termins */
    conflicts: string[];
    /** Eltern verzichten auf einen Termin (#294) */
    waived: boolean;
    /** Wessen Verzicht neben einem Termin steht oder überholt ist (#1074) */
    waiver_open: string[];
    /** Personen mit elterlicher Sorge; leer ohne Elternzugang */
    persons: { id: string; name: string }[];
    /** Mit wem der Termin vereinbart ist (#1074); `agreed_fixed`: online gebucht, nicht änderbar */
    agreed_with: string | null;
    agreed_fixed: boolean;
    /** Terminbestätigung mit ICS (#292); null ohne Elternzugang */
    confirmation: 'none' | 'open' | 'sent' | 'changed' | null;
    /** Personen mit bestätigter E-Mail-Adresse */
    mailable: number;
    /** Personen, die den Termin nur per Brief erfahren; 0 ohne Elternzugang */
    letters: number;
};

type Timed = { date: string; time: string; duration: number };

/** Freies, künftiges Terminfenster der Klasse. */
export type PlanningSlot = Timed & {
    id: string;
    place: string | null;
    released: boolean;
};

export type Holiday = { name: string; from: string; until: string };

/** Was die Seite über belegte und freie Zeiten weiss. */
export type PlanningCalendar = {
    students: PlanningStudent[];
    slots: PlanningSlot[];
    /** belegte Zeiten ohne nähere Angabe (Auflage 1870) */
    busy: Timed[];
    holidays: Holiday[];
};

export type Draft = {
    /** Stand, auf dem die Eingaben beruhen: Änderungen anderer werden so nicht überschrieben */
    lock_version: number;
    appointment_id: string | null;
    date: string;
    time: string;
    duration: string;
    place: string;
    /** Kennung der Person oder leer */
    agreed_with: string;
};

/** Ort und Dauer für das nächste Gespräch */
export type Carry = { place: string; duration: string };

export const NO_CARRY: Carry = { place: '', duration: '30' };

export type PlanningFilter = 'alle' | 'offen' | 'geplant';

export const nameOf = (s: PlanningStudent): string =>
    `${s.given_name} ${s.family_name}`;

/** Noch zu planen; ein Verzicht der Eltern zählt nicht als offen. */
export const isOpen = (s: PlanningStudent): boolean =>
    s.date === null && !s.waived;

export const FILTER_TESTS: Record<
    PlanningFilter,
    (s: PlanningStudent) => boolean
> = {
    alle: () => true,
    offen: isOpen,
    geplant: (s) => s.date !== null,
};

export const storedDraft = (s: PlanningStudent, carry: Carry): Draft =>
    s.date === null
        ? {
              lock_version: s.lock_version,
              appointment_id: s.appointment_id,
              date: '',
              time: '',
              // bei einer einzigen Person vorgewählt
              agreed_with: s.persons.length === 1 ? s.persons[0].id : '',
              ...carry,
          }
        : {
              lock_version: s.lock_version,
              appointment_id: s.appointment_id,
              date: s.date,
              time: s.time ?? '',
              duration: String(s.duration),
              place: s.place ?? '',
              agreed_with: s.agreed_with ?? '',
          };

export const isChanged = (
    s: PlanningStudent,
    draft: Draft,
    carry: Carry,
): boolean => hasChanges(draft, storedDraft(s, carry));

/** Häufigster Ort der Gespräche, sonst der Fenster dieser Klasse (Auflage 1875). */
export function firstCarry({ students, slots }: PlanningCalendar): Carry {
    const common = (values: (string | null)[]): string => {
        const counts = new Map<string, number>();
        values.forEach((v) => v && counts.set(v, (counts.get(v) ?? 0) + 1));

        return [...counts].sort((a, b) => b[1] - a[1])[0]?.[0] ?? '';
    };

    return {
        place:
            common(students.map((s) => s.place)) ||
            common(slots.map((s) => s.place)),
        duration: NO_CARRY.duration,
    };
}

/** Bekannte Orte als Vorschläge (Auflage 1875). */
export const knownPlaces = ({
    students,
    slots,
}: PlanningCalendar): string[] => [
    ...new Set(
        [...students, ...slots]
            .map((entry) => entry.place)
            .filter((place): place is string => !!place),
    ),
];

/** Freies Fenster genau zur eingetragenen Zeit; der Termin belegt es dann. */
export const slotOf = (
    draft: Draft,
    slots: PlanningSlot[],
): PlanningSlot | undefined =>
    slots.find(
        (slot) =>
            slot.date === draft.date &&
            slot.time === draft.time &&
            String(slot.duration) === draft.duration.trim(),
    );

const overlap = (a: Timed, b: Timed): boolean => {
    const [startA, startB] = [minutesOf(a.time), minutesOf(b.time)];

    return (
        a.date === b.date &&
        startA < startB + b.duration &&
        startB < startA + a.duration
    );
};

/** Hinweise zur eingetragenen Zeit, nie sperrend und ohne Namen (Auflage 1876). */
export function hintsFor(
    draft: Draft,
    student: PlanningStudent,
    { students, slots, busy, holidays }: PlanningCalendar,
): string[] {
    if (!/^2\d{3}-/.test(draft.date)) {
        return [];
    }
    const hints: string[] = [];
    if (draft.time !== '') {
        const entry = {
            date: draft.date,
            time: draft.time,
            duration: Number(draft.duration) || 0,
        };
        const taken = students.some(
            (s) =>
                s.id !== student.id &&
                s.date !== null &&
                s.time !== null &&
                overlap(entry, {
                    date: s.date,
                    time: s.time,
                    duration: s.duration,
                }),
        );
        if (taken || busy.some((b) => overlap(entry, b))) {
            hints.push('Gleichzeitig mit einem anderen Gespräch');
        }
        const chosen = slotOf(draft, slots);
        if (slots.some((s) => s !== chosen && overlap(entry, s))) {
            hints.push('Gleichzeitig mit einem freien Terminfenster');
        }
        const now = today();
        // nur beim Ändern: gespeicherte, bereits geführte Gespräche brauchen keinen Hinweis
        const saved =
            draft.date === student.date && draft.time === student.time;
        if (
            !saved &&
            (draft.date < now ||
                (draft.date === now && minutesOf(draft.time) < nowMinutes()))
        ) {
            hints.push('Der Termin liegt in der Vergangenheit');
        }
    }
    const holiday = holidays.find(
        (h) => h.from <= draft.date && draft.date <= h.until,
    );
    if (holiday) {
        hints.push(`In den Ferien: ${holiday.name}`);
    } else if (weekday(draft.date) > 4) {
        hints.push('Am Wochenende');
    }

    return hints;
}

/** Nächstes offenes Kind in der Reihenfolge der Klasse, am Ende wieder von vorn. */
export function nextOpen(
    students: PlanningStudent[],
    after: string | null,
): PlanningStudent | undefined {
    const index = students.findIndex((s) => s.id === after) + 1;

    return [...students.slice(index), ...students.slice(0, index)].find(
        (s) => s.id !== after && isOpen(s) && !s.locked,
    );
}

const CONFIRMATION: Record<
    'open' | 'sent' | 'changed',
    { label: string; tone: StateTone }
> = {
    open: { label: 'Bestätigung offen', tone: 'orange' },
    sent: { label: 'Bestätigung gesendet', tone: 'green' },
    changed: { label: 'Geändert seit Bestätigung', tone: 'orange' },
};

/** Stand der E-Mail an die Eltern; null ohne Termin, ohne Elternzugang oder ohne bestätigte Adresse. */
export const mailState = (s: PlanningStudent) =>
    s.confirmation === null || s.confirmation === 'none' || s.mailable === 0
        ? null
        : CONFIRMATION[s.confirmation];
