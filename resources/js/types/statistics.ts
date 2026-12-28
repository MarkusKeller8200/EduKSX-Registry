import type { StatValue } from '@eduksx/ui';

/** Tabelle vom Server (App\Statistics\RoundStatistics bzw. StatisticsArchive), schon mit Kleinzahlregel. */
export type StatTable = {
    key: string;
    caption: string;
    /** Kopf der Zeilen, z. B. «Schulgemeinde» oder «Niveaufach» (#124) */
    row_header: string;
    columns: { key: string; label: string }[];
    rows: {
        label: string;
        cells: Record<string, StatValue>;
        total: StatValue | null;
    }[];
    /** null: kein Spaltentotal (Stufen je Niveaufach lassen sich nicht zusammenzählen) */
    totals: Record<string, StatValue> | null;
    grand_total: StatValue | null;
};

export type RoundStatistics = {
    tables: StatTable[];
    round_totals: { key: string; label: string; value: StatValue }[];
    classes_count: number;
    students_total: StatValue;
    /** Tag, an dem die Zahlen vor der Löschung der Kinder festgehalten wurden (#615) */
    archived_on?: string | null;
    /** Zahlen, die dabei nicht mehr zu ermitteln waren */
    missing?: string[];
};

/** Angaben, die Dashboard und Statistik gemeinsam haben. */
export type AdminStatistics = {
    rounds: {
        id: string;
        name: string;
        school_year: string;
        school_year_long: string;
    }[];
    round: {
        id: string;
        name: string;
        school_year_long: string;
        status_label: string;
    } | null;
    statistics: RoundStatistics | null;
    /** mit Abteilungen, Stufen und Zuteilungsentscheiden */
    sensitive: boolean;
    threshold: number;
    /** festgehaltene Zahlen gelten für die ganze Schule, die Schulleitung sieht nur ihr Schulhaus (#439) */
    archive_hidden: boolean;
    /** nur Kinder der eigenen Schulhäuser und ohne Schulhaus */
    own_houses: boolean;
};
