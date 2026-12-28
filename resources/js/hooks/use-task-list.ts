import { useState } from 'react';
import { sortTasks } from '@/lib/allocation';
import type { TaskOrder } from '@/lib/allocation';
import type { AllocationTask } from '@/types/allocation';

/** Eine Aufgabe kann mehrere Stellen nennen, z. B. «Schulleitung Sek, Sek-Lehrpersonen». */
const officesOf = (task: AllocationTask) => task.office.split(', ');

/** Sortierung, Filter und aufgeklappte Zeile der Aufgabenübersicht (#758), für beide Stile gleich. */
export function useTaskList(all: AllocationTask[]) {
    const [order, setOrder] = useState<TaskOrder>('deadline');
    const [office, setOffice] = useState('');
    const [open, setOpen] = useState<string | null>(null);
    const others = all.filter((t) => !t.current);
    const offices = [...new Set(others.flatMap(officesOf))];

    return {
        order,
        setOrder,
        office,
        setOffice,
        offices,
        open,
        toggle: (key: string) => setOpen(open === key ? null : key),
        tasks: sortTasks(
            office === ''
                ? others
                : others.filter((t) => officesOf(t).includes(office)),
            order,
        ),
    };
}
