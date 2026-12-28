import type { HouseColor } from '@/lib/house-colors';
import { kinder } from '@/lib/kinder';

/** Datenherkunft (#710): `connect` erst mit der Synchronisation aus EduKSX-Connect */
export type DataSource = 'manual' | 'connect';

/** Schulleitung eines Schulhauses (#221); active = Rolle Schulleitung und nicht gesperrt */
export type HouseHead = {
    id: string;
    name: string;
    active: boolean;
    /** zugeordnet seit, JJJJ-MM-TT, für die jährliche Überprüfung (#439 R9) */
    since: string | null;
    /** Rolle kommt aus EduKSX-Ident und ist hier nicht prüfbar (#439 R10) */
    ident: boolean;
};

export type SekClass = {
    id: string;
    name: string;
    division: string | null;
    teacher_name: string | null;
    source: DataSource;
    /** eigene Kapazität, null = Klassengrösse der Abteilung */
    capacity: number | null;
    /** geltende Plätze, null = weder Kapazität noch Klassengrösse erfasst */
    seats: number | null;
    lock_version: number;
    /** null = Klasse eines anderen Schulhauses, Zahl nur je Schulhaus (#439) */
    assigned: number | null;
};

export type House = {
    id: string;
    name: string;
    archived: boolean;
    source: DataSource;
    color: HouseColor;
    /** eigenes Bild (#720), null = Zeichnung in der Standortfarbe */
    image_url: string | null;
    lock_version: number;
    /** eingeteilte Kinder, auch solche noch ohne Klasse */
    assigned: number;
    /** Klassen oder eingeteilte Kinder in irgendeiner Einschulung: nur archivieren */
    in_use: boolean;
    /** Klassen bearbeiten: Verwaltung überall, Schulleitung im eigenen Schulhaus (#439) */
    can_edit_classes: boolean;
    heads: HouseHead[];
    classes: SekClass[];
};

/** Plätze aller Klassen; null, solange bei einer Klasse die Angabe fehlt oder es keine Klasse gibt */
export const houseSeats = (house: House): number | null =>
    house.classes.length === 0 || house.classes.some((c) => c.seats === null)
        ? null
        : house.classes.reduce((sum, c) => sum + (c.seats ?? 0), 0);

export const withoutClass = (house: House): number =>
    house.classes.some((c) => c.assigned === null)
        ? 0
        : house.assigned -
          house.classes.reduce((sum, c) => sum + (c.assigned ?? 0), 0);

/** «12 von 20», ohne Plätze «12 Kinder» */
export const classFill = (c: SekClass): string =>
    c.assigned === null
        ? '–'
        : c.seats === null
          ? kinder(c.assigned)
          : `${c.assigned} von ${c.seats}`;

export function seatsText(assigned: number, seats: number): string {
    const free = seats - assigned;
    if (free < 0) {
        return `${kinder(-free)} zu viel`;
    }

    return free === 0
        ? 'Voll belegt'
        : free === 1
          ? '1 Platz frei'
          : `${free} Plätze frei`;
}

export const classCount = (count: number): string =>
    count === 1 ? '1 Klasse' : `${count} Klassen`;

export const houseCount = (count: number): string =>
    count === 1 ? '1 Schulhaus' : `${count} Schulhäuser`;

export const divisionLabel = (division: string | null): string =>
    division ? `Abteilung ${division}` : 'Gemischt';
