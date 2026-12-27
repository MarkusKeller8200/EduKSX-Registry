import type { ScheduleEntry } from '@/lib/schedule-format';
import type { TaskStatus } from '@/lib/workflow';

/** Klassen-Cockpit der Klassenlehrperson (#673, App\Transition\Overview\TeacherCockpit). */
export type CockpitClass = { name: string; school: string; round: string };

export type CockpitTask = TaskStatus & {
    key: 'list' | 'talks' | 'decision' | 'signatures';
    label: string;
    href: string;
    done: number;
    total: number;
    deadline: string | null;
};

export type CockpitPage = {
    class: CockpitClass;
    figures: {
        students: number;
        planned_talks: number;
        submitted: number;
        missing_signatures: number;
    };
    /** Kinder mit einer Rückfrage der Verwaltung */
    queries: number;
    tasks: CockpitTask[];
    next: { office: string; step: string; entry: ScheduleEntry } | null;
};

export type SignaturesPage = {
    class: CockpitClass;
    signatures: {
        due_on: string | null;
        total: number;
        signed: number;
        missing: number;
        /** jedes Kind genau einmal */
        channels: { paper: number; digital: number; onsite: number };
    };
    unsigned: { id: string; name: string; submitted: boolean }[];
};
