import type { ScheduleEntry } from '@/lib/schedule-format';
import type { TaskStatus } from '@/lib/workflow';

/** Startseite der Klassenlehrperson (#673, App\Http\Controllers\Uebertritt\ClassController). */
export type CockpitClass = { name: string; school: string; round: string };

export type CockpitTask = TaskStatus & {
    key: 'list' | 'talks' | 'decision' | 'second_decision' | 'signatures';
    label: string;
    /** Adresse oder `#filter=…` für die Checkliste auf derselben Seite */
    href: string;
    done: number;
    total: number;
    deadline: string | null;
};

export type ChecklistKey = 'conversation' | 'form' | 'signature' | 'submitted';

export type CockpitStudent = {
    id: string;
    name: string;
    /** nur bei gleichem Namen */
    born_on: string | null;
    /** Text bei «nicht eintretend», sonst null */
    note: string | null;
    /** Frist abgelaufen, nur noch lesbar */
    locked: boolean;
    /** nur Ja/Nein; null bei «nicht eintretend» (#67) */
    checklist: (Record<ChecklistKey, boolean> & { query: boolean }) | null;
    signature_needed: boolean;
    data_checked: boolean | null;
    /** Vorinformation der Eltern liegt vor (#228 E5); null ohne Elternzugang. Mit der Erklärung im ZE1 wird sie gelöscht. */
    preinfo_given: boolean | null;
    /** AHV-Nummer fehlt (nie der Wert) und lässt sich vor Ablauf der Frist nachtragen */
    ssn_missing: boolean;
    ssn_editable: boolean;
};

export type CockpitPage = {
    class: CockpitClass & {
        due_on: string;
        second_due_on: string | null;
        extended: boolean;
        locked: boolean;
        contact: string;
        contact_email: string;
        submitted: boolean;
        /** Führt die Schule die AHV-Nummer und sieht dieser Zugang ihren Stand? */
        number_tracked: boolean;
        /** Kinder ohne Antwort der Eltern zu weiteren Angaben (#1081) */
        consent_open: { id: string; name: string }[];
        unsigned: number;
    };
    figures: {
        students: number;
        not_entering: number;
        queries: number;
        planned_talks: number;
        to_sign: number;
        checklist: Record<ChecklistKey, number>;
    };
    tasks: CockpitTask[];
    next: { office: string; step: string; entry: ScheduleEntry } | null;
    checklist_items: Record<ChecklistKey, string>;
    parent_preinfo: boolean;
    students: CockpitStudent[];
};

export type SignaturesPage = {
    class: CockpitClass;
    has_students: boolean;
    signatures: {
        due_on: string | null;
        total: number;
        signed: number;
        missing: number;
        /** jedes Kind genau einmal */
        channels: { paper: number; digital: number; onsite: number };
        /** Kinder, bei denen trotz Unterschrift noch das Blatt fehlt */
        paper_missing: number;
        paper_hint: string;
    };
    unsigned: { id: string; name: string; submitted: boolean }[];
    /** Kinder mit abgeschlossenem Formular ohne Unterschrift: so viele kommen in das PDF der Klasse (#723) */
    sheets: number;
    special_needs_page: boolean;
};
