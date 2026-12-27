import type { StatValue } from '@eduksx/ui';
import type { Task } from '@/lib/workflow';
import type { AdminStatistics } from '@/types/statistics';

/** «n von m» vom Server (App\Statistics\RoundProgress) */
export type ProgressItem = {
    key: string;
    label: string;
    value: StatValue;
    total: StatValue;
    /** null: ein Wert ist unterdrückt oder die Gruppe zu klein für einen Anteil */
    percent: number | null;
};

export type DashboardPage = AdminStatistics & {
    progress: ProgressItem[];
    /** offene Schritte; null nach dem Abschluss, ohne Recht oder ohne Kinder nach der Löschung */
    tasks: Task[] | null;
    closed: boolean;
};
