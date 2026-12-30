import type { AssignmentWish } from '@/components/wish-effects';
import type { Place } from '@/lib/wish-check';
import type { WishRelation } from '@/types/wishes';

/**
 * Zuteilungswunsch als Hinweis (#204, ohne Automatik): Art, Auswahl (Schulhaus, Kind, Lehrperson) und Ergebnis;
 * bisheriger Freitext nie (detail null), «nicht mit Kind» nur mit «Zuteilung lesen».
 */
export type WishMark = Omit<AssignmentWish, 'student' | 'student_id'> & {
    relations: WishRelation[];
};

export type Learner = {
    id: string;
    family_name: string;
    given_name: string;
    /** nur in der Listenansicht */
    primary_school?: string;
    primary_class?: string;
    division: string | null;
    house_id: string | null;
    class_id: string | null;
    /** Schulhaus nach der Regel Primarschulhaus → Sek-Schulhaus (#223), auch für Eingeteilte */
    rule_house_id: string | null;
    /** dieselbe Regel als Vorschlag, nur ohne Einteilung; nie gespeichert */
    suggested_house_id: string | null;
    lock_version: number | null;
    division_changed: boolean;
    division_mismatch: boolean;
    changed_after_completion: boolean;
    eligible: boolean;
    /** Variante eines Schulhauses (#801): dort eingeteilt, bleibt im Schulhaus */
    in_house: boolean;
    /** Schulpflege und Rekurs, getrennt von den Wünschen (#705); null = nichts offen bzw. Einigung */
    proceeding: { open: string | null; decision: string | null };
    wishes: WishMark[] | null;
};

export type SekClassOption = {
    id: string;
    name: string;
    division: string | null;
    /** Plätze: eigene Kapazität, sonst geplante Klassengrösse; null = nicht festgelegt */
    seats: number | null;
};

export type HouseOption = {
    id: string;
    name: string;
    archived: boolean;
    /** Schulhaus einer anderen Schulleitung (#439): nur Gesamtzahl, keine Klassen; null = eigenes bzw. ganze Schule */
    elsewhere: number | null;
    classes: SekClassOption[];
};

export type AssignmentCounts = {
    entering: number;
    eligible: number;
    with_class: number;
    with_class_total: number;
    house_only: number;
    unassigned: number;
    placement_open: number;
};

/** Filter der Liste; stehen auch in der Adresse (Neuladen, Zurück, nach dem Speichern), der gesuchte Name nie. */
export type AssignmentFilters = {
    division: string;
    house: string;
    class: string;
    state: string;
    school: string;
    open_wishes: boolean;
    missed_wishes: boolean;
    proceedings: boolean;
};

/** Gemeinsame Angaben von Liste, visueller Einteilung und Vergleich */
export type AssignmentBoard = {
    round: {
        id: string;
        name: string;
        lock_version: number;
        completed_at: string | null;
        completed_by: string | null;
    };
    students: Learner[];
    counts: AssignmentCounts;
    /** offene Verfahren von Kindern, die hier noch nicht erscheinen */
    waiting_proceedings: number;
    /** Eintritt an eine andere Schule (#324): nur Namen, nie das Resultat */
    not_placed?: {
        id: string;
        family_name: string;
        given_name: string;
        primary_class: string;
    }[];
    houses: HouseOption[];
    divisions: string[];
    show_wishes: boolean;
    /** Varianten, die der Abschluss löscht */
    variant_count: number;
    /** Varianten: Verwaltung für die ganze Schule, Schulleitung für ihr Schulhaus (#801) */
    can_variants: boolean;
    /** Einteilung entfernen nur für die Verwaltung (#439) */
    can_remove: boolean;
    /** «Einteilung abschliessen» nur für die Verwaltung (#439) */
    can_complete: boolean;
    /** Briefe an die Eltern (#739): Recht auf ihre Personalien und Einschulung noch nie abgeschlossen */
    can_letters: boolean;
    /** Klassenzuteilung im Elternzugang (#739): eingeschaltet und mit den nötigen Rechten */
    can_announce: boolean;
};

/** Entwurf der Klasseneinteilung (#757), ohne Wirkung bis zur Übernahme */
export type Variant = {
    id: string;
    /** A bis E */
    label: string;
    origin: 'current' | 'empty' | 'suggestion';
    created_at: string | null;
    lock_version: number;
    /** null = ganze Schule */
    house: { id: string; name: string } | null;
    /** seit dem letzten Speichern in ein anderes Schulhaus gewechselt */
    left: number;
};

export type VariantPlan = Variant & {
    places: Record<string, Place>;
    /** im Entwurf eingeteilt, inzwischen ohne massgebende Zuteilung */
    dropped: { id: string; family_name: string; given_name: string }[];
};
