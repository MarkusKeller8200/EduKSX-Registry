/**
 * Rechenlogik des Elternzugangs (#838–#840, U120): nächster Schritt der Übersicht und Zustand des Gesprächstermins.
 */

export type PortalHeader = { given_name: string; school_year: string };

export type PortalTeacher = { name: string; email: string };

export type PortalAppointment = {
    date: string;
    time: string;
    place: string | null;
    past: boolean;
};

export type OverviewSections = {
    details: { confirmed_on: string | null; open_reports: number };
    /** null für nur informationsberechtigte Personen (#877) */
    booking: { online: boolean; free_slots: number; waived: boolean } | null;
    response: { given: boolean; editable: boolean } | null;
    /** null ohne Systemschalter (#746) */
    wishes: { count: number; open: boolean } | null;
};

export type NextStep =
    | 'details'
    | 'choose-date'
    | 'response'
    | 'view-date'
    | 'done';

/**
 * Was die Person als Nächstes tun soll. Eine offene Rückmeldung geht dem vereinbarten Termin vor: Sie ist nur bis zum
 * Gespräch möglich, den Termin nur ansehen eilt nicht.
 */
export function nextStep(
    sections: OverviewSections,
    appointment: { past: boolean } | null,
    readOnly = false,
): NextStep {
    // nur informationsberechtigt (#877): lesen, nichts zu erledigen
    if (readOnly) {
        return 'done';
    }
    if (
        sections.details.confirmed_on === null &&
        sections.details.open_reports === 0
    ) {
        return 'details';
    }
    if (
        appointment === null &&
        sections.booking !== null &&
        !sections.booking.waived &&
        sections.booking.free_slots > 0
    ) {
        return 'choose-date';
    }
    if (sections.response?.editable && !sections.response.given) {
        return 'response';
    }

    return appointment !== null && !appointment.past ? 'view-date' : 'done';
}

export type BookingState =
    | 'none'
    | 'available'
    | 'booked'
    | 'assigned'
    | 'locked'
    | 'past'
    | 'waived';

/** Zustand der Seite «Termin»: `locked` heisst selbst gebucht, aber die Frist zum Ändern ist vorbei. */
export function bookingState({
    appointment,
    booking,
    waived,
    slots,
}: {
    appointment: { past: boolean } | null;
    booking: { online: boolean; changeable: boolean };
    waived: boolean;
    slots: number;
}): BookingState {
    if (appointment !== null) {
        if (appointment.past) {
            return 'past';
        }
        if (!booking.online) {
            return 'assigned';
        }

        return booking.changeable ? 'booked' : 'locked';
    }
    if (waived) {
        return 'waived';
    }

    return slots > 0 ? 'available' : 'none';
}

/** Freie Zeiten nach Tagen, in der Reihenfolge des Servers. */
export function slotsByDay<T extends { date: string }>(
    slots: T[],
): { date: string; slots: T[] }[] {
    const days: { date: string; slots: T[] }[] = [];
    for (const slot of slots) {
        const last = days.at(-1);
        if (last?.date === slot.date) {
            last.slots.push(slot);
        } else {
            days.push({ date: slot.date, slots: [slot] });
        }
    }

    return days;
}

/** «14:30–15:00» aus Beginn und Dauer in Minuten */
export function timeSpan(time: string, minutes: number | null): string {
    if (minutes === null) {
        return time;
    }
    const [h, m] = time.split(':').map(Number);
    const end = (h * 60 + m + minutes) % (24 * 60);

    return `${time}–${String(Math.floor(end / 60)).padStart(2, '0')}:${String(end % 60).padStart(2, '0')}`;
}

/** Nur Termine, die noch kommen oder laufen; der nächste zuerst. */
export function upcoming<T extends { from: string; to: string | null }>(
    dates: T[],
    today: string,
): T[] {
    return dates
        .filter((date) => (date.to ?? date.from) >= today)
        .sort((a, b) => a.from.localeCompare(b.from));
}

const local = (date: string): Date => {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(y, m - 1, d);
};

/** Albanisch fehlt in den Datumsangaben von Chrome: Ohne eigene Namen stünde dort die Sprache des Geräts. */
const ALBANIAN = {
    days: 'e diel,e hënë,e martë,e mërkurë,e enjte,e premte,e shtunë'.split(
        ',',
    ),
    months: 'janar,shkurt,mars,prill,maj,qershor,korrik,gusht,shtator,tetor,nëntor,dhjetor'.split(
        ',',
    ),
};

/** «Mittwoch, 10. März 2027» (Datum ohne Zeitzone, JJJJ-MM-TT) */
export const longDate = (date: string, locale = 'de-CH'): string => {
    const day = local(date);
    if (locale === 'sq') {
        return `${ALBANIAN.days[day.getDay()]}, ${day.getDate()} ${ALBANIAN.months[day.getMonth()]} ${day.getFullYear()}`;
    }

    return (
        new Intl.DateTimeFormat(locale, {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        })
            .format(day)
            // «2027.» und «2027 р.»: Der Satz setzt sein eigenes Satzzeichen
            .replace(/( р)?\.$/, '')
    );
};

/** «29. Dezember 2026», ohne Wochentag */
export const plainDate = (date: string, locale = 'de-CH'): string => {
    const day = local(date);
    if (locale === 'sq') {
        return `${day.getDate()} ${ALBANIAN.months[day.getMonth()]} ${day.getFullYear()}`;
    }

    return new Intl.DateTimeFormat(locale, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    })
        .format(day)
        .replace(/( р)?\.$/, '');
};

/** Teile für das Datumsblatt: Tag, Monat kurz, Jahr */
export function dateParts(
    date: string,
    locale = 'de-CH',
): {
    day: string;
    month: string;
    year: string;
} {
    return {
        day: String(local(date).getDate()),
        month:
            locale === 'sq'
                ? ALBANIAN.months[local(date).getMonth()].slice(0, 3)
                : new Intl.DateTimeFormat(locale, { month: 'short' })
                      .format(local(date))
                      .replace('.', ''),
        year: date.slice(0, 4),
    };
}
