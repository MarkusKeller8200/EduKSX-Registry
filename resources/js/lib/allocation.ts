import type { AllocationTask } from '@/types/allocation';

export type TaskOrder = 'deadline' | 'process';

/** Ganze Prozente, abgerundet: «100 %» steht nur, wenn wirklich alles erledigt ist. */
export const percentDone = (done: number, total: number): number =>
    Math.floor((done / total) * 100);

/** Nach Frist: offene mit Frist zuerst, dann offene ohne, am Schluss die abgeschlossenen; sonst wie im Ablauf. */
export function sortTasks(
    tasks: AllocationTask[],
    order: TaskOrder,
): AllocationTask[] {
    const byNumber = (a: AllocationTask, b: AllocationTask) =>
        a.number - b.number;
    if (order === 'process') {
        return [...tasks].sort(byNumber);
    }
    const rank = (t: AllocationTask) =>
        t.status === 'done' ? 2 : t.deadline === null ? 1 : 0;

    return [...tasks].sort(
        (a, b) =>
            rank(a) - rank(b) ||
            (a.deadline ?? '').localeCompare(b.deadline ?? '') ||
            byNumber(a, b),
    );
}

/** Stand in einem Satz; ohne Recht auf die Zahl ein Strich */
export const taskMeasure = (task: AllocationTask): string =>
    task.measure?.text ?? task.progress ?? '–';

/** Ohne aktuelle Aufgabe: alles erledigt, oder nur das, was dieses Konto sieht */
export const allDone = (tasks: AllocationTask[]): string =>
    tasks.every((t) => t.known)
        ? 'Alle Aufgaben der Zuteilung sind abgeschlossen.'
        : 'Alle Aufgaben, deren Stand Sie sehen, sind abgeschlossen.';
