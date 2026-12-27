import type { CockpitClass } from '@/types/cockpit';

/** Seite «Zuteilung» der Klassenlehrperson (#678, App\Http\Controllers\Uebertritt\ProvisionalPlacementController). */
export type PlacementState =
    | 'open'
    | 'provisional'
    | 'decided'
    | 'second_required'
    | 'second_decided'
    | 'completed';

/** Abteilung ('' = keine) und Stufe je Niveaufach */
export type PlacementChoice = {
    division: string;
    levels: Record<string, string>;
};

export type Placement = PlacementChoice & {
    state: PlacementState;
    editable: boolean;
    lock_version: number;
};

export type PlacementStudent = Placement & {
    id: string;
    name: string;
    /** nur bei gleichem Namen */
    born_on: string | null;
};

type Option = { value: string; label: string };

export type PlacementModel = {
    divisions: Option[];
    subjects: Option[];
    levels: Option[];
};

export type PlacementPage = {
    class: CockpitClass;
    contact: string;
    school_model: PlacementModel;
    students: PlacementStudent[];
};
